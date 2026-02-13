<?php
require_once 'vendor/autoload.php';
use Laudis\Neo4j\ClientBuilder;

try {
    $client = ClientBuilder::create()
        ->withDriver('default', 'neo4j://neo4j:mourchid2004@127.0.0.1:7687')
        ->build();

    // Test de ping simple
    $client->run("RETURN 'Connexion OK' AS test");
    echo "Félicitations ! La liaison avec Neo4j fonctionne.";
} catch (Exception $e) {
    echo "Echec de la liaison : " . $e->getMessage();
}