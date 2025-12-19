<?php
/**
 * Script de limpieza de caché
 * Elimina archivos PDF convertidos que tienen más de MAX_AGE_DAYS de antigüedad
 *
 * Uso:
 * - Ejecutar manualmente: php cache_cleanup.php
 * - Programar en Windows: schtasks /create /tn "SGI_Cache_Cleanup" ...
 * - Programar en Linux: crontab -e (0 3 * * * php /ruta/cache_cleanup.php)
 */

// Configuración
define('CACHE_DIR', __DIR__ . '/cache/converted/');
define('MAX_AGE_DAYS', 7);  // Eliminar archivos más antiguos a 7 días
define('LOG_FILE', __DIR__ . '/logs/cleanup.log');

// Crear directorio de logs si no existe
$logDir = dirname(LOG_FILE);
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}

// Verificar que el directorio de caché existe
if (!is_dir(CACHE_DIR)) {
    logMessage('ERROR', 'Directorio de caché no existe: ' . CACHE_DIR);
    exit(1);
}

// Contador de estadísticas
$stats = [
    'total_files' => 0,
    'deleted_files' => 0,
    'total_size_deleted' => 0,
    'errors' => 0
];

// Procesar limpieza
$currentTime = time();
$maxAge = MAX_AGE_DAYS * 24 * 60 * 60;

logMessage('INFO', 'Iniciando limpieza de caché (MAX_AGE: ' . MAX_AGE_DAYS . ' días)');

try {
    $files = scandir(CACHE_DIR);

    if ($files === false) {
        logMessage('ERROR', 'No se puede leer el directorio de caché');
        exit(1);
    }

    foreach ($files as $file) {
        // Saltar directorios especiales
        if ($file === '.' || $file === '..') {
            continue;
        }

        $filepath = CACHE_DIR . $file;

        // Verificar que sea un archivo
        if (!is_file($filepath)) {
            continue;
        }

        $stats['total_files']++;
        $fileAge = $currentTime - filemtime($filepath);

        // Verificar si el archivo es demasiado antiguo
        if ($fileAge > $maxAge) {
            $fileSize = filesize($filepath);

            if (unlink($filepath)) {
                $stats['deleted_files']++;
                $stats['total_size_deleted'] += $fileSize;

                logMessage('INFO', sprintf(
                    'Eliminado: %s (edad: %d días, tamaño: %s)',
                    $file,
                    intval($fileAge / (24 * 60 * 60)),
                    formatBytes($fileSize)
                ));
            } else {
                $stats['errors']++;
                logMessage('ERROR', 'No se pudo eliminar: ' . $file);
            }
        }
    }

    // Registrar resumen
    logMessage('INFO', sprintf(
        'Limpieza completada: %d archivos procesados, %d eliminados, %s liberado',
        $stats['total_files'],
        $stats['deleted_files'],
        formatBytes($stats['total_size_deleted'])
    ));

    // Mostrar resultados en consola si se ejecuta desde terminal
    if (php_sapi_name() === 'cli') {
        echo "\n=== RESULTADO DE LIMPIEZA DE CACHÉ ===\n";
        echo "Total de archivos en caché: " . $stats['total_files'] . "\n";
        echo "Archivos eliminados: " . $stats['deleted_files'] . "\n";
        echo "Espacio liberado: " . formatBytes($stats['total_size_deleted']) . "\n";
        echo "Errores: " . $stats['errors'] . "\n";
        echo "=====================================\n\n";
    }

    exit(0);

} catch (Exception $e) {
    logMessage('ERROR', 'Excepción durante limpieza: ' . $e->getMessage());
    exit(1);
}

/**
 * Registrar mensaje en log
 */
function logMessage($level, $message) {
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = sprintf("[%s] %s: %s\n", $timestamp, $level, $message);

    // Escribir en archivo
    @file_put_contents(LOG_FILE, $logEntry, FILE_APPEND);

    // Mostrar en consola si es CLI
    if (php_sapi_name() === 'cli') {
        echo $logEntry;
    }
}

/**
 * Formatea bytes a formato legible
 */
function formatBytes($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= (1 << (10 * $pow));

    return round($bytes, 2) . ' ' . $units[$pow];
}
?>
