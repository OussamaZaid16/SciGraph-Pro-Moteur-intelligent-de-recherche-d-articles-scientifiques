<?php
session_start();
require_once 'db.php';
$client = getClient();

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') { header('Location: login.php'); exit(); }

// --- TRAITEMENTS (Gardés identiques pour la stabilité) ---
if (isset($_POST['save_author'])) {
    $name = $_POST['name'];
    $h = (int)$_POST['h_index'];
    $affiliation = $_POST['affiliation'] ?? '';
    $bio = $_POST['bio'] ?? '';
    $image_path = $_POST['existing_image'] ?? '';

    if (isset($_FILES['author_photo']) && $_FILES['author_photo']['error'] === 0) {
        if (!is_dir('uploads/authors')) { mkdir('uploads/authors', 0777, true); }
        $ext = pathinfo($_FILES['author_photo']['name'], PATHINFO_EXTENSION);
        $filename = "auth_" . time() . "_" . preg_replace("/[^a-zA-Z0-9]/", "", $name) . "." . $ext;
        $image_path = "uploads/authors/" . $filename;
        move_uploaded_file($_FILES['author_photo']['tmp_name'], $image_path);
    }
    $client->run("MERGE (a:Author {name: \$n}) SET a.h_index = \$h, a.image_url = \$img, a.affiliation = \$aff, a.bio = \$bio", 
                  ['n'=>$name, 'h'=>$h, 'img'=>$image_path, 'aff'=>$affiliation, 'bio'=>$bio]);
    header("Location: admin_authors.php?success=1"); exit();
}

if (isset($_POST['delete_name'])) {
    $client->run("MATCH (a:Author {name: \$n}) DETACH DELETE a", ['n' => $_POST['delete_name']]);
    header("Location: admin_authors.php?deleted=1"); exit();
}

$editAuthor = null;
if (isset($_GET['edit'])) {
    $res = $client->run("MATCH (a:Author {name: \$n}) RETURN a", ['n' => $_GET['edit']]);
    if ($res->count() > 0) { $editAuthor = $res->first()->get('a')->getProperties(); }
}
$authors = $client->run("MATCH (a:Author) RETURN a ORDER BY a.name ASC");
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion Auteurs | SciGraph</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0b0f1a; --card: #161c2d; --primary: #8b5cf6;
            --secondary: #06b6d4; --text: #f8fafc; --text-dim: #94a3b8; --danger: #f43f5e;
        }

        body { background: var(--bg); font-family: 'Plus Jakarta Sans', sans-serif; color: var(--text); margin: 0; padding-bottom: 50px; }
        .container { max-width: 1100px; margin: 0 auto; padding: 20px; }

        /* Barre de recherche interactive */
        .search-bar {
            background: var(--card); border: 1px solid rgba(255,255,255,0.1);
            padding: 15px 25px; border-radius: 15px; width: 100%; box-sizing: border-box;
            color: white; font-size: 1rem; margin-bottom: 30px; outline: none; transition: 0.3s;
        }
        .search-bar:focus { border-color: var(--secondary); box-shadow: 0 0 15px rgba(6, 182, 212, 0.2); }

        /* Formulaire Intuitif */
        .form-card { 
            background: var(--card); padding: 30px; border-radius: 24px; 
            border: 2px solid <?= $editAuthor ? 'var(--primary)' : 'rgba(255,255,255,0.05)' ?>;
            margin-bottom: 40px; transition: 0.3s;
        }
        
        .form-layout { display: grid; grid-template-columns: 180px 1fr; gap: 30px; }
        .photo-upload-zone { text-align: center; }
        .preview-circle { 
            width: 120px; height: 120px; border-radius: 30px; object-fit: cover; 
            background: #2a2f3b; border: 2px dashed var(--text-dim); margin-bottom: 10px;
        }

        .inputs-area { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .full-width { grid-column: span 2; }

        input, textarea { 
            background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1);
            color: white; padding: 12px; border-radius: 10px; width: 100%; box-sizing: border-box;
        }

        .btn-main {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white; border: none; padding: 15px 30px; border-radius: 12px;
            font-weight: 800; cursor: pointer; width: 100%; margin-top: 20px;
        }

        /* Liste des auteurs */
        .author-row {
            background: var(--card); margin-bottom: 12px; padding: 15px 20px;
            border-radius: 18px; display: flex; align-items: center; justify-content: space-between;
            border: 1px solid rgba(255,255,255,0.05); transition: 0.2s;
        }
        .author-row:hover { transform: scale(1.01); background: rgba(255,255,255,0.03); }

        .author-info { display: flex; align-items: center; gap: 15px; flex: 2; }
        .mini-img { width: 50px; height: 50px; border-radius: 12px; object-fit: cover; }
        
        .actions { display: flex; gap: 15px; align-items: center; }
        .edit-btn { color: var(--secondary); text-decoration: none; font-weight: 700; }
        .del-btn { background: none; border: none; color: var(--danger); cursor: pointer; font-weight: 700; }

        .badge-h { background: #1e293b; color: var(--secondary); padding: 5px 12px; border-radius: 8px; font-weight: 800; font-size: 0.8rem; }
    </style>
</head>
<body>

<div class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
        <h1 style="margin:0; font-weight: 800;">Chercheurs</h1>
        <a href="admin_dashboard.php" style="color: var(--text-dim); text-decoration: none;">← Dashboard</a>
    </div>

    <div class="form-card">
        <h3 style="margin-top:0; color: <?= $editAuthor ? 'var(--primary)' : 'var(--secondary)' ?>">
            <?= $editAuthor ? "📝 Modification de l'auteur" : "➕ Ajouter un chercheur au réseau" ?>
        </h3>
        
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="existing_image" value="<?= $editAuthor['image_url'] ?? '' ?>">
            
            <div class="form-layout">
                <div class="photo-upload-zone">
                    <img id="imgPreview" src="<?= !empty($editAuthor['image_url']) ? $editAuthor['image_url'] : 'https://ui-avatars.com/api/?name=?' ?>" class="preview-circle">
                    <input type="file" name="author_photo" id="fileInput" style="display:none" onchange="previewImage(this)">
                    <button type="button" onclick="document.getElementById('fileInput').click()" style="background:none; border: 1px solid var(--text-dim); color: var(--text-dim); border-radius: 8px; font-size: 0.7rem; padding: 5px 10px; cursor:pointer;">CHANGER PHOTO</button>
                </div>

                <div class="inputs-area">
                    <div>
                        <label style="font-size:0.7rem; color:var(--text-dim)">NOM COMPLET</label>
                        <input type="text" name="name" value="<?= htmlspecialchars($editAuthor['name'] ?? '') ?>" required <?= $editAuthor ? 'readonly' : '' ?>>
                    </div>
                    <div>
                        <label style="font-size:0.7rem; color:var(--text-dim)">H-INDEX</label>
                        <input type="number" name="h_index" value="<?= $editAuthor['h_index'] ?? 0 ?>">
                    </div>
                    <div class="full-width">
                        <label style="font-size:0.7rem; color:var(--text-dim)">AFFILIATION (Université / Labo)</label>
                        <input type="text" name="affiliation" value="<?= htmlspecialchars($editAuthor['affiliation'] ?? '') ?>">
                    </div>
                    <div class="full-width">
                        <label style="font-size:0.7rem; color:var(--text-dim)">BIO COURTE</label>
                        <textarea name="bio" rows="2"><?= htmlspecialchars($editAuthor['bio'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>

            <button type="submit" name="save_author" class="btn-main">
                <?= $editAuthor ? "SAUVEGARDER LES MODIFICATIONS" : "VALIDER L'INSCRIPTION" ?>
            </button>
            <?php if($editAuthor): ?> <a href="admin_authors.php" style="display:block; text-align:center; margin-top:10px; color:var(--text-dim); text-decoration:none; font-size:0.8rem;">Annuler</a> <?php endif; ?>
        </form>
    </div>

    <input type="text" id="authorSearch" class="search-bar" placeholder="Rechercher un auteur par nom ou université..." onkeyup="filterAuthors()">

    <div id="authorList">
        <?php foreach ($authors as $row): 
            $p = $row->get('a')->getProperties(); ?>
        <div class="author-row" data-name="<?= strtolower($p['name']) ?>" data-aff="<?= strtolower($p['affiliation'] ?? '') ?>">
            <div class="author-info">
                <img src="<?= !empty($p['image_url']) ? $p['image_url'] : 'https://ui-avatars.com/api/?background=random&name='.urlencode($p['name']) ?>" class="mini-img">
                <div>
                    <div style="font-weight: 800;"><?= htmlspecialchars($p['name']) ?></div>
                    <div style="font-size: 0.8rem; color: var(--text-dim);"><?= htmlspecialchars($p['affiliation'] ?? 'Indépendant') ?></div>
                </div>
            </div>
            
            <div class="actions">
                <span class="badge-h">H: <?= $p['h_index'] ?? 0 ?></span>
                <a href="?edit=<?= urlencode($p['name']) ?>" class="edit-btn">Editer</a>
                <form method="POST" onsubmit="return confirm('Supprimer ?');" style="margin:0;">
                    <input type="hidden" name="delete_name" value="<?= htmlspecialchars($p['name']) ?>">
                    <button type="submit" class="del-btn">Retirer</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
// Filtrage en temps réel
function filterAuthors() {
    let input = document.getElementById('authorSearch').value.toLowerCase();
    let rows = document.querySelectorAll('.author-row');
    
    rows.forEach(row => {
        let name = row.getAttribute('data-name');
        let aff = row.getAttribute('data-aff');
        if (name.includes(input) || aff.includes(input)) {
            row.style.display = "flex";
        } else {
            row.style.display = "none";
        }
    });
}

// Preview d'image avant upload
function previewImage(input) {
    if (input.files && input.files[0]) {
        let reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('imgPreview').src = e.target.result;
            document.getElementById('imgPreview').style.borderStyle = "solid";
            document.getElementById('imgPreview').style.borderColor = "var(--secondary)";
        }
        reader.readAsDataURL(input.files[0]);
    }
}
</script>

</body>
</html>