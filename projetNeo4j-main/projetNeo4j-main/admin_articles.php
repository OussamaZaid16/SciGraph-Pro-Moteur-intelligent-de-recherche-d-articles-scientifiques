<?php
session_start();
require_once 'db.php';
$client = getClient();

// Sécurité
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Logique de suppression
if (isset($_GET['delete'])) {
    $client->run("MATCH (a:Article {title: \$t}) DETACH DELETE a", ['t' => $_GET['delete']]);
    header("Location: admin_articles.php?msg=deleted");
    exit();
}

$articles = $client->run("MATCH (a:Article) 
                          OPTIONAL MATCH (a)-[:EST_PUBLIE_DANS]->(r) 
                          RETURN a.title as title, r.nomRevue as revue 
                          ORDER BY a.title ASC");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Articles | SciGraph</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Couleurs Fond "Dark Sci-Fi" */
            --bg-color: #0f172a; 
            --bg-gradient: radial-gradient(circle at top right, #1e293b, #0f172a);
            
            --surface: rgba(255, 255, 255, 0.03);
            --surface-opaque: #1e293b;
            --primary: #818cf8; /* Indigo plus lumineux pour le mode sombre */
            --primary-hover: #a5b4fc;
            --text-main: #f8fafc;
            --text-soft: #94a3b8;
            --border: rgba(255, 255, 255, 0.1);
            --danger: #fb7185;
        }

        body { 
            background: var(--bg-color);
            background-image: 
                linear-gradient(rgba(255, 255, 255, 0.02) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, 0.02) 1px, transparent 1px),
                var(--bg-gradient);
            background-size: 40px 40px, 40px 40px, cover;
            font-family: 'Plus Jakarta Sans', sans-serif; 
            color: var(--text-main); 
            margin: 0; 
            padding: 40px 20px;
            min-height: 100vh;
        }

        .container { max-width: 1100px; margin: 0 auto; }

        /* Header */
        .header-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 40px;
        }
        
        .title-group h2 { margin: 0; font-size: 2rem; font-weight: 800; letter-spacing: -0.03em; }
        .title-group p { margin: 5px 0 0 0; color: var(--text-soft); }

        .btn-new {
            background: var(--primary);
            color: #0f172a; /* Texte foncé sur bouton clair */
            padding: 12px 24px;
            text-decoration: none;
            border-radius: 12px;
            font-weight: 800;
            transition: 0.3s;
            box-shadow: 0 10px 20px rgba(129, 140, 248, 0.2);
        }
        .btn-new:hover { transform: translateY(-2px); background: white; }

        /* Barre de recherche Glassmorphism */
        .search-wrapper { position: relative; margin-bottom: 30px; }
        .search-input {
            width: 100%;
            padding: 16px 20px 16px 50px;
            border-radius: 16px;
            border: 1px solid var(--border);
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(10px);
            font-size: 1rem;
            color: white;
            outline: none;
            box-sizing: border-box;
        }
        .search-input:focus { border-color: var(--primary); background: rgba(255, 255, 255, 0.08); }
        .search-icon { position: absolute; left: 20px; top: 50%; transform: translateY(-50%); opacity: 0.5; }

        /* Table */
        .table-card {
            background: rgba(30, 41, 59, 0.7);
            backdrop-filter: blur(12px);
            border-radius: 24px;
            border: 1px solid var(--border);
            overflow: hidden;
        }

        table { width: 100%; border-collapse: collapse; }
        th { 
            background: rgba(255, 255, 255, 0.02);
            padding: 18px 24px;
            text-align: left;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--text-soft);
            border-bottom: 1px solid var(--border);
        }

        td { padding: 22px 24px; border-bottom: 1px solid var(--border); transition: 0.2s; }
        tr:hover td { background: rgba(255, 255, 255, 0.03); }

        .article-title { font-weight: 600; font-size: 1rem; letter-spacing: -0.01em; }
        
        .journal-badge {
            padding: 6px 14px;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-soft);
            border: 1px solid var(--border);
        }
        .journal-badge.active { background: rgba(129, 140, 248, 0.1); color: var(--primary); border-color: rgba(129, 140, 248, 0.2); }

        /* Actions */
        .action-link {
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 0.85rem;
            font-weight: 700;
            text-decoration: none;
            margin-left: 8px;
            transition: 0.2s;
        }
        .edit-link { color: white; background: rgba(255, 255, 255, 0.05); }
        .edit-link:hover { background: var(--primary); color: #0f172a; }
        .delete-link { color: var(--danger); }
        .delete-link:hover { background: rgba(251, 113, 133, 0.1); }

        @keyframes fadeInUp { from { opacity: 0; transform: translateY(15px); } to { opacity: 1; transform: translateY(0); } }
        .user-row { animation: fadeInUp 0.5s ease forwards; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-actions">
        <div class="title-group">
            <h2>Gestion de Graphe</h2>
            <p>Administration des nœuds et articles SciGraph.</p>
        </div>
        <a href="edit.php" class="btn-new">+ Ajouter un Article</a>
    </div>

    <div class="search-wrapper">
        <span class="search-icon">🔍</span>
        <input type="text" id="articleSearch" class="search-input" placeholder="Rechercher dynamiquement..." onkeyup="filterTable()">
    </div>

    <div class="table-card">
        <table id="articleTable">
            <thead>
                <tr>
                    <th>Titre du nœud</th>
                    <th>Source / Revue</th>
                    <th style="text-align:right;">Configuration</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $count = 0;
                foreach ($articles as $art): 
                    $count++;
                    $title = $art->get('title');
                    $revue = $art->get('revue');
                ?>
                <tr class="user-row" style="animation-delay: <?= $count * 0.05 ?>s">
                    <td><div class="article-title"><?= htmlspecialchars($title) ?></div></td>
                    <td><span class="journal-badge <?= $revue ? 'active' : '' ?>"><?= htmlspecialchars($revue ?? 'Non relié') ?></span></td>
                    <td style="text-align:right;">
                        <a href="edit.php?title=<?= urlencode($title) ?>" class="action-link edit-link">Éditer</a>
                        <a href="?delete=<?= urlencode($title) ?>" class="action-link delete-link" onclick="return confirm('Supprimer ce nœud ?')">Supprimer</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    function filterTable() {
        const input = document.getElementById("articleSearch");
        const filter = input.value.toLowerCase();
        const rows = document.querySelectorAll("#articleTable tbody tr");

        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(filter) ? "" : "none";
        });
    }
</script>

</body>
</html>