<?php
/**
 * Visor de documentos PDF y Excel
 * Detecta el tipo de archivo y abre en el visor apropiado
 */

session_start();

// Incluir configuración dinámica
require_once 'config.php';

$file = isset($_GET['file']) ? $_GET['file'] : '';

if (empty($file)) {
    die('Error: Archivo no especificado');
}

// Obtener extensión del archivo
$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

// Extensiones de imagen
$imageFormats = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];

// Extensiones soportadas por OnlyOffice
$onlyofficeFormats = [
    // PDF
    'pdf',
    // Hojas de cálculo
    'xls', 'xlsx', 'ods', 'csv', 'tsv',
    // Documentos de texto
    'doc', 'docx', 'odt', 'rtf', 'txt',
    // Presentaciones
    'ppt', 'pptx', 'odp'
];

// Si es un formato de imagen, procesarlo como imagen
$isImage = in_array($extension, $imageFormats);

// Si es un formato soportado por OnlyOffice, redirigir ahí
if (in_array($extension, $onlyofficeFormats)) {
    header('Location: onlyoffice_viewer.php?file=' . urlencode($file));
    exit;
}

// Sanitizar para mostrar en HTML
$filename = htmlspecialchars(basename($file));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Visor: <?php echo $filename; ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-500: #dc3545;
            --primary-600: #c82333;
            --gray-50: #f8f9fa;
            --gray-100: #f1f3f4;
            --gray-600: #6c757d;
            --gray-700: #495057;
            --gray-800: #343a40;
            --gray-900: #212529;
            --white: #ffffff;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            height: 100%;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--gray-100);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* Header */
        .viewer-header {
            background: linear-gradient(135deg, var(--gray-900) 0%, var(--gray-800) 50%, var(--primary-600) 100%);
            color: var(--white);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow-md);
            z-index: 10;
            flex-shrink: 0;
        }

        .viewer-title {
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
            overflow: hidden;
        }

        .viewer-title span:last-child {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .viewer-actions {
            display: flex;
            gap: 0.75rem;
            flex-shrink: 0;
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
            white-space: nowrap;
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.15);
            color: var(--white);
            border: 1px solid rgba(255, 255, 255, 0.25);
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.25);
            border-color: rgba(255, 255, 255, 0.35);
        }

        .btn-primary {
            background: var(--primary-500);
            color: var(--white);
        }

        .btn-primary:hover {
            background: var(--primary-600);
        }

        /* Container */
        .viewer-container {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* Toolbar */
        .viewer-toolbar {
            background: var(--white);
            padding: 0.75rem 2rem;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 2rem;
            border-bottom: 1px solid var(--gray-100);
            flex-wrap: wrap;
            flex-shrink: 0;
            box-shadow: var(--shadow-sm);
        }

        .toolbar-section {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .toolbar-label {
            font-size: 0.875rem;
            color: var(--gray-600);
            font-weight: 500;
        }

        /* Contenedor del visor */
        .viewer-content {
            flex: 1;
            background: var(--gray-50);
            display: flex;
            justify-content: center;
            align-items: flex-start;
            overflow: auto;
            position: relative;
            padding: 2rem 1rem;
        }

        #pdf-canvas-container {
            background: var(--white);
            box-shadow: var(--shadow-lg);
            display: flex;
            justify-content: center;
            align-items: center;
        }

        canvas {
            max-width: 100%;
            height: auto;
            display: block;
        }

        /* Loading overlay */
        .loading-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.95);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            z-index: 100;
            backdrop-filter: blur(2px);
        }

        .loading-overlay.hidden {
            display: none;
        }

        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 4px solid var(--gray-100);
            border-top: 4px solid var(--primary-500);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .loading-text {
            margin-top: 1.5rem;
            font-size: 1rem;
            color: var(--gray-700);
            font-weight: 500;
        }

        /* Error message */
        .error-message {
            text-align: center;
            padding: 2rem;
            color: var(--primary-500);
            background: var(--white);
            border-radius: 0.5rem;
            box-shadow: var(--shadow-md);
        }

        .error-message.hidden {
            display: none;
        }

        /* Controles */
        .zoom-controls,
        .page-controls {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }

        .control-btn {
            padding: 0.4rem 0.8rem;
            background: var(--gray-100);
            border: 1px solid var(--gray-200);
            border-radius: 0.375rem;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            color: var(--gray-700);
            transition: all 0.2s ease;
            min-width: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .control-btn:hover {
            background: var(--gray-200);
            border-color: var(--gray-300);
            color: var(--gray-900);
        }

        .control-btn:active {
            transform: scale(0.95);
        }

        .control-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        #page-info {
            color: var(--gray-700);
            font-weight: 500;
            font-size: 0.875rem;
            min-width: 120px;
            text-align: center;
        }

        /* Imagen visor */
        .image-viewer {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100%;
            background: var(--gray-50);
        }

        .image-viewer img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
            box-shadow: var(--shadow-lg);
            border-radius: 0.25rem;
        }

        .image-info {
            position: absolute;
            bottom: 1rem;
            right: 1rem;
            background: rgba(0, 0, 0, 0.7);
            color: white;
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            pointer-events: none;
            z-index: 5;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .viewer-header {
                flex-wrap: wrap;
                gap: 1rem;
            }

            .viewer-title {
                flex-basis: 100%;
                font-size: 1rem;
            }

            .viewer-toolbar {
                flex-direction: column;
                gap: 1rem;
            }

            .viewer-content {
                padding: 1rem 0.5rem;
            }

            .image-info {
                font-size: 0.75rem;
                padding: 0.5rem 0.75rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="viewer-header">
        <div class="viewer-title">
            <span>📄</span>
            <span title="<?php echo $filename; ?>"><?php echo $filename; ?></span>
        </div>
        <div class="viewer-actions">
            <?php if ($isImage): ?>
            <a href="download.php?file=<?php echo urlencode($file); ?>" class="btn btn-primary" download>
                <span>⬇️</span>
                <span>Descargar</span>
            </a>
            <?php endif; ?>
            <a href="index.php" class="btn btn-secondary">
                <span>←</span>
                <span>Volver</span>
            </a>
        </div>
    </div>

    <!-- Container -->
    <div class="viewer-container">
        <!-- Toolbar (solo para PDF) -->
        <?php if (!$isImage): ?>
        <div class="viewer-toolbar">
            <div class="toolbar-section zoom-controls">
                <span class="toolbar-label">Zoom:</span>
                <button class="control-btn" id="zoom-out" title="Alejar (Ctrl+-)">−</button>
                <button class="control-btn" id="zoom-reset" title="Restaurar zoom (Ctrl+0)">100%</button>
                <button class="control-btn" id="zoom-in" title="Acercar (Ctrl++)">+</button>
            </div>

            <div class="toolbar-section" id="page-info">
                Página <span id="current-page">1</span> de <span id="total-pages">1</span>
            </div>

            <div class="toolbar-section page-controls">
                <button class="control-btn" id="prev-page" title="Página anterior (Flecha izquierda)">◀</button>
                <button class="control-btn" id="next-page" title="Página siguiente (Flecha derecha)">▶</button>
            </div>
        </div>
        <?php endif; ?>

        <!-- Contenedor del visor -->
        <div class="viewer-content">
            <?php if ($isImage): ?>
                <div class="image-viewer">
                    <img id="image-display" src="download.php?file=<?php echo urlencode($file); ?>" alt="<?php echo $filename; ?>" />
                    <div class="image-info">
                        <span id="image-dimensions">Cargando...</span>
                    </div>
                </div>
            <?php else: ?>
                <div class="loading-overlay" id="loading">
                    <div class="loading-spinner"></div>
                    <div class="loading-text">Cargando documento...</div>
                </div>
                <div id="pdf-canvas-container"></div>
                <div id="error-container" class="error-message hidden"></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Scripts -->
    <?php if ($isImage): ?>
    <script>
        // Manejo de imágenes
        const imgElement = document.getElementById('image-display');
        const imageDimensionsEl = document.getElementById('image-dimensions');

        imgElement.addEventListener('load', function() {
            const width = this.naturalWidth;
            const height = this.naturalHeight;
            const ratio = (width / height).toFixed(2);
            imageDimensionsEl.textContent = `${width} × ${height} px (${ratio})`;
        });

        imgElement.addEventListener('error', function() {
            imageDimensionsEl.textContent = 'Error al cargar imagen';
        });

        // Si la imagen ya está cargada (cached)
        if (imgElement.complete) {
            const width = imgElement.naturalWidth;
            const height = imgElement.naturalHeight;
            const ratio = (width / height).toFixed(2);
            imageDimensionsEl.textContent = `${width} × ${height} px (${ratio})`;
        }
    </script>
    <?php else: ?>
    <!-- PDF.js desde CDN -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script>
        // Configuración
        const fileParam = '<?php echo addslashes($file); ?>';

        // Configurar PDF.js
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

        // Estado del visor
        let pdfDoc = null;
        let currentPage = 1;
        let totalPages = 0;
        let scale = 1.5;
        let isRendering = false;

        // Elementos del DOM
        const loadingEl = document.getElementById('loading');
        const containerEl = document.getElementById('pdf-canvas-container');
        const errorEl = document.getElementById('error-container');
        const pageInfoEl = document.getElementById('page-info');
        const currentPageEl = document.getElementById('current-page');
        const totalPagesEl = document.getElementById('total-pages');

        /**
         * Cargar información del documento y PDF
         */
        async function loadDocument() {
            try {
                // Obtener información del archivo
                const response = await fetch('view_handler.php?file=' + encodeURIComponent(fileParam));
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.error || 'Error al cargar documento');
                }

                // Si es un archivo Excel, redirigir al visor simple
                if (data.strategy === 'excel') {
                    window.location.href = 'excel_viewer_simple.php?file=' + encodeURIComponent(fileParam);
                    return;
                }

                // Cargar PDF
                await loadPDF(data.url);

            } catch (error) {
                showError('Error al cargar: ' + error.message);
            }
        }

        /**
         * Cargar PDF desde URL
         */
        async function loadPDF(url) {
            try {
                const loadingTask = pdfjsLib.getDocument(url);
                pdfDoc = await loadingTask.promise;
                totalPages = pdfDoc.numPages;

                // Ocultar loading
                loadingEl.classList.add('hidden');

                // Actualizar UI
                totalPagesEl.textContent = totalPages;
                updatePageControls();

                // Renderizar primera página
                await renderPage(currentPage);

            } catch (error) {
                console.error('Error loading PDF:', error);
                showError('Error al cargar el PDF. Intentando método alternativo...');

                // Fallback a Google Docs Viewer después de 2 segundos
                setTimeout(() => {
                    showGoogleDocsViewer();
                }, 2000);
            }
        }

        /**
         * Renderizar página específica
         */
        async function renderPage(pageNum) {
            if (isRendering || !pdfDoc || pageNum < 1 || pageNum > totalPages) return;

            isRendering = true;
            loadingEl.classList.remove('hidden');

            try {
                const page = await pdfDoc.getPage(pageNum);
                const viewport = page.getViewport({ scale: scale });

                // Crear canvas
                const canvas = document.createElement('canvas');
                const context = canvas.getContext('2d');
                canvas.height = viewport.height;
                canvas.width = viewport.width;

                const renderContext = {
                    canvasContext: context,
                    viewport: viewport
                };

                // Renderizar página en canvas
                await page.render(renderContext).promise;

                // Actualizar contenedor
                containerEl.innerHTML = '';
                containerEl.appendChild(canvas);

                // Actualizar información de página
                currentPage = pageNum;
                currentPageEl.textContent = currentPage;
                updatePageControls();

                // Actualizar display de zoom
                updateZoomDisplay();

                // Ocultar loading
                loadingEl.classList.add('hidden');

            } catch (error) {
                console.error('Error rendering page:', error);
                showError('Error al renderizar la página');
            } finally {
                isRendering = false;
            }
        }

        /**
         * Mostrar error
         */
        function showError(message) {
            loadingEl.classList.add('hidden');
            errorEl.textContent = message;
            errorEl.classList.remove('hidden');
        }

        /**
         * Mostrar fallback con Google Docs Viewer
         */
        function showGoogleDocsViewer() {
            const projectPath = '<?php echo WEB_PATH; ?>';
            const publicUrl = window.location.origin + projectPath + '/download.php?file=' + encodeURIComponent(fileParam);
            const googleViewerUrl = 'https://docs.google.com/viewer?url=' + encodeURIComponent(publicUrl) + '&embedded=true';

            const iframe = document.createElement('iframe');
            iframe.src = googleViewerUrl;
            iframe.style.width = '100%';
            iframe.style.height = '100%';
            iframe.style.border = 'none';

            containerEl.innerHTML = '';
            containerEl.appendChild(iframe);

            errorEl.classList.add('hidden');
            document.querySelector('.viewer-toolbar').style.display = 'none';
        }

        /**
         * Actualizar display de zoom
         */
        function updateZoomDisplay() {
            const percentage = Math.round(scale * 100);
            document.getElementById('zoom-reset').textContent = percentage + '%';
        }

        /**
         * Actualizar estado de botones de navegación
         */
        function updatePageControls() {
            document.getElementById('prev-page').disabled = currentPage <= 1;
            document.getElementById('next-page').disabled = currentPage >= totalPages;
        }

        /**
         * Event Listeners - Navegación
         */
        document.getElementById('prev-page').addEventListener('click', () => {
            if (currentPage > 1) {
                renderPage(currentPage - 1);
            }
        });

        document.getElementById('next-page').addEventListener('click', () => {
            if (currentPage < totalPages) {
                renderPage(currentPage + 1);
            }
        });

        // Flechas del teclado para navegación
        document.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowLeft' && currentPage > 1) {
                renderPage(currentPage - 1);
            } else if (e.key === 'ArrowRight' && currentPage < totalPages) {
                renderPage(currentPage + 1);
            }
        });

        /**
         * Event Listeners - Zoom
         */
        document.getElementById('zoom-in').addEventListener('click', () => {
            scale += 0.25;
            renderPage(currentPage);
        });

        document.getElementById('zoom-out').addEventListener('click', () => {
            if (scale > 0.5) {
                scale -= 0.25;
                renderPage(currentPage);
            }
        });

        document.getElementById('zoom-reset').addEventListener('click', () => {
            scale = 1.5;
            renderPage(currentPage);
        });

        // Zoom con Ctrl + / -
        document.addEventListener('keydown', (e) => {
            if (e.ctrlKey || e.metaKey) {
                if (e.key === '+' || e.key === '=') {
                    e.preventDefault();
                    scale += 0.25;
                    renderPage(currentPage);
                } else if (e.key === '-') {
                    e.preventDefault();
                    if (scale > 0.5) {
                        scale -= 0.25;
                        renderPage(currentPage);
                    }
                } else if (e.key === '0') {
                    e.preventDefault();
                    scale = 1.5;
                    renderPage(currentPage);
                }
            }
        });

        // Inicializar visor
        window.addEventListener('load', () => {
            loadDocument();
        });
    </script>
    <?php endif; ?>
</body>
</html>
