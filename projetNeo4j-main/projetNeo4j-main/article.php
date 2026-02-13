<?php
// --- INITIALISATION SESSION & DB ---
session_start();
require_once 'db.php';
$client = getClient();
$title = $_GET['title'] ?? '';

// 1. Chargement de l'Article, ses Auteurs et sa Revue
$queryInfo = "MATCH (a:Article {title: \$t}) 
              OPTIONAL MATCH (p:Author)-[:A_ECRIT]->(a)
              OPTIONAL MATCH (a)-[:EST_PUBLIE_DANS]->(r:Revue)
              RETURN a, collect(p) as authors_nodes, r as revue";

$infoResult = $client->run($queryInfo, ['t' => $title]);

if ($infoResult->count() == 0) {
    die("<div style='text-align:center; padding:100px; font-family:sans-serif; background:#0f172a; color:white; min-height:100vh;'><h2>L'article n'a pas été trouvé.</h2><a href='index.php' style='color:#38bdf8;'>← Retour</a></div>");
}

$record = $infoResult->first();
$propsArt = $record->get('a')->getProperties();
$propsRevue = $record->get('revue') ? $record->get('revue')->getProperties() : null;

// --- GESTION DE LA POPULARITÉ ---
if (!isset($_SESSION['viewed_articles'])) { $_SESSION['viewed_articles'] = []; }
if (!in_array($title, $_SESSION['viewed_articles'])) {
    $client->run("MATCH (a:Article {title: \$t}) SET a.views = coalesce(a.views, 0) + 1", ['t' => $title]);
    $_SESSION['viewed_articles'][] = $title;
}

$popStats = $client->run("MATCH (a:Article {title: \$t}) OPTIONAL MATCH (a)<-[c:CITE]-() RETURN count(c) as citations, coalesce(a.views, 0) as views", ['t' => $title])->first();
$countCitations = $popStats->get('citations');
$countViews = $popStats->get('views');
$popularityScore = ($countCitations * 1.5) + ($countViews * 0.1);

// --- GESTION FAVORIS ---
$isFavorite = false;
if (isset($_SESSION['user'])) {
    $userEmail = $_SESSION['user']['email'];
    if (isset($_POST['toggle_fav'])) {
        $checkFav = $client->run("MATCH (u:User {email: \$email})-[r:AIME]->(a:Article {title: \$t}) RETURN r", ['email' => $userEmail, 't' => $title]);
        if ($checkFav->count() > 0) {
            $client->run("MATCH (u:User {email: \$email})-[r:AIME]->(a:Article {title: \$t}) DELETE r", ['email' => $userEmail, 't' => $title]);
        } else {
            $client->run("MATCH (u:User {email: \$email}), (a:Article {title: \$t}) MERGE (u)-[:AIME]->(a)", ['email' => $userEmail, 't' => $title]);
        }
        header("Location: article.php?title=" . urlencode($title));
        exit;
    }
    $favRes = $client->run("MATCH (u:User {email: \$email})-[:AIME]->(a:Article {title: \$t}) RETURN a", ['email' => $userEmail, 't' => $title]);
    $isFavorite = ($favRes->count() > 0);
}

// --- FIX ERREUR OFFSET 0 (Laudis\Neo4j\Types\CypherList) ---
$authors_nodes = $record->get('authors_nodes');
$first_author = 'Anonyme';
if (!$authors_nodes->isEmpty()) {
    $first_author = $authors_nodes[0]->getProperties()['name'] ?? 'Anonyme';
}

$refs = $client->run("MATCH (a:Article {title: \$t})-[:CITE]->(ref:Article) RETURN ref.title as title", ['t' => $title]);
$citedBy = $client->run("MATCH (a:Article {title: \$t})<-[:CITE]-(cit:Article) RETURN cit.title as title", ['t' => $title]);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($propsArt['title']) ?> | SciGraph</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0f172a; --card: #1e293b; --primary: #38bdf8;
            --accent: #818cf8; --success: #10b981; --text-main: #f1f5f9; --text-muted: #94a3b8;
        }

        body { background-color: var(--bg); font-family: 'Plus Jakarta Sans', sans-serif; margin: 0; color: var(--text-main); line-height: 1.6; }

        nav {
            background: rgba(15, 23, 42, 0.8); backdrop-filter: blur(12px);
            padding: 1.2rem 5%; display: flex; justify-content: space-between; align-items: center;
            position: sticky; top: 0; z-index: 1000; border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .logo { font-weight: 800; font-size: 1.5rem; color: var(--primary); text-decoration: none; letter-spacing: -1px; }

        .container { 
            display: grid; grid-template-columns: 1fr 340px; 
            gap: 2rem; max-width: 1350px; margin: 2rem auto; padding: 0 1.5rem; 
        }

        .main-card { 
            background: var(--card); border-radius: 24px; overflow: hidden;
            box-shadow: 0 20px 50px rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.05);
        }

        .hero-box {
            width: 100%; height: 320px; background: #1e293b; overflow: hidden;
            display: flex; align-items: center; justify-content: center; position: relative;
        }
        .hero-img { width: 100%; height: 100%; object-fit: cover; }
        .hero-placeholder { font-size: 5rem; opacity: 0.1; }

        .content-padding { padding: 2.5rem; }

        .revue-badge {
            background: rgba(56, 189, 248, 0.1); color: var(--primary);
            padding: 6px 14px; border-radius: 8px; font-weight: 700;
            font-size: 0.75rem; text-decoration: none; text-transform: uppercase;
            border: 1px solid rgba(56, 189, 248, 0.2); margin-bottom: 1rem; display: inline-block;
        }

        h1 { font-size: 2.5rem; font-weight: 800; margin: 0 0 1.5rem 0; letter-spacing: -1px; line-height: 1.2; }

        .toolbar { display: flex; gap: 0.8rem; align-items: center; margin-bottom: 2.5rem; flex-wrap: wrap; }
        
        .pill { 
            padding: 8px 16px; border-radius: 12px; font-weight: 600; font-size: 0.85rem;
            display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,255,255,0.1);
        }
        .pill-score { background: var(--primary); color: #0f172a; border: none; }

        .btn-action {
            background: rgba(255,255,255,0.05); color: white; border: 1px solid rgba(255,255,255,0.1);
            padding: 9px 18px; border-radius: 12px; cursor: pointer; font-weight: 600; font-size: 0.85rem;
            display: flex; align-items: center; gap: 8px; transition: 0.3s;
        }
        .btn-action:hover { background: var(--primary); color: #0f172a; border-color: var(--primary); }
        .btn-fav.active { background: rgba(239, 68, 68, 0.15); color: #f87171; border-color: #ef4444; }

        .author-grid { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 2rem; }
        .author-tag {
            background: rgba(255,255,255,0.03); padding: 12px 18px; border-radius: 16px;
            text-decoration: none; color: inherit; border: 1px solid rgba(255,255,255,0.05); transition: 0.3s;
        }
        .author-tag:hover { border-color: var(--primary); background: rgba(56, 189, 248, 0.05); }

        .abstract-box {
            background: rgba(15, 23, 42, 0.4); padding: 2rem; border-radius: 20px;
            border: 1px solid rgba(255,255,255,0.05); margin-bottom: 2.5rem;
        }
        .abstract-box h3 { margin-top: 0; color: var(--primary); font-size: 0.75rem; text-transform: uppercase; letter-spacing: 1px; }

        .network-section { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
        .network-card { background: rgba(255,255,255,0.02); padding: 1.5rem; border-radius: 18px; border: 1px solid rgba(255,255,255,0.05); }
        .link-item { 
            padding: 10px; border-radius: 8px; display: block; text-decoration: none; 
            color: var(--text-muted); font-size: 0.85rem; border-bottom: 1px solid rgba(255,255,255,0.03);
        }
        .link-item:hover { color: var(--primary); background: rgba(255,255,255,0.03); }

        .sidebar-card { background: var(--card); border-radius: 22px; padding: 1.5rem; margin-bottom: 1.5rem; border: 1px solid rgba(255,255,255,0.05); }
        .sidebar-card h3 { font-size: 1rem; margin-top: 0; margin-bottom: 1.2rem; color: var(--primary); }

        /* PDF WIDGET CENTRÉ */
        .pdf-widget { 
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%); 
            color: white; border: none; text-align: center;
            display: flex; flex-direction: column; align-items: center;
        }
        .pdf-btn { 
            background: white; color: #1e293b; width: 100%; display: block; text-align: center;
            padding: 12px; border-radius: 12px; text-decoration: none; font-weight: 800; margin-top: 1rem;
            transition: 0.3s;
        }
        .pdf-btn:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(0,0,0,0.3); }

        @media (max-width: 1000px) { .container { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<nav>
    <a href="index.php" class="logo">SciGraph.</a>
    <div>
        <?php if(isset($_SESSION['user'])): ?>
            <span style="font-size: 0.85rem; margin-right: 1.2rem;">Bienvenue, <strong><?= htmlspecialchars($_SESSION['user']['name']) ?></strong></span>
            <a href="logout.php" style="font-size: 0.75rem; color: var(--text-muted); text-decoration: none; border: 1px solid rgba(255,255,255,0.1); padding: 5px 12px; border-radius: 8px;">Déconnexion</a>
        <?php endif; ?>
    </div>
</nav>

<div class="container">
    <main>
        <div class="main-card">
            <div class="hero-box">
                <?php if (!empty($propsArt['image_url'])): ?>
                    <img src="<?= htmlspecialchars($propsArt['image_url']) ?>" class="hero-img" alt="Article Banner">
                <?php else: ?>
                    <div class="hero-placeholder">🔬</div>
                <?php endif; ?>
            </div>

            <div class="content-padding">
                <?php if ($propsRevue): ?>
                    <a href="revue.php?name=<?= urlencode($propsRevue['nomRevue']) ?>" class="revue-badge">
                        🏛️ <?= htmlspecialchars($propsRevue['nomRevue']) ?>
                    </a>
                <?php endif; ?>

                <h1><?= htmlspecialchars($propsArt['title']) ?></h1>

                <div class="toolbar">
                    <div class="pill pill-score">✨ Popularité: <?= number_format($popularityScore, 1) ?></div>
                    <div class="pill">👁️ <?= number_format($countViews) ?></div>
                    <div class="pill">📚 <?= $countCitations ?> cit.</div>
                    
                    <button onclick="copyCitation()" class="btn-action" id="shareBtn">🔗 Citation</button>

                    <?php if (isset($_SESSION['user'])): ?>
                        <form method="POST" style="display:inline; margin:0;">
                            <button type="submit" name="toggle_fav" class="btn-action btn-fav <?= $isFavorite ? 'active' : '' ?>">
                                <?= $isFavorite ? '❤️ Favori' : '🤍 Sauvegarder' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="author-grid">
                    <?php foreach ($authors_nodes as $author): $aP = $author->getProperties(); ?>
                        <a href="author.php?name=<?= urlencode($aP['name']) ?>" class="author-tag">
                            <div style="font-weight: 700; color: var(--primary);"><?= htmlspecialchars($aP['name']) ?></div>
                            <div style="font-size: 0.7rem; color: var(--text-muted);">h-index: <?= $aP['h_index'] ?? 0 ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div class="abstract-box">
                    <h3>Résumé de l'étude</h3>
                    <p style="font-size: 1.05rem; color: #cbd5e1; margin-bottom: 0;">
                        <?= nl2br(htmlspecialchars($propsArt['abstract'] ?? 'Aucun résumé disponible.')) ?>
                    </p>
                </div>

                <div class="network-section">
                    <div class="network-card">
                        <h4 style="margin-top:0; color: var(--accent); font-size: 0.9rem;">📚 Références</h4>
                        <?php foreach ($refs as $r): ?>
                            <a href="article.php?title=<?= urlencode($r->get('title')) ?>" class="link-item">
                                <?= htmlspecialchars($r->get('title')) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <div class="network-card">
                        <h4 style="margin-top:0; color: var(--success); font-size: 0.9rem;">🔗 Cité par</h4>
                        <?php foreach ($citedBy as $c): ?>
                            <a href="article.php?title=<?= urlencode($c->get('title')) ?>" class="link-item">
                                <?= htmlspecialchars($c->get('title')) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <aside>
        <div class="sidebar-card pdf-widget">
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 0.8rem;">
                <span style="font-size: 1.2rem;">📄</span>
                <h3 style="color: white; margin: 0; font-size: 1.1rem; font-weight: 700;">Document</h3>
            </div>
            <p style="color: rgba(255,255,255,0.9); font-size: 0.85rem; margin-bottom: 1rem;">Accédez au PDF complet de l'étude.</p>
            <?php if (!empty($propsArt['pdf_url'])): ?>
                <a href="<?= htmlspecialchars($propsArt['pdf_url']) ?>" class="pdf-btn" target="_blank">Télécharger PDF</a>
            <?php else: ?>
                <div style="background: rgba(255,255,255,0.1); padding: 10px; border-radius: 10px; font-size: 0.8rem; border: 1px dashed rgba(255,255,255,0.3);">PDF non disponible</div>
            <?php endif; ?>
        </div>

        <div class="sidebar-card">
            <h3 style="display: flex; align-items: center; gap: 8px;"><span style="color: #f59e0b;">🔥</span> Tendances</h3>
            <?php
            $trending = $client->run("MATCH (a:Article) WHERE a.views > 0 RETURN a.title as title, a.views as v ORDER BY v DESC LIMIT 3");
            foreach ($trending as $t): ?>
                <a href="article.php?title=<?= urlencode($t->get('title')) ?>" style="text-decoration:none; display:block; margin-bottom:1.2rem; padding: 8px; border-radius: 8px; transition: 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.03)'" onmouseout="this.style.background='transparent'">
                    <div style="font-size:0.85rem; font-weight:600; color: var(--text-main); line-height:1.3;"><?= htmlspecialchars($t->get('title')) ?></div>
                    <div style="font-size:0.7rem; color: var(--success); margin-top: 4px;">⚡ <?= $t->get('v') ?> vues</div>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="sidebar-card">
            <h3 style="display: flex; align-items: center; gap: 8px;"><span style="color: #38bdf8;">💡</span> Suggestions</h3>
            <?php
            $queryReco = "MATCH (cible:Article {title: \$t}) MATCH (rec:Article) WHERE rec <> cible
                OPTIONAL MATCH (cible)<-[:CITE]-(commun)-[:CITE]->(rec)
                WITH rec, count(commun) as citationWeight
                OPTIONAL MATCH (rec)<-[:A_ECRIT]-(auth)-[:A_ECRIT]->(cible)
                WITH rec, citationWeight, count(auth) as authorWeight
                RETURN rec.title as title, (citationWeight * 2.5 + authorWeight * 5.0) as hybridScore
                ORDER BY hybridScore DESC LIMIT 4";
            $recos = $client->run($queryReco, ['t' => $title]);
            foreach ($recos as $row): if ($row->get('hybridScore') > 0): ?>
                <a href="article.php?title=<?= urlencode($row->get('title')) ?>" class="link-item" style="border:none; padding: 8px 0; font-size: 0.85rem;">
                    • <?= htmlspecialchars($row->get('title')) ?>
                </a>
            <?php endif; endforeach; ?>
        </div>
    </aside>
</div>

<script>
function copyCitation() {
    const ref = "Référence : <?= addslashes($propsArt['title']) ?>\nAuteur : <?= addslashes($first_author) ?>\nSource : SciGraph";
    navigator.clipboard.writeText(ref).then(() => {
        const btn = document.getElementById('shareBtn');
        const oldText = btn.innerHTML;
        btn.innerHTML = "✅ Copié !";
        btn.style.color = "#10b981";
        setTimeout(() => { 
            btn.innerHTML = oldText; 
            btn.style.color = "";
        }, 2000);
    });
}
</script>
</body>
</html>