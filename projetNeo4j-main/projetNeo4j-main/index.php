<?php
session_start();
require_once 'db.php';
$client = getClient();

// MODIFICATION : On ne redirige plus si l'utilisateur n'est pas connecté
$isLoggedIn = isset($_SESSION['user']);
$userEmail = $_SESSION['user']['email'] ?? '';
$userRole = $_SESSION['user']['role'] ?? 'guest';
$userName = $_SESSION['user']['name'] ?? 'Invité';

// --- GESTION DE LA PAGINATION ---
$limit = 6; 
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$skip = ($page - 1) * $limit;

$search = $_GET['q'] ?? '';
$filter_year = $_GET['year'] ?? '';
$year_condition = ($filter_year) ? "AND a.date = \$yr" : "";

try {
    // Calcul du total (accessible à tous)
    $queryCount = "MATCH (a:Article) 
                   OPTIONAL MATCH (p:Author)-[:A_ECRIT]->(a)
                   WITH a, p WHERE (toLower(a.title) CONTAINS toLower(\$s) OR toLower(p.name) CONTAINS toLower(\$s) OR \$s = '') $year_condition
                   RETURN count(DISTINCT a) as total";
    
    $countRes = $client->run($queryCount, ['s' => $search, 'yr' => $filter_year]);
    $totalArticles = $countRes->first()->get('total');
    $totalPages = ceil($totalArticles / $limit);

    // Récupération des articles (accessible à tous)
    $queryArticles = "MATCH (a:Article) 
                      OPTIONAL MATCH (p:Author)-[:A_ECRIT]->(a) 
                      OPTIONAL MATCH (a)-[:EST_PUBLIE_DANS]->(r:Revue) 
                      OPTIONAL MATCH (a)<-[c:CITE]-()
                      WITH a, p, r, c WHERE (toLower(a.title) CONTAINS toLower(\$s) OR toLower(p.name) CONTAINS toLower(\$s) OR \$s = '') $year_condition
                      RETURN a, collect(DISTINCT p.name) as authors, r.nomRevue as revue, count(DISTINCT c) as nbCitations 
                      ORDER BY a.date DESC SKIP $skip LIMIT $limit";
    
    $results = $client->run($queryArticles, ['s' => $search, 'yr' => $filter_year]);

    // --- INTERCEPTION AJAX POUR LIVE SEARCH ---
    if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
        if ($results->count() > 0) {
            foreach ($results as $row) {
                $p = $row->get('a')->getProperties();
                ?>
                <div class="article-card">
                    <div class="article-img">
                        <?php if(!empty($p['image_url'])): ?>
                            <img src="<?= htmlspecialchars($p['image_url']) ?>" style="width:100%; height:100%; object-fit:cover;">
                        <?php else: ?>
                            <div class="img-placeholder">SCI</div>
                        <?php endif; ?>
                    </div>
                    <div class="article-info">
                        <div class="article-meta">
                            <span class="badge"><?= htmlspecialchars($row->get('revue') ?? 'REVUE SCIENTIFIQUE') ?></span>
                            <span class="citation-count"><i class="icon">📊</i> <?= $row->get('nbCitations') ?> Citations</span>
                        </div>
                        <a href="article.php?title=<?= urlencode($p['title']) ?>" class="title-link"><?= htmlspecialchars($p['title']) ?></a>
                        <p class="author-names">Par <strong><?= implode(', ', $row->get('authors')->toArray()) ?></strong></p>
                        <div class="article-footer">
                             <span class="article-date">📅 <?= $p['date'] ?? 'N/A' ?></span>
                             <span class="read-more">Lire l'article →</span>
                        </div>
                    </div>
                </div>
                <?php
            }
        } else {
            echo '<div style="text-align:center; padding:50px; color:#94a3b8;">🚀 Aucun article trouvé...</div>';
        }
        exit;
    }

    // Recommandations (Seulement si connecté)
    $recommandations = [];
    if ($isLoggedIn) {
        $queryRec = "MATCH (u:User {email: \$email})-[:AIME]->(fav:Article)<-[:CITE]-(rec:Article) 
                     WHERE NOT (u)-[:AIME]->(rec)
                     RETURN rec, count(*) as force ORDER BY force DESC LIMIT 6";
        $recommandations = $client->run($queryRec, ['email' => $userEmail]);
    }

    $authorsList = $client->run("MATCH (p:Author)-[:A_ECRIT]->(a:Article) RETURN p, count(a) as nbPapers ORDER BY nbPapers DESC LIMIT 12");
    $revueStats = $client->run("MATCH (r:Revue) RETURN count(r) as totalRevues");
    $totalRevues = $revueStats->first()->get('totalRevues') ?? 0;

} catch (Exception $e) {
    die("Erreur Neo4j : " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SciGraph Pro - Accueil</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-width: 280px;
            --primary-color: #00629B;
            --primary-light: #0088d6;
            --dark-navy: #0a192f;
            --light-bg: #f1f5f9;
            --accent-gold: #FFC107;
            --text-main: #1e293b;
            --text-muted: #64748b;
            --glass: rgba(255, 255, 255, 0.03);
            --card-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--light-bg);
            margin: 0;
            display: flex;
            color: var(--text-main);
            overflow-x: hidden;
        }

        /* --- SIDEBAR REVISITÉE --- */
        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            background: linear-gradient(180deg, #0a192f 0%, #06101f 100%);
            color: white;
            position: fixed;
            display: flex;
            flex-direction: column;
            z-index: 100;
            box-shadow: 4px 0 15px rgba(0,0,0,0.1);
        }

        .sidebar-logo {
            padding: 40px 30px;
            font-size: 1.6em;
            font-weight: 800;
            letter-spacing: -0.5px;
            text-decoration: none;
            color: white;
            display: block;
        }
        .sidebar-logo span { color: var(--accent-gold); }

        .nav-group { flex-grow: 1; padding: 10px; }

        .tab-btn {
            width: 100%;
            padding: 14px 20px;
            margin-bottom: 5px;
            border: none;
            background: none;
            color: #94a3b8;
            text-align: left;
            font-size: 0.95em;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 12px;
            border-radius: 12px;
        }

        .tab-btn:hover { background: rgba(255,255,255,0.05); color: white; transform: translateX(5px); }
        .tab-btn.active {
            background: var(--primary-color);
            color: white;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(0, 98, 155, 0.3);
        }
        
        .btn-trending { color: #fcd34d !important; }
        .btn-revues { color: #81e6d9 !important; }
        .btn-community { color: #f9a8d4 !important; }

        .sidebar-footer {
            padding: 20px;
            background: rgba(0,0,0,0.15);
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            color: #94a3b8;
            text-decoration: none;
            font-size: 0.85em;
            transition: var(--transition);
            border-radius: 8px;
        }
        .sidebar-link:hover { color: white; background: rgba(255,255,255,0.08); }
        .link-admin { color: var(--accent-gold); font-weight: bold; border: 1px solid rgba(255,193,7,0.2); margin-bottom: 10px; }

        /* --- MAIN CONTENT --- */
        .main-wrapper {
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            min-height: 100vh;
        }

        .top-user-bar {
            position: absolute;
            top: 25px;
            right: 40px;
            z-index: 10;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            padding: 10px 24px;
            border-radius: 40px;
            color: white;
            font-size: 0.85em;
            border: 1px solid rgba(255,255,255,0.2);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        /* --- HERO & SEARCH --- */
        .hero-video-container {
            position: relative;
            height: 520px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        .bg-video {
            position: absolute;
            top: 50%; left: 50%;
            min-width: 100%; min-height: 100%;
            transform: translate(-50%, -50%);
            z-index: 1;
            object-fit: cover;
        }
        .hero-overlay {
            position: absolute;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background: linear-gradient(135deg, rgba(10, 25, 47, 0.92) 0%, rgba(0, 98, 155, 0.75) 100%);
            z-index: 2;
        }
        .hero-content { position: relative; z-index: 3; text-align: center; width: 85%; max-width: 850px; }
        .hero-title { font-size: 3.8em; font-weight: 800; margin: 0; letter-spacing: -1.5px; line-height: 1.1; }
        .hero-title span { color: var(--accent-gold); }
        .hero-content p { font-size: 1.2em; opacity: 0.9; margin-top: 15px; }

        .search-form-dynamic {
            position: relative;
            display: flex;
            background: white;
            padding: 8px;
            border-radius: 100px;
            margin-top: 35px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
            transition: var(--transition);
        }
        .search-form-dynamic:focus-within { transform: translateY(-3px); box-shadow: 0 25px 50px rgba(0,0,0,0.4); }
        .search-form-dynamic input {
            flex: 1; background: transparent; border: none; padding: 15px 30px; color: #1e293b; outline: none; font-size: 1.1em;
        }
        .search-form-dynamic button {
            background: var(--primary-color); color: white; border: none; padding: 0 40px; border-radius: 100px; font-weight: 700; cursor: pointer; transition: var(--transition);
        }
        .search-form-dynamic button:hover { background: var(--primary-light); }

        #search-suggestions {
            position: absolute; top: 110%; left: 10px; right: 10px; background: white; border-radius: 20px;
            box-shadow: 0 15px 30px rgba(0,0,0,0.15); display: none; z-index: 1000; overflow: hidden; padding: 10px 0;
        }
        .suggestion-item { padding: 12px 25px; color: #1e293b; text-align: left; cursor: pointer; display: block; text-decoration: none; transition: 0.2s; }
        .suggestion-item:hover { background: #f1f5f9; color: var(--primary-color); padding-left: 30px; }

        /* --- TABS & ARTICLES --- */
        .tab-content { display: none; padding: 60px 80px; animation: slideUp 0.5s ease; }
        .tab-content.active { display: block; }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

        .article-card {
            background: white; border-radius: 24px; padding: 30px; margin-bottom: 25px;
            display: flex; gap: 30px; border: 1px solid rgba(226, 232, 240, 0.8); transition: var(--transition);
            box-shadow: var(--card-shadow);
        }
        .article-card:hover { transform: translateY(-8px); box-shadow: 0 20px 40px rgba(0,0,0,0.08); border-color: var(--primary-color); }
        
        .article-img { width: 140px; height: 140px; border-radius: 18px; flex-shrink: 0; overflow: hidden; background: #e2e8f0; }
        .img-placeholder { width:100%; height:100%; display:flex; align-items:center; justify-content:center; color:#94a3b8; font-weight:800; font-size:1.5em; }
        
        .article-info { flex: 1; display: flex; flex-direction: column; }
        .article-meta { display: flex; align-items: center; gap: 15px; margin-bottom: 12px; }
        
        .title-link { font-size: 1.4em; color: var(--dark-navy); text-decoration: none; font-weight: 700; line-height: 1.3; margin-bottom: 8px; transition: 0.2s; }
        .title-link:hover { color: var(--primary-color); }

        .badge { background: #f0f7ff; color: var(--primary-color); padding: 6px 14px; border-radius: 8px; font-weight: 700; font-size: 0.7em; text-transform: uppercase; letter-spacing: 0.5px; }
        .citation-count { font-size: 0.85em; color: var(--text-muted); font-weight: 600; }

        .author-names { color: var(--text-muted); font-size: 0.95em; margin: 5px 0 15px; }
        .article-footer { margin-top: auto; display: flex; justify-content: space-between; align-items: center; padding-top: 15px; border-top: 1px solid #f1f5f9; }
        .article-date { font-size: 0.85em; color: #94a3b8; }
        .read-more { font-weight: 700; font-size: 0.85em; color: var(--primary-color); cursor: pointer; }

        .trending-banner {
            background: linear-gradient(90deg, #1e293b 0%, #334155 100%); padding: 30px; border-radius: 24px; margin-bottom: 40px; 
            color: white; display: flex; align-items: center; justify-content: space-between; border: none;
        }

        .pagination { display: flex; justify-content: center; align-items: center; gap: 12px; margin: 60px 0; }
        .page-link {
            min-width: 48px; height: 48px; display: flex; align-items: center; justify-content: center;
            background: white; text-decoration: none; color: var(--dark-navy);
            border-radius: 14px; font-weight: 700; transition: var(--transition); box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        }
        .page-link:hover { background: var(--primary-color); color: white; transform: translateY(-3px); }
        .page-link.active { background: var(--primary-color); color: white; box-shadow: 0 8px 20px rgba(0,98,155,0.3); }

        .locked-content { text-align: center; padding: 80px 40px; background: white; border-radius: 30px; box-shadow: var(--card-shadow); }
        
        /* Grille des auteurs */
        .author-card { 
            background: white; padding: 40px 25px; border-radius: 24px; text-align: center; 
            transition: var(--transition); border: 1px solid #f1f5f9; box-shadow: var(--card-shadow);
        }
        .author-card:hover { transform: translateY(-10px); border-color: var(--primary-color); }
        .author-avatar { width: 80px; height: 80px; background: linear-gradient(135deg, var(--primary-color), #00d2ff); color: white; border-radius: 50%; margin: 0 auto 20px; display: flex; align-items: center; justify-content: center; font-size: 1.8em; font-weight: 800; box-shadow: 0 10px 20px rgba(0, 98, 155, 0.2); }
    </style>
</head>
<body>

    <nav class="sidebar">
        <a href="index.php" class="sidebar-logo">SciGraph <span>Pro</span></a>
        <div class="nav-group">
            <button class="tab-btn active" onclick="openTab(event, 'all')">📄 Tous les articles</button>
            <a href="top_trending.php" class="protected-link"><button class="tab-btn btn-trending">🔥 Top 10 Tendances</button></a>
            <a href="abonnements.php" class="protected-link"><button class="tab-btn btn-community">📌 Mes Abonnements</button></a>
            <a href="revues.php" class="protected-link"><button class="tab-btn btn-revues">📚 Revues & Journaux</button></a>
            <button class="tab-btn" onclick="openTab(event, 'rec')">✨ Recommandations</button>
            <button class="tab-btn" onclick="openTab(event, 'aut')">👨‍🏫 Les Auteurs</button>
        </div>
        <div class="sidebar-footer">
            <?php if ($isLoggedIn): ?>
                <?php if ($userRole === 'admin'): ?>
                    <a href="admin_dashboard.php" class="sidebar-link link-admin">🛠 Panneau Admin</a>
                <?php endif; ?>
                <a href="settings.php" class="sidebar-link">⚙️ Paramètres</a>
                <a href="logout.php" class="sidebar-link" style="color: #fb7185;">🔒 Déconnexion</a>
            <?php else: ?>
                <a href="login.php" class="sidebar-link" style="color: var(--accent-gold); border: 1px solid rgba(255,193,7,0.3); background: rgba(255,193,7,0.05);">🔑 Connexion</a>
            <?php endif; ?>
        </div>
    </nav>

    <main class="main-wrapper">
        <div class="top-user-bar">
            <?php if($isLoggedIn): ?>
                Bienvenue, <strong><?= htmlspecialchars($userName) ?></strong> 
                <span style="margin: 0 12px; opacity: 0.3;">|</span>
                <span style="text-transform: uppercase; font-size: 0.8em; font-weight: 700; letter-spacing: 1px;"><?= $userRole ?></span>
            <?php else: ?>
                Mode <strong>Anonyme</strong> <a href="login.php" style="color:var(--accent-gold); margin-left:15px; text-decoration:none; font-weight:700;">Connexion →</a>
            <?php endif; ?>
        </div>

        <section class="hero-video-container">
            <video autoplay muted loop playsinline class="bg-video">
                <source src="https://assets.mixkit.co/videos/preview/mixkit-digital-animation-of-blue-network-connections-31535-large.mp4" type="video/mp4">
            </video>
            <div class="hero-overlay"></div>
            <div class="hero-content" id="heroContent">
                <h1 class="hero-title">Le Savoir est un <br><span>Graphe Vivant</span></h1>
                <p>Explorez <?= number_format($totalArticles, 0, ',', ' ') ?> publications scientifiques interconnectées.</p>
                <form class="search-form-dynamic" method="GET" action="index.php">
                    <input type="text" id="ajax-search-input" name="q" placeholder="Rechercher un titre, auteur, thématique..." value="<?= htmlspecialchars($search) ?>" autocomplete="off">
                    <button type="submit">EXPLORER</button>
                    <div id="search-suggestions"></div>
                </form>
            </div>
        </section>

        <div id="all" class="tab-content active">
            <div class="trending-banner">
                <div style="display: flex; align-items: center; gap: 20px;">
                    <span style="font-size: 2.5em;">🚀</span>
                    <div>
                        <strong style="display: block; font-size: 1.2em;">Intelligence Collective</strong>
                        <span style="opacity: 0.8; font-size: 0.9em;">Découvrez les 10 publications qui redéfinissent la science aujourd'hui.</span>
                    </div>
                </div>
                <a href="top_trending.php" class="protected-link" style="background: var(--accent-gold); color: var(--dark-navy); padding: 14px 30px; border-radius: 12px; text-decoration: none; font-weight: 800; font-size: 0.85em; transition: 0.3s; box-shadow: 0 10px 20px rgba(255, 193, 7, 0.2);">
                    VOIR LE TOP 10
                </a>
            </div>

            <div style="display:flex; justify-content: space-between; align-items: flex-end; margin-bottom: 40px;">
                <h2 style="margin:0; font-size: 2em; font-weight: 800;">Bibliothèque <span style="color: var(--primary-color); opacity: 0.5;">/</span> <small style="font-size: 0.5em; vertical-align: middle; color: var(--text-muted);"><?= $totalRevues ?> revues</small></h2>
            </div>

            <div id="articles-list">
                <?php foreach ($results as $row): $p = $row->get('a')->getProperties(); ?>
                    <div class="article-card">
                        <div class="article-img">
                            <?php if(!empty($p['image_url'])): ?>
                                <img src="<?= htmlspecialchars($p['image_url']) ?>" style="width:100%; height:100%; object-fit:cover;">
                            <?php else: ?>
                                <div class="img-placeholder">SCI</div>
                            <?php endif; ?>
                        </div>
                        <div class="article-info">
                            <div class="article-meta">
                                <span class="badge"><?= htmlspecialchars($row->get('revue') ?? 'REVUE SCIENTIFIQUE') ?></span>
                                <span class="citation-count">📊 <?= $row->get('nbCitations') ?> Citations</span>
                            </div>
                            <a href="article.php?title=<?= urlencode($p['title']) ?>" class="title-link"><?= htmlspecialchars($p['title']) ?></a>
                            <p class="author-names">Par <strong><?= implode(', ', $row->get('authors')->toArray()) ?></strong></p>
                            <div class="article-footer">
                                 <span class="article-date">📅 <?= $p['date'] ?? '2024' ?></span>
                                 <span class="read-more">Consulter l'analyse →</span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?>&q=<?= urlencode($search) ?>" class="page-link" style="width: auto; padding: 0 20px;">« Précédent</a>
                    <?php endif; ?>
                    <?php 
                    $start = max(1, $page - 2);
                    $end = min($totalPages, $page + 2);
                    for($i=$start; $i<=$end; $i++): 
                    ?>
                        <a href="?page=<?= $i ?>&q=<?= urlencode($search) ?>" class="page-link <?= ($page == $i) ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page + 1 ?>&q=<?= urlencode($search) ?>" class="page-link" style="width: auto; padding: 0 20px;">Suivant »</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="rec" class="tab-content">
            <h2 style="margin-bottom: 35px; font-weight: 800; font-size: 2em;">✨ Intelligence Graphique</h2>
            <?php if (!$isLoggedIn): ?>
                <div class="locked-content">
                    <span style="font-size: 5em; display: block; margin-bottom: 20px;">🔐</span>
                    <h3 style="font-size: 1.8em;">Recommandations Personnalisées</h3>
                    <p style="color: var(--text-muted); max-width: 500px; margin: 0 auto 30px;">Notre algorithme analyse vos intérêts pour vous suggérer les publications les plus pertinentes de votre domaine.</p>
                    <a href="login.php" class="page-link" style="display:inline-flex; width: auto; padding: 0 40px; background: var(--dark-navy); color: white;">Se connecter maintenant</a>
                </div>
            <?php else: ?>
                <div class="grid-container">
                    <?php if ($recommandations->count() > 0): ?>
                        <?php foreach ($recommandations as $r): $art = $r->get('rec')->getProperties(); ?>
                            <div class="article-card" style="border-left: 6px solid var(--accent-gold);">
                                <div class="article-info">
                                    <span class="badge" style="width: fit-content; margin-bottom: 10px; background: #fffbeb; color: #b45309;">Suggéré pour vous</span>
                                    <a href="article.php?title=<?= urlencode($art['title']) ?>" class="title-link"><?= htmlspecialchars($art['title']) ?></a>
                                    <p style="color: var(--text-muted); font-size: 0.9em;">Basé sur vos lectures précédentes.</p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align:center; padding: 60px; color: var(--text-muted);">
                            <p>Interagissez avec des articles pour activer votre moteur de recommandation !</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="aut" class="tab-content">
            <h2 style="margin-bottom: 40px; font-weight: 800; font-size: 2em;">👨‍🏫 Chercheurs Émérites</h2>
            <div class="authors-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 30px;">
                <?php foreach ($authorsList as $auth): $au = $auth->get('p')->getProperties(); ?>
                    <div class="author-card">
                        <div class="author-avatar"><?= strtoupper(substr($au['name'] ?? 'A', 0, 1)) ?></div>
                        <div style="font-weight: 800; font-size: 1.2em; color: var(--dark-navy);"><?= htmlspecialchars($au['name'] ?? 'Inconnu') ?></div>
                        <div style="color: var(--primary-color); font-weight: 700; font-size: 0.9em; margin: 10px 0 20px;"><?= $auth->get('nbPapers') ?> Publications</div>
                        <a href="author.php?name=<?= urlencode($au['name']) ?>" class="protected-link" style="color: var(--text-muted); text-decoration: none; font-weight: 600; font-size: 0.85em; border: 1px solid #e2e8f0; padding: 8px 20px; border-radius: 100px; transition: 0.3s;">Voir le profil</a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>

    <script>
        const isLoggedIn = <?= json_encode($isLoggedIn) ?>;
        const searchInput = document.getElementById('ajax-search-input');
        const suggestionsBox = document.getElementById('search-suggestions');
        const articlesList = document.getElementById('articles-list');

        // --- LOGIQUE DE BLOCAGE DES ACTIONS ANONYMES ---
        document.addEventListener('click', function(e) {
            const target = e.target.closest('.title-link, .protected-link, .read-more');
            if (target && !isLoggedIn) {
                e.preventDefault();
                if (confirm("Cette fonctionnalité nécessite un compte. Voulez-vous vous connecter ?")) {
                    window.location.href = 'login.php';
                }
            }
        });

        // --- LIVE SEARCH ---
        searchInput.addEventListener('input', function() {
            const query = this.value;
            fetch(`index.php?q=${encodeURIComponent(query)}&ajax=1`)
                .then(response => response.text())
                .then(html => { articlesList.innerHTML = html; });

            if (query.length < 2) {
                suggestionsBox.style.display = 'none';
                return;
            }

            fetch(`search_ajax.php?q=${encodeURIComponent(query)}`)
                .then(response => response.json())
                .then(data => {
                    suggestionsBox.innerHTML = '';
                    if (data.length > 0) {
                        data.forEach(item => {
                            const a = document.createElement('a');
                            a.classList.add('suggestion-item');
                            a.classList.add('protected-link');
                            a.href = `article.php?title=${encodeURIComponent(item.title)}`;
                            a.innerHTML = `<strong>${item.title}</strong>`;
                            suggestionsBox.appendChild(a);
                        });
                        suggestionsBox.style.display = 'block';
                    } else {
                        suggestionsBox.style.display = 'none';
                    }
                });
        });

        document.addEventListener('click', (e) => {
            if (!searchInput.contains(e.target)) suggestionsBox.style.display = 'none';
        });

        function openTab(evt, tabName) {
            let i, tabcontent, tablinks;
            tabcontent = document.getElementsByClassName("tab-content");
            for (i = 0; i < tabcontent.length; i++) { tabcontent[i].classList.remove("active"); }
            tablinks = document.getElementsByClassName("tab-btn");
            for (i = 0; i < tablinks.length; i++) { tablinks[i].classList.remove("active"); }
            document.getElementById(tabName).classList.add("active");
            evt.currentTarget.classList.add("active");
            
            if (tabName !== 'all') {
                window.scrollTo({ top: 400, behavior: 'smooth' });
            }
        }

        // Effet de parallaxe sur le texte Hero
        document.addEventListener('mousemove', (e) => {
            const hero = document.getElementById('heroContent');
            if(hero) {
                const moveX = (window.innerWidth / 2 - e.pageX) / 80;
                const moveY = (window.innerHeight / 2 - e.pageY) / 80;
                hero.style.transform = `translate(${moveX}px, ${moveY}px)`;
            }
        });
    </script>
</body>
</html>