<?php
require_once 'db.php';
$client = getClient();

$error_message = ""; 

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $name = $_POST['name'];
    $raw_password = $_POST['password'];

    if (strlen($raw_password) < 4) {
        $error_message = "Le mot de passe doit contenir au moins 4 caractères.";
    } else {
        $checkQuery = "MATCH (u:User {email: \$email}) RETURN u";
        $result = $client->run($checkQuery, ['email' => $email]);

        if ($result->count() > 0) {
            $error_message = "Désolé, cet email est déjà utilisé.";
        } else {
            try {
                $hashedPassword = password_hash($raw_password, PASSWORD_DEFAULT);
                $client->run("CREATE (u:User {email: \$email, name: \$name, password: \$password, role: 'user'})", [
                    'email' => $email,
                    'name' => $name,
                    'password' => $hashedPassword
                ]);
                
                header("Location: login.php?signup_success=1");
                exit();
            } catch (Exception $e) {
                $error_message = "Erreur technique lors de la création du compte.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rejoindre SciGraph Pro</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #00629B;
            --accent: #FFC107;
            --dark: #0a192f;
        }

        body {
            font-family: 'Inter', sans-serif;
            margin: 0;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--dark);
            overflow: hidden;
            color: white;
        }

        /* Background Visuals */
        .bg-visual {
            position: absolute;
            width: 100%;
            height: 100%;
            z-index: -1;
            background: radial-gradient(circle at center, #112240 0%, #0a192f 100%);
        }

        .circle {
            position: absolute;
            background: var(--primary);
            filter: blur(80px);
            border-radius: 50%;
            opacity: 0.2;
            animation: float 15s infinite alternate ease-in-out;
        }

        @keyframes float {
            from { transform: translate(0, 0) scale(1); }
            to { transform: translate(10%, 15%) scale(1.1); }
        }

        /* Registration Card */
        .signup-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            padding: 40px;
            border-radius: 28px;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 30px 60px rgba(0,0,0,0.4);
            animation: fadeInScale 0.7s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        @keyframes fadeInScale {
            from { opacity: 0; transform: scale(0.9) translateY(20px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }

        h2 { font-weight: 800; font-size: 2.2em; margin-bottom: 5px; text-align: center; }
        h2 span { color: var(--accent); }
        p.subtitle { color: #94a3b8; text-align: center; margin-bottom: 30px; font-size: 0.9em; }

        .input-group { position: relative; margin-bottom: 25px; }

        label { 
            font-size: 0.75em; 
            text-transform: uppercase; 
            letter-spacing: 1px; 
            color: var(--accent); 
            font-weight: 700;
            display: block;
            margin-bottom: 5px;
        }

        input {
            width: 100%;
            padding: 12px 0;
            background: transparent;
            border: none;
            border-bottom: 2px solid rgba(255,255,255,0.1);
            color: white;
            outline: none;
            font-size: 1em;
            transition: 0.4s;
            box-sizing: border-box;
        }

        input:focus { border-bottom-color: var(--accent); }

        .password-wrapper { position: relative; }
        .toggle-btn { 
            position: absolute; 
            right: 0; 
            top: 12px; 
            cursor: pointer; 
            font-size: 0.7em; 
            font-weight: 800; 
            color: #94a3b8;
            transition: 0.3s;
        }
        .toggle-btn:hover { color: white; }

        button {
            width: 100%;
            padding: 16px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 14px;
            font-weight: 800;
            font-size: 1em;
            cursor: pointer;
            transition: 0.3s;
            margin-top: 10px;
            box-shadow: 0 10px 25px rgba(0, 98, 155, 0.4);
        }

        button:hover {
            background: #0077bd;
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(0, 98, 155, 0.5);
        }

        .alert {
            background: rgba(239, 68, 68, 0.15);
            color: #f87171;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 0.85em;
            border: 1px solid rgba(239, 68, 68, 0.3);
            text-align: center;
        }

        .footer-links { text-align: center; margin-top: 25px; color: #94a3b8; font-size: 0.9em; }
        .footer-links a { color: white; text-decoration: none; font-weight: 700; border-bottom: 1px solid var(--accent); }
    </style>
</head>
<body>

    <div class="bg-visual">
        <div class="circle" style="width: 500px; height: 500px; top: -200px; left: -100px;"></div>
        <div class="circle" style="width: 400px; height: 400px; bottom: -150px; right: -50px; background: #2d3748;"></div>
    </div>

    <div class="signup-card">
        <h2>SciGraph <span>Pro</span></h2>
        <p class="subtitle">Créez votre profil de chercheur</p>

        <?php if (!empty($error_message)): ?>
            <div class="alert">⚠️ <?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="input-group">
                <label>Nom complet</label>
                <input type="text" name="name" required value="<?= isset($_POST['name']) ? htmlspecialchars($_POST['name']) : '' ?>" autocomplete="off">
            </div>
            
            <div class="input-group">
                <label>Email professionnel</label>
                <input type="email" name="email" required value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" autocomplete="off">
            </div>
            
            <div class="input-group">
                <label>Mot de passe</label>
                <div class="password-wrapper">
                    <input type="password" name="password" id="passwordField" required>
                    <span class="toggle-btn" onclick="togglePassword()">VOIR</span>
                </div>
            </div>
            
            <button type="submit">CRÉER MON COMPTE</button>
        </form>
        
        <div class="footer-links">
            Déjà membre ? <a href="login.php">Connectez-vous</a>
        </div>
    </div>

    <script>
        function togglePassword() {
            const field = document.getElementById('passwordField');
            const btn = event.target;
            if (field.type === "password") {
                field.type = "text";
                btn.textContent = "CACHER";
            } else {
                field.type = "password";
                btn.textContent = "VOIR";
            }
        }

        // Effet parallaxe discret
        document.addEventListener('mousemove', (e) => {
            const card = document.querySelector('.signup-card');
            const x = (window.innerWidth / 2 - e.pageX) / 60;
            const y = (window.innerHeight / 2 - e.pageY) / 60;
            card.style.transform = `translate(${x}px, ${y}px)`;
        });
    </script>
</body>
</html>