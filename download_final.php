<?php
session_start();

// Solo administradores
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(403);
    die('Acceso denegado');
}

define('FILES_DIR', 'D:\\');

$filepath = $_GET['file'] ?? '';

if (empty($filepath)) {
    http_response_code(400);
    die('Archivo no especificado');
}

// Decodificar y validar la ruta
$filepath = urldecode($filepath);

// Validar que la ruta esté dentro de FILES_DIR
$realpath = realpath($filepath);
$files_dir = realpath(FILES_DIR);

if (!$realpath || strpos($realpath, $files_dir) !== 0) {
    http_response_code(403);
    die('Acceso denegado: ruta no válida');
}

// Verificar que el archivo existe
if (!file_exists($filepath) || !is_file($filepath)) {
    http_response_code(404);
    die('Archivo no encontrado');
}

// Obtener información del archivo
$filesize = filesize($filepath);
$filename = basename($filepath);

// Detectar MIME type
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimetype = finfo_file($finfo, $filepath) ?: 'application/octet-stream';
finfo_close($finfo);

// Configurar headers para descarga
header('Content-Type: ' . $mimetype);
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . $filesize);
header('Cache-Control: no-cache, must-revalidate');
header('Expires: 0');

// Enviar archivo
if ($filesize > 0) {
    $handle = fopen($filepath, 'rb');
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
