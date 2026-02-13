<?php
session_start();
require_once 'db.php';
$client = getClient();

$author_name = $_GET['name'] ?? '';

if (empty($author_name)) {
    die("<div style='text-align:center; padding:100px; color:white; background:#0f172a; height:100vh;'><h2>Auteur non spécifié.</h2><a href='index.php' style='color:#818cf8;'>Retour à l'accueil</a></div>");
}

// --- 1. GESTION DU BOUTON "SUIVRE" (Logique conservée) ---
if (isset($_POST['toggle_follow']) && isset($_SESSION['user'])) {
    $userEmail = $_SESSION['user']['email'];
    $checkFollow = $client->run(
        "MATCH (u:User {email: \$ue})-[:SUIT]->(a:Author {name: \$an}) RETURN u",
        ['ue' => $userEmail, 'an' => $author_name]
    );

    if ($checkFollow->count() > 0) {
        $client->run("MATCH (u:User {email: \$ue})-[r:SUIT]->(a:Author {name: \$an}) DELETE r",
            ['ue' => $userEmail, 'an' => $author_name]);
    } else {
        $client->run("MATCH (u:User {email: \$ue}), (a:Author {name: \$an}) MERGE (u)-[:SUIT]->(a)",
            ['ue' => $userEmail, 'an' => $author_name]);
    }
    header("Location: author.php?name=" . urlencode($author_name));
    exit();
}

$isFollowing = false;
if (isset($_SESSION['user'])) {
    $status = $client->run("MATCH (u:User {email: \$ue})-[:SUIT]->(a:Author {name: \$an}) RETURN u",
        ['ue' => $_SESSION['user']['email'], 'an' => $author_name]);
    $isFollowing = ($status->count() > 0);
}

// --- 2. RÉCUPÉRATION DES STATISTIQUES ---
$queryStats = "MATCH (p:Author {name: \$n})
               OPTIONAL MATCH (p)<-[:SUIT]-(u:User)
               OPTIONAL MATCH (p)-[:A_ECRIT]->(a:Article)
               OPTIONAL MATCH (a)<-[r:CITE]-()
               RETURN p, count(DISTINCT u) as nbFollowers, count(DISTINCT a) as nbArt, count(r) as totalCites";

$result = $client->run($queryStats, ['n' => $author_name]);
if ($result->count() === 0) { die("Auteur introuvable."); }

$firstRow = $result->first();
$authorNode = $firstRow->get('p');
$authorProps = $authorNode->getProperties(); 
$nbArt = $firstRow->get('nbArt');
$totalCites = $firstRow->get('totalCites');
$nbFollowers = $firstRow->get('nbFollowers');
$h_index = $authorProps['h_index'] ?? 0;

// --- 3. LISTE DES ARTICLES ---
$queryArticles = "MATCH (p:Author {name: \$n})-[:A_ECRIT]->(a:Article)
                  OPTIONAL MATCH (a)-[:EST_PUBLIE_DANS]->(r:Revue)
                  RETURN a.title as title, a.date as date, r.nomRevue as revue 
                  ORDER BY date DESC";
$articles = $client->run($queryArticles, ['n' => $author_name]);

// --- 4. COLLABORATEURS ---
$queryCollabs = "MATCH (p:Author {name: \$n})-[:A_ECRIT]->(a:Article)<-[:A_ECRIT]-(collab:Author)
                  WHERE p <> collab
                  RETURN collab.name as name, count(a) as communs
                  ORDER BY communs DESC LIMIT 6";
$collabs = $client->run($queryCollabs, ['n' => $author_name]);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil : <?= htmlspecialchars($author_name) ?> | SciGraph</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --bg: #0f172a;
            --surface: rgba(30, 41, 59, 0.7);
            --primary: #818cf8;
            --secondary: #22d3ee;
            --accent: #fb7185;
            --text-main: #f8fafc;
            --text-soft: #94a3b8;
            --border: rgba(255, 255, 255, 0.1);
        }

        body {
            background: var(--bg);
            background-image: radial-gradient(circle at top right, #1e293b, #0f172a);
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--text-main); margin: 0; min-height: 100vh;
        }

        .container { max-width: 1100px; margin: 0 auto; padding: 40px 20px; }

        /* Header / Hero Section */
        .profile-header {
            background: var(--surface); backdrop-filter: blur(15px);
            border: 1px solid var(--border); border-radius: 24px;
            padding: 40px; display: flex; gap: 40px; align-items: center;
            margin-bottom: 40px;
        }

        .profile-pic {
            width: 150px; height: 150px; border-radius: 40px;
            object-fit: cover; border: 4px solid var(--primary);
            box-shadow: 0 10px 30px rgba(129, 140, 248, 0.3);
        }

        .btn-follow {
            padding: 12px 25px; border-radius: 12px; border: none;
            font-weight: 700; cursor: pointer; transition: 0.3s;
            background: var(--primary); color: #0f172a;
        }
        .btn-follow.following { background: rgba(255,255,255,0.1); color: white; border: 1px solid var(--border); }
        .btn-follow:hover { transform: translateY(-2px); opacity: 0.9; }

        /* Stats Grid */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 40px; }
        
        .stat-card {
            background: var(--surface); border: 1px solid var(--border);
            padding: 25px; border-radius: 20px; text-align: center;
        }
        .stat-num { display: block; font-size: 2.5rem; font-weight: 800; margin-bottom: 5px; }

        /* Sections Layout */
        .main-content { display: grid; grid-template-columns: 2fr 1fr; gap: 40px; }

        .card-section {
            background: var(--surface); border: 1px solid var(--border);
            padding: 30px; border-radius: 24px; margin-bottom: 30px;
        }

        .section-title { font-size: 1.2rem; font-weight: 800; margin-bottom: 25px; display: flex; align-items: center; gap: 10px; }
        
        .collab-tag {
            display: flex; align-items: center; justify-content: space-between;
            background: rgba(255,255,255,0.05); border: 1px solid var(--border);
            padding: 12px 18px; border-radius: 15px; margin-bottom: 10px;
            text-decoration: none; color: white; transition: 0.2s;
        }
        .collab-tag:hover { background: var(--primary); color: #0f172a; }

        .article-item {
            padding: 20px; border-radius: 15px; background: rgba(255,255,255,0.03);
            border: 1px solid var(--border); margin-bottom: 15px; transition: 0.3s;
        }
        .article-item:hover { border-color: var(--primary); background: rgba(129, 140, 248, 0.05); }

        @media (max-width: 900px) { .main-content { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
        <a href="index.php" style="color: var(--primary); text-decoration: none; font-weight: 700;">← Retour à la recherche</a>
        <div style="font-weight: 800; font-size: 1.2rem;">SciGraph <span style="color:var(--primary)">Xplore</span></div>
    </div>

    <div class="profile-header">
        <img src="<?= !empty($authorProps['image_url']) ? $authorProps['image_url'] : 'https://ui-avatars.com/api/?background=818cf8&color=fff&name='.urlencode($author_name) ?>" class="profile-pic">
        <div style="flex: 1;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <h1 style="margin: 0; font-size: 2.5rem; font-weight: 800;"><?= htmlspecialchars($author_name) ?></h1>
                    <p style="color: var(--primary); font-weight: 600; margin: 5px 0 15px 0;">🏛️ <?= htmlspecialchars($authorProps['affiliation'] ?? 'Chercheur Indépendant') ?></p>
                </div>
                <?php if (isset($_SESSION['user'])): ?>
                    <form method="POST">
                        <button type="submit" name="toggle_follow" class="btn-follow <?= $isFollowing ? 'following' : '' ?>">
                            <?= $isFollowing ? '✓ Abonné' : '+ Suivre' ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
            <p style="color: var(--text-soft); line-height: 1.6; margin: 0;"><?= nl2br(htmlspecialchars($authorProps['bio'] ?? 'Aucune biographie disponible.')) ?></p>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card"><span class="stat-num" style="color: var(--secondary);"><?= $nbFollowers ?></span><small>ABONNÉS</small></div>
        <div class="stat-card"><span class="stat-num"><?= $nbArt ?></span><small>PUBLICATIONS</small></div>
        <div class="stat-card"><span class="stat-num" style="color: var(--primary);"><?= $totalCites ?></span><small>CITATIONS TOTALES</small></div>
        <div class="stat-card"><span class="stat-num" style="color: var(--accent);"><?= $h_index ?></span><small>H-INDEX</small></div>
    </div>

    <div class="main-content">
        <div class="left-col">
            <div class="card-section">
                <div class="section-title">📚 Publications Récentes</div>
                <?php foreach ($articles as $art): ?>
                    <div class="article-item">
                        <a href="article.php?title=<?= urlencode($art->get('title')) ?>" style="text-decoration:none; color:white; font-weight:700; font-size:1.1rem; display:block; margin-bottom:10px;">
                            <?= htmlspecialchars($art->get('title')) ?>
                        </a>
                        <div style="display: flex; gap:15px; font-size: 0.85rem; color: var(--text-soft);">
                            <span>📅 <?= $art->get('date') ?></span>
                            <span>🏛️ <?= htmlspecialchars($art->get('revue') ?? 'Non classé') ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="right-col">
            <div class="card-section">
                <div class="section-title">📊 Impact Scientifique</div>
                <div style="height: 200px; position: relative;">
                    <canvas id="authorChart"></canvas>
                </div>
            </div>

            <div class="card-section">
                <div class="section-title">🤝 Co-Auteurs</div>
                <?php if ($collabs->count() > 0): ?>
                    <?php foreach ($collabs as $c): ?>
                        <a href="author.php?name=<?= urlencode($c->get('name')) ?>" class="collab-tag">
                            <span><?= htmlspecialchars($c->get('name')) ?></span>
                            <span style="font-size: 0.8rem; opacity: 0.5;"><?= $c->get('communs') ?> articles</span>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color: var(--text-soft); font-style: italic;">Aucun collaborateur.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>



<script>
const ctx = document.getElementById('authorChart').getContext('2d');
new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: ['Articles', 'Citations'],
        datasets: [{
            data: [<?= $nbArt ?>, <?= $totalCites ?>],
            backgroundColor: ['#818cf8', '#22d3ee'],
            borderWidth: 0,
            hoverOffset: 10
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { 
            legend: { 
                position: 'bottom',
                labels: { color: '#94a3b8', font: { family: 'Plus Jakarta Sans' } }
            } 
        },
        cutout: '70%'
    }
});
</script>

</body>
</html>