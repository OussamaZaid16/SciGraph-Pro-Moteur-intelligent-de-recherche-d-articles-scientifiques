<?php
session_start();
require_once 'db.php';
$client = getClient();

// 1. SÉCURITÉ
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// 2. LOGIQUE DE TRAITEMENT
if (isset($_POST['add_user'])) {
    $email = $_POST['email'];
    $name = $_POST['name'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = $_POST['role'];
    $check = $client->run("MATCH (u:User {email: \$e}) RETURN u", ['e' => $email]);
    if ($check->count() == 0) {
        $client->run("CREATE (u:User {email: \$e, name: \$n, password: \$p, role: \$r})", [
            'e' => $email, 'n' => $name, 'p' => $password, 'r' => $role
        ]);
        $msg = "Compte créé avec succès.";
    } else { 
        $err = "Cet email est déjà utilisé."; 
    }
}

if (isset($_POST['update_role'])) {
    $targetEmail = $_POST['user_email'];
    $newRole = $_POST['new_role'];
    if ($targetEmail === $_SESSION['user']['email'] && $newRole !== 'admin') {
        $err = "Sécurité : vous ne pouvez pas modifier votre propre rôle.";
    } else {
        $client->run("MATCH (u:User {email: \$e}) SET u.role = \$r", ['e' => $targetEmail, 'r' => $newRole]);
        $msg = "Rôle mis à jour.";
    }
}

if (isset($_POST['delete_user'])) {
    $client->run("MATCH (u:User {email: \$e}) DETACH DELETE u", ['e' => $_POST['user_email']]);
    $msg = "Utilisateur supprimé.";
}

$users = $client->run("MATCH (u:User) RETURN u ORDER BY u.role DESC");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Membres | SciGraph</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Palette Ultra-Pro (Nuances de Slate & Cool Gray) */
            --bg-body: #f1f5f9; /* Slate 100 - Pro et épuré */
            --bg-card: #ffffff;
            --text-dark: #0f172a; /* Slate 900 */
            --text-soft: #475569; /* Slate 600 */
            --accent: #2563eb; /* Royal Blue */
            --accent-glow: rgba(37, 99, 235, 0.1);
            --border-color: rgba(226, 232, 240, 0.8);
            
            --admin-tag-bg: #fef2f2;
            --admin-tag-text: #991b1b;
            --user-tag-bg: #f0fdf4;
            --user-tag-text: #166534;
        }

        body { 
            background-color: var(--bg-body); 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            color: var(--text-dark); 
            margin: 0; 
            min-height: 100vh;
        }

        .container { max-width: 1050px; margin: 0 auto; padding: 40px 20px; }

        /* Header Layout */
        .page-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: flex-end; 
            margin-bottom: 30px;
        }
        .header-title h1 { margin: 0; font-size: 1.75rem; font-weight: 700; letter-spacing: -0.02em; }
        .header-title p { margin: 5px 0 0 0; color: var(--text-soft); }
        .back-btn { text-decoration: none; color: var(--accent); font-weight: 600; font-size: 0.9rem; }

        /* Alerts */
        .alert { 
            padding: 12px 20px; border-radius: 12px; margin-bottom: 20px; 
            font-size: 0.9rem; font-weight: 500; border: 1px solid transparent;
        }
        .alert-success { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
        .alert-error { background: #fee2e2; color: #991b1b; border-color: #fecaca; }

        /* Main Card */
        .card { 
            background: var(--bg-card); 
            border-radius: 20px; 
            padding: 24px; 
            border: 1px solid var(--border-color);
            box-shadow: 0 1px 3px rgba(0,0,0,0.02), 0 20px 25px -5px rgba(0,0,0,0.03);
            margin-bottom: 24px;
        }

        /* Form Grid */
        .form-add { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; }
        .input-group label { display: block; font-size: 0.75rem; font-weight: 600; color: var(--text-soft); margin-bottom: 6px; }
        input, select { 
            width: 100%; padding: 10px 14px; border: 1px solid var(--border-color); border-radius: 8px; 
            font-family: inherit; font-size: 0.9rem; background: #f8fafc; color: var(--text-dark);
            transition: all 0.2s; box-sizing: border-box;
        }
        input:focus { outline: none; border-color: var(--accent); background: #fff; box-shadow: 0 0 0 3px var(--accent-glow); }

        .btn-primary { 
            background: var(--text-dark); color: white; border: none; 
            padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer;
            transition: 0.2s; font-size: 0.9rem;
        }
        .btn-primary:hover { background: #334155; transform: translateY(-1px); }

        /* Search Bar */
        .search-box {
            width: 100%; padding: 12px 16px 12px 40px; border-radius: 12px;
            border: 1px solid var(--border-color); background: var(--bg-card) url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="%2364748b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>') no-repeat 14px center;
            font-size: 0.95rem; margin-bottom: 20px; box-sizing: border-box;
        }

        /* Table Design */
        .user-list { width: 100%; border-collapse: collapse; }
        .user-list th { 
            text-align: left; padding: 12px 16px; font-size: 0.75rem; 
            text-transform: uppercase; color: var(--text-soft); border-bottom: 1px solid var(--border-color);
            letter-spacing: 0.05em;
        }
        .user-list td { padding: 16px; border-bottom: 1px solid rgba(241, 245, 249, 0.8); }
        .user-list tr:last-child td { border-bottom: none; }

        /* Avatar & Text */
        .member-cell { display: flex; align-items: center; gap: 12px; }
        .avatar { 
            width: 36px; height: 36px; background: #e2e8f0; color: #475569; 
            border-radius: 10px; display: flex; align-items: center; justify-content: center; 
            font-weight: 700; font-size: 0.85rem;
        }

        /* Badges */
        .badge { 
            padding: 4px 10px; border-radius: 6px; font-size: 0.7rem; font-weight: 700; 
            display: inline-block;
        }
        .badge-admin { background: var(--admin-tag-bg); color: var(--admin-tag-text); }
        .badge-user { background: var(--user-tag-bg); color: var(--user-tag-text); }

        /* Icon Buttons */
        .btn-action { 
            background: none; border: 1px solid transparent; padding: 6px; 
            border-radius: 6px; cursor: pointer; color: var(--text-soft); transition: 0.2s;
        }
        .btn-action:hover { background: #f1f5f9; color: var(--text-dark); border-color: var(--border-color); }
        .btn-delete:hover { color: #dc2626; background: #fef2f2; border-color: #fecaca; }

        @media (max-width: 768px) { .form-add { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<div class="container">
    <div class="page-header">
        <div class="header-title">
            <h1>Équipe & Accès</h1>
            <p>Gérez les collaborateurs de la plateforme SciGraph.</p>
        </div>
        <a href="admin_dashboard.php" class="back-btn">Dashboard →</a>
    </div>

    <?php if(isset($msg)): ?> <div class="alert alert-success">✓ <?= $msg ?></div> <?php endif; ?>
    <?php if(isset($err)): ?> <div class="alert alert-error">✕ <?= $err ?></div> <?php endif; ?>

    <div class="card">
        <form method="POST" class="form-add">
            <div class="input-group">
                <label>Nom Complet</label>
                <input type="text" name="name" placeholder="Marc Antoine" required>
            </div>
            <div class="input-group">
                <label>Email Pro</label>
                <input type="email" name="email" placeholder="m.antoine@scigraph.fr" required>
            </div>
            <div class="input-group">
                <label>Mot de passe</label>
                <input type="password" name="password" placeholder="••••••••" required>
            </div>
            <div class="input-group">
                <label>Rôle</label>
                <select name="role">
                    <option value="user">Utilisateur</option>
                    <option value="admin">Administrateur</option>
                </select>
            </div>
            <div style="display:flex; align-items: flex-end;">
                <button type="submit" name="add_user" class="btn-primary">Ajouter</button>
            </div>
        </form>
    </div>

    <input type="text" id="userSearch" class="search-box" placeholder="Rechercher par nom ou email..." onkeyup="search()">

    <div class="card" style="padding: 8px;">
        <table class="user-list">
            <thead>
                <tr>
                    <th>Membre</th>
                    <th>Status</th>
                    <th>Édition Rôle</th>
                    <th style="text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody id="userTable">
                <?php foreach ($users as $row): $u = $row->get('u')->getProperties(); ?>
                <tr class="user-row">
                    <td>
                        <div class="member-cell">
                            <div class="avatar"><?= strtoupper(substr($u['name'], 0, 1)) ?></div>
                            <div>
                                <div style="font-weight:600; font-size:0.9rem;"><?= htmlspecialchars($u['name']) ?></div>
                                <div style="font-size:0.75rem; color:var(--text-soft);"><?= htmlspecialchars($u['email']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge <?= $u['role'] === 'admin' ? 'badge-admin' : 'badge-user' ?>">
                            <?= strtoupper($u['role']) ?>
                        </span>
                    </td>
                    <td>
                        <form method="POST" style="display:flex; gap:6px;">
                            <input type="hidden" name="user_email" value="<?= htmlspecialchars($u['email']) ?>">
                            <select name="new_role" style="padding: 5px; font-size: 0.75rem; width: 110px;">
                                <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>Utilisateur</option>
                                <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                            </select>
                            <button type="submit" name="update_role" class="btn-action">💾</button>
                        </form>
                    </td>
                    <td style="text-align:right;">
                        <form method="POST" onsubmit="return confirm('Supprimer ce compte ?');" style="display:inline;">
                            <input type="hidden" name="user_email" value="<?= htmlspecialchars($u['email']) ?>">
                            <button type="submit" name="delete_user" class="btn-action btn-delete">🗑️</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    function search() {
        let q = document.getElementById('userSearch').value.toLowerCase();
        document.querySelectorAll('.user-row').forEach(row => {
            row.style.display = row.innerText.toLowerCase().includes(q) ? "" : "none";
        });
    }
</script>

</body>
</html>