<?php
session_start();
require_once 'db.php';
$client = getClient();

$author_name = $_GET['name'] ?? '';

if (empty($author_name)) {
    die("Auteur non spécifié.");
}

// Requête pour récupérer les utilisateurs qui suivent cet auteur
$queryFollowers = "MATCH (u:User)-[:SUIT]->(a:Author {name: \$an})
                   RETURN u.nom as nom, u.email as email, u.avatar as avatar";

$followers = $client->run($queryFollowers, ['an' => $author_name]);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Abonnés de <?= htmlspecialchars($author_name) ?></title>
    <style>
        body { background-color: #f4f6f9; font-family: 'Segoe UI', sans-serif; margin: 0; }
        .header { background: #00629B; color: white; padding: 20px; text-align: center; }
        .container { max-width: 800px; margin: 30px auto; padding: 0 20px; }
        .follower-card { 
            background: white; 
            padding: 15px; 
            margin-bottom: 10px; 
            border-radius: 8px; 
            display: flex; 
            align-items: center; 
            gap: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .user-pic { width: 50px; height: 50px; border-radius: 50%; background: #ddd; object-fit: cover; }
        .user-info h3 { margin: 0; font-size: 1.1em; color: #333; }
        .user-info p { margin: 2px 0 0; color: #666; font-size: 0.9em; }
        .back-btn { display: inline-block; margin-bottom: 20px; color: #00629B; text-decoration: none; font-weight: bold; }
    </style>
</head>
<body>

<div class="header">
    <h1>Communauté</h1>
</div>

<div class="container">
    <a href="author.php?name=<?= urlencode($author_name) ?>" class="back-btn">← Retour au profil de <?= htmlspecialchars($author_name) ?></a>
    
    <h2 class="section-title">Abonnés (<?= $followers->count() ?>)</h2>

    <?php if ($followers->count() > 0): ?>
        <?php foreach ($followers as $f): ?>
            <div class="follower-card">
                <img src="<?= $f->get('avatar') ?? 'https://ui-avatars.com/api/?name='.urlencode($f->get('nom') ?? $f->get('email')) ?>" class="user-pic">
                <div class="user-info">
                    <h3><?= htmlspecialchars($f->get('nom') ?? 'Utilisateur') ?></h3>
                    <p><?= htmlspecialchars($f->get('email')) ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <p style="text-align:center; color:#888;">Cet auteur n'a pas encore d'abonnés.</p>
    <?php endif; ?>
</div>

</body>
</html>