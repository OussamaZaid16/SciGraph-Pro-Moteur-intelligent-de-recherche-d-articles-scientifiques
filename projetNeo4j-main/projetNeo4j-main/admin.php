<?php
require_once 'db.php';
$client = getClient();

// Suppression
if (isset($_GET['delete'])) {
    $client->run("MATCH (a:Article {title: \$t}) DETACH DELETE a", ['t' => $_GET['delete']]);
    header("Location: admin.php");
}

$query = "MATCH (a:Article) RETURN a.title as title ORDER BY a.title";
$results = $client->run($query);
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="style.css">
    <title>Admin - Gestion des Articles</title>
</head>
<body>
<div class="header"><h1>Panneau Administration</h1></div>
<div class="container">
    <div class="results">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <h2>Liste des Articles</h2>
            <a href="edit.php" class="search-btn" style="text-decoration:none; background:green;">+ Ajouter un Article</a>
        </div>
        
        <?php foreach ($results as $row): ?>
            <div class="article-card" style="display:flex; justify-content:space-between;">
                <span><?= $row->get('title') ?></span>
                <div>
                    <a href="edit.php?title=<?= urlencode($row->get('title')) ?>" style="color:blue;">Modifier</a> | 
                    <a href="admin.php?delete=<?= urlencode($row->get('title')) ?>" style="color:red;" onclick="return confirm('Supprimer ?')">Supprimer</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>