<?php
session_start();
require_once 'db.php';
$client = getClient();

// Requête Neo4j pour le Top 10
$queryTop10 = "
    MATCH (a:Article)
    OPTIONAL MATCH (a)<-[c:CITE]-()
    WITH a, count(c) as citations, coalesce(a.views, 0) as views
    RETURN a.title as title, 
           citations, 
           views, 
           ((citations * 1.5) + (views * 0.1)) as totalScore
    ORDER BY totalScore DESC 
    LIMIT 10
";

$results = $client->run($queryTop10);

$maxScore = 0;
$data = [];
foreach($results as $r) {
    $row = [
        'title' => $r->get('title'),
        'citations' => $r->get('citations'),
        'views' => $r->get('views'),
        'totalScore' => $r->get('totalScore')
    ];
    if($row['totalScore'] > $maxScore) $maxScore = $row['totalScore'];
    $data[] = $row;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Top Trends - SciGraph Pro</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #00629B;
            --accent: #FFC107;
            --dark: #0a192f;
            --glass: rgba(255, 255, 255, 0.03);
            --border: rgba(255, 255, 255, 0.1);
        }

        body {
            background-color: var(--dark);
            color: #e2e8f0;
            font-family: 'Inter', sans-serif;
            margin: 0;
            background-image: radial-gradient(circle at 50% 0%, #112240 0%, #0a192f 100%);
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Header */
        .header {
            padding: 80px 20px 40px;
            text-align: center;
            animation: fadeInDown 0.8s ease;
        }

        h1 { font-size: 3em; font-weight: 800; margin: 0; letter-spacing: -1px; }
        h1 span { color: var(--accent); }
        .subtitle { color: #94a3b8; font-size: 1.1em; margin-top: 10px; }

        .container { max-width: 900px; margin: 0 auto; padding: 0 20px 100px; }

        /* Liste des cartes */
        .trending-list { display: flex; flex-direction: column; gap: 15px; }

        .trending-card {
            background: var(--glass);
            backdrop-filter: blur(10px);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 25px 30px;
            display: flex;
            align-items: center;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            animation: slideIn 0.5s ease backwards;
        }

        .trending-card:hover {
            transform: translateX(10px) scale(1.01);
            background: rgba(255, 255, 255, 0.07);
            border-color: var(--primary);
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
        }

        .rank {
            font-size: 2.2em;
            font-weight: 900;
            min-width: 70px;
            opacity: 0.2;
            font-style: italic;
            transition: 0.3s;
        }

        .trending-card:hover .rank { opacity: 0.9; color: var(--accent); }

        /* Podium Styles */
        .card-1 { border-left: 4px solid #FFD700; }
        .card-2 { border-left: 4px solid #C0C0C0; }
        .card-3 { border-left: 4px solid #CD7F32; }

        .content { flex: 1; padding: 0 20px; }
        .content a { 
            text-decoration: none; 
            color: #f8fafc; 
            font-weight: 700; 
            font-size: 1.15em; 
            display: block;
            margin-bottom: 6px;
            transition: color 0.3s;
        }
        .content a:hover { color: var(--accent); }

        .metrics { display: flex; gap: 15px; font-size: 0.85em; color: #94a3b8; }

        /* Score Section */
        .score-section { text-align: right; min-width: 160px; }
        .score-val { font-size: 1.3em; font-weight: 800; color: var(--accent); margin-bottom: 5px; }
        
        .score-bar-container {
            width: 100%;
            height: 6px;
            background: rgba(255,255,255,0.05);
            border-radius: 10px;
            overflow: hidden;
        }
        .score-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary), var(--accent));
            width: 0; /* Animé par JS */
            transition: width 1.5s cubic-bezier(0.1, 0.5, 0.2, 1);
        }

        /* Button Retour Stylisé */
        .back-container {
            text-align: center;
            margin-top: 60px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            padding: 14px 30px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border);
            border-radius: 50px;
            color: #94a3b8;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.4s ease;
            backdrop-filter: blur(5px);
        }

        .back-btn i { transition: transform 0.3s ease; font-style: normal; }

        .back-btn:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 98, 155, 0.4);
            border-color: transparent;
        }

        .back-btn:hover i { transform: translateX(-5px); }

        /* Animations */
        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
    </style>
</head>
<body>

<div class="header">
    <h1>🔥 Trending <span>Intelligence</span></h1>
    <p class="subtitle">Classement dynamique basé sur l'influence et la portée</p>
</div>

<div class="container">
    <div class="trending-list">
        <?php 
        $rank = 1;
        foreach ($data as $row): 
            $perc = ($row['totalScore'] / $maxScore) * 100;
            $delay = $rank * 0.08;
        ?>
            <div class="trending-card card-<?= $rank ?>" style="animation-delay: <?= $delay ?>s">
                <div class="rank">#<?= sprintf("%02d", $rank) ?></div>
                
                <div class="content">
                    <a href="article.php?title=<?= urlencode($row['title']) ?>">
                        <?= htmlspecialchars($row['title']) ?>
                    </a>
                    <div class="metrics">
                        <span>👁️ <?= number_format($row['views']) ?> vues</span>
                        <span>📚 <?= $row['citations'] ?> citations</span>
                    </div>
                </div>
                
                <div class="score-section">
                    <div class="score-val"><?= number_format($row['totalScore'], 1) ?></div>
                    <div class="score-bar-container">
                        <div class="score-bar-fill" data-width="<?= $perc ?>%"></div>
                    </div>
                </div>
            </div>
        <?php 
        $rank++;
        endforeach; 
        ?>
    </div>

    <div class="back-container">
        <a href="index.php" class="back-btn">
            <i>←</i> Retour au Graphe
        </a>
    </div>
</div>

<script>
    // Animation des barres de score au chargement
    window.onload = () => {
        const bars = document.querySelectorAll('.score-bar-fill');
        setTimeout(() => {
            bars.forEach(bar => {
                bar.style.width = bar.getAttribute('data-width');
            });
        }, 300);
    };
</script>

</body>
</html>