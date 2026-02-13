<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once 'db.php';
$client = getClient();

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$userEmail = $_SESSION['user']['email'];

try {
    $queryFollowed = "MATCH (u:User {email: \$email})-[:SUIT]->(p:Author)
                      OPTIONAL MATCH (p)-[:A_ECRIT]->(a:Article)
                      RETURN p, count(a) as nbPapers 
                      ORDER BY p.name ASC";
    $followedAuthors = $client->run($queryFollowed, ['email' => $userEmail]);
    $countFollowed = $followedAuthors->count();
} catch (Exception $e) {
    $error_db = $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Community Hub - SciGraph Pro</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #00629B;
            --primary-light: #0088d4;
            --accent: #FFC107;
            --bg-main: #f8fafc;
            --sidebar-dark: #0f172a;
            --glass: rgba(255, 255, 255, 0.7);
            --card-shadow: 0 10px 30px -10px rgba(0, 98, 155, 0.1);
        }

        * { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-main);
            margin: 0;
            display: flex;
            color: #1e293b;
            min-height: 100vh;
        }

        /* Sidebar Glassmorphism */
        .sidebar {
            width: 280px;
            background: var(--sidebar-dark);
            color: white;
            position: fixed;
            height: 100vh;
            display: flex;
            flex-direction: column;
            box-shadow: 10px 0 30px rgba(0,0,0,0.05);
            z-index: 1000;
        }

        .sidebar-logo {
            padding: 40px 30px;
            font-size: 1.6em;
            font-weight: 800;
            background: linear-gradient(to right, #fff, var(--accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .nav-group { padding: 10px 20px; }

        .nav-item {
            padding: 16px 20px;
            color: #94a3b8;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 15px;
            border-radius: 12px;
            margin-bottom: 8px;
            font-weight: 500;
        }

        .nav-item:hover {
            background: rgba(255, 255, 255, 0.05);
            color: white;
            transform: translateX(5px);
        }

        .nav-item.active {
            background: var(--primary);
            color: white;
            box-shadow: 0 10px 20px rgba(0, 98, 155, 0.3);
        }

        /* Main Content Fluidity */
        .main-content {
            margin-left: 280px;
            flex: 1;
            padding: 60px 80px;
            animation: fadeIn 0.8s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .header-flex {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 60px;
        }

        .title-area h1 {
            font-size: 2.8em;
            font-weight: 800;
            margin: 0;
            letter-spacing: -1.5px;
            color: #0f172a;
        }

        .stats-badge {
            background: white;
            padding: 12px 24px;
            border-radius: 16px;
            box-shadow: var(--card-shadow);
            border: 1px solid rgba(0, 98, 155, 0.1);
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .stats-badge .count {
            color: var(--primary);
            font-size: 1.2em;
        }

        /* Animated Author Cards */
        .authors-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 30px;
        }

        .author-card {
            background: var(--glass);
            backdrop-filter: blur(10px);
            border-radius: 28px;
            padding: 40px;
            text-align: center;
            border: 1px solid white;
            box-shadow: var(--card-shadow);
            position: relative;
            overflow: hidden;
        }

        .author-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; width: 100%; height: 6px;
            background: linear-gradient(90deg, var(--primary), var(--accent));
            opacity: 0;
            transition: 0.3s;
        }

        .author-card:hover {
            transform: translateY(-12px) scale(1.02);
            box-shadow: 0 30px 60px -15px rgba(0, 98, 155, 0.2);
            border-color: var(--primary);
        }

        .author-card:hover::before { opacity: 1; }

        .avatar-wrap {
            position: relative;
            width: 100px;
            height: 100px;
            margin: 0 auto 25px;
        }

        .author-avatar {
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, var(--sidebar-dark), var(--primary));
            color: white;
            border-radius: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5em;
            font-weight: 800;
            transform: rotate(-5deg);
        }

        .author-card:hover .author-avatar {
            transform: rotate(0deg) scale(1.1);
            border-radius: 50%;
        }

        .paper-pill {
            display: inline-block;
            background: #e2e8f0;
            padding: 6px 16px;
            border-radius: 50px;
            font-size: 0.8em;
            font-weight: 700;
            color: var(--text-muted);
            margin-top: 10px;
        }

        .actions { margin-top: 35px; }

        .btn-prime {
            background: var(--sidebar-dark);
            color: white;
            text-decoration: none;
            padding: 14px 28px;
            border-radius: 16px;
            font-weight: 600;
            display: block;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .btn-prime:hover {
            background: var(--primary);
            box-shadow: 0 8px 20px rgba(0, 98, 155, 0.4);
        }

        .btn-ghost {
            display: inline-block;
            margin-top: 15px;
            color: #94a3b8;
            text-decoration: none;
            font-size: 0.85em;
            font-weight: 600;
        }

        .btn-ghost:hover { color: #ef4444; }

        /* Modern Empty State */
        .empty-state {
            background: white;
            border-radius: 40px;
            padding: 120px 40px;
            text-align: center;
            border: 2px dashed #e2e8f0;
            grid-column: 1 / -1;
        }

        .empty-icon {
            font-size: 5em;
            margin-bottom: 20px;
            display: block;
            filter: drop-shadow(0 10px 20px rgba(0,0,0,0.1));
        }

    </style>
</head>
<body>

    <aside class="sidebar">
        <div class="sidebar-logo">SciGraph <span>Pro</span></div>
        <div class="nav-group">
            <a href="index.php" class="nav-item">🏠 Dashboard</a>
            <a href="top_trending.php" class="nav-item">🔥 Tendances</a>
            <a href="abonnements.php" class="nav-item active">👥 Communauté</a>
        </div>
        <div class="nav-group" style="margin-top: auto; padding-bottom: 40px;">
            <a href="logout.php" class="nav-item" style="color: #f87171;">🚪 Déconnexion</a>
        </div>
    </aside>

    <main class="main-content">
        <div class="header-flex">
            <div class="title-area">
                <p style="color: var(--primary); font-weight: 700; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 1px;">Networking</p>
                <h1>Ma Communauté</h1>
            </div>
            <div class="stats-badge">
                <span class="count"><?= $countFollowed ?></span> Chercheurs suivis
            </div>
        </div>

        <div class="authors-grid">
            <?php if ($countFollowed > 0): ?>
                <?php foreach ($followedAuthors as $record): 
                    $author = $record->get('p')->getProperties();
                    $name = $author['name'];
                ?>
                    <div class="author-card">
                        <div class="avatar-wrap">
                            <div class="author-avatar"><?= strtoupper(substr($name, 0, 1)) ?></div>
                        </div>
                        <h3 style="margin: 0; font-size: 1.4em; color: #0f172a;"><?= htmlspecialchars($name) ?></h3>
                        <div class="paper-pill">📄 <?= $record->get('nbPapers') ?> PUBLICATIONS</div>
                        
                        <div class="actions">
                            <a href="author.php?name=<?= urlencode($name) ?>" class="btn-prime">Explorer les travaux</a>
                            <a href="unfollow.php?name=<?= urlencode($name) ?>" class="btn-ghost" onclick="return confirm('Arrêter de suivre ce chercheur ?')">Se désabonner</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <span class="empty-icon">🛸</span>
                    <h2 style="font-size: 2em; font-weight: 800; margin-bottom: 10px;">Aucun radar actif</h2>
                    <p style="color: #64748b; max-width: 400px; margin: 0 auto 30px;">Votre réseau est actuellement vide. Suivez des auteurs pour voir leurs statistiques ici.</p>
                    <a href="index.php" class="btn-prime" style="display: inline-block; padding: 18px 45px; border-radius: 20px;">Découvrir des talents</a>
                </div>
            <?php endif; ?>
        </div>
    </main>

</body>
</html>