<?php
session_start();
// Détruit toutes les variables de session
$_SESSION = array();

// Détruit le cookie de session si nécessaire
if (ini_get("session_use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Détruit la session
session_destroy();

// Redirige vers l'accueil ou la page de connexion
header("Location: index.php");
exit;