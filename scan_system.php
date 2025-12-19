<?php
/**
 * Script para hacer un barrido completo del sistema
 * y guardar todos los archivos en el JSON
 *
 * Ejecutar: php scan_system.php
 */

define('FILES_DIR', 'D:\\');
define('INDEX_FILE', 'data/file_index.json');
define('MAX_RECURSION_DEPTH', 20);

set_time_limit(0); // Sin límite de tiempo
ini_set('memory_limit', '2048M');

if (!file_exists('data/')) mkdir('data/', 0755, true);

echo "\n";
echo "╔════════════════════════════════════════════════════════════╗\n";
echo "║        BARRIDO COMPLETO DEL SISTEMA - D:\\                ║\n";
echo "╚════════════════════════════════════════════════════════════╝\n";
echo "\n";

// Mostrar información del sistema
echo "🖥️  INFORMACIÓN DEL SISTEMA\n";
echo str_repeat("-", 60) . "\n";
echo "📂 Directorio: " . FILES_DIR . "\n";
echo "⏰ Fecha: " . date('Y-m-d H:i:s') . "\n";
echo "💾 Memoria: " . ini_get('memory_limit') . "\n";
echo "\n";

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

function isHiddenOrTemporaryFile($filename) {
    if (strpos($filename, '.') === 0) return true;
    $tempPatterns = ['~$', '.tmp', '.temp', '.cache', '.bak', '.swp', '.lock', 'Thumbs.db', 'desktop.ini', '.DS_Store'];
    foreach ($tempPatterns as $pattern) {
        if (stripos($filename, $pattern) !== false) return true;
    }
    return false;
}

function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    return round($bytes, $precision) . ' ' . $units[$i];
}

function scanDirectory($dir, $basePath, $depth = 0, &$files = null, &$folders = null, &$stats = null) {
    if ($files === null) $files = [];
    if ($folders === null) $folders = [];
    if ($stats === null) $stats = [
        'files_count' => 0,
        'folders_count' => 0,
        'total_size' => 0,
        'errors' => 0
    ];

    if ($depth > MAX_RECURSION_DEPTH) {
        $stats['errors']++;
        return;
    }

    if (!is_dir($dir) || !is_readable($dir)) {
        $stats['errors']++;
        return;
    }

    $items = @scandir($dir);
    if ($items === false) {
        $stats['errors']++;
        return;
    }

    // Mostrar progreso cada 1000 archivos
    if ($stats['files_count'] % 1000 === 0 && $stats['files_count'] > 0) {
        $elapsed = microtime(true) - $GLOBALS['start_time'];
        $speed = round($stats['files_count'] / $elapsed);
        echo "📊 Procesados: " . ($stats['files_count'] + $stats['folders_count']) . " | ";
        echo "Vel: " . $speed . " items/s | ";
        echo "Profundidad: " . $depth . "\n";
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
                $stats['folders_count']++;

                scanDirectory($fullPath, $basePath, $depth + 1, $files, $folders, $stats);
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
                $stats['files_count']++;
                $stats['total_size'] += $size;
            } catch (Exception $e) {
                $stats['errors']++;
            }
        }
    }
}

echo "🔍 Iniciando barrido...\n";
echo "⏳ Esto puede tardar varios minutos. Por favor espera...\n";
echo str_repeat("-", 60) . "\n";

$GLOBALS['start_time'] = microtime(true);
$files = [];
$folders = [];
$stats = [
    'files_count' => 0,
    'folders_count' => 0,
    'total_size' => 0,
    'errors' => 0
];

scanDirectory(FILES_DIR, FILES_DIR, 0, $files, $folders, $stats);

$duration = microtime(true) - $GLOBALS['start_time'];

echo str_repeat("=", 60) . "\n\n";
echo "✅ BARRIDO COMPLETADO\n";
echo str_repeat("-", 60) . "\n";
echo "📊 Total de archivos: " . $stats['files_count'] . "\n";
echo "📁 Total de carpetas: " . $stats['folders_count'] . "\n";
echo "📈 Total de elementos: " . ($stats['files_count'] + $stats['folders_count']) . "\n";
echo "💾 Tamaño total: " . formatBytes($stats['total_size']) . "\n";
echo "⏱️  Tiempo: " . round($duration, 2) . " segundos\n";
echo "⚡ Velocidad: " . round(($stats['files_count'] + $stats['folders_count']) / $duration) . " elementos/segundo\n";
echo "⚠️  Errores: " . $stats['errors'] . "\n";

echo "\n";
echo "💾 Guardando índice...\n";

// Guardar índice
$index = [
    'timestamp' => time(),
    'date' => date('Y-m-d H:i:s'),
    'files' => $files,
    'folders' => $folders,
    'total_count' => count($files) + count($folders),
    'total_size' => $stats['total_size'],
    'files_count' => $stats['files_count'],
    'folders_count' => $stats['folders_count'],
    'scan_time' => round($duration, 2),
    'errors' => $stats['errors']
];

$json_content = json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
file_put_contents(INDEX_FILE, $json_content);

$index_size = filesize(INDEX_FILE);

echo "\n";
echo str_repeat("=", 60) . "\n";
echo "✅ ÍNDICE GUARDADO EXITOSAMENTE\n";
echo str_repeat("-", 60) . "\n";
echo "📂 Archivo: " . INDEX_FILE . "\n";
echo "📏 Tamaño: " . formatBytes($index_size) . "\n";
echo "⏰ Fecha: " . date('Y-m-d H:i:s') . "\n";
echo "\n";

// Resumen por categoría
$categories = [];
foreach ($files as $file) {
    $cat = $file['category'];
    if (!isset($categories[$cat])) {
        $categories[$cat] = ['count' => 0, 'size' => 0];
    }
    $categories[$cat]['count']++;
    $categories[$cat]['size'] += $file['size'];
}

echo "📊 RESUMEN POR CATEGORÍA\n";
echo str_repeat("-", 60) . "\n";
arsort($categories);
foreach ($categories as $category => $data) {
    printf("%-15s | %6d archivos | %12s\n",
        ucfirst($category),
        $data['count'],
        formatBytes($data['size']));
}

echo "\n";
echo "✨ El índice está listo para usar.\n";
echo "🔍 Las búsquedas ahora serán mucho más rápidas.\n";
echo "\n";
?>
