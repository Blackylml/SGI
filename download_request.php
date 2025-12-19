<?php
session_start();

// Solo administradores
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(403);
    die('Acceso denegado');
}

define('REQUESTS_DIR', 'requests/');

$filename = $_GET['file'] ?? '';

if (empty($filename)) {
    http_response_code(400);
    die('Archivo no especificado');
}

// Construir ruta completa
$fullpath = REQUESTS_DIR . basename($filename);

// Verificar que el archivo existe
if (!file_exists($fullpath) || !is_file($fullpath)) {
    http_response_code(404);
    die('Archivo no encontrado');
}

// Obtener información del archivo
$filesize = filesize($fullpath);
$mimetype = mime_content_type($fullpath) ?: 'application/octet-stream';

// Limpiar el nombre del archivo (quitar el ID único del prefijo)
$clean_filename = preg_replace('/^[a-z0-9]+_/', '', basename($fullpath));

// Configurar headers para descarga
header('Content-Type: ' . $mimetype);
header('Content-Disposition: attachment; filename="' . $clean_filename . '"');
header('Content-Length: ' . $filesize);
header('Cache-Control: no-cache, must-revalidate');
header('Expires: 0');

// Enviar archivo
if ($filesize > 0) {
    $handle = fopen($fullpath, 'rb');
    if ($handle) {
        while (!feof($handle)) {
            echo fread($handle, 8192);
            flush();
        }
        fclose($handle);
    } else {
        http_response_code(500);
        die('Error al leer el archivo');
    }
}
exit;
?>