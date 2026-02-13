<?php
session_start();
require_once 'db.php';
$client = getClient();

// --- SÉCURITÉ ---
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: index.php');
    exit;
}

$title_to_edit = $_GET['title'] ?? '';

// 1. INITIALISATION
$props = [
    'title' => '', 'abstract' => '', 'content' => '', 'date' => 2025,
    'pdf_url' => '', 'image_url' => '', 'nomRevue' => ''
];

// 2. CHARGEMENT
if ($title_to_edit) {
    $res = $client->run("MATCH (a:Article {title: \$t}) 
                         OPTIONAL MATCH (a)-[:EST_PUBLIE_DANS]->(r:Revue)
                         RETURN a, r.nomRevue as revue", ['t' => $title_to_edit]);
    
    if ($res->count() > 0) {
        $record = $res->first();
        $props = $record->get('a')->getProperties()->toArray();
        $props['nomRevue'] = $record->get('revue') ?? '';
    }
}

// 3. TRAITEMENT POST CORRIGÉ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // On récupère l'identifiant actuel (old_title) et le futur identifiant (title)
    $old_title = !empty($_POST['old_title']) ? $_POST['old_title'] : $_POST['title'];
    $new_title = $_POST['title'];
    
    if (!is_dir('uploads')) { mkdir('uploads', 0777, true); }
    $image_path = $_POST['existing_image'] ?? '';
    $pdf_path = $_POST['existing_pdf'] ?? '';

    // Gestion des fichiers (Image)
    if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === 0) {
        if (!empty($_POST['existing_image']) && file_exists($_POST['existing_image'])) { unlink($_POST['existing_image']); }
        $image_path = "uploads/img_" . time() . "_" . preg_replace("/[^a-zA-Z0-9.]/", "_", $_FILES['image_file']['name']);
        move_uploaded_file($_FILES['image_file']['tmp_name'], $image_path);
    }

    // Gestion des fichiers (PDF)
    if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === 0) {
        if (!empty($_POST['existing_pdf']) && file_exists($_POST['existing_pdf'])) { unlink($_POST['existing_pdf']); }
        $pdf_path = "uploads/doc_" . time() . "_" . preg_replace("/[^a-zA-Z0-9.]/", "_", $_FILES['pdf_file']['name']);
        move_uploaded_file($_FILES['pdf_file']['tmp_name'], $pdf_path);
    }

    // --- ÉTAPE 1 : MISE À JOUR DU NOEUD ET DE LA REVUE (Stop duplication) ---
    $client->run("
        MERGE (a:Article {title: \$old_title})
        SET a.title = \$new_title, 
            a.abstract = \$abstract, 
            a.content = \$content, 
            a.image_url = \$image, 
            a.pdf_url = \$pdf, 
            a.date = \$date
        WITH a
        OPTIONAL MATCH (a)-[oldRel:EST_PUBLIE_DANS]->(:Revue)
        DELETE oldRel
        WITH a
        MERGE (r:Revue {nomRevue: \$revue})
        MERGE (a)-[:EST_PUBLIE_DANS]->(r)
    ", [
        'old_title' => $old_title, 
        'new_title' => $new_title, 
        'abstract'  => $_POST['abstract'],
        'content'   => $_POST['content'] ?? '', 
        'image'     => $image_path, 
        'pdf'       => $pdf_path,
        'date'      => (int)$_POST['date'], 
        'revue'     => $_POST['revue'] ?: 'Général'
    ]);

    // --- ÉTAPE 2 : GESTION DES CITATIONS (Seulement si champ rempli) ---
    if (!empty($_POST['target_article_title']) && !isset($_POST['delete_citation'])) {
        $client->run("
            MATCH (a:Article {title: \$new_t}), (target:Article {title: \$target_t})
            MERGE (a)-[:CITE]->(target)
        ", ['new_t' => $new_title, 'target_t' => $_POST['target_article_title']]);
    }

    // --- ÉTAPE 3 : GESTION DES AUTEURS (Seulement si champ rempli) ---
    if (!empty($_POST['author_name']) && !isset($_POST['delete_author'])) {
        $client->run("
            MATCH (a:Article {title: \$new_t})
            MERGE (p:Author {name: \$name})
            ON CREATE SET p.h_index = \$h
            ON MATCH SET p.h_index = \$h
            MERGE (p)-[:A_ECRIT]->(a)
            WITH a, p
            MATCH (other:Author)-[:A_ECRIT]->(a) WHERE other <> p
            MERGE (p)-[:COLLABORE_AVEC]-(other)
        ", [
            'new_t' => $new_title, 
            'name'  => $_POST['author_name'], 
            'h'     => (int)($_POST['h_index'] ?? 0)
        ]);
    }

    // --- ÉTAPE 4 : SUPPRESSIONS SPÉCIFIQUES ---
    if (isset($_POST['delete_citation'])) {
        $client->run("MATCH (a:Article {title: \$new_t})-[r:CITE]->(target:Article {title: \$del_t}) DELETE r",
            ['new_t' => $new_title, 'del_t' => $_POST['delete_citation']]);
    }
    
    if (isset($_POST['delete_author'])) {
        $client->run("MATCH (p:Author {name: \$auth_n})-[r:A_ECRIT]->(a:Article {title: \$new_t}) DELETE r",
            ['new_t' => $new_title, 'auth_n' => $_POST['delete_author']]);
    }

    header("Location: edit.php?title=" . urlencode($new_title));
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Éditeur Graphe | SciGraph Pro</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #0f172a;
            --surface: rgba(30, 41, 59, 0.7);
            --primary: #818cf8;
            --secondary: #22d3ee;
            --text-main: #f8fafc;
            --text-soft: #94a3b8;
            --border: rgba(255, 255, 255, 0.1);
            --danger: #fb7185;
        }

        body {
            background: var(--bg);
            background-image: radial-gradient(circle at top right, #1e293b, #0f172a);
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--text-main);
            margin: 0; display: flex; min-height: 100vh;
        }

        .sidebar {
            width: 260px; background: rgba(15, 23, 42, 0.9);
            backdrop-filter: blur(20px); border-right: 1px solid var(--border);
            position: fixed; height: 100vh; display: flex; flex-direction: column;
        }

        .main-wrapper { margin-left: 260px; width: 100%; padding: 40px; }

        .form-card {
            background: var(--surface); backdrop-filter: blur(15px);
            padding: 40px; border-radius: 24px; border: 1px solid var(--border);
            max-width: 900px; margin: 0 auto; box-shadow: 0 20px 50px rgba(0,0,0,0.3);
        }

        .section-title {
            font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.15em;
            color: var(--primary); margin: 40px 0 20px; font-weight: 800;
            display: flex; align-items: center; gap: 10px;
        }
        .section-title::after { content: ""; height: 1px; flex: 1; background: var(--border); }

        input[type="text"], input[type="number"], textarea {
            width: 100%; padding: 14px 18px; border-radius: 12px;
            background: rgba(15, 23, 42, 0.5); border: 1px solid var(--border);
            color: white; font-family: inherit; margin-bottom: 20px; box-sizing: border-box;
            transition: 0.3s;
        }
        input:focus, textarea:focus { border-color: var(--primary); outline: none; background: rgba(15, 23, 42, 0.8); }

        .file-drop-area {
            position: relative; display: flex; align-items: center; justify-content: center;
            padding: 20px; border: 2px dashed var(--border); border-radius: 15px;
            transition: 0.3s; cursor: pointer; text-align: center; background: rgba(255,255,255,0.02);
        }
        .file-drop-area:hover { border-color: var(--primary); background: rgba(129, 140, 248, 0.05); }
        .file-drop-area input[type="file"] { position: absolute; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
        
        .box { 
            background: rgba(0, 0, 0, 0.2); padding: 20px; 
            border-radius: 18px; border: 1px solid var(--border); margin-bottom: 20px; 
        }

        .tag {
            display: flex; justify-content: space-between; align-items: center;
            background: rgba(129, 140, 248, 0.1); padding: 10px 15px; 
            border-radius: 10px; margin-bottom: 8px; border: 1px solid rgba(129, 140, 248, 0.2);
        }

        .btn-submit {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: #0f172a; border: none; padding: 18px; border-radius: 14px;
            font-weight: 800; width: 100%; cursor: pointer; transition: 0.3s;
            box-shadow: 0 10px 20px rgba(129, 140, 248, 0.2);
        }
        .btn-submit:hover { transform: translateY(-2px); filter: brightness(1.1); }

        .btn-action {
            background: var(--primary); color: #0f172a; border: none;
            padding: 0 20px; border-radius: 10px; font-weight: 700; cursor: pointer;
        }
    </style>
</head>
<body>

    <nav class="sidebar">
        <div style="padding: 30px; font-size: 1.5rem; font-weight: 800;">SciGraph <span style="color:var(--primary)">Pro</span></div>
        <a href="admin_dashboard.php" style="padding: 15px 30px; color: white; text-decoration: none;">📊 Dashboard</a>
        <a href="logout.php" style="margin-top: auto; padding: 30px; color: var(--danger); text-decoration: none;">🔒 Quitter</a>
    </nav>

    <main class="main-wrapper">
        <div class="form-card">
            <h1 style="margin:0 0 10px 0; font-weight: 800;">Éditeur de Nœud</h1>
            <p style="color: var(--text-soft); margin-bottom: 30px;">Modification de l'article et de ses relations.</p>

            <form action="" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="old_title" value="<?= htmlspecialchars($title_to_edit) ?>">
                <input type="hidden" name="existing_pdf" value="<?= htmlspecialchars($props['pdf_url']) ?>">
                <input type="hidden" name="existing_image" value="<?= htmlspecialchars($props['image_url']) ?>">

                <div class="section-title">01. Contenu Principal</div>
                <label>TITRE</label>
                <input type="text" name="title" value="<?= htmlspecialchars($props['title']) ?>" required>
                
                <div style="display:flex; gap:20px;">
                    <div style="flex:2;">
                        <label>REVUE</label>
                        <input type="text" name="revue" value="<?= htmlspecialchars($props['nomRevue']) ?>">
                    </div>
                    <div style="flex:1;">
                        <label>ANNÉE</label>
                        <input type="number" name="date" value="<?= htmlspecialchars($props['date']) ?>">
                    </div>
                </div>

                <div class="section-title">02. Réseau d'Auteurs</div>
                <div class="box">
                    <div style="display:flex; gap:12px; margin-bottom:15px;">
                        <input type="text" name="author_name" list="authors_list" placeholder="Nom de l'auteur..." style="margin:0;">
                        <input type="number" name="h_index" placeholder="h-index" style="margin:0; width: 120px;">
                        <button type="submit" class="btn-action">Lier</button>
                    </div>
                    <datalist id="authors_list">
                        <?php
                        $allAuthors = $client->run("MATCH (p:Author) RETURN p.name as name ORDER BY p.name ASC");
                        foreach ($allAuthors as $record) { echo '<option value="' . htmlspecialchars($record->get('name')) . '">'; }
                        ?>
                    </datalist>
                    
                    <?php if ($title_to_edit): ?>
                        <?php
                        $authors = $client->run("MATCH (p:Author)-[:A_ECRIT]->(a:Article {title: \$t}) RETURN p.name as name, p.h_index as h", ['t' => $title_to_edit]);
                        foreach ($authors as $auth): ?>
                            <div class="tag">
                                <span>👤 <strong><?= htmlspecialchars($auth->get('name')) ?></strong> (index: <?= $auth->get('h') ?>)</span>
                                <button type="submit" name="delete_author" value="<?= htmlspecialchars($auth->get('name')) ?>" style="background:none; border:none; color:var(--danger); cursor:pointer; font-size:1.2rem;">×</button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="section-title">03. Maillage (Citations)</div>
                <div class="box">
                    <div style="display:flex; gap:12px; margin-bottom:15px;">
                        <input type="text" name="target_article_title" list="articles_list" placeholder="Rechercher une référence à citer..." style="margin:0;">
                        <button type="submit" class="btn-action">Citer</button>
                    </div>
                    <datalist id="articles_list">
                        <?php
                        $allArt = $client->run("MATCH (all:Article) WHERE all.title <> \$t RETURN all.title as title", ['t' => $title_to_edit]);
                        foreach ($allArt as $ra) { echo '<option value="'.htmlspecialchars($ra->get('title')).'">'; }
                        ?>
                    </datalist>

                    <?php if ($title_to_edit): ?>
                        <?php
                        $currentCites = $client->run("MATCH (a:Article {title: \$t})-[:CITE]->(target:Article) RETURN target.title as title", ['t' => $title_to_edit]);
                        foreach ($currentCites as $cc): ?>
                            <div class="tag">
                                <span>🔗 <?= htmlspecialchars($cc->get('title')) ?></span>
                                <button type="submit" name="delete_citation" value="<?= htmlspecialchars($cc->get('title')) ?>" style="background:none; border:none; color:var(--danger); cursor:pointer; font-size:1.2rem;">×</button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="section-title">04. Médias & Résumé</div>
                <label>RÉSUMÉ ANALYTIQUE</label>
                <textarea name="abstract" rows="4"><?= htmlspecialchars($props['abstract']) ?></textarea>

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                    <div>
                        <label>IMAGE DE COUVERTURE</label>
                        <div class="file-drop-area">
                            <span id="img-name"><?= !empty($props['image_url']) ? basename($props['image_url']) : "Choisir Image" ?></span>
                            <input type="file" name="image_file" onchange="document.getElementById('img-name').innerText = this.files[0].name">
                        </div>
                    </div>
                    <div>
                        <label>DOCUMENT PDF</label>
                        <div class="file-drop-area">
                            <span id="pdf-name"><?= !empty($props['pdf_url']) ? basename($props['pdf_url']) : "Choisir PDF" ?></span>
                            <input type="file" name="pdf_file" onchange="document.getElementById('pdf-name').innerText = this.files[0].name">
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn-submit" style="margin-top:40px;">METTRE À JOUR LE NŒUD</button>
            </form>
        </div>
    </main>
</body>
</html>