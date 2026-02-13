<?php
session_start();
require_once 'db.php';
$client = getClient();

// Sécurité : si l'utilisateur n'est pas connecté, on le renvoie au login
if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit();
}

$userEmail = $_SESSION['user']['email'];

// 1. Récupérer les Articles Favoris (Relation :AIME)
$queryFavs = "MATCH (u:User {email: \$email})-[:AIME]->(a:Article)
              RETURN a.title as title, coalesce(a.date, 'Date inconnue') as date LIMIT 10";
$favs = $client->run($queryFavs, ['email' => $userEmail]);

// 2. Récupérer l'Historique de visite (Relation :A_VISITE)
$queryHist = "MATCH (u:User {email: \$email})-[r:A_VISITE]->(a:Article)
              RETURN a.title as title, r.date as visitDate
              ORDER BY r.date DESC LIMIT 8";
$history = $client->run($queryHist, ['email' => $userEmail]);

/**
 * Fonction utilitaire pour formater les dates Neo4j (objets ou strings)
 */
function formatNeoDate($dateObj) {
    if ($dateObj instanceof \Laudis\Neo4j\Types\DateTime) {
        // Conversion de l'objet Neo4j DateTime en timestamp via secondes/nanosecondes
        return date('d M Y, H:i', $dateObj->getSeconds());
    }
    if (is_string($dateObj)) {
        return date('d M Y, H:i', strtotime($dateObj));
    }
    return "Date non spécifiée";
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paramètres | SciGraph</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0f172a;
            --card: #1e293b;
            --primary: #38bdf8;
            --accent: #818cf8;
            --danger: #ef4444;
            --text-main: #f1f5f9;
            --text-muted: #94a3b8;
        }

        body { 
            background-color: var(--bg); font-family: 'Plus Jakarta Sans', sans-serif; 
            margin: 0; color: var(--text-main); line-height: 1.6;
        }

        nav {
            background: rgba(15, 23, 42, 0.8); backdrop-filter: blur(12px);
            padding: 1.2rem 5%; display: flex; justify-content: space-between; align-items: center;
            position: sticky; top: 0; z-index: 1000; border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .logo { font-weight: 800; font-size: 1.5rem; color: var(--primary); text-decoration: none; letter-spacing: -1px; }

        .container-settings { 
            max-width: 1200px; margin: 3rem auto; display: grid; 
            grid-template-columns: 320px 1fr; gap: 2.5rem; padding: 0 1.5rem; 
        }

        /* Sidebar Profile */
        .sidebar-user { 
            background: var(--card); padding: 2.5rem; border-radius: 24px; 
            height: fit-content; border: 1px solid rgba(255,255,255,0.05);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            position: sticky; top: 100px;
        }

        .avatar-circle {
            width: 100px; height: 100px; background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 50%; margin: 0 auto 1.5rem; display: flex; align-items: center; 
            justify-content: center; font-size: 2.5rem; box-shadow: 0 8px 20px rgba(56, 189, 248, 0.3);
        }

        .badge-role { 
            background: rgba(56, 189, 248, 0.15); color: var(--primary); 
            padding: 5px 15px; border-radius: 99px; font-size: 0.75rem; 
            font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;
        }

        /* Content Sections */
        .section-card { 
            background: var(--card); padding: 2rem; border-radius: 24px; 
            border: 1px solid rgba(255,255,255,0.05); margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }

        .section-title {
            font-size: 1.2rem; font-weight: 700; margin-bottom: 1.5rem;
            display: flex; align-items: center; gap: 10px; color: var(--primary);
        }

        .item-list { list-style: none; padding: 0; margin: 0; }
        
        .item-list li { 
            padding: 1.2rem; border-bottom: 1px solid rgba(255,255,255,0.05); 
            display: flex; justify-content: space-between; align-items: center;
            transition: 0.2s; border-radius: 12px;
        }
        
        .item-list li:hover { background: rgba(255,255,255,0.03); transform: translateX(5px); }
        .item-list li:last-child { border-bottom: none; }

        .item-list a { 
            text-decoration: none; color: var(--text-main); 
            font-weight: 600; font-size: 0.95rem; max-width: 70%;
            transition: color 0.2s;
        }
        .item-list a:hover { color: var(--primary); }

        .date-label { font-size: 0.75rem; color: var(--text-muted); font-weight: 500; }

        .btn-signout {
            display: block; width: 100%; text-align: center; padding: 12px;
            margin-top: 2rem; background: rgba(239, 68, 68, 0.1); color: var(--danger);
            border: 1px solid rgba(239, 68, 68, 0.2); border-radius: 12px;
            text-decoration: none; font-weight: 700; transition: 0.3s;
        }
        .btn-signout:hover { background: var(--danger); color: white; }

        @media (max-width: 900px) {
            .container-settings { grid-template-columns: 1fr; }
            .sidebar-user { position: relative; top: 0; }
        }
    </style>
</head>
<body>

<nav>
    <a href="index.php" class="logo">SciGraph.</a>
    <div style="font-size: 0.85rem; color: var(--text-muted);">Tableau de Bord Personnel</div>
</nav>

<div class="container-settings">
    <aside class="sidebar-user">
        <div style="text-align: center;">
            <div class="avatar-circle">👤</div>
            <h2 style="margin: 0 0 10px 0; font-size: 1.5rem;"><?= htmlspecialchars($_SESSION['user']['name']) ?></h2>
            <span class="badge-role"><?= htmlspecialchars($_SESSION['user']['role']) ?></span>
        </div>
        
        <div style="margin-top: 2rem; padding-top: 2rem; border-top: 1px solid rgba(255,255,255,0.05);">
            <div style="margin-bottom: 1.5rem;">
                <label style="display: block; font-size: 0.7rem; color: var(--text-muted); text-transform: uppercase; font-weight: 700;">Email personnel</label>
                <div style="font-size: 0.9rem; word-break: break-all;"><?= htmlspecialchars($_SESSION['user']['email']) ?></div>
            </div>
            
            <a href="index.php" style="display: block; color: var(--primary); text-decoration: none; font-size: 0.9rem; font-weight: 600; margin-bottom: 1rem;">← Retour au catalogue</a>
            <a href="logout.php" class="btn-signout">Déconnexion</a>
        </div>
    </aside>

    <main class="main-content">
        
        <div class="section-card">
            <div class="section-title">
                <span>⭐</span> Articles Favoris
            </div>
            <ul class="item-list">
                <?php if ($favs->count() > 0): ?>
                    <?php foreach ($favs as $f): ?>
                        <li>
                            <a href="article.php?title=<?= urlencode($f->get('title')) ?>">
                                <?= htmlspecialchars($f->get('title')) ?>
                            </a>
                            <span class="date-label"><?= htmlspecialchars($f->get('date')) ?></span>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 2rem; color: var(--text-muted);">
                        <div style="font-size: 2rem; margin-bottom: 1rem;">📂</div>
                        Aucun article favori pour le moment.
                    </div>
                <?php endif; ?>
            </ul>
        </div>

        <div class="section-card">
            <div class="section-title">
                <span>🕒</span> Historique de lecture
            </div>
            <ul class="item-list">
                <?php if ($history->count() > 0): ?>
                    <?php foreach ($history as $h): ?>
                        <li>
                            <a href="article.php?title=<?= urlencode($h->get('title')) ?>" style="opacity: 0.85; font-weight: 500;">
                                <?= htmlspecialchars($h->get('title')) ?>
                            </a>
                            <span class="date-label">
                                Vu le <?= formatNeoDate($h->get('visitDate')) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 2rem; color: var(--text-muted);">
                        <div style="font-size: 2rem; margin-bottom: 1rem;">📖</div>
                        Votre historique est vide.
                    </div>
                <?php endif; ?>
            </ul>
        </div>

    </main>
</div>

</body>
</html>