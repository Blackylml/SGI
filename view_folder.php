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

// Decodificar la ruta
$filepath = urldecode($filepath);

// Obtener la carpeta padre
$folder = dirname($filepath);

// Validar que la ruta esté dentro de FILES_DIR
$realpath = realpath($folder);
$files_dir = realpath(FILES_DIR);

if (!$realpath || strpos($realpath, $files_dir) !== 0) {
    http_response_code(403);
    die('Acceso denegado: ruta no válida');
}

// Verificar que la carpeta existe
if (!is_dir($folder)) {
    http_response_code(404);
    die('Carpeta no encontrada');
}

// Obtener lista de archivos y carpetas
$items = [];
if ($handle = opendir($folder)) {
    while (($item = readdir($handle)) !== false) {
        if ($item === '.' || $item === '..') continue;

        $fullpath = $folder . DIRECTORY_SEPARATOR . $item;
        $items[] = [
            'name' => $item,
            'path' => $fullpath,
            'is_dir' => is_dir($fullpath),
            'size' => is_file($fullpath) ? filesize($fullpath) : 0,
            'modified' => filemtime($fullpath)
        ];
    }
    closedir($handle);
}

// Ordenar: carpetas primero, luego archivos
usort($items, function($a, $b) {
    if ($a['is_dir'] !== $b['is_dir']) {
        return $b['is_dir'] ? 1 : -1;
    }
    return strcmp($a['name'], $b['name']);
});

// Función para formatear tamaño
function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= (1 << (10 * $pow));
    return round($bytes, 2) . ' ' . $units[$pow];
}

// Función para obtener icono
function getIcon($item) {
    if ($item['is_dir']) {
        return '📁';
    }
    $ext = strtolower(pathinfo($item['name'], PATHINFO_EXTENSION));
    $icons = [
        'pdf' => '📄', 'doc' => '📝', 'docx' => '📝', 'txt' => '📋',
        'xls' => '📊', 'xlsx' => '📊', 'ods' => '📊',
        'ppt' => '🎯', 'pptx' => '🎯', 'odp' => '🎯',
        'jpg' => '🖼️', 'jpeg' => '🖼️', 'png' => '🖼️', 'gif' => '🖼️',
        'zip' => '📦', 'rar' => '📦', '7z' => '📦',
        'mp4' => '🎥', 'avi' => '🎥', 'mov' => '🎥',
        'mp3' => '🎵', 'wav' => '🎵'
    ];
    return $icons[$ext] ?? '📄';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explorador de Carpeta - SGI</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', Arial, sans-serif;
            background: #f5f5f5;
            color: #333;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }

        .header h1 {
            font-size: 1.8rem;
            margin-bottom: 10px;
        }

        .breadcrumb {
            background: white;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.95rem;
            word-break: break-all;
            border-left: 4px solid #667eea;
        }

        .files-list {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .file-item {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            transition: background 0.2s;
            cursor: pointer;
        }

        .file-item:hover {
            background: #f9f9f9;
        }

        .file-item:last-child {
            border-bottom: none;
        }

        .file-icon {
            font-size: 1.5rem;
            margin-right: 15px;
            min-width: 30px;
        }

        .file-info {
            flex: 1;
        }

        .file-name {
            font-weight: 600;
            margin-bottom: 5px;
            color: #333;
        }

        .file-meta {
            font-size: 0.85rem;
            color: #666;
        }

        .file-actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 6px;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-download {
            background: #28a745;
            color: white;
        }

        .btn-download:hover {
            background: #218838;
            transform: translateY(-2px);
        }

        .btn-open {
            background: #0066cc;
            color: white;
        }

        .btn-open:hover {
            background: #0052a3;
            transform: translateY(-2px);
        }

        .empty {
            padding: 40px;
            text-align: center;
            color: #666;
        }

        .back-button {
            display: inline-block;
            margin-bottom: 20px;
            padding: 10px 20px;
            background: #6c757d;
            color: white;
            border-radius: 6px;
            text-decoration: none;
            transition: all 0.2s;
        }

        .back-button:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="admin.php" class="back-button">← Volver al Panel</a>

        <div class="header">
            <h1>📂 Explorador de Carpeta</h1>
            <p>Sistema de Gestión Integral</p>
        </div>

        <div class="breadcrumb">
            <strong>Ubicación:</strong> <?php echo htmlspecialchars(str_replace('\\', '/', $folder)); ?>
        </div>

        <div class="files-list">
            <?php if (count($items) > 0): ?>
                <?php foreach ($items as $item): ?>
                    <div class="file-item">
                        <div class="file-icon"><?php echo getIcon($item); ?></div>
                        <div class="file-info">
                            <div class="file-name"><?php echo htmlspecialchars($item['name']); ?></div>
                            <div class="file-meta">
                                <?php if (!$item['is_dir']): ?>
                                    <?php echo formatFileSize($item['size']); ?> •
                                <?php endif; ?>
                                <?php echo date('d/m/Y H:i', $item['modified']); ?>
                            </div>
                        </div>
                        <div class="file-actions">
                            <?php if ($item['is_dir']): ?>
                                <a href="view_folder.php?file=<?php echo urlencode($item['path'] . DIRECTORY_SEPARATOR . 'dummy.txt'); ?>" class="btn btn-open">
                                    Abrir
                                </a>
                            <?php else: ?>
                                <a href="download_final.php?file=<?php echo urlencode($item['path']); ?>" class="btn btn-download">
                                    Descargar
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty">
                    <div style="font-size: 3rem; margin-bottom: 10px;">📭</div>
                    <p>La carpeta está vacía</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
