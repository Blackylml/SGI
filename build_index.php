<?php
/**
 * Script para construir el índice de archivos
 * Ejecutar: php build_index.php
 * O desde index.php con el botón "Reconstruir Índice"
 */

// No redefinir constantes si ya existen
if (!defined('FILES_DIR')) define('FILES_DIR', 'D:\\');
if (!defined('INDEX_FILE')) define('INDEX_FILE', 'data/file_index.json');
if (!defined('MAX_RECURSION_DEPTH')) define('MAX_RECURSION_DEPTH', 20);

set_time_limit(300); // 5 minutos
ini_set('memory_limit', '1024M');

if (!file_exists('data/')) mkdir('data/', 0755, true);

// Funciones auxiliares (solo si no existen)
if (!function_exists('getFileCategory')) {
    function getFileCategory($extension) {
        $categories = [
            'image' => ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'svg', 'webp', 'ico'],
            'document' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf', 'odt', 'ods', 'odp'],
            'video' => ['mp4', 'avi', 'mov', 'wmv', 'flv', 'mkv', 'webm', '3gp'],
            'audio' => ['mp3', 'wav', 'flac', 'aac', 'ogg', 'wma', 'm4a'],
            'archive' => ['zip', 'rar', '7z', 'tar', 'gz', 'bz2'],
            'code' => ['php', 'js', 'html', 'css', 'py', 'java', 'cpp', 'c', 'h', 'sql']
        ];

        foreach ($categories as $category => $extensions) {
            if (in_array($extension, $extensions)) {
                return $category;
            }
        }
        return 'other';
    }
}

if (!function_exists('isHiddenOrTemporaryFile')) {
    function isHiddenOrTemporaryFile($filename) {
        if (strpos($filename, '.') === 0) return true;
        $tempPatterns = ['~$', '.tmp', '.temp', '.cache', '.bak', '.swp', '.lock', 'Thumbs.db', 'desktop.ini', '.DS_Store'];
        foreach ($tempPatterns as $pattern) {
            if (stripos($filename, $pattern) !== false) return true;
        }
        return false;
    }
}

if (!function_exists('formatBytes')) {
    function formatBytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB'];
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        return round($bytes, $precision) . ' ' . $units[$i];
    }
}

function buildIndex($dir, $basePath, $depth = 0, &$files = null, &$folders = null, &$stats = null) {
    if ($files === null) $files = [];
    if ($folders === null) $folders = [];
    if ($stats === null) $stats = ['count' => 0, 'size' => 0, 'errors' => 0];

    if ($depth > MAX_RECURSION_DEPTH) return;
    if (!is_dir($dir) || !is_readable($dir)) return;

    $items = @scandir($dir);
    if ($items === false) return;

    // Mostrar progreso cada 1000 elementos
    if ($stats['count'] % 1000 === 0 && $stats['count'] > 0) {
        echo "📊 Indexados: " . $stats['count'] . " elementos | Profundidad: " . $depth . "\n";
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        if (isHiddenOrTemporaryFile($item)) continue;

        $fullPath = $dir . DIRECTORY_SEPARATOR . $item;

        if (is_dir($fullPath)) {
            try {
                $folders[] = [
                    'name' => $item,
                    'path' => $fullPath,
                    'relative_path' => str_replace($basePath, '', $fullPath),
                    'type' => 'folder',
                    'size' => 0,
                    'modified' => @filemtime($fullPath)
                ];
                $stats['count']++;

                buildIndex($fullPath, $basePath, $depth + 1, $files, $folders, $stats);
            } catch (Exception $e) {
                $stats['errors']++;
            }
        } elseif (is_file($fullPath) && is_readable($fullPath)) {
            try {
                $extension = strtolower(pathinfo($item, PATHINFO_EXTENSION));
                $fileType = getFileCategory($extension);
                $size = @filesize($fullPath);

                $files[] = [
                    'name' => $item,
                    'path' => $fullPath,
                    'relative_path' => str_replace($basePath, '', $fullPath),
                    'size' => $size,
                    'modified' => @filemtime($fullPath),
                    'extension' => $extension,
                    'type' => 'file',
                    'category' => $fileType
                ];
                $stats['count']++;
                $stats['size'] += $size;
            } catch (Exception $e) {
                $stats['errors']++;
            }
        }
    }
}

// Mostrar encabezado solo si se ejecuta directamente
$isDirectCall = (basename($_SERVER['PHP_SELF']) === 'build_index.php');

if ($isDirectCall) {
    echo "\n";
    echo "╔════════════════════════════════════════════════════════════╗\n";
    echo "║          CONSTRUIR ÍNDICE DE ARCHIVOS                      ║\n";
    echo "╚════════════════════════════════════════════════════════════╝\n";
    echo "\n";
    echo "🔍 Iniciando indexación de: " . FILES_DIR . "\n";
    echo "📁 Profundidad máxima: " . MAX_RECURSION_DEPTH . "\n";
    echo "\n";
}

$start = microtime(true);
$files = [];
$folders = [];
$stats = ['count' => 0, 'size' => 0, 'errors' => 0];

buildIndex(FILES_DIR, FILES_DIR, 0, $files, $folders, $stats);

$duration = round(microtime(true) - $start, 2);

if ($isDirectCall) {
    echo "\n";
    echo str_repeat("=", 60) . "\n";
}

echo "✅ INDEXACIÓN COMPLETADA\n";

if ($isDirectCall) {
    echo str_repeat("-", 60) . "\n";
    echo "📊 Total de archivos: " . count($files) . "\n";
    echo "📁 Total de carpetas: " . count($folders) . "\n";
    echo "📈 Total de elementos: " . $stats['count'] . "\n";
    echo "💾 Tamaño total: " . formatBytes($stats['size']) . "\n";
    echo "⏱️  Tiempo: " . $duration . " segundos\n";
    echo "⚡ Velocidad: " . round($stats['count'] / $duration) . " elementos/segundo\n";
    echo "⚠️  Errores: " . $stats['errors'] . "\n";
    echo "\n";
}

// Guardar índice
$index = [
    'timestamp' => time(),
    'date' => date('Y-m-d H:i:s'),
    'files' => $files,
    'folders' => $folders,
    'total_count' => count($files) + count($folders),
    'total_size' => $stats['size'],
    'files_count' => count($files),
    'folders_count' => count($folders),
    'scan_time' => $duration,
    'errors' => $stats['errors']
];

file_put_contents(INDEX_FILE, json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

if ($isDirectCall) {
    echo "✅ Índice guardado en: " . INDEX_FILE . "\n";
    echo "📏 Tamaño del archivo de índice: " . formatBytes(filesize(INDEX_FILE)) . "\n";
    echo "\n";
}
?>
