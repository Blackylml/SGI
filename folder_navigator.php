<?php
session_start();

// Cargar configuración de iconos
$folderConfig = json_decode(file_get_contents('data/folder_icons.json'), true);
$folders = $folderConfig['folders'];

// Obtener carpetas actuales del sistema
$baseDir = 'D:\\';
$localFolders = [];

if (is_dir($baseDir)) {
    $items = scandir($baseDir);
    foreach ($items as $item) {
        if ($item != '.' && $item != '..' && is_dir($baseDir . $item)) {
            $localFolders[] = strtolower($item);
        }
    }
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Navegador de Carpetas</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 2rem;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            text-align: center;
            color: white;
            margin-bottom: 3rem;
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
            font-weight: 700;
        }

        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .folders-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .folder-card {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border-left: 5px solid;
            position: relative;
            overflow: hidden;
        }

        .folder-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0) 0%, rgba(255,255,255,0.3) 100%);
            pointer-events: none;
        }

        .folder-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 24px rgba(0, 0, 0, 0.15);
        }

        .folder-icon-wrapper {
            font-size: 3.5rem;
            margin-bottom: 1rem;
            display: flex;
            justify-content: center;
            width: 80px;
            height: 80px;
            background: var(--folder-color, #667eea);
            border-radius: 12px;
            align-items: center;
            color: white;
            opacity: 0.9;
        }

        .folder-card:hover .folder-icon-wrapper {
            opacity: 1;
            transform: scale(1.1);
        }

        .folder-name {
            font-size: 1.2rem;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 0.5rem;
        }

        .folder-description {
            font-size: 0.95rem;
            color: #718096;
            line-height: 1.5;
            margin-bottom: 1rem;
        }

        .folder-path {
            font-size: 0.85rem;
            color: #a0aec0;
            font-family: 'Courier New', monospace;
            word-break: break-all;
        }

        .folder-card:hover .folder-path {
            color: #667eea;
        }

        .section {
            margin-bottom: 3rem;
        }

        .section-title {
            color: white;
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            padding-left: 1rem;
            border-left: 4px solid rgba(255, 255, 255, 0.5);
        }

        .no-folders {
            background: white;
            padding: 2rem;
            border-radius: 12px;
            text-align: center;
            color: #718096;
        }

        @media (max-width: 768px) {
            .folders-grid {
                grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            }

            .header h1 {
                font-size: 1.8rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Navegador de Carpetas</h1>
            <p>Sistema de Gestión Integrado</p>
        </div>

        <?php if (!empty($folders)): ?>
            <div class="section">
                <h2 class="section-title">Carpetas Disponibles</h2>
                <div class="folders-grid">
                    <?php foreach ($folders as $folderKey => $folderInfo): ?>
                        <div class="folder-card"
                             style="border-left-color: <?php echo $folderInfo['color']; ?>; --folder-color: <?php echo $folderInfo['color']; ?>;"
                             onclick="navigateToFolder('<?php echo htmlspecialchars($folderKey); ?>')">
                            <div class="folder-icon-wrapper">
                                <i class="fas <?php echo $folderInfo['fontAwesome']; ?>"></i>
                            </div>
                            <div class="folder-name"><?php echo htmlspecialchars($folderInfo['name']); ?></div>
                            <div class="folder-description"><?php echo htmlspecialchars($folderInfo['description']); ?></div>
                            <div class="folder-path">D:\<?php echo htmlspecialchars($folderKey); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="no-folders">
                <p>No hay carpetas configuradas</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function navigateToFolder(folder) {
            // Redirigir al index.php pasando la carpeta como parámetro
            window.location.href = 'index.php?folder=' + encodeURIComponent(folder);
        }
    </script>
</body>
</html>
