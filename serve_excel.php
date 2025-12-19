<?php
/**
 * Endpoint para servir archivos Excel a OnlyOffice
 * Sirve los archivos con los headers correctos
 * Puede servir tanto de uploads/onlyoffice como directamente desde D:\
 */

session_start();

// Obtener filepath del parámetro
$fileParam = isset($_GET['file']) ? $_GET['file'] : '';

if (empty($fileParam)) {
    http_response_code(404);
    die('Archivo no especificado');
}

// Si empieza con D:\, es una ruta absoluta
if (stripos($fileParam, 'D:\\') === 0 || stripos($fileParam, 'D:/') === 0) {
    $filepath = $fileParam;
} else {
    // Si no, asumir que es un archivo en uploads/onlyoffice
    $filepath = __DIR__ . '/uploads/onlyoffice/' . basename($fileParam);
}

// Validar que el archivo existe
if (!file_exists($filepath)) {
    http_response_code(404);
    die('Archivo no encontrado: ' . $filepath);
}

// Validar seguridad: no permitir path traversal
$realFile = realpath($filepath);
if (!$realFile) {
    http_response_code(404);
    die('Ruta inválida');
}

// Headers para servir el archivo
$ext = strtolower(pathinfo($filepath, PATHINFO_EXTENSION));

// MIME types
$mimeTypes = [
    // Hojas de cálculo
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'xls' => 'application/vnd.ms-excel',
    'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
    'csv' => 'text/csv',
    'tsv' => 'text/tab-separated-values',
    // Documentos de texto
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'doc' => 'application/msword',
    'odt' => 'application/vnd.oasis.opendocument.text',
    'rtf' => 'application/rtf',
    'txt' => 'text/plain',
    // Presentaciones
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'ppt' => 'application/vnd.ms-powerpoint',
    'odp' => 'application/vnd.oasis.opendocument.presentation'
];

$mimeType = $mimeTypes[$ext] ?? 'application/octet-stream';

header('Content-Type: ' . $mimeType);
header('Content-Length: ' . filesize($filepath));
header('Content-Disposition: inline; filename="' . basename($filepath) . '"');
header('Cache-Control: max-age=3600');
header('Accept-Ranges: bytes');

readfile($filepath);
?>
