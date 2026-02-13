<?php
session_start();
require_once 'db.php';
$client = getClient();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $query = "MATCH (u:User {email: \$email}) RETURN u";
    $result = $client->run($query, ['email' => $email]);

    if ($result->count() > 0) {
        $userNode = $result->first()->get('u');
        $user = $userNode->getProperties();
        
        if (password_verify($password, $user['password'])) {
            $_SESSION['user'] = [
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role']
            ];
            header('Location: index.php');
            exit();
        } else {
            $error = "Mot de passe incorrect.";
        }
    } else {
        $error = "Utilisateur non trouvé.";
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - SciGraph Pro</title>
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

        /* Arrière-plan animé */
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
            opacity: 0.3;
            animation: move 20s infinite alternate;
        }

        @keyframes move {
            from { transform: translate(-10%, -10%); }
            to { transform: translate(20%, 20%); }
        }

        /* Carte de connexion */
        .login-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            padding: 50px 40px;
            border-radius: 24px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 25px 50px rgba(0,0,0,0.3);
            text-align: center;
            animation: slideUp 0.6s ease-out;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        h2 { font-weight: 800; font-size: 2em; margin-bottom: 10px; }
        h2 span { color: var(--accent); }
        p.subtitle { color: #a0aec0; margin-bottom: 30px; font-size: 0.9em; }

        .input-group {
            position: relative;
            margin-bottom: 20px;
            text-align: left;
        }

        input {
            width: 100%;
            padding: 15px 0;
            background: transparent;
            border: none;
            border-bottom: 1px solid rgba(255,255,255,0.2);
            color: white;
            outline: none;
            font-size: 1em;
            transition: 0.3s;
        }

        input:focus { border-bottom-color: var(--accent); }

        button {
            width: 100%;
            padding: 16px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 12px;
            font-weight: 700;
            font-size: 1em;
            cursor: pointer;
            transition: 0.3s;
            margin-top: 20px;
            box-shadow: 0 10px 20px rgba(0, 98, 155, 0.3);
        }

        button:hover {
            background: #0077bd;
            transform: translateY(-2px);
            box-shadow: 0 15px 25px rgba(0, 98, 155, 0.4);
        }

        .error-msg {
            background: rgba(252, 129, 129, 0.1);
            color: #fc8181;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.85em;
            border: 1px solid rgba(252, 129, 129, 0.2);
        }

        .footer-links { margin-top: 25px; color: #a0aec0; font-size: 0.85em; }
        .footer-links a { color: var(--accent); text-decoration: none; font-weight: 600; }
        .footer-links a:hover { text-decoration: underline; }
    </style>
</head>
<body>

    <div class="bg-visual">
        <div class="circle" style="width: 400px; height: 400px; top: -100px; right: -100px;"></div>
        <div class="circle" style="width: 300px; height: 300px; bottom: -50px; left: -50px; background: #4a5568;"></div>
    </div>

    <div class="login-card">
        <h2>SciGraph <span>Pro</span></h2>
        <p class="subtitle">Accédez à l'intelligence des réseaux scientifiques</p>

        <?php if(isset($error)): ?>
            <div class="error-msg">⚠️ <?= $error ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="input-group">
                <input type="email" name="email" placeholder="Adresse Email" required>
            </div>
            <div class="input-group">
                <input type="password" name="password" placeholder="Mot de passe" required>
            </div>
            <button type="submit">SE CONNECTER</button>
        </form>

        <div class="footer-links">
            Pas encore membre ? <a href="signup.php">Créer un compte</a>
        </div>
    </div>

    <script>
        // Effet de parallaxe léger au mouvement de la souris
        document.addEventListener('mousemove', (e) => {
            const card = document.querySelector('.login-card');
            const x = (window.innerWidth / 2 - e.pageX) / 50;
            const y = (window.innerHeight / 2 - e.pageY) / 50;
            card.style.transform = `translate(${x}px, ${y}px)`;
        });
    </script>
</body>
</html>