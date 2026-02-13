<?php
session_start();
require_once 'db.php';
$client = getClient();

// 1. GESTION DES FILTRES ET DE LA RECHERCHE
$search = $_GET['q'] ?? '';
$sort = $_GET['sort'] ?? 'date'; 
$filter_year = $_GET['year'] ?? '';

// Construction dynamique de la requête
$order_query = ($sort === 'pop') ? "nbCitations DESC" : "a.date DESC";
$year_condition = ($filter_year) ? "AND a.date = \$yr" : "";

$query = "MATCH (a:Article)
          OPTIONAL MATCH (p:Author)-[:A_ECRIT]->(a)
          OPTIONAL MATCH (a)-[:EST_PUBLIE_DANS]->(r:Revue)
          OPTIONAL MATCH (a)<-[c:CITE]-()
          
          WITH a, p, r, c
          WHERE (toLower(a.title) CONTAINS toLower(\$s) 
             OR toLower(p.name) CONTAINS toLower(\$s) 
             OR \$s = '') 
             $year_condition
          
          RETURN a, 
                 collect(DISTINCT p.name) as authors, 
                 r.nomRevue as revue, 
                 count(DISTINCT c) as nbCitations
          ORDER BY $order_query LIMIT 40";

try {
    $results = $client->run($query, ['s' => $search, 'yr' => $filter_year]);
    $totalCount = $results->count();
} catch (Exception $e) {
    die("Erreur Neo4j : " . $e->getMessage());
}

// Récupération des années pour le filtre (Compatible Neo4j 5+)
$yearsRes = $client->run("MATCH (a:Article) WHERE a.date IS NOT NULL RETURN DISTINCT a.date as year ORDER BY year DESC");
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IEEE Xplore Clone - Digital Library</title>
    <link rel="stylesheet" href="style.css">
    <style>
        :root { --ieee-blue: #00629B; --ieee-dark: #004d7a; --ieee-gold: #FFC107; }
        body { background:#f4f6f9; margin:0; font-family: 'Segoe UI', Arial, sans-serif; }

        /* HEADER & NAV */
        .navbar { background: #fff; border-bottom: 3px solid var(--ieee-blue); sticky; top:0; z-index:1000; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .nav-container { max-width: 1200px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; height: 70px; padding: 0 20px; }
        .nav-links { display: flex; list-style: none; margin: 0; padding: 0; height: 100%; }
        .nav-links a { display: flex; align-items: center; padding: 0 15px; height: 100%; text-decoration: none; color: #333; font-weight: 500; transition: 0.2s; }
        .nav-links a:hover { color: var(--ieee-blue); background: #f8f9fa; }
        
        /* DROPDOWN USER MENU */
        .user-menu { position: relative; display: inline-block; cursor: pointer; padding: 8px 15px; border-radius: 4px; border: 1px solid #ddd; background: #fff; }
        .dropdown-content { 
            display: none; position: absolute; right: 0; background-color: white; 
            min-width: 220px; box-shadow: 0px 8px 16px rgba(0,0,0,0.1); 
            z-index: 10; border-radius: 4px; border: 1px solid #ddd; margin-top: 10px;
        }
        .dropdown-content a { color: #333; padding: 12px 16px; text-decoration: none; display: block; font-size: 0.9em; border-bottom: 1px solid #f1f1f1; }
        .dropdown-content a:hover { background-color: #f8f9fa; color: var(--ieee-blue); }
        .user-menu:hover .dropdown-content { display: block; }

        /* SEARCH SECTION */
        .hero-search { background: linear-gradient(135deg, var(--ieee-dark), var(--ieee-blue)); padding: 60px 20px; text-align: center; color: white; }
        .search-form { max-width: 800px; margin: 20px auto 0; display: flex; box-shadow: 0 4px 15px rgba(0,0,0,0.2); border-radius: 4px; overflow: hidden; }
        .search-input { flex: 1; padding: 18px; border: none; font-size: 1.1em; outline: none; }
        .search-button { padding: 0 40px; background: var(--ieee-gold); border: none; font-weight: bold; cursor: pointer; font-size: 1em; transition: 0.3s; }
        .search-button:hover { background: #e5ac00; }

        /* CONTENT */
        .main-container { max-width: 1200px; margin: 30px auto; display: grid; grid-template-columns: 3fr 1fr; gap: 30px; padding: 0 20px; }
        .filter-bar { background: white; padding: 15px 20px; border-radius: 4px; border: 1px solid #ddd; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; }
        
        /* ARTICLE CARDS */
        .article-card { background: white; border: 1px solid #ddd; margin-bottom: 20px; border-radius: 4px; transition: 0.3s; }
        .article-card:hover { border-color: var(--ieee-blue); box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
        .article-flex { display: flex; gap: 20px; padding: 20px; }
        .article-img { width: 180px; height: 120px; object-fit: cover; border-radius: 3px; border: 1px solid #eee; }
        .article-title { color: var(--ieee-blue); text-decoration: none; font-size: 1.2em; font-weight: bold; display: block; margin-bottom: 5px; }
        .article-title:hover { text-decoration: underline; }
        .revue-tag { color: #d32f2f; font-weight: bold; text-transform: uppercase; font-size: 0.75em; }
        .pop-badge { background: var(--ieee-gold); color: #000; padding: 2px 8px; border-radius: 12px; font-size: 0.75em; font-weight: bold; margin-left: 10px; }
        .article-meta { font-size: 0.9em; color: #666; margin: 8px 0; }
        .article-abstract { font-size: 0.88em; color: #444; line-height: 1.5; margin: 0; }

        /* SIDEBAR */
        .sidebar-box { background: white; border: 1px solid #ddd; padding: 20px; border-radius: 4px; margin-bottom: 20px; }
        .sidebar-title { border-bottom: 2px solid var(--ieee-blue); padding-bottom: 8px; margin-bottom: 15px; font-size: 1.1em; }
    </style>
</head>
<body>

<nav class="navbar">
    <div class="nav-container">
        <a href="index.php" style="text-decoration:none; color:var(--ieee-blue); font-weight:bold; font-size:1.6em; letter-spacing:-1px;">IEEE <em>Xplore</em></a>
        
        <ul class="nav-links">
            <li><a href="index.php">Browse Articles</a></li>
            <li><a href="authors_list.php">Authors</a></li>
            <li><a href="journals.php">Journals</a></li>
        </ul>

        <div class="user-section">
            <?php if(isset($_SESSION['user'])): ?>
                <div class="user-menu">
                    👤 <strong><?= htmlspecialchars($_SESSION['user']['name']) ?></strong> ▾
                    <div class="dropdown-content">
                        <a href="profile_settings.php">⚙️ Settings & History</a>
                        <a href="my_subscriptions.php">🔔 My Subscriptions</a>
                        <a href="saved_articles.php">🔖 Saved Articles</a>
                        <?php if($_SESSION['user']['role'] === 'admin'): ?>
                            <a href="admin_dashboard.php" style="background:#fff9e6;">🛠 Admin Panel</a>
                        <?php endif; ?>
                        <a href="logout.php" style="color: #d32f2f; font-weight: bold;">Logout</a>
                    </div>
                </div>
            <?php else: ?>
                <a href="login.php" style="text-decoration:none; color:var(--ieee-blue); font-weight:bold; border:1px solid var(--ieee-blue); padding:8px 20px; border-radius:4px;">Sign In</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<header class="hero-search">
    <h1 style="margin:0; font-size:2.2em;">Advancing Technology for Humanity</h1>
    <p style="opacity:0.9; margin:10px 0 30px;">Search 5,000,000+ items from IEEE and partners</p>
    <form class="search-form" method="GET">
        <input type="text" name="q" class="search-input" placeholder="Search by title, author, or keywords..." value="<?= htmlspecialchars($search) ?>">
        <button type="submit" class="search-button">SEARCH</button>
    </form>
</header>

<div class="main-container">
    <main>
        <div class="filter-bar">
            <div style="font-size:0.9em; color:#555;">🔍 Found <strong><?= $totalCount ?></strong> results</div>
            <form method="GET" style="display:flex; gap:10px;">
                <input type="hidden" name="q" value="<?= htmlspecialchars($search) ?>">
                
                <select name="sort" onchange="this.form.submit()" style="padding:6px; border-radius:4px; border:1px solid #ccc;">
                    <option value="date" <?= $sort == 'date' ? 'selected' : '' ?>>Newest First</option>
                    <option value="pop" <?= $sort == 'pop' ? 'selected' : '' ?>>Most Cited</option>
                </select>

                <select name="year" onchange="this.form.submit()" style="padding:6px; border-radius:4px; border:1px solid #ccc;">
                    <option value="">All Years</option>
                    <?php foreach ($yearsRes as $yr): ?>
                        <option value="<?= $yr->get('year') ?>" <?= $filter_year == $yr->get('year') ? 'selected' : '' ?>><?= $yr->get('year') ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <div class="results-list">
            <?php foreach ($results as $row): 
                $a = $row->get('a')->getProperties();
                $authors = $row->get('authors')->toArray();
                $title = $a['title'] ?? 'Untitled';
            ?>
                <div class="article-card">
                    <div class="article-flex">
                        <div class="article-img-box">
                            <img src="<?= $a['image_url'] ?? 'https://via.placeholder.com/180x120?text=IEEE+Xplore' ?>" class="article-img" alt="Cover">
                        </div>
                        <div class="article-content" style="flex:1;">
                            <?php if($row->get('revue')): ?>
                                <span class="revue-tag"><?= htmlspecialchars($row->get('revue')) ?></span>
                            <?php endif; ?>
                            
                            <a href="article.php?title=<?= urlencode($title) ?>" class="article-title"><?= htmlspecialchars($title) ?></a>
                            
                            <div class="article-meta">
                                By <strong><?= implode(', ', array_map('htmlspecialchars', $authors)) ?></strong> | Year: <?= $a['date'] ?? 'N/A' ?>
                                <span class="pop-badge">📊 Citations: <?= $row->get('nbCitations') ?></span>
                            </div>
                            
                            <p class="article-abstract">
                                <?= htmlspecialchars(substr($a['abstract'] ?? 'No abstract available.', 0, 200)) ?>...
                            </p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if($totalCount === 0): ?>
                <div style="background:white; padding:40px; text-align:center; border:1px solid #ddd;">
                    <p style="color:#666; font-size:1.2em;">No articles found matching your criteria.</p>
                    <a href="index.php" style="color:var(--ieee-blue);">Clear all filters</a>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <aside>
        <div class="sidebar-box">
            <h4 class="sidebar-title">My Subscriptions</h4>
            <p style="font-size:0.85em; color:#666; line-height:1.4;">Stay updated! Subscribe to your favorite authors to receive alerts on new publications.</p>
            <a href="my_subscriptions.php" style="color:var(--ieee-blue); font-size:0.9em; font-weight:bold; text-decoration:none;">View my alerts →</a>
        </div>

        <div class="sidebar-box" style="background: #f8f9fa;">
            <h4 class="sidebar-title">Search Tips</h4>
            <ul style="font-size:0.85em; padding-left:18px; color:#555; line-height:1.6;">
                <li>Use keywords for broad search</li>
                <li>Filter by year for recent tech</li>
                <li>Sort by "Most Cited" for impact</li>
            </ul>
        </div>
    </aside>
</div>

</body>
</html>