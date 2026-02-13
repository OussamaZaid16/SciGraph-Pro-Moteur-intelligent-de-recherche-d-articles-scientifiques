<?php
// Fichier : db.php
require_once 'vendor/autoload.php';
use Laudis\Neo4j\ClientBuilder;

function getClient() {
    // Tes identifiants exacts
    return ClientBuilder::create()
        ->withDriver('default', 'neo4j://neo4j:mourchid2004@127.0.0.1:7687')
        ->build();
}
?>