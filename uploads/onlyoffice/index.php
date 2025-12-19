<?php
/**
 * Servidor de archivos para OnlyOffice
 * Sirve los archivos Excel del directorio
 */

$file = isset($_GET['file']) ? basename($_GET['file']) : '';

if (!$file) {
    http_response_code(400);
    die('Archivo no especificado');
}

$filepath = __DIR__ . '/' . $file;

if (!file_exists($filepath)) {
    http_response_code(404);
    die('Archivo no encontrado');
}

// Servir el archivo
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . basename($filepath) . '"');
header('Content-Length: ' . filesize($filepath));
readfile($filepath);
?>
