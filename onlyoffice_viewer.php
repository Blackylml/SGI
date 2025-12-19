<?php
/**
 * Visor de Excel integrado con OnlyOffice
 * Parámetro GET: ?file=relative_path
 */

session_start();

// Incluir configuración dinámica
require_once 'config.php';

if (!defined('FILES_DIR')) {
    define('FILES_DIR', 'D:\\');
}
define('UPLOAD_DIR', __DIR__ . '/uploads/onlyoffice/');

$file = isset($_GET['file']) ? $_GET['file'] : '';

if (empty($file)) {
    die('Error: Archivo no especificado');
}

// Limpiar barras invertidas (Windows) y convertir a forward slashes
$file = str_replace('\\', '/', $file);
$file = ltrim($file, '/'); // Eliminar slash inicial si existe

// Validación de seguridad: path traversal
$fullpath = FILES_DIR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $file), DIRECTORY_SEPARATOR);
$realFilesDir = realpath(FILES_DIR);
$realFilePath = realpath($fullpath);

if (!$realFilePath || strpos($realFilePath, $realFilesDir) !== 0 || !file_exists($fullpath)) {
    die('Error: Archivo no encontrado o acceso denegado');
}

// Crear directorio de upload si no existe
if (!is_dir(UPLOAD_DIR)) {
    @mkdir(UPLOAD_DIR, 0755, true);
}

// No copiar archivo, servir directamente desde su ubicación original
$filename = $fullpath; // Guardar la ruta completa

// URL pública del archivo
// OnlyOffice en Docker necesita acceder a través de IP válida (no localhost ni host.docker.internal)
$port = isset($_SERVER['SERVER_PORT']) ? $_SERVER['SERVER_PORT'] : '80';
$serverIp = '192.168.1.134'; // IP del servidor XAMPP
$docServerUrl = 'http://' . $serverIp . ':' . $port;

// URL que OnlyOffice usará para descargar el archivo
// Pasar la ruta absoluta codificada para que se sirva directamente
$projectPath = WEB_PATH; // Obtener la ruta del proyecto dinámicamente
$fileUrl = $docServerUrl . $projectPath . '/serve_excel.php?file=' . urlencode($filename);

// DEBUG: Log de la URL generada
error_log("DEBUG: File URL = " . $fileUrl);
error_log("DEBUG: Full Path = " . $fullpath);
error_log("DEBUG: File exists = " . (file_exists($fullpath) ? 'YES' : 'NO'));

// Obtener nombre para mostrar
$displayName = htmlspecialchars(basename($file));

// Detectar tipo de documento basado en extensión
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$documentTypes = [
    'xls' => 'cell', 'xlsx' => 'cell', 'ods' => 'cell', 'csv' => 'cell', 'tsv' => 'cell',
    'doc' => 'text', 'docx' => 'text', 'odt' => 'text', 'rtf' => 'text', 'txt' => 'text',
    'ppt' => 'presentation', 'pptx' => 'presentation', 'odp' => 'presentation'
];
$documentType = $documentTypes[$ext] ?? 'text';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Excel Viewer: <?php echo $displayName; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
            background: #f5f5f5;
            display: flex;
            flex-direction: column;
            height: 100vh;
        }

        .header {
            background: linear-gradient(135deg, #212529 0%, #343a40 50%, #dc3545 100%);
            color: white;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            flex-shrink: 0;
        }

        .title {
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .actions {
            display: flex;
            gap: 0.75rem;
        }

        .btn {
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            border: none;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.875rem;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            text-decoration: none;
            color: white;
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.25);
        }

        .btn:hover {
            background: rgba(255, 255, 255, 0.25);
        }

        .btn-primary {
            background: #dc3545;
        }

        .btn-primary:hover {
            background: #c82333;
        }

        .container {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        #docEditor {
            width: 100%;
            height: 100%;
            border: none;
        }

        .loading {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            gap: 1rem;
            width: 100%;
            height: 100%;
            background: white;
        }

        .spinner {
            width: 50px;
            height: 50px;
            border: 4px solid #f1f3f4;
            border-top: 4px solid #dc3545;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">
            <span>📊</span>
            <span><?php echo $displayName; ?></span>
        </div>
        <div class="actions">
            <a href="download.php?file=<?php echo urlencode($file); ?>" class="btn btn-primary">
                <span>⬇️</span>
                <span>Descargar</span>
            </a>
            <a href="index.php" class="btn">
                <span>←</span>
                <span>Volver</span>
            </a>
        </div>
    </div>

    <div class="container">
        <div id="docEditor" class="loading">
            <div class="spinner"></div>
            <div>Cargando documento en OnlyOffice...</div>
        </div>
    </div>

    <script src="http://192.168.1.134:8888/web-apps/apps/api/documents/api.js"></script>

    <script>
        // Esperar a que el API de OnlyOffice esté disponible
        var attempts = 0;
        var maxAttempts = 50; // 5 segundos

        function initOnlyOffice() {
            if (window.DocsAPI && window.DocsAPI.DocEditor) {
                var config = {
                    "documentType": "<?php echo $documentType; ?>",
                    "document": {
                        "title": "<?php echo htmlspecialchars(addslashes($displayName), ENT_QUOTES, 'UTF-8'); ?>",
                        "url": "<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>",
                        "fileType": "<?php echo strtolower(pathinfo($displayName, PATHINFO_EXTENSION)); ?>",
                        "key": "<?php echo md5($fileUrl . time()); ?>"
                    },
                    "editorConfig": {
                        "mode": "view",
                        "lang": "es"
                    }
                };

                console.log("OnlyOffice Config:", config);
                console.log("File URL:", "<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>");
                console.log("File exists:", <?php echo file_exists($fullpath) ? 'true' : 'false'; ?>);

                new window.DocsAPI.DocEditor("docEditor", config);
            } else if (attempts < maxAttempts) {
                attempts++;
                setTimeout(initOnlyOffice, 100);
            } else {
                document.getElementById('docEditor').innerHTML = '<div style="padding: 2rem; text-align: center;"><strong>Error:</strong> No se pudo cargar OnlyOffice. Asegúrate de que está corriendo en http://localhost:8888</div>';
            }
        }

        // Iniciar cuando el DOM esté listo
        document.addEventListener('DOMContentLoaded', initOnlyOffice);
    </script>
</body>
</html>
