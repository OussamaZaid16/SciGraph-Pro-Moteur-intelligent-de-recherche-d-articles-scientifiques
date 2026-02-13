<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'db.php';
$client = getClient();

// Requête optimisée : on récupère le nom et le volume de publications
$query = "MATCH (r:Revue)
          OPTIONAL MATCH (r)<-[:EST_PUBLIE_DANS]-(a:Article)
          RETURN r.nomRevue as nom, count(a) as nbArticles
          ORDER BY nbArticles DESC, nom ASC";
$results = $client->run($query);

$data = [];
foreach ($results as $r) {
    $data[] = [
        'nom' => $r->get('nom'),
        'count' => $r->get('nbArticles')
    ];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Répertoire des Revues - SciGraph Pro</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #00629B;
            --accent: #FFC107;
            --dark: #0f172a;
            --bg: #f8fafc;
            --glass: rgba(255, 255, 255, 0.8);
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg);
            color: var(--dark);
            margin: 0;
            padding: 0;
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Style - Cohérence avec vos autres pages */
        .sidebar {
            width: 280px;
            background: var(--dark);
            color: white;
            position: fixed;
            height: 100vh;
            display: flex;
            flex-direction: column;
            z-index: 1000;
        }

        .sidebar-logo {
            padding: 40px 30px;
            font-size: 1.6em;
            font-weight: 800;
        }
        .sidebar-logo span { color: var(--accent); }

        .nav-item {
            padding: 16px 30px;
            color: #94a3b8;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: 0.3s;
        }
        .nav-item:hover, .nav-item.active {
            background: rgba(255,255,255,0.05);
            color: white;
            border-left: 4px solid var(--accent);
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            flex: 1;
            padding: 60px 80px;
            animation: fadeIn 0.8s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .header-section {
            margin-bottom: 50px;
        }

        .header-section h1 {
            font-size: 2.8em;
            font-weight: 800;
            letter-spacing: -1.5px;
            margin: 0;
        }

        /* Search Bar Dynamique */
        .search-container {
            margin-top: 30px;
            position: relative;
            max-width: 500px;
        }

        .search-input {
            width: 100%;
            padding: 15px 25px;
            padding-left: 55px;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            background: white;
            font-family: inherit;
            font-size: 1em;
            box-shadow: 0 4px 12px rgba(0,0,0,0.03);
            outline: none;
            transition: 0.3s;
        }

        .search-input:focus {
            border-color: var(--primary);
            box-shadow: 0 10px 25px rgba(0, 98, 155, 0.1);
        }

        /* Grid des Revues */
        .revue-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 25px;
        }

        .revue-card {
            background: var(--glass);
            backdrop-filter: blur(10px);
            border: 1px solid white;
            padding: 35px;
            border-radius: 24px;
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            box-shadow: 0 10px 30px rgba(0,0,0,0.02);
            position: relative;
            overflow: hidden;
        }

        .revue-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 25px 50px rgba(0, 98, 155, 0.1);
            border-color: var(--primary);
        }

        .revue-card h3 {
            margin: 0 0 15px 0;
            font-size: 1.3em;
            font-weight: 700;
            line-height: 1.3;
            color: var(--dark);
        }

        .stats-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 20px;
        }

        .paper-count {
            background: #eff6ff;
            color: var(--primary);
            padding: 6px 14px;
            border-radius: 50px;
            font-size: 0.85em;
            font-weight: 700;
        }

        .arrow-btn {
            width: 40px;
            height: 40px;
            background: #f1f5f9;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: 0.3s;
        }

        .revue-card:hover .arrow-btn {
            background: var(--primary);
            color: white;
            transform: rotate(-45deg);
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--primary);
            text-decoration: none;
            font-weight: 700;
            margin-bottom: 20px;
            font-size: 0.9em;
        }

    </style>
</head>
<body>

    <aside class="sidebar">
        <div class="sidebar-logo">SciGraph <span>Pro</span></div>
        <nav>
            <a href="index.php" class="nav-item">🏠 Dashboard</a>
            <a href="top_trending.php" class="nav-item">🔥 Tendances</a>
            <a href="community.php" class="nav-item">👥 Communauté</a>
            <a href="revues.php" class="nav-item active">📚 Les Revues</a>
        </nav>
    </aside>

    <main class="main-content">
        <a href="index.php" class="back-btn">← Dashboard</a>
        
        <div class="header-section">
            <h1>Répertoire des <span>Revues</span></h1>
            <p style="color: #64748b; margin-top: 10px;">Explorez les publications par autorité scientifique.</p>
            
            <div class="search-container">
                <span style="position:absolute; left:20px; top:17px; opacity:0.4;">🔍</span>
                <input type="text" id="revueSearch" class="search-input" placeholder="Rechercher une revue par nom...">
            </div>
        </div>

        <div class="revue-grid" id="revueGrid">
            <?php foreach ($data as $revue): ?>
                <a href="revue.php?name=<?= urlencode($revue['nom']) ?>" class="revue-card" data-name="<?= strtolower($revue['nom']) ?>">
                    <div>
                        <div style="font-size: 0.7em; font-weight: 800; color: var(--primary); margin-bottom: 8px; text-transform: uppercase; letter-spacing: 1px;">Scientific Journal</div>
                        <h3><?= htmlspecialchars($revue['nom']) ?></h3>
                    </div>
                    
                    <div class="stats-row">
                        <span class="paper-count"><?= $revue['count'] ?> Articles</span>
                        <div class="arrow-btn">→</div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </main>

    <script>
        // Filtrage dynamique en temps réel
        const searchInput = document.getElementById('revueSearch');
        const cards = document.querySelectorAll('.revue-card');

        searchInput.addEventListener('input', (e) => {
            const term = e.target.value.toLowerCase();
            cards.forEach(card => {
                const name = card.getAttribute('data-name');
                if (name.includes(term)) {
                    card.style.display = 'flex';
                } else {
                    card.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>