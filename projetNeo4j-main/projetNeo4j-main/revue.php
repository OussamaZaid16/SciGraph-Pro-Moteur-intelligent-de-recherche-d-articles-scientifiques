<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'db.php';
$client = getClient();

$revue_name = $_GET['name'] ?? '';

if (empty($revue_name)) {
    die("<div style='text-align:center; padding:100px; font-family:sans-serif; background:#060b13; color:white; height:100vh;'>
            <h2>Oups ! Revue introuvable.</h2>
            <a href='revues.php' style='color:#00A8FF; text-decoration:none; font-weight:bold;'>← Retour au répertoire</a>
         </div>");
}

try {
    // 1. STATS ET IMPACT FACTOR
    $queryStats = "MATCH (r:Revue {nomRevue: \$n})<-[:EST_PUBLIE_DANS]-(a:Article)
                   OPTIONAL MATCH (a)<-[c:CITE]-()
                   RETURN count(DISTINCT a) as totalArticles, count(c) as totalCitationsRevue";
    $stats = $client->run($queryStats, ['n' => $revue_name])->first();

    $totalArt = $stats->get('totalArticles') ?: 1;
    $impactFactor = round($stats->get('totalCitationsRevue') / $totalArt, 2);

    // 2. ACTIVITÉ RÉCENTE (2026)
    $queryActivity = "MATCH (r:Revue {nomRevue: \$n})<-[:EST_PUBLIE_DANS]-(a:Article)
                      WHERE a.date_publication CONTAINS '2026'
                      RETURN count(a) as recentDocs";
    $recentCount = $client->run($queryActivity, ['n' => $revue_name])->first()->get('recentDocs');

    // 3. RÉSEAU DE COLLABORATION
    $queryCollabs = "MATCH (r:Revue {nomRevue: \$n})<-[:EST_PUBLIE_DANS]-(a:Article)
                     MATCH (p1:Author)-[:A_ECRIT]->(a)<-[:A_ECRIT]-(p2:Author)
                     WHERE id(p1) < id(p2)
                     RETURN p1.name as auth1, p2.name as auth2, count(a) as ensemble
                     ORDER BY ensemble DESC LIMIT 5";
    $collabs = $client->run($queryCollabs, ['n' => $revue_name]);

    // 4. TOP ARTICLES
    $queryTopArticles = "MATCH (r:Revue {nomRevue: \$n})<-[:EST_PUBLIE_DANS]-(a:Article)
                         OPTIONAL MATCH (a)<-[c:CITE]-()
                         RETURN a.title as title, count(c) as cites
                         ORDER BY cites DESC LIMIT 8";
    $topArticles = $client->run($queryTopArticles, ['n' => $revue_name]);

} catch (Exception $e) {
    die("Erreur Neo4j : " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($revue_name) ?> - Analytics Pro</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #00A8FF;
            --dark-bg: #060b13;
            --card-glass: rgba(255, 255, 255, 0.03);
            --border-glass: rgba(255, 255, 255, 0.08);
            --text-main: #f1f5f9;
            --accent: #FFC107;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--dark-bg);
            background-image: radial-gradient(circle at 50% 0%, #0c1e35 0%, #060b13 70%);
            margin: 0;
            display: flex;
            color: var(--text-main);
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Sidebar Glass */
        .sidebar {
            width: 260px;
            background: rgba(0, 0, 0, 0.4);
            backdrop-filter: blur(20px);
            border-right: 1px solid var(--border-glass);
            height: 100vh;
            position: fixed;
            display: flex;
            flex-direction: column;
            z-index: 1000;
        }

        .sidebar-logo { 
            padding: 40px 30px; 
            font-weight: 800; 
            font-size: 1.5em; 
            background: linear-gradient(to right, #fff, var(--primary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .nav-link {
            padding: 15px 30px;
            color: #64748b;
            text-decoration: none;
            font-weight: 600;
            transition: 0.3s;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .nav-link:hover { color: var(--primary); background: rgba(255,255,255,0.03); }

        /* Conteneur Principal */
        .main-content {
            margin-left: 260px;
            flex: 1;
            padding: 40px 60px;
            max-width: 1400px;
        }

        /* Animations */
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .reveal { animation: fadeInUp 0.6s cubic-bezier(0.23, 1, 0.32, 1) both; }

        /* Header */
        .hero { padding: 40px 0; }
        .hero span { color: var(--primary); font-weight: 800; text-transform: uppercase; font-size: 0.8em; letter-spacing: 3px; }
        .hero h1 { font-size: 3.5em; margin: 10px 0; letter-spacing: -2px; font-weight: 800; }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: var(--card-glass);
            backdrop-filter: blur(10px);
            padding: 30px;
            border-radius: 24px;
            border: 1px solid var(--border-glass);
            transition: 0.4s;
        }
        .stat-card:hover { border-color: var(--primary); transform: scale(1.02); background: rgba(0,168,255,0.05); }
        .stat-card strong { font-size: 2.8em; color: #fff; display: block; margin-bottom: 5px; }
        .stat-card span { font-size: 0.7em; color: #64748b; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; }

        /* Layout */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 1.8fr 1fr;
            gap: 30px;
        }

        .section-box {
            background: var(--card-glass);
            backdrop-filter: blur(15px);
            padding: 35px;
            border-radius: 32px;
            border: 1px solid var(--border-glass);
            margin-bottom: 30px;
        }

        .section-title {
            font-size: 1em;
            font-weight: 800;
            margin-bottom: 25px;
            color: var(--primary);
            text-transform: uppercase;
            letter-spacing: 2px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Articles */
        .article-card {
            padding: 22px;
            border-radius: 18px;
            background: rgba(255,255,255,0.02);
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            text-decoration: none;
            color: #94a3b8;
            border: 1px solid transparent;
            transition: 0.3s;
        }
        .article-card:hover { background: rgba(255,255,255,0.06); color: #fff; border-color: var(--border-glass); }
        .cite-badge { background: rgba(0, 168, 255, 0.15); padding: 8px 15px; border-radius: 10px; color: var(--primary); font-weight: 800; font-size: 0.8em; }

        /* IA Box */
        .ia-card {
            background: linear-gradient(135deg, #004a75 0%, #060b13 100%);
            border: 1px solid rgba(0, 168, 255, 0.2);
            position: relative;
        }
        .ia-badge {
            position: absolute; top: 20px; right: 20px;
            background: var(--primary); color: #000;
            font-size: 0.6em; font-weight: 900; padding: 4px 8px; border-radius: 4px;
        }

    </style>
</head>
<body>

    <aside class="sidebar">
        <div class="sidebar-logo">SciGraph <span>Pro</span></div>
        <nav>
            <a href="index.php" class="nav-link">🏠 Dashboard</a>
            <a href="revues.php" class="nav-link" style="color: var(--primary);">📚 Les Revues</a>
            <a href="community.php" class="nav-link">👥 Communauté</a>
        </nav>
    </aside>

    <main class="main-content">
        <header class="hero reveal" style="animation-delay: 0.1s;">
            <span>Insight Engine 2026</span>
            <h1><?= htmlspecialchars($revue_name) ?></h1>
        </header>

        <div class="stats-grid">
            <div class="stat-card reveal" style="animation-delay: 0.2s;">
                <strong><?= $stats->get('totalArticles') ?></strong>
                <span>Publications</span>
            </div>
            <div class="stat-card reveal" style="animation-delay: 0.3s;">
                <strong style="color: var(--primary);"><?= $impactFactor ?></strong>
                <span>Impact Factor</span>
            </div>
            <div class="stat-card reveal" style="animation-delay: 0.4s;">
                <strong style="color: var(--accent);"><?= $recentCount ?></strong>
                <span>Nouveautés</span>
            </div>
            <div class="stat-card reveal" style="animation-delay: 0.5s;">
                <strong><?= $stats->get('totalCitationsRevue') ?></strong>
                <span>Citations</span>
            </div>
        </div>

        <div class="dashboard-grid">
            <div class="left-col">
                <div class="section-box reveal" style="animation-delay: 0.6s;">
                    <div class="section-title">📜 Publications Leader</div>
                    <?php foreach ($topArticles as $art): ?>
                        <a href="article.php?title=<?= urlencode($art->get('title')) ?>" class="article-card">
                            <h4 style="margin:0; font-size:0.95em; font-weight:500; line-height: 1.4;"><?= htmlspecialchars($art->get('title')) ?></h4>
                            <div class="cite-badge"><?= $art->get('cites') ?> Cit.</div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="right-col">
                <div class="section-box reveal" style="animation-delay: 0.7s;">
                    <div class="section-title">🤝 Top Collaborateurs</div>
                    <?php foreach ($collabs as $c): ?>
                        <div style="padding: 18px 0; border-bottom: 1px solid var(--border-glass); display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <div style="font-weight: 700; font-size: 0.9em; color: #fff;"><?= htmlspecialchars($c->get('auth1')) ?></div>
                                <div style="font-size: 0.8em; color: #64748b;">+ <?= htmlspecialchars($c->get('auth2')) ?></div>
                            </div>
                            <div style="color: var(--accent); font-weight: 800; font-size: 0.85em;"><?= $c->get('ensemble') ?> Art.</div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="section-box ia-card reveal" style="animation-delay: 0.8s;">
                    <div class="ia-badge">AI ANALYTICS</div>
                    <h3 style="margin-top:0; font-weight: 800; color: #fff;">Synthèse Prédictive</h3>
                    <p style="font-size: 0.85em; color: #94a3b8; line-height: 1.8; margin-bottom: 0;">
                        Basé sur les <strong><?= $recentCount ?></strong> dernières entrées de 2026, ce journal présente une forte autorité dans le réseau actuel. Son score d'impact de <strong><?= $impactFactor ?></strong> le place parmi les ressources prioritaires pour votre veille scientifique.
                    </p>
                </div>
            </div>
        </div>
    </main>

</body>
</html>