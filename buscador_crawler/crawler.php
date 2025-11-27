<?php
// crawler.php

require_once 'utils/preprocess.php';

class EnterpriseCrawler
{
    private $urlsFile = 'data/urls_a_rastrear.txt';
    private $indexFile = 'data/indizador.json';
    private $indexData = [];
    private $processedCount = 0;
    private $indexedCount = 0;

    public function __construct()
    {
        // Cargar índice existente al iniciar
        if (file_exists($this->indexFile)) {
            $this->indexData = json_decode(file_get_contents($this->indexFile), true) ?: [];
        }
    }

    /**
     * Guarda la lista de URLs desde el formulario.
     * @param string $urlsTexto Lista de URLs separadas por línea.
     */
    public function saveUrls($urlsTexto)
    {
        // Normalizar y limpiar la entrada
        $urls = array_filter(array_map('trim', explode("\n", $urlsTexto)));
        file_put_contents($this->urlsFile, implode("\n", $urls));
    }

    /**
     * Obtiene la lista de URLs guardada para mostrar en el formulario.
     * @return string Contenido del archivo de URLs.
     */
    public function getSavedUrls()
    {
        return file_exists($this->urlsFile) ? file_get_contents($this->urlsFile) : '';
    }

    /**
     * Ejecuta el rastreo (nivel 0 y 1).
     * @return string Resumen de la ejecución.
     */
    public function runCrawler()
    {
        $urlsToCrawl = $this->getUrlsToCrawl();
        if (empty($urlsToCrawl)) {
            return "No hay URLs para rastrear.";
        }

        $this->processedCount = 0;
        $this->indexedCount = 0;

        $newIndexData = $this->indexData; // Trabajar sobre una copia

        foreach ($urlsToCrawl as $url) {
            $url = trim($url);
            if (empty($url)) continue;

            // Procesar nivel 0
            $pageData = $this->crawlPage($url, $newIndexData);
            if ($pageData) {
                // Procesar nivel 1 (páginas enlazadas)
                $this->crawlLinkedPages($url, $pageData['content'], $newIndexData);
            }
        }

        $this->indexData = $newIndexData;
        $this->saveIndex();

        return "Proceso completado: **{$this->processedCount}** páginas revisadas, **{$this->indexedCount}** páginas indizadas/actualizadas.";
    }

    private function getUrlsToCrawl()
    {
        if (!file_exists($this->urlsFile)) return [];
        return file($this->urlsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    }

    /**
     * Rastrea una URL y verifica el caché (si no ha cambiado).
     */
    private function crawlPage($url, &$indexData, $referrerUrl = null)
    {
        $ch = curl_init($url);
        if ($ch === false) return null;

        // Configuración básica de cURL
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        // 1. Obtener información de la página actual en el índice
        $lastModified = isset($indexData[$url]['last_modified']) ? $indexData[$url]['last_modified'] : null;

        // 2. Optimización: Petición condicional (Si-Modificado-Desde)
        if ($lastModified) {
            // Esto NO funciona directamente con cURL solo para el IF, 
            // lo simulamos con el campo 'processed'
        }

        // Simular verificación de cambio (una implementación real usaría cabeceras HTTP como ETag o Last-Modified)
        $this->processedCount++;

        $content = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $lastModifiedHeader = curl_getinfo($ch, CURLINFO_FILETIME); // Timestamp de Last-Modified

        curl_close($ch);

        // 3. Filtrar: Solo procesar páginas HTML y con código 200 (OK)
        if ($httpCode !== 200 || strpos($contentType, 'text/html') === false) {
            return null;
        }

        // 4. Verificar cambio
        $isModified = true;
        if ($lastModified && $lastModifiedHeader > 0 && $lastModifiedHeader <= $lastModified) {
            // La página no ha cambiado desde la última vez que fue indizada.
            $isModified = false;
        }

        if (!$isModified && isset($indexData[$url])) {
            // Página no modificada, no re-indizar
            return null;
        }

        // 5. Indizar página
        $this->indexPage($url, $content, $indexData);

        return [
            'content' => $content,
            'last_modified_header' => $lastModifiedHeader > 0 ? $lastModifiedHeader : time()
        ];
    }

    /**
     * Procesa las páginas enlazadas (nivel 1).
     */
    private function crawlLinkedPages($baseUrl, $htmlContent, &$indexData)
    {
        // Usar DOMDocument para un análisis robusto de enlaces
        $dom = new DOMDocument;
        // Suprimir errores de HTML mal formado
        @$dom->loadHTML($htmlContent);

        $anchors = $dom->getElementsByTagName('a');
        $baseUrlParts = parse_url($baseUrl);
        $baseHost = $baseUrlParts['host'];

        foreach ($anchors as $anchor) {
            $href = $anchor->getAttribute('href');
            $fullUrl = $this->resolveUrl($baseUrl, $href);

            // Criterio de Nivel 1: Solo enlaces que apunten al mismo host/dominio
            $linkParts = parse_url($fullUrl);
            if (isset($linkParts['host']) && $linkParts['host'] === $baseHost) {
                // Evitar re-indizar la página de nivel 0
                if ($fullUrl !== $baseUrl) {
                    $this->crawlPage($fullUrl, $indexData, $baseUrl);
                }
            }
        }
    }

    /**
     * Transforma un enlace relativo en absoluto.
     */
    private function resolveUrl($baseUrl, $link)
    {
        // Implementación básica para convertir relativos a absolutos
        if (strpos($link, 'http') === 0) {
            return $link;
        }
        $baseUrlParts = parse_url($baseUrl);
        $scheme = $baseUrlParts['scheme'] ?? 'http';
        $host = $baseUrlParts['host'] ?? '';
        $port = isset($baseUrlParts['port']) ? ':' . $baseUrlParts['port'] : '';

        if (strpos($link, '/') === 0) { // Enlace absoluto en el mismo host (/page.html)
            return "{$scheme}://{$host}{$port}{$link}";
        } else { // Enlace relativo (./page.html o page.html)
            $path = dirname($baseUrlParts['path'] ?? '/');
            $path = rtrim($path, '/') . '/';
            return "{$scheme}://{$host}{$port}{$path}{$link}";
        }
    }

    /**
     * Realiza el preprocesamiento y actualiza el índice.
     */
    private function indexPage($url, $content, &$indexData)
    {
        $tokens = Preprocessor::process($content);

        // Almacenar el documento
        $docId = $url;
        $indexData['__DOCS__'][$docId] = [
            'url' => $url,
            'last_modified' => time(), // Usar el tiempo actual si la cabecera no está disponible
        ];

        // Crear el índice invertido (término => [url => frecuencia])
        foreach ($tokens as $token) {
            if (!isset($indexData['__INDEX__'][$token])) {
                $indexData['__INDEX__'][$token] = [];
            }
            if (!isset($indexData['__INDEX__'][$token][$docId])) {
                $indexData['__INDEX__'][$token][$docId] = 0;
            }
            $indexData['__INDEX__'][$token][$docId]++;
        }

        $this->indexedCount++;
    }

    private function saveIndex()
    {
        file_put_contents($this->indexFile, json_encode($this->indexData, JSON_PRETTY_PRINT));
    }
}
