<?php
session_start();
require_once 'db.php';
$client = getClient();

if (!isset($_SESSION['user']) || !isset($_GET['name'])) {
    header('Location: index.php');
    exit;
}

$userEmail = $_SESSION['user']['email'];
$authorName = $_GET['name'];

try {
    // Supprime uniquement la relation SUIT entre l'utilisateur et l'auteur
    $query = "MATCH (u:User {email: \$email})-[r:SUIT]->(p:Author {name: \$authorName}) 
              DELETE r";
    
    $client->run($query, ['email' => $userEmail, 'authorName' => $authorName]);

} catch (Exception $e) {
    // Optionnel : gérer l'erreur
}

// Redirige vers la page précédente (ou abonnements.php par défaut)
$referer = $_SERVER['HTTP_REFERER'] ?? 'abonnements.php';
header("Location: $referer");
exit;