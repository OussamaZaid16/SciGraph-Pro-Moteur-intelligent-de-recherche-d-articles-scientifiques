<?php
// logic.php

// 1. Calculer le score de popularité d'un article
function calculerScorePopularite($client, $articleTitle) {
    $query = "MATCH (:Article {title: \$t})<-[r:CITE]-() RETURN count(r) as citations";
    $result = $client->run($query, ['t' => $articleTitle]);
    $count = $result->first()->get('citations');
    return $count * 1.5;
}

// 2. Calculer le score de réputation d'un auteur
function calculerScoreReputation($client, $authorName) {
    $query = "MATCH (a:Author {name: \$n})-[:A_ECRIT]->(art) 
              RETURN a.h_index as h, count(art) as total";
    $result = $client->run($query, ['n' => $authorName]);
    if ($result->count() > 0) {
        $data = $result->first();
        return $data->get('h') * $data->get('total');
    }
    return 0;
}