<?php
session_start();



// Configuración - debe coincidir con index.php
define('FILES_DIR', 'D:\\');

// Obtener ruta del archivo
$filepath = $_GET['file'] ?? '';

if (empty($filepath)) {
    http_response_code(400);
    die('Archivo no especificado');
}

// Construir ruta completa y sanitizar
$fullpath = FILES_DIR . ltrim($filepath, '/\\');
$fullpath = str_replace('/', DIRECTORY_SEPARATOR, $fullpath);

// Verificar que el archivo está dentro de FILES_DIR (seguridad)
if (!$fullpath || strpos($fullpath, realpath(FILES_DIR)) !== 0) {
    http_response_code(403);
    die('Acceso denegado');
}

// Verificar que el archivo existe
if (!file_exists($fullpath) || !is_file($fullpath)) {
    http_response_code(404);
    die('Archivo no encontrado');
}

// Verificar acceso de lectura
if (!is_readable($fullpath)) {
    http_response_code(403);
    die('No se puede leer el archivo');
}

// Obtener información del archivo
$filesize = filesize($fullpath);
$mimetype = mime_content_type($fullpath) ?: 'application/octet-stream';
$filename = basename($fullpath);

// Configurar headers para descarga
header('Content-Type: ' . $mimetype);
header('Content-Disposition: attachment; filename="' . $filename . '"');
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
} else {
    // Archivo vacío
    header('Content-Length: 0');
}
exit;
?>