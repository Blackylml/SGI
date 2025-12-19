<?php
session_start();

// Incluir PHPMailer
require_once 'vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;

// Configuración
define('FILES_DIR', 'D:\\');
define('REQUESTS_DIR', 'requests/');
define('DB_FILE', 'data/file_manager.json');
define('INDEX_FILE', 'data/file_index.json');
define('USER_FOLDERS_FILE', 'data/user_folders.json');
define('MAX_SEARCH_RESULTS', 500);
define('MAX_RECURSION_DEPTH', 20); // Basado en análisis: máxima profundidad actual es 14 niveles
define('INDEX_TTL', 86400); // 24 horas en segundos

if (!file_exists(REQUESTS_DIR)) mkdir(REQUESTS_DIR, 0755, true);
if (!file_exists('data/')) mkdir('data/', 0755, true);

if (!is_dir(FILES_DIR) || !is_readable(FILES_DIR)) {
    die('Error: No se puede acceder a la partición D:');
}

// Aumentar límites de tiempo para búsquedas recursivas
set_time_limit(120);
ini_set('memory_limit', '512M');

// Cargar configuración de iconos personalizados
$folderIconConfig = [];
if (file_exists('data/folder_icons.json')) {
    $folderIconConfig = json_decode(file_get_contents('data/folder_icons.json'), true);
}

function getFolderIcon($folderName, $folderConfig = []) {
    $folderNameLower = strtolower($folderName);
    if (isset($folderConfig['folders'][$folderNameLower])) {
        $config = $folderConfig['folders'][$folderNameLower];
        return [
            'icon' => $config['fontAwesome'] ?? 'fa-folder',
            'color' => $config['color'] ?? '#64748B',
            'name' => $config['name'] ?? $folderName,
            'description' => $config['description'] ?? ''
        ];
    }
    return [
        'icon' => 'fa-folder',
        'color' => '#64748B',
        'name' => $folderName,
        'description' => ''
    ];
}

function loadData() {
    if (file_exists(DB_FILE)) {
        return json_decode(file_get_contents(DB_FILE), true);
    }
    return ['requests' => []];
}

function saveData($data) {
    file_put_contents(DB_FILE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}


// Funciones de índice persistente
function loadFileIndex() {
    if (file_exists(INDEX_FILE)) {
        $index = json_decode(file_get_contents(INDEX_FILE), true);
        // Validar que el índice no sea muy antiguo
        if (isset($index['timestamp']) && time() - $index['timestamp'] < INDEX_TTL) {
            return $index;
        }
    }
    return null;
}

function saveFileIndex($files, $folders) {
    $index = [
        'timestamp' => time(),
        'files' => $files,
        'folders' => $folders,
        'total_count' => count($files) + count($folders)
    ];
    file_put_contents(INDEX_FILE, json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function searchInIndex($search, $fileTypeFilter = 'all') {
    $index = loadFileIndex();
    if ($index === null) return null;

    $results = ['files' => [], 'folders' => []];
    $count = 0;

    // Buscar en carpetas
    foreach ($index['folders'] as $folder) {
        if ($count >= MAX_SEARCH_RESULTS) break;
        if (stripos($folder['name'], $search) !== false) {
            $results['folders'][] = $folder;
            $count++;
        }
    }

    // Buscar en archivos
    foreach ($index['files'] as $file) {
        if ($count >= MAX_SEARCH_RESULTS) break;
        if (stripos($file['name'], $search) !== false) {
            // Aplicar filtro por tipo de archivo
            if ($fileTypeFilter !== 'all' && $file['category'] !== $fileTypeFilter) {
                continue;
            }
            $results['files'][] = $file;
            $count++;
        }
    }

    return ['files' => $results['files'], 'folders' => $results['folders'], 'limit_reached' => false, 'result_count' => $count];
}

function isHiddenOrTemporaryFile($filename) {
    // Archivos que empiezan con punto (ocultos)
    if (strpos($filename, '.') === 0) return true;

    // Archivos temporales comunes
    $tempPatterns = [
        '~$',           // Archivos temporales de Office
        '.tmp',         // Archivos temporales
        '.temp',        // Archivos temporales
        '.cache',       // Archivos de cache
        '.bak',         // Archivos de respaldo
        '.swp',         // Archivos de swap (vi/vim)
        '.lock',        // Archivos de bloqueo
        'Thumbs.db',    // Thumbnails de Windows
        'desktop.ini',  // Archivo de configuración de Windows
        '.DS_Store',    // Archivo de macOS
        'System Volume Information', // Carpeta de sistema de Windows
        '.lnk'          // Accesos directos de Windows
    ];

    foreach ($tempPatterns as $pattern) {
        if (stripos($filename, $pattern) !== false) return true;
    }

    return false;
}

function exploreDirectoryRecursive($dir, $search = '', $fileTypeFilter = 'all', $currentDir = '', $depth = 0, &$resultCount = null, &$limitReached = null, $basePath = null) {
    // Inicializar contadores si es la primera llamada
    if ($resultCount === null) $resultCount = 0;
    if ($limitReached === null) $limitReached = false;
    if ($basePath === null) $basePath = FILES_DIR;

    $files = [];
    $folders = [];

    // Límite de profundidad
    if ($depth > MAX_RECURSION_DEPTH) {
        return ['files' => [], 'folders' => []];
    }

    if (!is_dir($dir) || !is_readable($dir)) return ['files' => [], 'folders' => []];

    $items = @scandir($dir);
    if ($items === false) return ['files' => [], 'folders' => []];

    // Pre-filtrar items para reducir iteraciones en el bucle principal
    $filtered = [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..' || isHiddenOrTemporaryFile($item)) continue;
        $filtered[] = $item;
    }

    foreach ($filtered as $item) {
        // Si ya alcanzamos el límite, detener búsqueda
        if ($limitReached) break;

        $fullPath = $dir . DIRECTORY_SEPARATOR . $item;

        if (is_dir($fullPath)) {
            if (!$search) {
                $folders[] = [
                    'name' => $item,
                    'path' => $fullPath,
                    'relative_path' => str_replace($basePath, '', $fullPath),
                    'type' => 'folder',
                    'size' => 0,
                    'modified' => filemtime($fullPath)
                ];
            } else {
                // Si hay búsqueda, verificar si el nombre de la carpeta coincide
                if (stripos($item, $search) !== false) {
                    if ($resultCount < MAX_SEARCH_RESULTS) {
                        $folders[] = [
                            'name' => $item,
                            'path' => $fullPath,
                            'relative_path' => str_replace($basePath, '', $fullPath),
                            'type' => 'folder',
                            'size' => 0,
                            'modified' => filemtime($fullPath)
                        ];
                        $resultCount++;
                    }
                }

                // Buscar recursivamente en subcarpetas solo si no alcanzamos el límite
                if ($resultCount < MAX_SEARCH_RESULTS && $depth < MAX_RECURSION_DEPTH) {
                    $subResults = exploreDirectoryRecursive($fullPath, $search, $fileTypeFilter, $dir, $depth + 1, $resultCount, $limitReached, $basePath);
                    // Usar array_push en lugar de array_merge para mejor rendimiento
                    if (!empty($subResults['files'])) array_push($files, ...$subResults['files']);
                    if (!empty($subResults['folders'])) array_push($folders, ...$subResults['folders']);

                    if ($resultCount >= MAX_SEARCH_RESULTS) {
                        $limitReached = true;
                    }
                }
            }
        } elseif (is_file($fullPath) && is_readable($fullPath)) {
            // Si hay búsqueda, verificar si el nombre del archivo coincide
            if ($search && stripos($item, $search) === false) continue;

            // Verificar límite de resultados
            if ($resultCount >= MAX_SEARCH_RESULTS) {
                $limitReached = true;
                break;
            }

            $extension = strtolower(pathinfo($item, PATHINFO_EXTENSION));
            $fileType = getFileCategory($extension);

            // Aplicar filtro por tipo de archivo
            if ($fileTypeFilter !== 'all' && $fileType !== $fileTypeFilter) {
                continue;
            }

            $files[] = [
                'name' => $item,
                'path' => $fullPath,
                'relative_path' => str_replace($basePath, '', $fullPath),
                'size' => filesize($fullPath),
                'modified' => filemtime($fullPath),
                'extension' => $extension,
                'type' => 'file',
                'category' => $fileType
            ];
            $resultCount++;
        }
    }

    return ['files' => $files, 'folders' => $folders];
}

function exploreDirectory($dir, $search = '', $fileTypeFilter = 'all', $sortBy = 'name', $sortOrder = 'asc') {
    // Si hay búsqueda, usar función recursiva
    if ($search) {
        // Intentar buscar en índice persistente primero
        $indexResult = searchInIndex($search, $fileTypeFilter);

        if ($indexResult !== null) {
            $result = $indexResult;
        } else {
            // Si no hay índice, buscar recursivamente en filesystem
            $resultCount = 0;
            $limitReached = false;
            $result = exploreDirectoryRecursive($dir, $search, $fileTypeFilter, $dir, 0, $resultCount, $limitReached);
            $result['limit_reached'] = $limitReached;
            $result['result_count'] = $resultCount;
        }
    } else {
        // Si no hay búsqueda, solo mostrar contenido del directorio actual
        $files = [];
        $folders = [];

        if (!is_dir($dir) || !is_readable($dir)) return ['files' => [], 'folders' => [], 'limit_reached' => false, 'result_count' => 0];

        $items = @scandir($dir);
        if ($items === false) return ['files' => [], 'folders' => [], 'limit_reached' => false, 'result_count' => 0];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;

            // Excluir archivos ocultos y temporales
            if (isHiddenOrTemporaryFile($item)) continue;

            $fullPath = $dir . DIRECTORY_SEPARATOR . $item;

            if (is_dir($fullPath)) {
                $folders[] = [
                    'name' => $item,
                    'path' => $fullPath,
                    'relative_path' => str_replace(FILES_DIR, '', $fullPath),
                    'type' => 'folder',
                    'size' => 0,
                    'modified' => filemtime($fullPath)
                ];
            } elseif (is_file($fullPath) && is_readable($fullPath)) {
                $extension = strtolower(pathinfo($item, PATHINFO_EXTENSION));
                $fileType = getFileCategory($extension);

                // Aplicar filtro por tipo de archivo
                if ($fileTypeFilter !== 'all' && $fileType !== $fileTypeFilter) {
                    continue;
                }

                $files[] = [
                    'name' => $item,
                    'path' => $fullPath,
                    'relative_path' => str_replace(FILES_DIR, '', $fullPath),
                    'size' => filesize($fullPath),
                    'modified' => filemtime($fullPath),
                    'extension' => $extension,
                    'type' => 'file',
                    'category' => $fileType
                ];
            }
        }

        $result = ['files' => $files, 'folders' => $folders, 'limit_reached' => false, 'result_count' => count($files) + count($folders)];
    }

    // Ordenar archivos y carpetas
    $result['files'] = sortItems($result['files'], $sortBy, $sortOrder);
    $result['folders'] = sortItems($result['folders'], $sortBy, $sortOrder);

    return $result;
}

function sortItems($items, $sortBy, $sortOrder) {
    usort($items, function($a, $b) use ($sortBy, $sortOrder) {
        $result = 0;
        
        switch ($sortBy) {
            case 'name':
                $result = strcasecmp($a['name'], $b['name']);
                break;
            case 'size':
                $result = $a['size'] <=> $b['size'];
                break;
            case 'date':
                $result = $a['modified'] <=> $b['modified'];
                break;
            case 'type':
                if ($a['type'] === 'folder' && $b['type'] === 'file') {
                    $result = -1;
                } elseif ($a['type'] === 'file' && $b['type'] === 'folder') {
                    $result = 1;
                } else {
                    $result = strcasecmp($a['name'], $b['name']);
                }
                break;
        }
        
        return $sortOrder === 'desc' ? -$result : $result;
    });
    
    return $items;
}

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

// Procesar acciones
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $redirect_params = [];
    
    // Mantener parámetros de navegación actuales
    $currentDir = $_POST['current_dir'] ?? $_GET['dir'] ?? FILES_DIR;
    $search = $_POST['current_search'] ?? $_GET['search'] ?? '';
    $viewSize = $_POST['current_size'] ?? $_GET['size'] ?? 'medium';
    $fileTypeFilter = $_POST['current_type'] ?? $_GET['type'] ?? 'all';
    $sortBy = $_POST['current_sort'] ?? $_GET['sort'] ?? 'name';
    $sortOrder = $_POST['current_order'] ?? $_GET['order'] ?? 'asc';
    
    $redirect_params = [
        'dir' => $currentDir,
        'search' => $search,
        'size' => $viewSize,
        'type' => $fileTypeFilter,
        'sort' => $sortBy,
        'order' => $sortOrder
    ];
    
    if ($action === 'request_update' && isset($_FILES['new_file'])) {
        $data = loadData();
        $original_file = $_POST['original_file'];
        $original_file_path = $_POST['original_file_path'] ?? '';
        $requester_name = $_POST['requester_name'] ?? '';
        $requester_email = $_POST['requester_email'] ?? '';
        $document_type = $_POST['document_type'] ?? '';
        $new_file = $_FILES['new_file'];
        $request_id = uniqid();

        if (empty($requester_name)) {
            $_SESSION['error'] = 'Nombre del solicitante requerido';
        } elseif (empty($requester_email)) {
            $_SESSION['error'] = 'Correo del solicitante requerido';
        } elseif (empty($document_type)) {
            $_SESSION['error'] = 'Tipo de documento requerido';
        } elseif ($new_file['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['error'] = 'Error al subir archivo: ' . $new_file['error'];
        } else {
            // Validar extensión
            $original_ext = strtolower(pathinfo($original_file, PATHINFO_EXTENSION));
            $new_ext = strtolower(pathinfo($new_file['name'], PATHINFO_EXTENSION));

            if ($original_ext !== $new_ext) {
                $_SESSION['error'] = "El archivo debe tener la misma extensión (.{$original_ext})";
            } else {
                $temp_filename = $request_id . '_' . basename($new_file['name']);
                $temp_path = REQUESTS_DIR . $temp_filename;

                if (move_uploaded_file($new_file['tmp_name'], $temp_path)) {
                    $request_data = [
                        'id' => $request_id,
                        'type' => 'update',
                        'original_file' => $original_file,
                        'original_file_path' => $original_file_path,
                        'new_file_name' => $new_file['name'],
                        'temp_path' => $temp_path,
                        'requested_by' => 'user',
                        'requester_name' => $requester_name,
                        'requester_email' => $requester_email,
                        'document_type' => $document_type,
                        'requested_at' => date('Y-m-d H:i:s'),
                        'status' => 'pending',
                        'reason' => $_POST['reason'] ?? ''
                    ];
                    $data['requests'][] = $request_data;
                    saveData($data);

                    // Enviar email de notificación de solicitud recibida
                    $mail = new PHPMailer(true);
                    try {
                        $mail->isSMTP();
                        $mail->Host = 'smtp.gmail.com';
                        $mail->Port = 587;
                        $mail->SMTPAuth = true;
                        $mail->SMTPSecure = 'tls';
                        $mail->Username = 'itfamisa@itfamisa.net';
                        $mail->Password = 'rkpo mwwk bhcv iwkw';
                        $mail->setFrom('itfamisa@itfamisa.net', 'Sistema de Gestión Integral');
                        $mail->addAddress($requester_email);
                        $mail->CharSet = 'UTF-8';
                        $mail->Subject = "Solicitud de Actualización Recibida: {$original_file}";
                        $mail->Body = "Estimado {$requester_name},\n\nSu solicitud de actualización del documento '{$original_file}' ha sido recibida y está siendo evaluada.\n\nARCHIVO: {$original_file}\nRUTA: " . str_replace('\\', '/', $original_file_path) . "\n\nEste documento está siendo evaluado y actualizado. La información contenida puede cambiar y no debe considerarse como versión final.\n\nFavor de no utilizar hasta que se emita la versión aprobada.\n\nLe notificaremos cuando la actualización sea aprobada.\n\nAtentamente,\nSistema de Gestión Integral";
                        $mail->isHTML(false);
                        $mail->send();
                    } catch (Exception $e) {
                        error_log("Error enviando email: " . $e->getMessage());
                    }

                    $_SESSION['success'] = 'Solicitud de actualización enviada correctamente';
                } else {
                    $_SESSION['error'] = 'Error al procesar solicitud';
                }
            }
        }
    } elseif ($action === 'request_deletion') {
        $data = loadData();
        $original_file = $_POST['original_file'];
        $original_file_path = $_POST['original_file_path'] ?? '';
        $requester_name = $_POST['requester_name'] ?? '';
        $requester_email = $_POST['requester_email'] ?? '';
        $document_type = $_POST['document_type'] ?? '';
        $request_id = uniqid();

        if (empty($requester_name)) {
            $_SESSION['error'] = 'Nombre del solicitante requerido';
        } elseif (empty($requester_email)) {
            $_SESSION['error'] = 'Correo del solicitante requerido';
        } elseif (empty($document_type)) {
            $_SESSION['error'] = 'Tipo de documento requerido';
        } else {
            $request_data = [
                'id' => $request_id,
                'type' => 'deletion',
                'original_file' => $original_file,
                'original_file_path' => $original_file_path,
                'requested_by' => 'user',
                'requester_name' => $requester_name,
                'requester_email' => $requester_email,
                'document_type' => $document_type,
                'requested_at' => date('Y-m-d H:i:s'),
                'status' => 'pending',
                'reason' => $_POST['reason'] ?? ''
            ];
            $data['requests'][] = $request_data;
            saveData($data);

            // Enviar email de notificación de solicitud recibida
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = 'smtp.office365.com';
                $mail->Port = 587;
                $mail->SMTPAuth = true;
                $mail->SMTPSecure = 'tls';
                $mail->Username = 'sgi@famisa.net';
                $mail->Password = 'T(911408892066uq';
                $mail->setFrom('sgi@famisa.net', 'Sistema de Gestión Integral');
                $mail->addAddress($requester_email);
                $mail->CharSet = 'UTF-8';
                $mail->Subject = "Solicitud de Eliminación Recibida: {$original_file}";
                $mail->Body = "Estimado {$requester_name},\n\nSu solicitud de eliminación del documento '{$original_file}' ha sido recibida y está siendo evaluada.\n\nARCHIVO: {$original_file}\nRUTA: " . str_replace('\\', '/', $original_file_path) . "\n\nLa eliminación está pendiente de aprobación por parte de un administrador.\n\nLe notificaremos cuando la solicitud sea procesada.\n\nAtentamente,\nSistema de Gestión Integral";
                $mail->isHTML(false);
                $mail->send();
            } catch (Exception $e) {
                error_log("Error enviando email: " . $e->getMessage());
            }

            $_SESSION['success'] = 'Solicitud de eliminación enviada correctamente';
        }
    } elseif ($action === 'request_upload' && isset($_FILES['upload_file'])) {
        $data = loadData();
        $target_directory = $_POST['target_directory'] ?? '';
        $requester_name = $_POST['requester_name'] ?? '';
        $requester_email = $_POST['requester_email'] ?? '';
        $document_type = $_POST['document_type'] ?? '';
        $upload_file = $_FILES['upload_file'];
        $request_id = uniqid();

        if (empty($requester_name)) {
            $_SESSION['error'] = 'Nombre del solicitante requerido';
        } elseif (empty($requester_email)) {
            $_SESSION['error'] = 'Correo del solicitante requerido';
        } elseif (empty($document_type)) {
            $_SESSION['error'] = 'Tipo de documento requerido';
        } elseif ($upload_file['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['error'] = 'Error al subir archivo: ' . $upload_file['error'];
        } else {
            // Validar que el directorio de destino esté dentro de FILES_DIR
            $target_path = realpath($target_directory);
            if (!$target_path || strpos($target_path, realpath(FILES_DIR)) !== 0) {
                $_SESSION['error'] = 'Directorio de destino no válido';
            } else {
                $temp_filename = $request_id . '_' . basename($upload_file['name']);
                $temp_path = REQUESTS_DIR . $temp_filename;

                if (move_uploaded_file($upload_file['tmp_name'], $temp_path)) {
                    $request_data = [
                        'id' => $request_id,
                        'type' => 'upload',
                        'new_file_name' => $upload_file['name'],
                        'temp_path' => $temp_path,
                        'target_directory' => $target_directory,
                        'target_relative_path' => str_replace(FILES_DIR, '', $target_directory),
                        'requested_by' => 'user',
                        'requester_name' => $requester_name,
                        'requester_email' => $requester_email,
                        'document_type' => $document_type,
                        'requested_at' => date('Y-m-d H:i:s'),
                        'status' => 'pending',
                        'reason' => $_POST['reason'] ?? ''
                    ];
                    $data['requests'][] = $request_data;
                    saveData($data);

                    // Enviar email de notificación de solicitud recibida
                    $mail = new PHPMailer(true);
                    try {
                        $mail->isSMTP();
                        $mail->Host = 'smtp.gmail.com';
                        $mail->Port = 587;
                        $mail->SMTPAuth = true;
                        $mail->SMTPSecure = 'tls';
                        $mail->Username = 'itfamisa@itfamisa.net';
                        $mail->Password = 'rkpo mwwk bhcv iwkw';
                        $mail->setFrom('itfamisa@itfamisa.net', 'Sistema de Gestión Integral');
                        $mail->addAddress($requester_email);
                        $mail->CharSet = 'UTF-8';
                        $mail->Subject = "Solicitud de Subida Recibida: {$upload_file['name']}";
                        $mail->Body = "Estimado {$requester_name},\n\nSu solicitud de subida del documento '{$upload_file['name']}' ha sido recibida y está siendo evaluada.\n\nARCHIVO: {$upload_file['name']}\nCARPETA DE DESTINO: " . str_replace('\\', '/', $target_directory) . "\n\nEste documento está siendo evaluado. La información contenida puede cambiar y no debe considerarse como versión final.\n\nFavor de no utilizar hasta que se emita la versión aprobada.\n\nLe notificaremos cuando la subida sea aprobada.\n\nAtentamente,\nSistema de Gestión Integral";
                        $mail->isHTML(false);
                        $mail->send();
                    } catch (Exception $e) {
                        error_log("Error enviando email: " . $e->getMessage());
                    }

                    $_SESSION['success'] = 'Solicitud de subida de archivo enviada correctamente';
                } else {
                    $_SESSION['error'] = 'Error al procesar solicitud';
                }
            }
        }
    }
    
    // Redirigir usando POST-Redirect-GET
    $redirect_url = $_SERVER['PHP_SELF'] . '?' . http_build_query(array_filter($redirect_params));
    header('Location: ' . $redirect_url);
    exit;
}

// Obtener mensajes de sesión y limpiarlos
$success = '';
$error = '';
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}
if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}

// Navegación y filtros
$currentDir = $_GET['dir'] ?? FILES_DIR;
$search = trim(strtolower($_GET['search'] ?? '')); // Limpiar espacios y convertir a minúsculas
$viewSize = $_GET['size'] ?? 'medium';
$fileTypeFilter = $_GET['type'] ?? 'all';
$sortBy = $_GET['sort'] ?? 'name';
$sortOrder = $_GET['order'] ?? 'asc';

// Normalizar ruta
$currentDir = realpath($currentDir);
if (!$currentDir || strpos($currentDir, realpath(FILES_DIR)) !== 0) {
    $currentDir = FILES_DIR;
}

$data = loadData();
$contents = exploreDirectory($currentDir, $search, $fileTypeFilter, $sortBy, $sortOrder);

// Funciones auxiliares para iconos y tipos
function getFileIcon($extension) {
    $svgPath = 'svg/';
    $icons = [
        // Documentos Word
        'doc' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'word-svgrepo-com.svg" alt="Word" style="width: 60px; height: 60px; filter: brightness(0.8);"></div>',
        'docx' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'word-svgrepo-com.svg" alt="Word" style="width: 60px; height: 60px; filter: brightness(0.8);"></div>',
        'odt' => '<i class="fas fa-file-word" style="color: #2B7FD4;"></i>',
        'rtf' => '<i class="fas fa-file-word" style="color: #2B7FD4;"></i>',

        // Hojas de cálculo Excel
        'xls' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'Microsoft_Office_Excel_(2019–2025).svg" alt="Excel" style="width: 60px; height: 60px;"></div>',
        'xlsx' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'Microsoft_Office_Excel_(2019–2025).svg" alt="Excel" style="width: 60px; height: 60px;"></div>',
        'ods' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'Microsoft_Office_Excel_(2019–2025).svg" alt="Excel" style="width: 60px; height: 60px;"></div>',
        'csv' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'Microsoft_Office_Excel_(2019–2025).svg" alt="Excel" style="width: 60px; height: 60px;"></div>',
        'tsv' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'Microsoft_Office_Excel_(2019–2025).svg" alt="Excel" style="width: 60px; height: 60px;"></div>',

        // Presentaciones PowerPoint
        'ppt' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'powerpoint-svgrepo-com.svg" alt="PowerPoint" style="width: 60px; height: 60px;"></div>',
        'pptx' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'powerpoint-svgrepo-com.svg" alt="PowerPoint" style="width: 60px; height: 60px;"></div>',
        'odp' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'powerpoint-svgrepo-com.svg" alt="PowerPoint" style="width: 60px; height: 60px;"></div>',

        // PDF
        'pdf' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'pdf-file-svgrepo-com.svg" alt="PDF" style="width: 60px; height: 60px;"></div>',

        // Texto
        'txt' => '<i class="fas fa-file-text" style="color: #666;"></i>',

        // Imágenes
        'jpg' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'image-svgrepo-com (1).svg" alt="Image" style="width: 60px; height: 60px;"></div>',
        'jpeg' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'image-svgrepo-com (1).svg" alt="Image" style="width: 60px; height: 60px;"></div>',
        'png' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'image-svgrepo-com (1).svg" alt="Image" style="width: 60px; height: 60px;"></div>',
        'gif' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'image-svgrepo-com (1).svg" alt="Image" style="width: 60px; height: 60px;"></div>',
        'bmp' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'image-svgrepo-com (1).svg" alt="Image" style="width: 60px; height: 60px;"></div>',
        'svg' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'image-svgrepo-com (1).svg" alt="Image" style="width: 60px; height: 60px;"></div>',
        'webp' => '<div style="display: flex; align-items: center; justify-content: center; width: 100%; height: 100%;"><img src="' . $svgPath . 'image-svgrepo-com (1).svg" alt="Image" style="width: 60px; height: 60px;"></div>',

        // Archivos comprimidos
        'zip' => '<i class="fas fa-file-zipper" style="color: #9C27B0;"></i>',
        'rar' => '<i class="fas fa-file-zipper" style="color: #9C27B0;"></i>',
        '7z' => '<i class="fas fa-file-zipper" style="color: #9C27B0;"></i>',
        'tar' => '<i class="fas fa-file-zipper" style="color: #9C27B0;"></i>',
        'gz' => '<i class="fas fa-file-zipper" style="color: #9C27B0;"></i>',

        // Videos
        'mp4' => '<i class="fas fa-file-video" style="color: #E91E63;"></i>',
        'avi' => '<i class="fas fa-file-video" style="color: #E91E63;"></i>',
        'mov' => '<i class="fas fa-file-video" style="color: #E91E63;"></i>',
        'mkv' => '<i class="fas fa-file-video" style="color: #E91E63;"></i>',
        'flv' => '<i class="fas fa-file-video" style="color: #E91E63;"></i>',
        'wmv' => '<i class="fas fa-file-video" style="color: #E91E63;"></i>',
        'webm' => '<i class="fas fa-file-video" style="color: #E91E63;"></i>',

        // Audio
        'mp3' => '<i class="fas fa-file-audio" style="color: #00BCD4;"></i>',
        'wav' => '<i class="fas fa-file-audio" style="color: #00BCD4;"></i>',
        'flac' => '<i class="fas fa-file-audio" style="color: #00BCD4;"></i>',
        'aac' => '<i class="fas fa-file-audio" style="color: #00BCD4;"></i>',
        'ogg' => '<i class="fas fa-file-audio" style="color: #00BCD4;"></i>',
        'm4a' => '<i class="fas fa-file-audio" style="color: #00BCD4;"></i>',

        // Código
        'php' => '<i class="fas fa-file-code" style="color: #777BB4;"></i>',
        'js' => '<i class="fas fa-file-code" style="color: #F7DF1E;"></i>',
        'html' => '<i class="fas fa-file-code" style="color: #E34C26;"></i>',
        'css' => '<i class="fas fa-file-code" style="color: #1572B6;"></i>',
        'py' => '<i class="fas fa-file-code" style="color: #3776AB;"></i>',
        'java' => '<i class="fas fa-file-code" style="color: #007396;"></i>',
        'sql' => '<i class="fas fa-file-code" style="color: #336791;"></i>',
        'json' => '<i class="fas fa-file-code" style="color: #000;"></i>'
    ];
    return $icons[$extension] ?? '<i class="fas fa-file" style="color: #999;"></i>';
}

function getFileType($extension) {
    $types = [
        'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image',
        'pdf' => 'document', 'doc' => 'document', 'docx' => 'document', 'xls' => 'document', 'xlsx' => 'document',
        'zip' => 'archive', 'rar' => 'archive',
        'mp4' => 'video', 'avi' => 'video', 'mov' => 'video',
        'mp3' => 'audio', 'wav' => 'audio'
    ];
    return $types[$extension] ?? 'file';
}

function formatFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    } else {
        return $bytes . ' bytes';
    }
}

function buildQueryString($params) {
    global $currentDir, $search, $viewSize, $fileTypeFilter, $sortBy, $sortOrder;
    
    $defaults = [
        'dir' => $currentDir,
        'search' => $search,
        'size' => $viewSize,
        'type' => $fileTypeFilter,
        'sort' => $sortBy,
        'order' => $sortOrder
    ];
    
    return http_build_query(array_merge($defaults, $params));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explorador de Archivos</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root {
            --primary-500: #dc3545;
            --primary-600: #c82333;
            --primary-700: #bd2130;
            --gray-50: #f8f9fa;
            --gray-100: #f1f3f4;
            --gray-200: #e9ecef;
            --gray-300: #dee2e6;
            --gray-400: #ced4da;
            --gray-500: #adb5bd;
            --gray-600: #6c757d;
            --gray-700: #495057;
            --gray-800: #343a40;
            --gray-900: #212529;
            --white: #ffffff;
            --success-500: #28a745;
            --warning-500: #ffc107;
            
            --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
            --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
            
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.5rem;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, var(--gray-50) 0%, var(--gray-100) 100%);
            color: var(--gray-900);
            line-height: 1.6;
            min-height: 100vh;
            font-feature-settings: "cv02", "cv03", "cv04", "cv11";
        }

        .app-container {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Header */
        .app-header {
            background: linear-gradient(135deg, var(--gray-900) 0%, var(--gray-800) 50%, var(--primary-700) 100%);
            padding: 1.5rem 2rem;
            box-shadow: var(--shadow-lg);
            position: relative;
            overflow: hidden;
        }

        .app-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, transparent 0%, rgba(220, 53, 69, 0.1) 50%, transparent 100%);
            opacity: 0.6;
        }

        .header-content {
            position: relative;
            z-index: 1;
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1400px;
            margin: 0 auto;
        }

        .header-title {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            color: var(--white);
        }

        .app-logo {
            height: 60px;
            width: auto;
            max-width: 200px;
            border-radius: var(--radius-lg);
            background: var(--white);
            padding: 0.75rem;
            box-shadow: var(--shadow-md);
            border: 2px solid var(--primary-500);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .app-logo img {
            height: 100%;
            width: auto;
            object-fit: contain;
            max-width: 100%;
        }

        .header-title h1 {
            font-size: 1.875rem;
            font-weight: 700;
            letter-spacing: -0.025em;
        }

        .header-actions {
            display: flex;
            gap: 0.75rem;
        }

        /* Main content */
        .main-content {
            flex: 1;
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
            width: 100%;
        }

        /* Toolbar */
        .toolbar {
            background: var(--white);
            border-radius: var(--radius-xl);
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--gray-200);
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .toolbar-row {
            display: flex;
            gap: 2rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .breadcrumb {
            flex: 1;
            min-width: 300px;
        }

        .breadcrumb-list {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
        }

        .breadcrumb-link {
            color: var(--gray-600);
            text-decoration: none;
            padding: 0.5rem 0.75rem;
            border-radius: var(--radius-md);
            transition: all 0.2s ease;
            background: var(--gray-50);
        }

        .breadcrumb-link:hover {
            background: rgba(220, 53, 69, 0.1);
            color: var(--primary-600);
        }

        .search-section {
            display: flex;
            gap: 0.75rem;
            align-items: center;
        }

        .search-wrapper {
            position: relative;
        }

        .search-input {
            padding: 0.75rem 1rem 0.75rem 2.5rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-lg);
            font-size: 0.875rem;
            min-width: 280px;
            background: var(--white);
            transition: all 0.2s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-500);
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1);
        }

        .search-input.searching {
            background: linear-gradient(135deg, var(--gray-50) 0%, var(--white) 100%);
            border-color: var(--primary-500);
        }

        .search-icon {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-400);
            pointer-events: none;
            transition: all 0.3s ease;
        }

        .search-icon.searching {
            color: var(--primary-500);
            animation: pulse 1.5s ease-in-out infinite;
        }

        .search-loading {
            position: absolute;
            right: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--primary-500);
            font-size: 0.75rem;
            font-weight: 600;
        }

        .spinner {
            width: 16px;
            height: 16px;
            border: 2px solid var(--gray-200);
            border-top: 2px solid var(--primary-500);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        .content-grid.searching {
            opacity: 0.6;
            transition: opacity 0.3s ease;
        }

        .search-progress-bar {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 3px;
            background: var(--primary-500);
            border-radius: 0 0 var(--radius-lg) var(--radius-lg);
            transform-origin: left;
            transform: scaleX(0);
            animation: progressBar 2s ease-in-out infinite;
        }

        @keyframes progressBar {
            0% { transform: scaleX(0); }
            50% { transform: scaleX(0.7); }
            100% { transform: scaleX(1); }
        }

        .view-controls {
            display: flex;
            gap: 0.25rem;
            background: var(--gray-100);
            padding: 0.25rem;
            border-radius: var(--radius-lg);
        }

        .view-btn {
            padding: 0.5rem 0.75rem;
            border: none;
            background: transparent;
            border-radius: var(--radius-md);
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--gray-600);
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
        }

        .view-btn.active {
            background: var(--white);
            color: var(--primary-600);
            box-shadow: var(--shadow-sm);
        }

        /* Filters and sorting */
        .filters-section {
            display: flex;
            gap: 1rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .filter-group {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .filter-label {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--gray-700);
        }

        .filter-select {
            padding: 0.5rem 0.75rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-md);
            font-size: 0.875rem;
            background: var(--white);
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .filter-select:focus {
            outline: none;
            border-color: var(--primary-500);
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1);
        }

        .sort-controls {
            display: flex;
            gap: 0.25rem;
            background: var(--gray-100);
            padding: 0.25rem;
            border-radius: var(--radius-md);
        }

        .sort-btn {
            padding: 0.5rem 0.75rem;
            border: none;
            background: transparent;
            border-radius: var(--radius-sm);
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--gray-600);
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .sort-btn.active {
            background: var(--white);
            color: var(--primary-600);
            box-shadow: var(--shadow-sm);
        }

        /* Content area */
        .content-area {
            background: var(--white);
            border-radius: var(--radius-2xl);
            box-shadow: var(--shadow-md);
            border: 1px solid var(--gray-200);
            overflow: hidden;
        }

        .content-header {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--gray-200);
            background: linear-gradient(135deg, var(--gray-50) 0%, var(--white) 100%);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .content-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--gray-900);
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .stats-info {
            display: flex;
            gap: 1rem;
            font-size: 0.875rem;
            color: var(--gray-600);
        }

        .content-grid {
            padding: 2rem;
            display: grid;
            gap: 1.5rem;
        }

        .content-grid.small {
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
        }

        .content-grid.medium {
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        }

        .content-grid.large {
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
        }

        /* File items */
        .file-item {
            background: var(--white);
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-xl);
            padding: 1.5rem;
            text-decoration: none;
            color: inherit;
            display: block;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .file-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, transparent 0%, rgba(220, 53, 69, 0.05) 100%);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .file-item:hover {
            border-color: var(--primary-500);
            transform: translateY(-4px) scale(1.02);
            box-shadow: var(--shadow-xl);
        }

        .file-item:hover::before {
            opacity: 1;
        }

        .file-item.folder {
            background: linear-gradient(135deg, var(--primary-500) 0%, var(--primary-700) 100%);
            color: var(--white);
            border-color: var(--primary-500);
        }

        .file-item.folder::before {
            background: linear-gradient(135deg, transparent 0%, rgba(255, 255, 255, 0.1) 100%);
        }

        .file-icon {
            font-size: 2.5rem;
            margin-bottom: 1rem;
            display: block;
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .file-name {
            font-weight: 600;
            margin-bottom: 0.75rem;
            word-break: break-word;
            font-size: 0.95rem;
            position: relative;
            z-index: 1;
            text-align: center;
        }

        .file-meta {
            font-size: 0.8rem;
            color: var(--gray-500);
            margin-bottom: 1rem;
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .file-item.folder .file-meta {
            color: rgba(255, 255, 255, 0.9);
        }

        .file-actions {
            display: flex;
            gap: 0.5rem;
            justify-content: center;
            position: relative;
            z-index: 1;
            flex-wrap: wrap;
            margin-top: 0.75rem;
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.25rem;
            border: none;
            border-radius: var(--radius-lg);
            font-size: 0.875rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s ease;
            font-family: inherit;
            white-space: nowrap;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-500) 0%, var(--primary-600) 100%);
            color: var(--white);
            box-shadow: var(--shadow-sm);
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: var(--shadow-md);
        }

        .btn-secondary {
            background: var(--gray-100);
            color: var(--gray-700);
        }

        .btn-secondary:hover {
            background: var(--gray-200);
        }

        .btn-success {
            background: linear-gradient(135deg, var(--success-500) 0%, #059669 100%);
            color: var(--white);
        }

        .btn-danger {
            background: linear-gradient(135deg, #dc3545 0%, #bd2130 100%);
            color: var(--white);
        }

        .btn-sm {
            padding: 0.5rem 0.7rem;
            font-size: 0.775rem;
            flex: 1;
            min-width: 85px;
        }

        .btn i {
            margin-right: 0.4rem;
        }

        .alert i {
            margin-right: 0.5rem;
            font-size: 1.1em;
        }

        .search-icon {
            font-size: 1.2em;
        }

        .sort-btn i {
            margin-right: 0.4rem;
        }

        .clear-filters i {
            margin-right: 0.4rem;
        }

        .content-title i {
            margin-right: 0.5rem;
            font-size: 1.2em;
        }

        .file-icon i {
            font-size: 2em;
        }

        /* Alerts */
        .alert {
            padding: 1rem 1.25rem;
            margin-bottom: 2rem;
            border-radius: var(--radius-lg);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            border-left: 4px solid;
        }

        .alert-success {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
            color: #065f46;
            border-left-color: var(--success-500);
        }

        .alert-error {
            background: linear-gradient(135deg, #fef2f2 0%, #fecaca 100%);
            color: #991b1b;
            border-left-color: var(--primary-500);
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(8px);
            z-index: 50;
            overflow-y: auto;
            padding: 1rem;
        }

        .modal-content {
            background: var(--white);
            margin: 2rem auto;
            padding: 2rem;
            border-radius: var(--radius-2xl);
            width: 100%;
            max-width: 600px;
            position: relative;
            box-shadow: var(--shadow-xl);
            max-height: calc(100vh - 4rem);
            overflow-y: auto;
            animation: modalSlideIn 0.3s ease-out;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .modal-close {
            position: absolute;
            right: 1.5rem;
            top: 1.5rem;
            background: var(--gray-100);
            border: none;
            border-radius: var(--radius-md);
            width: 2rem;
            height: 2rem;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: var(--gray-500);
            transition: all 0.2s ease;
        }

        .modal-close:hover {
            background: var(--gray-200);
            color: var(--gray-700);
        }

        /* Form styling */
        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--gray-700);
            font-size: 0.875rem;
        }

        .form-input, .form-textarea {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-lg);
            font-size: 0.875rem;
            font-family: inherit;
            transition: all 0.2s ease;
            background: var(--white);
        }

        .form-input:focus, .form-textarea:focus {
            outline: none;
            border-color: var(--primary-500);
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1);
        }

        .form-input[readonly] {
            background: var(--gray-50);
            color: var(--gray-600);
        }

        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--gray-200);
        }

        /* Empty state */
        .empty-state {
            grid-column: 1 / -1;
            text-align: center;
            padding: 4rem 2rem;
            color: var(--gray-500);
        }

        .empty-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-title {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--gray-700);
        }

        /* File type styling */
        .file-item[data-type="image"] {
            border-color: rgba(220, 53, 69, 0.3);
        }

        .file-item[data-type="document"] {
            border-color: rgba(40, 167, 69, 0.3);
        }

        .file-item[data-type="archive"] {
            border-color: rgba(255, 193, 7, 0.3);
        }

        .file-item[data-type="video"] {
            border-color: rgba(220, 53, 69, 0.5);
        }

        .file-item[data-type="audio"] {
            border-color: rgba(108, 117, 125, 0.3);
        }

        .file-item[data-type="code"] {
            border-color: rgba(13, 110, 253, 0.3);
        }

        /* Filter badges */
        .filter-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.25rem 0.75rem;
            background: rgba(220, 53, 69, 0.1);
            color: var(--primary-600);
            border-radius: var(--radius-md);
            font-size: 0.75rem;
            font-weight: 600;
        }

        .clear-filters {
            background: var(--gray-100);
            color: var(--gray-600);
            padding: 0.5rem 0.75rem;
            border: none;
            border-radius: var(--radius-md);
            font-size: 0.75rem;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .clear-filters:hover {
            background: var(--gray-200);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }

            .toolbar {
                padding: 1rem;
                gap: 1rem;
            }

            .toolbar-row {
                flex-direction: column;
                gap: 1rem;
                align-items: stretch;
            }

            .breadcrumb {
                min-width: auto;
            }

            .search-section {
                flex-direction: column;
                align-items: stretch;
            }

            .search-input {
                min-width: auto;
            }

            .filters-section {
                flex-direction: column;
                align-items: stretch;
                gap: 0.75rem;
            }

            .filter-group {
                justify-content: space-between;
            }

            .header-content {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }

            .header-title {
                flex-direction: column;
                gap: 1rem;
            }

            .app-logo {
                max-width: 150px;
                height: 45px;
            }

            .content-grid {
                padding: 1rem;
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)) !important;
            }

            .file-actions {
                flex-direction: column;
                gap: 0.25rem;
            }

            .content-header {
                flex-direction: column;
                gap: 1rem;
                align-items: stretch;
            }

            .stats-info {
                justify-content: center;
                flex-wrap: wrap;
                gap: 0.5rem;
            }

            /* Modal responsive */
            .modal {
                padding: 0.5rem;
            }

            .modal-content {
                margin: 1rem auto;
                padding: 1.5rem;
                max-height: calc(100vh - 2rem);
                width: 100%;
            }

            .modal-title {
                font-size: 1.25rem;
                margin-bottom: 1.5rem;
            }

            .form-actions {
                flex-direction: column;
                gap: 0.75rem;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Header -->
        <header class="app-header">
            <div class="header-content">
                <div class="header-title">
                    <div class="app-logo">
                        <img src="data//logo1.png" alt="Logo" />
                    </div>
                    <div>
                        <h1><i class="bi bi-folder2-open" style="margin-right: 0.5rem;"></i>Sistema de Gesion Integral</h1>
                    </div>
                </div>
                <div class="header-actions">
                    <a href="admin.php" class="btn btn-secondary">
                        <i class="bi bi-gear"></i>
                        Panel Admin
                    </a>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Alerts -->
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="bi bi-check-circle"></i>
                    <span><?php echo htmlspecialchars($success); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="bi bi-x-circle"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <!-- Toolbar -->
            <div class="toolbar">
                <!-- First Row: Breadcrumb and Upload -->
                <div class="toolbar-row">
                    <div class="breadcrumb">
                        <nav class="breadcrumb-list">
                            <i class="bi bi-folder" style="margin-right: 0.5rem;"></i>
                            <a href="?<?php echo buildQueryString(['dir' => FILES_DIR]); ?>" class="breadcrumb-link">D:</a>
                            <?php
                            $pathParts = explode(DIRECTORY_SEPARATOR, str_replace(FILES_DIR, '', $currentDir));
                            $buildPath = FILES_DIR;
                            
                            foreach ($pathParts as $part) {
                                if ($part) {
                                    $buildPath .= DIRECTORY_SEPARATOR . $part;
                                    echo ' / <a href="?' . buildQueryString(['dir' => $buildPath]) . '" class="breadcrumb-link">' . htmlspecialchars($part) . '</a>';
                                }
                            }
                            ?>
                        </nav>
                    </div>

                    <button class="btn btn-success" onclick="requestUpload('<?php echo str_replace('\\', '\\\\', htmlspecialchars($currentDir)); ?>')" title="Solicitar subir archivo">
                        <i class="bi bi-upload"></i>
                        Subir Archivo
                    </button>
                </div>

                <!-- Second Row: Search and View Controls -->
                <div class="toolbar-row">
                    <div class="search-section">
                        <form method="GET" class="search-wrapper" id="searchForm">
                            <i class="bi bi-search search-icon" id="searchIcon"></i>
                            <input type="hidden" name="dir" value="<?php echo htmlspecialchars($currentDir); ?>">
                            <input type="hidden" name="size" value="<?php echo htmlspecialchars($viewSize); ?>">
                            <input type="hidden" name="type" value="<?php echo htmlspecialchars($fileTypeFilter); ?>">
                            <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sortBy); ?>">
                            <input type="hidden" name="order" value="<?php echo htmlspecialchars($sortOrder); ?>">
                            <input type="text" name="search" class="search-input" id="searchInput" placeholder="Buscar en todas las carpetas..." value="<?php echo htmlspecialchars($search); ?>">
                            <button type="submit" style="display: none;"></button>
                            <div class="search-loading" id="searchLoading" style="display: none;">
                                <div class="spinner"></div>
                                <span>Buscando...</span>
                            </div>
                        </form>
                    </div>
                    
                    <div class="view-controls">
                        <a href="?<?php echo buildQueryString(['size' => 'small']); ?>" 
                           class="view-btn <?php echo $viewSize === 'small' ? 'active' : ''; ?>">S</a>
                        <a href="?<?php echo buildQueryString(['size' => 'medium']); ?>" 
                           class="view-btn <?php echo $viewSize === 'medium' ? 'active' : ''; ?>">M</a>
                        <a href="?<?php echo buildQueryString(['size' => 'large']); ?>" 
                           class="view-btn <?php echo $viewSize === 'large' ? 'active' : ''; ?>">L</a>
                    </div>
                </div>

                <!-- Third Row: Filters and Sorting -->
                <div class="filters-section">
                    <div class="filter-group">
                        <label class="filter-label">📁 Tipo:</label>
                        <select class="filter-select" onchange="changeFilter('type', this.value)">
                            <option value="all" <?php echo $fileTypeFilter === 'all' ? 'selected' : ''; ?>>Todos</option>
                            <option value="image" <?php echo $fileTypeFilter === 'image' ? 'selected' : ''; ?>>🖼 Imágenes</option>
                            <option value="document" <?php echo $fileTypeFilter === 'document' ? 'selected' : ''; ?>>📋 Documentos</option>
                            <option value="video" <?php echo $fileTypeFilter === 'video' ? 'selected' : ''; ?>>🎬 Videos</option>
                            <option value="audio" <?php echo $fileTypeFilter === 'audio' ? 'selected' : ''; ?>>🎵 Audio</option>
                            <option value="archive" <?php echo $fileTypeFilter === 'archive' ? 'selected' : ''; ?>>📦 Archivos</option>
                            <option value="code" <?php echo $fileTypeFilter === 'code' ? 'selected' : ''; ?>>💻 Código</option>
                            <option value="other" <?php echo $fileTypeFilter === 'other' ? 'selected' : ''; ?>>📄 Otros</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label class="filter-label"><i class="bi bi-sort-down"></i> Ordenar:</label>
                        <div class="sort-controls">
                            <a href="?<?php echo buildQueryString(['sort' => 'name', 'order' => $sortBy === 'name' && $sortOrder === 'asc' ? 'desc' : 'asc']); ?>"
                               class="sort-btn <?php echo $sortBy === 'name' ? 'active' : ''; ?>">
                                <i class="bi bi-type"></i> Nombre
                                <?php if ($sortBy === 'name'): ?>
                                    <i class="bi <?php echo $sortOrder === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down'; ?>"></i>
                                <?php endif; ?>
                            </a>
                            <a href="?<?php echo buildQueryString(['sort' => 'size', 'order' => $sortBy === 'size' && $sortOrder === 'asc' ? 'desc' : 'asc']); ?>"
                               class="sort-btn <?php echo $sortBy === 'size' ? 'active' : ''; ?>">
                                <i class="bi bi-diagram-3"></i> Tamaño
                                <?php if ($sortBy === 'size'): ?>
                                    <i class="bi <?php echo $sortOrder === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down'; ?>"></i>
                                <?php endif; ?>
                            </a>
                            <a href="?<?php echo buildQueryString(['sort' => 'date', 'order' => $sortBy === 'date' && $sortOrder === 'asc' ? 'desc' : 'asc']); ?>"
                               class="sort-btn <?php echo $sortBy === 'date' ? 'active' : ''; ?>">
                                <i class="bi bi-calendar"></i> Fecha
                                <?php if ($sortBy === 'date'): ?>
                                    <i class="bi <?php echo $sortOrder === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down'; ?>"></i>
                                <?php endif; ?>
                            </a>
                            <a href="?<?php echo buildQueryString(['sort' => 'type', 'order' => $sortBy === 'type' && $sortOrder === 'asc' ? 'desc' : 'asc']); ?>"
                               class="sort-btn <?php echo $sortBy === 'type' ? 'active' : ''; ?>">
                                <i class="bi bi-tags"></i> Tipo
                                <?php if ($sortBy === 'type'): ?>
                                    <i class="bi <?php echo $sortOrder === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down'; ?>"></i>
                                <?php endif; ?>
                            </a>
                        </div>
                    </div>

                    <?php if ($search || $fileTypeFilter !== 'all' || $sortBy !== 'name' || $sortOrder !== 'asc'): ?>
                        <a href="?<?php echo buildQueryString(['search' => '', 'type' => 'all', 'sort' => 'name', 'order' => 'asc']); ?>"
                           class="clear-filters">
                            <i class="bi bi-x-circle"></i> Limpiar filtros
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Active filters display -->
                <?php if ($search || $fileTypeFilter !== 'all'): ?>
                    <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                        <span style="font-size: 0.875rem; color: var(--gray-600);">Filtros activos:</span>
                        <?php if ($search): ?>
                            <div class="filter-badge">
                                <i class="bi bi-search"></i> "<?php echo htmlspecialchars($search); ?>"
                                <a href="?<?php echo buildQueryString(['search' => '']); ?>" style="color: inherit; text-decoration: none;"><i class="bi bi-x-lg"></i></a>
                            </div>
                        <?php endif; ?>
                        <?php if ($fileTypeFilter !== 'all'): ?>
                            <div class="filter-badge">
                                <i class="bi bi-funnel"></i> <?php echo ucfirst($fileTypeFilter); ?>
                                <a href="?<?php echo buildQueryString(['type' => 'all']); ?>" style="color: inherit; text-decoration: none;"><i class="bi bi-x-lg"></i></a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Content Area -->
            <div class="content-area">
                <div class="content-header">
                    <h2 class="content-title">
                        <i class="bi bi-folder"></i>
                        <?php echo $search ? 'Resultados de búsqueda' : 'Contenido de la carpeta'; ?>
                        <?php if ($search): ?>
                            <span style="color: var(--primary-500);">"<?php echo htmlspecialchars($search); ?>"</span>
                        <?php endif; ?>
                    </h2>
                    <div class="stats-info">
                        <span><strong><?php echo count($contents['folders']); ?></strong> carpetas</span>
                        <span><strong><?php echo count($contents['files']); ?></strong> archivos</span>
                        <?php if ($fileTypeFilter !== 'all'): ?>
                            <span>Tipo: <strong><?php echo ucfirst($fileTypeFilter); ?></strong></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="content-grid <?php echo $viewSize; ?>">
                    <?php if ($currentDir !== FILES_DIR): ?>
                        <a href="javascript:history.back()" class="file-item folder flex flex-col items-center justify-center group relative overflow-hidden">
                          <div class="bg-white text-black rounded-xl p-3 flex items-center justify-center w-16 h-16 group-hover:w-full group-hover:rounded-2xl transition-all duration-500 z-10 flex-shrink-0">
                            <svg
                              xmlns="http://www.w3.org/2000/svg"
                              viewBox="0 0 1024 1024"
                              height="32px"
                              width="32px"
                            >
                              <path
                                d="M224 480h640a32 32 0 1 1 0 64H224a32 32 0 0 1 0-64z"
                                fill="currentColor"
                              ></path>
                              <path
                                d="m237.248 512 265.408 265.344a32 32 0 0 1-45.312 45.312l-288-288a32 32 0 0 1 0-45.312l288-288a32 32 0 1 1 45.312 45.312L237.248 512z"
                                fill="currentColor"
                              ></path>
                            </svg>
                          </div>
                          <p class="text-white text-lg font-semibold mt-3 group-hover:hidden">Volver</p>
                        </a>
                    <?php endif; ?>

                    <?php foreach ($contents['folders'] as $folder):
                        $folderIconData = getFolderIcon($folder['name'], $folderIconConfig);
                    ?>
                        <a href="?<?php echo buildQueryString(['dir' => $folder['path']]); ?>" class="file-item folder" style="--folder-color: <?php echo $folderIconData['color']; ?>;">
                            <div class="file-icon" style="background: <?php echo $folderIconData['color']; ?>; color: white; width: 50px; height: 50px; border-radius: 8px; display: flex; align-items: center; justify-content: center; margin: 0 auto 0.5rem;">
                                <i class="fas <?php echo $folderIconData['icon']; ?>" style="font-size: 1.5rem;"></i>
                            </div>
                            <div class="file-name"><?php echo htmlspecialchars($folderIconData['name']); ?></div>
                            <div class="file-meta">
                                <?php if ($folderIconData['description']): ?>
                                    <?php echo htmlspecialchars($folderIconData['description']); ?><br>
                                <?php else: ?>
                                    Carpeta<br>
                                <?php endif; ?>
                                <?php echo date('Y-m-d H:i:s', $folder['modified']); ?>
                            </div>
                        </a>
                    <?php endforeach; ?>

                    <?php foreach ($contents['files'] as $file): ?>
                        <div class="file-item" data-type="<?php echo getFileType($file['extension']); ?>" data-file-path="<?php echo urlencode($file['relative_path']); ?>" data-file-ext="<?php echo strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)); ?>">
                            <div class="file-icon"><?php echo getFileIcon($file['extension']); ?></div>
                            <div class="file-name"><?php echo htmlspecialchars($file['name']); ?></div>
                            <div class="file-meta">
                                <?php echo formatFileSize($file['size']); ?><br>
                                <?php echo date('Y-m-d H:i:s', $file['modified']); ?>
                            </div>
                            <div class="file-actions">
                                <button class="btn btn-primary btn-sm"
                                        onclick="requestUpdate('<?php echo htmlspecialchars($file['name']); ?>', '<?php echo str_replace('\\', '\\\\', htmlspecialchars($file['path'])); ?>')"
                                        title="Solicitar cambio o actualización del archivo">
                                    <i class="bi bi-arrow-repeat"></i><span>Cambio</span>
                                </button>
                                <button class="btn btn-danger btn-sm"
                                        onclick="requestDeletion('<?php echo htmlspecialchars($file['name']); ?>', '<?php echo str_replace('\\', '\\\\', htmlspecialchars($file['path'])); ?>')"
                                        title="Solicitar eliminación del archivo">
                                    <i class="bi bi-trash"></i><span>Eliminar</span>
                                </button>
                                <?php
                                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                                    $viewableExtensions = ['pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'rtf', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
                                    if (in_array($ext, $viewableExtensions)):
                                ?>
                                <a href="view.php?file=<?php echo urlencode($file['relative_path']); ?>"
                                   class="btn btn-info btn-sm"
                                   title="Ver archivo en el visor"
                                   target="_blank">
                                    <i class="bi bi-eye"></i><span>Ver</span>
                                </a>
                                <?php endif; ?>
                                <a href="download.php?file=<?php echo urlencode($file['relative_path']); ?>"
                                   class="btn btn-secondary btn-sm"
                                   title="Descargar archivo a tu equipo">
                                    <i class="bi bi-download"></i><span>Descargar</span>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (!empty($search) && !empty($contents['limit_reached'])): ?>
                        <div class="search-limit-warning" style="grid-column: 1/-1; padding: 20px; background: linear-gradient(135deg, #f97316 0%, #ea580c 100%); border-radius: 12px; margin-top: 20px; color: white; text-align: center; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
                            <div style="display: flex; align-items: center; justify-content: center; gap: 10px;">
                                <i class="bi bi-exclamation-triangle" style="font-size: 1.5rem;"></i>
                                <div>
                                    <strong>Límite de búsqueda alcanzado</strong>
                                    <p style="margin: 5px 0 0 0; font-size: 0.9rem; opacity: 0.9;">Se muestran los primeros <?php echo MAX_SEARCH_RESULTS; ?> resultados. Intenta refinar tu búsqueda con términos más específicos.</p>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($contents['files']) && empty($contents['folders'])): ?>
                        <div class="empty-state">
                            <div class="empty-icon"><?php echo $search ? '🔍' : '📂'; ?></div>
                            <h3 class="empty-title"><?php echo $search ? 'Sin resultados' : 'Carpeta vacía'; ?></h3>
                            <p><?php echo $search ? 'No se encontraron archivos que coincidan con tu búsqueda.' : 'Esta carpeta no contiene archivos.'; ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>

        <!-- Modal para Solicitar Actualización -->
        <div id="updateModal" class="modal">
            <div class="modal-content">
                <button class="modal-close" onclick="closeUpdateModal()">✕</button>
                <h3 class="modal-title">
                    <span>🔄</span>
                    Solicitar Actualización
                </h3>
                
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="request_update">
                    <input type="hidden" name="original_file" id="updateOriginalFile">
                    <input type="hidden" name="original_file_path" id="updateOriginalFilePath">
                    
                    <!-- Campos ocultos para mantener el estado actual -->
                    <input type="hidden" name="current_dir" value="<?php echo htmlspecialchars($currentDir); ?>">
                    <input type="hidden" name="current_search" value="<?php echo htmlspecialchars($search); ?>">
                    <input type="hidden" name="current_size" value="<?php echo htmlspecialchars($viewSize); ?>">
                    <input type="hidden" name="current_type" value="<?php echo htmlspecialchars($fileTypeFilter); ?>">
                    <input type="hidden" name="current_sort" value="<?php echo htmlspecialchars($sortBy); ?>">
                    <input type="hidden" name="current_order" value="<?php echo htmlspecialchars($sortOrder); ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Archivo Original:</label>
                        <input type="text" class="form-input" id="updateOriginalFileName" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Nombre del Solicitante: *</label>
                        <input type="text" class="form-input" name="requester_name" placeholder="Tu nombre completo" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Correo Electrónico: *</label>
                        <input type="email" class="form-input" name="requester_email" placeholder="correo@ejemplo.com" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Tipo de Documento: *</label>
                        <input type="text" class="form-input" name="document_type" placeholder="Ej: Factura, Contrato, Manual, etc." required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Nuevo Archivo: *</label>
                        <input type="file" class="form-input" name="new_file" required>
                        <small style="color: var(--gray-500); font-size: 0.8rem; margin-top: 0.5rem; display: block;">
                            El archivo debe tener la misma extensión que el original
                        </small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Motivo:</label>
                        <textarea class="form-textarea" name="reason" rows="3" placeholder="Describe el motivo de la actualización..."></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeUpdateModal()">Cancelar</button>
                        <button type="submit" class="btn btn-success">
                            <span>📤</span>
                            Enviar Solicitud
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal para Solicitar Eliminación -->
        <div id="deletionModal" class="modal">
            <div class="modal-content">
                <button class="modal-close" onclick="closeDeletionModal()">✕</button>
                <h3 class="modal-title">
                    <span>🗑️</span>
                    Solicitar Eliminación
                </h3>
                
                <form method="POST">
                    <input type="hidden" name="action" value="request_deletion">
                    <input type="hidden" name="original_file" id="deletionOriginalFile">
                    <input type="hidden" name="original_file_path" id="deletionOriginalFilePath">
                    
                    <!-- Campos ocultos para mantener el estado actual -->
                    <input type="hidden" name="current_dir" value="<?php echo htmlspecialchars($currentDir); ?>">
                    <input type="hidden" name="current_search" value="<?php echo htmlspecialchars($search); ?>">
                    <input type="hidden" name="current_size" value="<?php echo htmlspecialchars($viewSize); ?>">
                    <input type="hidden" name="current_type" value="<?php echo htmlspecialchars($fileTypeFilter); ?>">
                    <input type="hidden" name="current_sort" value="<?php echo htmlspecialchars($sortBy); ?>">
                    <input type="hidden" name="current_order" value="<?php echo htmlspecialchars($sortOrder); ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Archivo a Eliminar:</label>
                        <input type="text" class="form-input" id="deletionOriginalFileName" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Nombre del Solicitante: *</label>
                        <input type="text" class="form-input" name="requester_name" placeholder="Tu nombre completo" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Correo Electrónico: *</label>
                        <input type="email" class="form-input" name="requester_email" placeholder="correo@ejemplo.com" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Tipo de Documento: *</label>
                        <input type="text" class="form-input" name="document_type" placeholder="Ej: Factura, Contrato, Manual, etc." required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Motivo de Eliminación: *</label>
                        <textarea class="form-textarea" name="reason" rows="4" placeholder="Explica por qué solicitas eliminar este documento..." required></textarea>
                    </div>
                    
                    <div style="background: #fef2f2; border: 1px solid #fca5a5; border-radius: var(--radius-lg); padding: 1rem; margin: 1rem 0;">
                        <p style="color: #991b1b; font-size: 0.875rem; margin: 0;">
                            <strong><i class="bi bi-exclamation-triangle" style="margin-right: 0.5rem;"></i>Advertencia:</strong> Esta acción solicitará la eliminación permanente del archivo. 
                            Un administrador debe aprobar esta solicitud antes de que se ejecute.
                        </p>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeDeletionModal()">Cancelar</button>
                        <button type="submit" class="btn btn-danger">
                            <span>🗑️</span>
                            Solicitar Eliminación
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal para Solicitar Subir Archivo -->
        <div id="uploadModal" class="modal">
            <div class="modal-content">
                <button class="modal-close" onclick="closeUploadModal()">✕</button>
                <h3 class="modal-title">
                    <span>📤</span>
                    Solicitar Subir Archivo
                </h3>
                
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="request_upload">
                    <input type="hidden" name="target_directory" id="uploadTargetDirectory">
                    
                    <!-- Campos ocultos para mantener el estado actual -->
                    <input type="hidden" name="current_dir" value="<?php echo htmlspecialchars($currentDir); ?>">
                    <input type="hidden" name="current_search" value="<?php echo htmlspecialchars($search); ?>">
                    <input type="hidden" name="current_size" value="<?php echo htmlspecialchars($viewSize); ?>">
                    <input type="hidden" name="current_type" value="<?php echo htmlspecialchars($fileTypeFilter); ?>">
                    <input type="hidden" name="current_sort" value="<?php echo htmlspecialchars($sortBy); ?>">
                    <input type="hidden" name="current_order" value="<?php echo htmlspecialchars($sortOrder); ?>">
                    
                    <div class="form-group">
                        <label class="form-label">Carpeta de Destino:</label>
                        <input type="text" class="form-input" id="uploadTargetPath" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Nombre del Solicitante: *</label>
                        <input type="text" class="form-input" name="requester_name" placeholder="Tu nombre completo" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Correo Electrónico: *</label>
                        <input type="email" class="form-input" name="requester_email" placeholder="correo@ejemplo.com" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Tipo de Documento: *</label>
                        <input type="text" class="form-input" name="document_type" placeholder="Ej: Factura, Contrato, Manual, etc." required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Archivo a Subir: *</label>
                        <input type="file" class="form-input" name="upload_file" required>
                        <small style="color: var(--gray-500); font-size: 0.8rem; margin-top: 0.5rem; display: block;">
                            Selecciona el archivo que deseas agregar a esta carpeta
                        </small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Motivo:</label>
                        <textarea class="form-textarea" name="reason" rows="3" placeholder="Explica por qué necesitas agregar este archivo..."></textarea>
                    </div>
                    
                    <div style="background: #f0f9ff; border: 1px solid #7dd3fc; border-radius: var(--radius-lg); padding: 1rem; margin: 1rem 0;">
                        <p style="color: #0c4a6e; font-size: 0.875rem; margin: 0;">
                            <strong>ℹ️ Información:</strong> El archivo será revisado por un administrador antes de ser agregado a la carpeta.
                        </p>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeUploadModal()">Cancelar</button>
                        <button type="submit" class="btn btn-success">
                            <span>📤</span>
                            Enviar Solicitud
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Funciones para cambiar filtros
        function changeFilter(type, value) {
            const url = new URL(window.location);
            url.searchParams.set(type, value);
            window.location.href = url.toString();
        }

        // Funciones para el modal de actualización
        function requestUpdate(filename, filepath) {
            document.getElementById('updateOriginalFile').value = filename;
            document.getElementById('updateOriginalFilePath').value = filepath;
            document.getElementById('updateOriginalFileName').value = filename;
            document.getElementById('updateModal').style.display = 'block';
            document.body.style.overflow = 'hidden';
        }
        
        function closeUpdateModal() {
            document.getElementById('updateModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // Funciones para el modal de eliminación
        function requestDeletion(filename, filepath) {
            document.getElementById('deletionOriginalFile').value = filename;
            document.getElementById('deletionOriginalFilePath').value = filepath;
            document.getElementById('deletionOriginalFileName').value = filename;
            document.getElementById('deletionModal').style.display = 'block';
            document.body.style.overflow = 'hidden';
        }
        
        function closeDeletionModal() {
            document.getElementById('deletionModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }

        // Funciones para el modal de subida de archivos
        function requestUpload(targetDirectory) {
            document.getElementById('uploadTargetDirectory').value = targetDirectory;
            // Mostrar ruta relativa más amigable
            const relativePath = targetDirectory.replace(/^C:\\Users\\auxit\\Downloads\\?/, 'D:/');
            document.getElementById('uploadTargetPath').value = relativePath || 'D:/';
            document.getElementById('uploadModal').style.display = 'block';
            document.body.style.overflow = 'hidden';
        }
        
        function closeUploadModal() {
            document.getElementById('uploadModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }
        
        // Cerrar modales al hacer click fuera
        window.onclick = function(event) {
            const updateModal = document.getElementById('updateModal');
            const deletionModal = document.getElementById('deletionModal');
            const uploadModal = document.getElementById('uploadModal');
            
            if (event.target === updateModal) {
                closeUpdateModal();
            }
            if (event.target === deletionModal) {
                closeDeletionModal();
            }
            if (event.target === uploadModal) {
                closeUploadModal();
            }
        }

        // Cerrar modales con ESC
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeUpdateModal();
                closeDeletionModal();
                closeUploadModal();
            }
        });

        // Auto-hide alerts después de 5 segundos
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 300);
                }, 5000);
            });
        });

        // Búsqueda manual con botón (sin auto-submit)
        const searchInput = document.querySelector('.search-input');
        const searchIcon = document.querySelector('.search-icon');
        const searchLoading = document.querySelector('.search-loading');
        const contentGrid = document.querySelector('.content-grid');

        if (searchInput) {
            // Deshabilitar submit automático al escribir
            searchInput.addEventListener('input', function() {
                // Solo actualizar clase de entrada, no enviar formulario automáticamente
                if (this.value.trim().length > 0) {
                    searchInput.classList.add('has-content');
                } else {
                    searchInput.classList.remove('has-content');
                    hideSearchIndicators();
                }
            });

            // Solo enviar cuando el usuario presiona Enter o hace clic en botón de búsqueda
            searchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    showSearchIndicators();
                    this.closest('form').submit();
                }
            });

            // Mostrar indicadores cuando se envía el formulario
            searchInput.closest('form').addEventListener('submit', function(e) {
                if (searchInput.value.trim().length > 0) {
                    showSearchIndicators();
                } else {
                    // Si no hay búsqueda, permitir que se envíe el formulario para limpiar
                    hideSearchIndicators();
                }
            });

            // Agregar evento para botón de búsqueda si existe
            const searchButton = document.querySelector('[type="submit"]');
            if (searchButton) {
                searchButton.addEventListener('click', function() {
                    if (searchInput.value.trim().length > 0) {
                        showSearchIndicators();
                    }
                });
            }
        }

        function showSearchIndicators() {
            if (searchInput) searchInput.classList.add('searching');
            if (searchIcon) searchIcon.classList.add('searching');
            if (searchLoading) searchLoading.style.display = 'flex';
            if (contentGrid) contentGrid.classList.add('searching');

            // Agregar barra de progreso
            const progressBar = document.createElement('div');
            progressBar.className = 'search-progress-bar';
            progressBar.id = 'searchProgressBar';
            if (searchInput && !document.getElementById('searchProgressBar')) {
                searchInput.parentElement.appendChild(progressBar);
            }
        }

        function hideSearchIndicators() {
            if (searchInput) searchInput.classList.remove('searching');
            if (searchIcon) searchIcon.classList.remove('searching');
            if (searchLoading) searchLoading.style.display = 'none';
            if (contentGrid) contentGrid.classList.remove('searching');

            // Remover barra de progreso
            const progressBar = document.getElementById('searchProgressBar');
            if (progressBar) progressBar.remove();
        }

        // Agregar animaciones a los elementos de archivo al cargar
        document.addEventListener('DOMContentLoaded', function() {
            const fileItems = document.querySelectorAll('.file-item');
            fileItems.forEach((item, index) => {
                item.style.opacity = '0';
                item.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    item.style.transition = 'all 0.4s ease';
                    item.style.opacity = '1';
                    item.style.transform = 'translateY(0)';
                }, index * 50);
            });
        });

        // Función para manejar el ordenamiento con animación
        function sortFiles(criteria, order) {
            const grid = document.querySelector('.content-grid');
            const items = Array.from(grid.children);
            
            // Animar salida
            items.forEach(item => {
                item.style.transform = 'scale(0.8)';
                item.style.opacity = '0.3';
            });
            
            // Redirigir después de la animación
            setTimeout(() => {
                window.location.href = `?${new URLSearchParams({
                    ...Object.fromEntries(new URLSearchParams(window.location.search)),
                    sort: criteria,
                    order: order
                })}`;
            }, 200);
        }

        // Mostrar indicadores si ya hay una búsqueda activa al cargar la página
        document.addEventListener('DOMContentLoaded', function() {
            const currentSearch = new URLSearchParams(window.location.search).get('search');
            if (currentSearch && currentSearch.trim().length > 0) {
                // Si hay una búsqueda activa, mostrar un indicador temporal de que se completó
                const searchResultsIndicator = document.createElement('div');
                searchResultsIndicator.className = 'search-results-indicator';
                searchResultsIndicator.innerHTML = `
                    <span style="color: var(--success-500); font-size: 0.875rem; font-weight: 600;">
                        ✅ Búsqueda completada: "${currentSearch}"
                    </span>
                `;
                searchResultsIndicator.style.cssText = `
                    position: absolute;
                    top: 100%;
                    left: 0;
                    right: 0;
                    background: var(--white);
                    border: 2px solid var(--success-500);
                    border-radius: var(--radius-md);
                    padding: 0.5rem;
                    margin-top: 0.25rem;
                    box-shadow: var(--shadow-sm);
                    z-index: 10;
                    animation: fadeInOut 3s ease-in-out forwards;
                `;

                const searchWrapper = document.querySelector('.search-wrapper');
                if (searchWrapper) {
                    searchWrapper.appendChild(searchResultsIndicator);

                    // Remover después de 3 segundos
                    setTimeout(() => {
                        if (searchResultsIndicator.parentNode) {
                            searchResultsIndicator.remove();
                        }
                    }, 3000);
                }
            }
        });

        // Agregar animación CSS para el indicador de resultados
        const style = document.createElement('style');
        style.textContent = `
            @keyframes fadeInOut {
                0% { opacity: 0; transform: translateY(-10px); }
                20%, 80% { opacity: 1; transform: translateY(0); }
                100% { opacity: 0; transform: translateY(-10px); }
            }
        `;
        document.head.appendChild(style);

        // Agregar tooltips dinámicos para los archivos
        document.addEventListener('DOMContentLoaded', function() {
            const fileItems = document.querySelectorAll('.file-item:not(.folder)');
            fileItems.forEach(item => {
                const fileName = item.querySelector('.file-name').textContent;
                const fileMeta = item.querySelector('.file-meta').textContent;
                
                item.setAttribute('title', `${fileName}\n${fileMeta}`);
            });
        });

        // Función para copiar ruta al portapapeles
        function copyPath(path) {
            navigator.clipboard.writeText(path).then(() => {
                // Mostrar notificación temporal
                const notification = document.createElement('div');
                notification.textContent = '📋 Ruta copiada al portapapeles';
                notification.style.cssText = `
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: var(--success-500);
                    color: white;
                    padding: 1rem;
                    border-radius: var(--radius-lg);
                    z-index: 9999;
                    animation: slideIn 0.3s ease;
                `;
                
                document.body.appendChild(notification);
                
                setTimeout(() => {
                    notification.remove();
                }, 3000);
            });
        }

        // Mejorar la navegación con breadcrumbs
        document.addEventListener('DOMContentLoaded', function() {
            const breadcrumbLinks = document.querySelectorAll('.breadcrumb-link');
            breadcrumbLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    e.preventDefault();

                    // Animar transición
                    const contentGrid = document.querySelector('.content-grid');
                    contentGrid.style.transform = 'translateX(-20px)';
                    contentGrid.style.opacity = '0.5';

                    setTimeout(() => {
                        window.location.href = this.href;
                    }, 150);
                });
            });
        });

        // Manejar clicks en las tarjetas de archivo
        document.addEventListener('DOMContentLoaded', function() {
            const viewableExtensions = ['pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'rtf', 'txt'];
            const fileItems = document.querySelectorAll('.file-item:not(.folder)');

            fileItems.forEach(fileItem => {
                fileItem.addEventListener('click', function(e) {
                    // Ignorar clicks en botones y enlaces
                    if (e.target.closest('.btn') || e.target.closest('a') || e.target.closest('button')) {
                        return;
                    }

                    const filePath = this.getAttribute('data-file-path');
                    const fileExt = this.getAttribute('data-file-ext');

                    // Verificar si el archivo es visionable
                    if (viewableExtensions.includes(fileExt)) {
                        window.open('view.php?file=' + filePath, '_blank');
                    }
                });
            });
        });
    </script>
</body>
</html>