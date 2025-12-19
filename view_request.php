<?php
session_start();

// Incluir configuración dinámica
require_once 'config.php';

// Solo administradores
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(403);
    die('Acceso denegado');
}

if (!defined('REQUESTS_DIR')) {
    define('REQUESTS_DIR', 'requests/');
}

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
    die('Archivo no encontrado: ' . htmlspecialchars($filename));
}

// Obtener información del archivo
$ext = strtolower(pathinfo($fullpath, PATHINFO_EXTENSION));

// Extensiones soportadas por OnlyOffice
$supportedExts = ['pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'rtf', 'txt'];

if (!in_array($ext, $supportedExts)) {
    http_response_code(400);
    die('Tipo de archivo no soportado para visualización');
}

// Limpiar el nombre del archivo
$clean_filename = preg_replace('/^[a-z0-9]+_/', '', basename($fullpath));

// Construir URL para OnlyOffice
$file_url = getProjectUrl('download_request.php?file=' . urlencode(basename($fullpath)));

// HTML con OnlyOffice
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8" />
    <title><?php echo htmlspecialchars($clean_filename); ?> - Visor</title>
    <script src="https://documentserver.itfamisa.net/web-apps/apps/api/documents/api.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: Arial, sans-serif;
            background: #f5f5f5;
        }
        #container {
            width: 100%;
            height: 100vh;
        }
        .error {
            padding: 20px;
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            border-radius: 5px;
            margin: 20px;
        }
    </style>
</head>
<body>
    <div id="container"></div>
    <script>
        window.onload = function() {
            var config = {
                "document": {
                    "fileType": "<?php echo htmlspecialchars($ext); ?>",
                    "key": "<?php echo md5($fullpath . time()); ?>",
                    "title": "<?php echo htmlspecialchars($clean_filename); ?>",
                    "url": "<?php echo htmlspecialchars($file_url); ?>"
                },
                "documentType": "<?php
                    if (in_array($ext, ['doc', 'docx', 'odt', 'rtf', 'txt'])) echo 'text';
                    elseif (in_array($ext, ['xls', 'xlsx', 'ods'])) echo 'spreadsheet';
                    elseif (in_array($ext, ['ppt', 'pptx', 'odp'])) echo 'presentation';
                    else echo 'text';
                ?>",
                "editorConfig": {
                    "mode": "view",
                    "user": {
                        "id": "admin",
                        "name": "Administrador"
                    }
                }
            };
            new DocsAPI.DocEditor("container", config);
        };
    </script>
</body>
</html>
