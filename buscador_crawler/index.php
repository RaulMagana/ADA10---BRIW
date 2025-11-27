<?php
// index.php

require_once 'crawler.php';

$crawler = new EnterpriseCrawler();
$message = "";

// 1. Manejar el envío del formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['urls'])) {
        // Petición para guardar URLs
        $urlsTexto = $_POST['urls'];
        $crawler->saveUrls($urlsTexto);
        $message .= "Lista de URLs guardada.<br>";
        
        // Petición para ejecutar el Crawler
        if (isset($_POST['run_crawler'])) {
            $message .= $crawler->runCrawler();
        }
    }
}

// 2. Obtener la lista de URLs previamente definida
$savedUrls = $crawler->getSavedUrls();

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Indizador-Buscador Empresarial (Crawler)</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; padding: 20px; }
        .container { max-width: 800px; margin: auto; }
        textarea { width: 100%; min-height: 200px; padding: 10px; border: 1px solid #ccc; }
        button { padding: 10px 15px; background-color: #007bff; color: white; border: none; cursor: pointer; margin-right: 10px; }
        button:hover { background-color: #0056b3; }
        .message { margin-top: 20px; padding: 15px; border-left: 5px solid #28a745; background-color: #e2f0e6; }
        .buttons { margin-top: 15px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Rastreo e Indizado Web</h1>
        
        <?php if ($message): ?>
            <div class="message"><?= $message ?></div>
        <?php endif; ?>

        <p>Lista de URLs base que el crawler debe visitar, una por línea.</p>

        <form method="POST" action="index.php">
            <label for="urls">Lista de URLs:</label>
            <textarea id="urls" name="urls" required><?= htmlspecialchars($savedUrls) ?></textarea>
            
            <div class="buttons">
                <button type="submit" name="save_urls">Guardar Lista de URLs</button>
                
                <button type="submit" name="run_crawler">Guardar y Ejecutar Crawler Ahora</button>
            </div>
        </form>
    </div>
</body>
</html>