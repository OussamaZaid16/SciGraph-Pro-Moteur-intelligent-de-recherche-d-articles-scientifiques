<?php
session_start();
require_once 'db.php';
$client = getClient();

// Sécurité Admin : redirection immédiate si non autorisé
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') { 
    header('Location: login.php'); 
    exit(); 
}

// Extraction des statistiques avec Neo4j
$countArt = $client->run("MATCH (a:Article) RETURN count(a) as c")->first()->get('c');
$countAuth = $client->run("MATCH (a:Author) RETURN count(a) as c")->first()->get('c');
$countUsers = $client->run("MATCH (u:User) RETURN count(u) as c")->first()->get('c');
$lastArticle = $client->run("MATCH (a:Article) RETURN a.title as t ORDER BY a.date DESC LIMIT 1")->first();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Console Admin | SciGraph</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0f172a;
            --card: #1e293b;
            --primary: #38bdf8;
            --accent: #6366f1;
            --success: #10b981;
            --text-main: #f1f5f9;
            --text-muted: #94a3b8;
        }

        body { 
            background-color: var(--bg); font-family: 'Plus Jakarta Sans', sans-serif; 
            margin: 0; color: var(--text-main); min-height: 100vh;
            background-image: radial-gradient(circle at 0% 0%, rgba(56, 189, 248, 0.05) 0%, transparent 50%),
                              radial-gradient(circle at 100% 100%, rgba(99, 102, 241, 0.05) 0%, transparent 50%);
        }

        /* --- Header Dynamique --- */
        nav {
            background: rgba(15, 23, 42, 0.8); backdrop-filter: blur(15px);
            padding: 1.2rem 5%; display: flex; justify-content: space-between; align-items: center;
            border-bottom: 1px solid rgba(255,255,255,0.08); position: sticky; top: 0; z-index: 100;
        }

        .logo-admin { font-weight: 800; font-size: 1.4rem; color: #fff; text-decoration: none; display: flex; align-items: center; gap: 10px; }
        .logo-admin span { color: var(--primary); font-size: 0.8rem; background: rgba(56, 189, 248, 0.1); padding: 4px 10px; border-radius: 6px; border: 1px solid rgba(56, 189, 248, 0.3); }

        .back-link { text-decoration: none; color: var(--text-muted); font-size: 0.9rem; font-weight: 600; transition: 0.3s; }
        .back-link:hover { color: var(--primary); }

        .container { max-width: 1200px; margin: 4rem auto; padding: 0 2rem; }

        .welcome-msg { margin-bottom: 3rem; }
        .welcome-msg h1 { font-size: 2.2rem; font-weight: 800; margin: 0; letter-spacing: -1px; }
        .welcome-msg p { color: var(--text-muted); margin-top: 5px; }

        /* --- Grid de Statistiques --- */
        .dashboard-grid { 
            display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); 
            gap: 2rem; 
        }

        .stat-card { 
            background: var(--card); border-radius: 28px; padding: 2.5rem; 
            text-decoration: none; color: inherit; position: relative; overflow: hidden;
            border: 1px solid rgba(255,255,255,0.05); transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            display: flex; flex-direction: column; justify-content: space-between;
        }

        .stat-card::before {
            content: ""; position: absolute; top: 0; left: 0; width: 100%; height: 6px;
            background: linear-gradient(90deg, var(--primary), var(--accent));
            opacity: 0; transition: 0.3s;
        }

        .stat-card:hover { 
            transform: translateY(-10px); background: rgba(30, 41, 59, 0.8);
            border-color: rgba(56, 189, 248, 0.4); box-shadow: 0 20px 40px rgba(0,0,0,0.3);
        }
        .stat-card:hover::before { opacity: 1; }

        .icon-box { 
            width: 50px; height: 50px; border-radius: 14px; 
            background: rgba(255,255,255,0.03); display: flex; 
            align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 1.5rem;
        }

        .stat-number { font-size: 3rem; font-weight: 800; color: #fff; margin-bottom: 0.5rem; display: block; }
        .stat-label { font-size: 1.1rem; font-weight: 700; color: var(--primary); display: block; }
        .stat-desc { font-size: 0.85rem; color: var(--text-muted); margin-top: 8px; }

        /* --- Mini-Feed / Activity --- */
        .quick-actions {
            margin-top: 4rem; background: rgba(255,255,255,0.02); padding: 2rem;
            border-radius: 24px; border: 1px solid rgba(255,255,255,0.05);
            display: flex; align-items: center; justify-content: space-between;
        }

        .status-dot { width: 10px; height: 10px; background: var(--success); border-radius: 50%; display: inline-block; margin-right: 10px; box-shadow: 0 0 10px var(--success); }

        @media (max-width: 768px) {
            .dashboard-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<nav>
    <a href="admin_dashboard.php" class="logo-admin">SciGraph <span>ADMIN</span></a>
    <a href="index.php" class="back-link">← Retour au site</a>
</nav>

<div class="container">
    <header class="welcome-msg">
        <h1>Bonjour, <?= explode(' ', $_SESSION['user']['name'])[0] ?> 👋</h1>
        <p>Voici l'état actuel de votre base de données Neo4j.</p>
    </header>

    <div class="dashboard-grid">
        <a href="admin_articles.php" class="stat-card">
            <div>
                <div class="icon-box">📄</div>
                <span class="stat-number"><?= number_format($countArt) ?></span>
                <span class="stat-label">Articles</span>
                <p class="stat-desc">Gérer les publications, modifier les métadonnées ou supprimer les entrées obsolètes.</p>
            </div>
            <div style="margin-top: 2rem; font-size: 0.75rem; color: var(--primary); font-weight: 700;">GÉRER L'INVENTAIRE →</div>
        </a>

        <a href="admin_authors.php" class="stat-card">
            <div>
                <div class="icon-box">✍️</div>
                <span class="stat-number"><?= number_format($countAuth) ?></span>
                <span class="stat-label">Auteurs</span>
                <p class="stat-desc">Mettre à jour les biographies, ajuster les H-index et lier les affiliations.</p>
            </div>
            <div style="margin-top: 2rem; font-size: 0.75rem; color: var(--primary); font-weight: 700;">VOIR LES PROFILS →</div>
        </a>

        <a href="admin_users.php" class="stat-card">
            <div>
                <div class="icon-box">👥</div>
                <span class="stat-number"><?= number_format($countUsers) ?></span>
                <span class="stat-label">Utilisateurs</span>
                <p class="stat-desc">Contrôler les accès, changer les rôles (Admin/User) et gérer la sécurité.</p>
            </div>
            <div style="margin-top: 2rem; font-size: 0.75rem; color: var(--primary); font-weight: 700;">MODÉRER LES COMPTES →</div>
        </a>
    </div>

    <div class="quick-actions">
        <div style="font-size: 0.9rem;">
            <span class="status-dot"></span> 
            <strong>Base de données active :</strong> 
            <span style="color: var(--text-muted);">Dernier article ajouté : "<?= htmlspecialchars(substr($lastArticle->get('t'), 0, 40)) ?>..."</span>
        </div>
        <div style="display: flex; gap: 15px;">
            <button onclick="location.reload()" style="background: none; border: 1px solid rgba(255,255,255,0.1); color: #fff; padding: 8px 15px; border-radius: 8px; cursor: pointer; font-size: 0.8rem;">Rafraîchir</button>
        </div>
    </div>
</div>

</body>
</html>