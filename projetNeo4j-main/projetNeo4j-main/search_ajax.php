<?php
// On définit que le contenu retourné est du JSON
header('Content-Type: application/json');

require_once 'db.php';

try {
    $client = getClient();
    $q = $_GET['q'] ?? '';

    // Si la requête est trop courte, on ne renvoie rien pour économiser le serveur
    if (strlen($q) < 2) {
        echo json_encode([]);
        exit;
    }

    // Requête Cypher : on cherche dans les titres d'articles OU les noms d'auteurs
    $query = "
        MATCH (n)
        WHERE (n:Article OR n:Author)
        AND toLower(COALESCE(n.title, n.name)) CONTAINS toLower(\$q)
        RETURN 
            CASE 
                WHEN n:Article THEN 'article' 
                ELSE 'author' 
            END AS type,
            COALESCE(n.title, n.name) AS label
        LIMIT 6
    ";

    $res = $client->run($query, ['q' => $q]);
    
    $output = [];
    foreach ($res as $record) {
        $type = $record->get('type');
        $label = $record->get('label');
        
        // On structure les données pour le JavaScript
        $output[] = [
            'title' => $label,
            'type'  => ($type === 'article') ? '📄 Article' : '👨‍🏫 Auteur',
            // URL de redirection dynamique selon le type
            'url'   => ($type === 'article') 
                        ? "article.php?title=" . urlencode($label) 
                        : "author.php?name=" . urlencode($label)
        ];
    }

    echo json_encode($output);

} catch (Exception $e) {
    // En cas d'erreur, on renvoie un code d'erreur HTTP et le message
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}