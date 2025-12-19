<?php
session_start();

// Incluir configuración dinámica
require_once 'config.php';

// Incluir PHPMailer
require_once 'vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

if (!defined('OBSOLETE_DIR')) {
    define('OBSOLETE_DIR', 'D:\\Obsoletos\\SISTEMA');
}
if (!defined('FILES_DIR')) {
    define('FILES_DIR', 'D:\\');
}
define('REQUESTS_DIR', 'requests/');
define('DB_FILE', 'data/file_manager.json');
define('INDEX_FILE', 'data/file_index.json');
define('USERS_FILE', 'data/users.json');
define('USER_FOLDERS_FILE', 'data/user_folders.json');
define('MAX_RECURSION_DEPTH', 20);

// Credenciales del admin
$admin_user = 'admin';
$admin_password = 'FMI010119k1a';

function loadData() {
    if (file_exists(DB_FILE)) {
        return json_decode(file_get_contents(DB_FILE), true);
    }
    return ['requests' => []];
}

function saveData($data) {
    file_put_contents(DB_FILE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function isAdminLoggedIn() {
    return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

// Funcion para enviar notificaciones por email
function sendNotificationEmail($type, $requestData, $recipientEmail = '') {
    $mail = new PHPMailer(true);

    try {
        // Configuracion del servidor
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->Port = 587;
        $mail->SMTPAuth = true;
        $mail->SMTPSecure = 'tls';
        $mail->Username = 'itfamisa@itfamisa.net';
        $mail->Password = 'rkpo mwwk bhcv iwkw';

        // Configuracion del correo
        $mail->setFrom('itfamisa@itfamisa.net', 'Sistema de Gestión Integral');

        // Si se proporciona un email del solicitante, enviar a ese email
        if (empty($recipientEmail)) {
            return false; // No enviar si no hay email destinatario
        }

        $mail->addAddress($recipientEmail);

        $mail->CharSet = 'UTF-8';

        // Generar contenido segun el tipo
        $emailContent = generateEmailContent($type, $requestData);

        $mail->Subject = $emailContent['subject'];
        $mail->Body = $emailContent['body'];
        $mail->isHTML(false);

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Error enviando email: " . $mail->ErrorInfo);
        return false;
    }
}

function generateEmailContent($type, $data) {
    $usuario = $data['requester_name'] ?? 'Usuario';
    $formato = $data['original_file'] ?? $data['new_file_name'] ?? 'archivo';
    $admin_message = $data['admin_message'] ?? '';

    // Función auxiliar para generar link a la carpeta (dinámico)
    function generateFolderLink($filePath) {
        if (empty($filePath)) {
            return getProjectUrl('index.php');
        }
        // Extraer el directorio del archivo
        $directory = dirname($filePath);
        // Codificar la ruta para la URL
        $encodedDir = urlencode($directory);
        return getProjectUrl('index.php?dir=' . $encodedDir . '&search=&size=medium&type=all&sort=name&order=asc');
    }

    switch($type) {
        case 'update_pending':
            return [
                'subject' => "Solicitud de Actualización Recibida: {$formato}",
                'body' => "Estimado {$usuario},\n\nSu solicitud de actualización del documento '{$formato}' ha sido recibida y está siendo evaluada.\n\nARCHIVO: {$formato}\n\nEste documento está siendo evaluado y actualizado. La información contenida puede cambiar y no debe considerarse como versión final.\n\nFavor de no utilizar hasta que se emita la versión aprobada.\n\nLe notificaremos cuando la actualización sea aprobada."
            ];

        case 'update_approved':
            $folder_link = generateFolderLink($data['original_file_path'] ?? '');
            return [
                'subject' => "Actualización Aprobada: {$formato}",
                'body' => "Estimado {$usuario},\n\nEl presente documento ha sido revisado y el cambio propuesto ha sido autorizado.\n\nARCHIVO: {$formato}\n\nVer ubicación: {$folder_link}\n\nProceda a utilizar esta versión como la vigente.\n\n" . ($admin_message ? "Comentarios del Administrador: {$admin_message}\n\n" : "") . "Atentamente,\nSistema de Gestión"
            ];

        case 'update_rejected':
            $folder_link = generateFolderLink($data['original_file_path'] ?? '');
            return [
                'subject' => "Actualización Rechazada: {$formato}",
                'body' => "Estimado {$usuario},\n\nSu solicitud de actualización del documento '{$formato}' ha sido rechazada.\n\nARCHIVO: {$formato}\nVer ubicación: {$folder_link}\n\n" . ($admin_message ? "Motivo: {$admin_message}\n\n" : "") . "Puede volver a enviar su solicitud si lo considera necesario.\n\nAtentamente,\nSistema de Gestión"
            ];

        case 'deletion_pending':
            $folder_link = generateFolderLink($data['original_file_path'] ?? '');
            return [
                'subject' => "Solicitud de Eliminación Recibida: {$formato}",
                'body' => "Estimado {$usuario},\n\nSu solicitud de eliminación del documento '{$formato}' ha sido recibida y está siendo evaluada.\n\nARCHIVO: {$formato}\nVer ubicación: {$folder_link}\n\nLa eliminación está pendiente de aprobación por parte de un administrador.\n\nLe notificaremos cuando la solicitud sea procesada."
            ];

        case 'deletion_approved':
            $folder_link = generateFolderLink($data['original_file_path'] ?? '');
            return [
                'subject' => "Eliminación Aprobada: {$formato}",
                'body' => "Estimado {$usuario},\n\nEste documento ha sido retirado del Sistema de Gestión.\n\nARCHIVO: {$formato}\nÚltima ubicación: {$folder_link}\n\nNo debe utilizarse para ningún proceso operativo o administrativo.\n\nConsulte la versión vigente o el documento sustituto correspondiente.\n\n" . ($admin_message ? "Comentarios del Administrador: {$admin_message}\n\n" : "") . "Atentamente,\nSistema de Gestión"
            ];

        case 'deletion_rejected':
            $folder_link = generateFolderLink($data['original_file_path'] ?? '');
            return [
                'subject' => "Eliminación Rechazada: {$formato}",
                'body' => "Estimado {$usuario},\n\nSu solicitud de eliminación del documento '{$formato}' ha sido rechazada.\n\nARCHIVO: {$formato}\nVer ubicación: {$folder_link}\n\n" . ($admin_message ? "Motivo: {$admin_message}\n\n" : "") . "El documento continúa siendo parte del Sistema de Gestión.\n\nAtentamente,\nSistema de Gestión"
            ];

        case 'upload_approved':
            $folder_link = generateFolderLink($data['final_path'] ?? '');
            return [
                'subject' => "Nuevo formato agregado al sistema: {$formato}",
                'body' => "Se ha agregado un nuevo formato al sistema. {$usuario} subio '{$formato}'. El formato ya esta disponible.\n\nVer ubicación: {$folder_link}"
            ];

        default:
            return [
                'subject' => "Cambio en el sistema de formatos",
                'body' => "Se ha realizado un cambio en el sistema por {$usuario}."
            ];
    }
}

// Reconstruir índice si se solicita (GET)
if (isset($_GET['rebuild_index']) && isAdminLoggedIn()) {
    include 'build_index.php';
    $_SESSION['success'] = 'Índice reconstruido exitosamente';
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Procesar acciones
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'admin_login':
            $username = $_POST['username'] ?? '';
            $password = $_POST['password'] ?? '';
            
            if ($username === $admin_user && $password === $admin_password) {
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_user'] = $username;
                $_SESSION['success'] = 'Sesion iniciada correctamente';
            } else {
                $_SESSION['error'] = 'Credenciales incorrectas';
            }
            
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
            
        case 'admin_logout':
            session_destroy();
            session_start();
            $_SESSION['success'] = 'Sesion cerrada correctamente';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
            
        case 'approve_request':
            if (isAdminLoggedIn()) {
                $data = loadData();
                $request_id = $_POST['request_id'];
                $requester_email = $_POST['requester_email'] ?? '';
                $admin_message = $_POST['admin_message'] ?? '';
                $success_message = '';
                $error_message = '';

                if (empty($requester_email)) {
                    $_SESSION['error'] = 'Por favor ingresa el correo del solicitante';
                    header('Location: ' . $_SERVER['PHP_SELF']);
                    exit;
                }

                foreach ($data['requests'] as &$request) {
                    if ($request['id'] === $request_id && $request['status'] === 'pending') {
                        $requestType = isset($request['type']) ? $request['type'] : 'update';
                        
                        if ($requestType === 'update') {
                            $original_path = $request['original_file_path'];
                            
                            if (file_exists($original_path)) {
                                $backup_dir = FILES_DIR . 'backups';
                                if (!file_exists($backup_dir)) {
                                    mkdir($backup_dir, 0755, true);
                                }
                                $backup_name = 'backup_' . date('Y-m-d_H-i-s') . '_' . basename($original_path);
                                $backup_path = $backup_dir . DIRECTORY_SEPARATOR . $backup_name;
                                copy($original_path, $backup_path);
                            }
                            
                            if (isset($request['temp_path']) && copy($request['temp_path'], $original_path)) {
                                $request['status'] = 'approved';
                                $request['processed_by'] = $_SESSION['admin_user'];
                                $request['processed_at'] = date('Y-m-d H:i:s');
                                if (file_exists($request['temp_path'])) {
                                    unlink($request['temp_path']);
                                }

                                // Enviar notificacion por email
                                $request['admin_message'] = $admin_message;
                                sendNotificationEmail('update_approved', $request, $requester_email);

                                $success_message = 'Solicitud de actualizacion aprobada';
                            } else {
                                $error_message = 'Error al actualizar formato';
                            }
                            
                        } elseif ($requestType === 'deletion') {
                            $original_path = $request['original_file_path'];
                            
                            if (file_exists($original_path)) {
                                if (!file_exists(OBSOLETE_DIR)) {
                                    mkdir(OBSOLETE_DIR, 0755, true);
                                }
                                
                                $filename = basename($original_path);
                                $obsolete_filename = date('Y-m-d_H-i-s') . '_' . $filename;
                                $obsolete_path = OBSOLETE_DIR . DIRECTORY_SEPARATOR . $obsolete_filename;
                                
                                if (rename($original_path, $obsolete_path)) {
                                    $request['status'] = 'approved';
                                    $request['processed_by'] = $_SESSION['admin_user'];
                                    $request['processed_at'] = date('Y-m-d H:i:s');
                                    $request['obsolete_path'] = $obsolete_path;

                                    // Enviar notificacion por email
                                    $request['admin_message'] = $admin_message;
                                    sendNotificationEmail('deletion_approved', $request, $requester_email);

                                    $success_message = 'Formato movido a obsoletos correctamente';
                                } else {
                                    $error_message = 'Error al mover el formato a obsoletos';
                                }
                            } else {
                                $error_message = 'El formato ya no existe';
                            }
                            
                        } elseif ($requestType === 'upload') {
                            $target_directory = $request['target_directory'];
                            $target_file_path = $target_directory . DIRECTORY_SEPARATOR . $request['new_file_name'];
                            
                            if (!is_dir($target_directory)) {
                                $error_message = 'El directorio de destino no existe';
                            } else {
                                if (file_exists($target_file_path)) {
                                    $backup_dir = FILES_DIR . 'backups';
                                    if (!file_exists($backup_dir)) {
                                        mkdir($backup_dir, 0755, true);
                                    }
                                    $backup_name = 'backup_' . date('Y-m-d_H-i-s') . '_' . basename($target_file_path);
                                    $backup_path = $backup_dir . DIRECTORY_SEPARATOR . $backup_name;
                                    copy($target_file_path, $backup_path);
                                }
                                
                                if (isset($request['temp_path']) && copy($request['temp_path'], $target_file_path)) {
                                    $request['status'] = 'approved';
                                    $request['processed_by'] = $_SESSION['admin_user'];
                                    $request['processed_at'] = date('Y-m-d H:i:s');
                                    $request['final_path'] = $target_file_path;
                                    if (file_exists($request['temp_path'])) {
                                        unlink($request['temp_path']);
                                    }
                                    
                                    // Enviar notificacion por email
                                    sendNotificationEmail('upload_approved', $request);
                                    
                                    $success_message = 'Solicitud de subida aprobada. Formato agregado correctamente.';
                                } else {
                                    $error_message = 'Error al subir formato';
                                }
                            }
                        }
                        break;
                    }
                }
                saveData($data);
                
                if ($success_message) {
                    $_SESSION['success'] = $success_message;
                } elseif ($error_message) {
                    $_SESSION['error'] = $error_message;
                }
            }
            
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
            
        case 'reject_request':
            if (isAdminLoggedIn()) {
                $data = loadData();
                $request_id = $_POST['request_id'];
                $rejection_reason = $_POST['rejection_reason'] ?? '';

                foreach ($data['requests'] as &$request) {
                    if ($request['id'] === $request_id && $request['status'] === 'pending') {
                        $request['status'] = 'rejected';
                        $request['processed_by'] = $_SESSION['admin_user'];
                        $request['processed_at'] = date('Y-m-d H:i:s');
                        $request['rejection_reason'] = $rejection_reason;

                        $requestType = isset($request['type']) ? $request['type'] : 'update';
                        if ($requestType === 'update' && isset($request['temp_path']) && file_exists($request['temp_path'])) {
                            unlink($request['temp_path']);
                        }

                        // Enviar email de rechazo
                        if (!empty($request['requester_email'])) {
                            $request['admin_message'] = $rejection_reason;
                            if ($requestType === 'update') {
                                sendNotificationEmail('update_rejected', $request, $request['requester_email']);
                            } elseif ($requestType === 'deletion') {
                                sendNotificationEmail('deletion_rejected', $request, $request['requester_email']);
                            }
                        }

                        $_SESSION['success'] = 'Solicitud rechazada';
                        break;
                    }
                }
                saveData($data);
            }

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
    }
}

// Obtener mensajes de sesion y limpiarlos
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

$data = loadData();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Administracion</title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        
        :root {
            --primary-color: #dc3545;
            --primary-dark: #bd2130;
            --secondary-color: #6c757d;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --body-bg: #f8f9fa;
            --text-color: #333;
            --card-border-radius: 15px;
            --button-radius: 8px;
            --animation-speed: 0.3s;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: var(--body-bg);
            color: var(--text-color);
            line-height: 1.6;
            min-height: 100vh;
        }
        
        .container {
            max-width: 1300px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .login-card {
            max-width: 500px;
            margin: 100px auto;
            padding: 50px 40px;
            background: white;
            border-radius: var(--card-border-radius);
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            border-top: 6px solid var(--primary-color);
        }
        
        .login-card h2 {
            text-align: center;
            margin-bottom: 40px;
            color: var(--primary-color);
            font-weight: 700;
            font-size: 2rem;
        }
        
        .header {
            background: linear-gradient(135deg, var(--primary-dark), var(--primary-color));
            color: white;
            padding: 2rem;
            border-radius: var(--card-border-radius);
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 8px 30px rgba(0,0,0,0.15);
        }
        
        .header h1 {
            font-weight: 700;
            font-size: 1.8rem;
        }
        
        .card {
            background: white;
            padding: 2rem;
            border-radius: var(--card-border-radius);
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }
        
        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, var(--primary-color), var(--primary-dark));
        }
        
        .request-grid {
            display: grid;
            gap: 1.5rem;
        }
        
        .request-item {
            background: #f8f9fa;
            border: 2px solid #dee2e6;
            border-radius: var(--button-radius);
            padding: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all var(--animation-speed) ease;
        }
        
        .request-item.pending {
            border-left: 6px solid var(--warning-color);
        }
        
        .request-item.approved {
            border-left: 6px solid var(--success-color);
        }
        
        .request-item.rejected {
            border-left: 6px solid var(--danger-color);
        }
        
        .request-item.update {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
        }
        
        .request-item.upload {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
        }
        
        .request-type-badge.upload {
            background: linear-gradient(135deg, #0ea5e9, #0284c7);
            color: white;
        }
        
        .request-info h4 {
            margin-bottom: 0.5rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .request-type-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .request-type-badge.update {
            background: linear-gradient(135deg, #2196f3, #1976d2);
            color: white;
        }
        
        .request-type-badge.deletion {
            background: linear-gradient(135deg, #ff9800, #f57c00);
            color: white;
        }
        
        .request-meta {
            font-size: 0.9rem;
            color: var(--secondary-color);
            line-height: 1.4;
        }
        
        .request-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            padding: 0.5rem 1rem;
            border: none;
            border-radius: var(--button-radius);
            cursor: pointer;
            font-size: 0.85rem;
            text-decoration: none;
            transition: all var(--animation-speed) ease;
            font-weight: 600;
            font-family: 'Poppins', sans-serif;
        }
        
        .btn:hover {
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: linear-gradient(135deg, var(--success-color), #218838);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, var(--danger-color), #bd2130);
        }
        
        .btn-secondary {
            background: linear-gradient(135deg, var(--secondary-color), #5a6268);
        }
        
        .form-group {
            margin-bottom: 1.8rem;
        }
        
        label {
            display: block;
            margin-bottom: 0.8rem;
            font-weight: 600;
            font-size: 0.95rem;
        }
        
        input, textarea {
            width: 100%;
            padding: 1rem 1.2rem;
            border: 2px solid #ced4da;
            border-radius: var(--button-radius);
            font-size: 1rem;
            font-family: 'Poppins', sans-serif;
            transition: all var(--animation-speed) ease;
        }
        
        input:focus, textarea:focus {
            border-color: var(--primary-color);
            outline: none;
        }
        
        .alert {
            padding: 20px 25px;
            margin-bottom: 30px;
            border-radius: var(--button-radius);
            font-weight: 500;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 6px solid var(--success-color);
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border-left: 6px solid var(--danger-color);
        }
        
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: var(--button-radius);
            text-align: center;
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary-color);
            margin-bottom: 0.5rem;
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            z-index: 9999;
            overflow-y: auto;
            padding: 1rem;
        }
        
        .modal-content {
            background: white;
            margin: 2rem auto;
            padding: 40px;
            border-radius: var(--card-border-radius);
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
        
        .close {
            position: absolute;
            right: 20px;
            top: 15px;
            font-size: 28px;
            cursor: pointer;
        }

        .filter-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            background: #f1f3f4;
            padding: 0.5rem;
            border-radius: var(--button-radius);
        }

        .filter-tab {
            padding: 0.75rem 1.5rem;
            border: none;
            background: transparent;
            border-radius: var(--button-radius);
            cursor: pointer;
            font-weight: 600;
            transition: all var(--animation-speed) ease;
            font-family: 'Poppins', sans-serif;
        }

        .filter-tab.active {
            background: white;
            color: var(--primary-color);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .document-type-info {
            background: #e3f2fd;
            padding: 0.75rem 1rem;
            border-radius: var(--button-radius);
            margin: 0.5rem 0;
            font-size: 0.85rem;
            color: #1565c0;
            border-left: 4px solid #2196f3;
        }

        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            
            .header {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .request-item {
                flex-direction: column;
                align-items: stretch;
                gap: 1rem;
            }
            
            .request-actions {
                justify-content: center;
                flex-wrap: wrap;
            }

            .modal {
                padding: 0.5rem;
            }

            .modal-content {
                margin: 1rem auto;
                padding: 1.5rem;
                max-height: calc(100vh - 2rem);
                width: 100%;
            }

            .filter-tabs {
                flex-wrap: wrap;
                gap: 0.25rem;
            }

            .filter-tab {
                padding: 0.5rem 1rem;
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php if (!isAdminLoggedIn()): ?>
            <div class="login-card">
                <h2>🔐 Acceso de Administrador</h2>
                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                
                <form method="POST">
                    <input type="hidden" name="action" value="admin_login">
                    <div class="form-group">
                        <label>Usuario:</label>
                        <input type="text" name="username" required>
                    </div>
                    <div class="form-group">
                        <label>Contraseña:</label>
                        <input type="password" name="password" required>
                    </div>
                    <button type="submit" class="btn" style="width: 100%;">Iniciar Sesion</button>
                </form>
            </div>
        <?php else: ?>
            <div class="header">
                <div>
                    <h1>🛠️ Panel de Administracion</h1>
                    <p>Gestion de solicitudes de actualizacion y eliminacion</p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">← Volver al Explorador</a>
                    <a href="?rebuild_index=1" class="btn btn-info" style="margin-left: 0.5rem;" title="Reconstruir índice de archivos">
                        <i class="bi bi-lightning"></i> Reconstruir Índice
                    </a>
                    <form method="POST" style="display: inline; margin-left: 0.5rem;">
                        <input type="hidden" name="action" value="admin_logout">
                        <button type="submit" class="btn btn-danger">Cerrar Sesion</button>
                    </form>
                </div>
            </div>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php
            $pending = array_filter($data['requests'], fn($r) => $r['status'] === 'pending');
            $approved = array_filter($data['requests'], fn($r) => $r['status'] === 'approved');
            $rejected = array_filter($data['requests'], fn($r) => $r['status'] === 'rejected');
            $updates = array_filter($data['requests'], fn($r) => isset($r['type']) && $r['type'] === 'update');
            $deletions = array_filter($data['requests'], fn($r) => isset($r['type']) && $r['type'] === 'deletion');
            $uploads = array_filter($data['requests'], fn($r) => isset($r['type']) && $r['type'] === 'upload');
            ?>
            
            <div class="stats">
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($pending); ?></div>
                    <div>Pendientes</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($approved); ?></div>
                    <div>Aprobadas</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($rejected); ?></div>
                    <div>Rechazadas</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($updates); ?></div>
                    <div>Actualizaciones</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($deletions); ?></div>
                    <div>Eliminaciones</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($uploads); ?></div>
                    <div>Subidas</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($data['requests']); ?></div>
                    <div>Total</div>
                </div>
            </div>
            
            <div class="card">
                <h3>📋 Gestion de Solicitudes</h3>
                
                <!-- Filtros -->
                <div class="filter-tabs">
                    <button class="filter-tab active" onclick="filterRequests('all')">Todas</button>
                    <button class="filter-tab" onclick="filterRequests('pending')">Pendientes</button>
                    <button class="filter-tab" onclick="filterRequests('update')">Actualizaciones</button>
                    <button class="filter-tab" onclick="filterRequests('deletion')">Eliminaciones</button>
                    <button class="filter-tab" onclick="filterRequests('upload')">Subidas</button>
                    <button class="filter-tab" onclick="filterRequests('approved')">Aprobadas</button>
                    <button class="filter-tab" onclick="filterRequests('rejected')">Rechazadas</button>
                </div>
                
                <div class="request-grid">
                    <?php 
                    $sortedRequests = $data['requests'];
                    usort($sortedRequests, fn($a, $b) => strcmp($b['requested_at'], $a['requested_at']));
                    ?>
                    
                    <?php foreach ($sortedRequests as $request): ?>
                        <?php 
                        $requestType = isset($request['type']) ? $request['type'] : 'update';
                        ?>
                        <div class="request-item <?php echo $request['status']; ?> <?php echo $requestType; ?>" 
                             data-status="<?php echo $request['status']; ?>" 
                             data-type="<?php echo $requestType; ?>">
                            <div class="request-info">
                                <h4>
                                    <?php if ($requestType === 'update'): ?>
                                        🔄 <?php echo htmlspecialchars($request['original_file']); ?>
                                    <?php elseif ($requestType === 'deletion'): ?>
                                        🗑️ <?php echo htmlspecialchars($request['original_file']); ?>
                                    <?php else: ?>
                                        📤 <?php echo htmlspecialchars($request['new_file_name']); ?>
                                    <?php endif; ?>
                                    <span class="request-type-badge <?php echo $requestType; ?>">
                                        <?php 
                                        echo $requestType === 'update' ? 'Actualizacion' : 
                                             ($requestType === 'deletion' ? 'Eliminacion' : 'Subida'); 
                                        ?>
                                    </span>
                                </h4>
                                <div class="request-meta">
                                    <strong>👤 Usuario:</strong> <?php echo htmlspecialchars($request['requested_by']); ?><br>
                                    <strong>🏷️ Solicitante:</strong> <?php echo htmlspecialchars($request['requester_name'] ?? 'No especificado'); ?><br>
                                    <strong>📄 Tipo de Documento:</strong> <?php echo htmlspecialchars($request['document_type'] ?? 'No especificado'); ?><br>
                                    <strong>📅 Fecha:</strong> <?php echo $request['requested_at']; ?><br>
                                    <strong>📝 Motivo:</strong> <?php echo htmlspecialchars($request['reason']); ?><br>

                                    <?php if (($requestType === 'update' || $requestType === 'deletion') && isset($request['original_file_path'])): ?>
                                        <?php
                                            $original_download_url = getProjectUrl('download_final.php?file=' . urlencode($request['original_file_path']));
                                        ?>
                                        <strong>📁 Archivo Original:</strong>
                                        <a href="<?php echo htmlspecialchars($original_download_url); ?>"
                                           title="Descargar archivo original"
                                           style="color: #0066cc; text-decoration: underline; cursor: pointer;">
                                            <?php echo htmlspecialchars($request['original_file']); ?>
                                        </a><br>
                                    <?php endif; ?>

                                    <?php if ($requestType === 'update' && isset($request['new_file_name'])): ?>
                                        <strong>📁 Nuevo formato:</strong> <?php echo htmlspecialchars($request['new_file_name']); ?><br>
                                    <?php elseif ($requestType === 'upload'): ?>
                                        <strong>📁 Formato:</strong> <?php echo htmlspecialchars($request['new_file_name']); ?><br>
                                        <strong>📂 Destino:</strong> <?php echo htmlspecialchars($request['target_relative_path'] ?? 'D:/'); ?><br>
                                    <?php endif; ?>
                                    
                                    <strong>📊 Estado:</strong> 
                                    <span style="color: <?php echo $request['status'] === 'pending' ? '#856404' : ($request['status'] === 'approved' ? '#155724' : '#721c24'); ?>;">
                                        <?php echo ucfirst($request['status']); ?>
                                    </span>
                                    
                                    <?php if ($request['status'] !== 'pending'): ?>
                                        <br><strong>⚙️ Procesado por:</strong> <?php echo htmlspecialchars($request['processed_by']); ?>
                                        <br><strong>🕒 Procesado:</strong> <?php echo $request['processed_at']; ?>
                                        <?php if (isset($request['rejection_reason']) && $request['rejection_reason']): ?>
                                            <br><strong>❌ Motivo rechazo:</strong> <?php echo htmlspecialchars($request['rejection_reason']); ?>
                                        <?php endif; ?>
                                        <?php if (isset($request['final_path']) && $request['final_path'] && $request['status'] === 'approved'): ?>
                                            <?php
                                                $download_url = getProjectUrl('download_final.php?file=' . urlencode($request['final_path']));
                                            ?>
                                            <br><strong>📍 Ubicacion final:</strong>
                                            <a href="<?php echo htmlspecialchars($download_url); ?>"
                                               title="Descargar archivo aprobado"
                                               style="color: #0066cc; text-decoration: underline; cursor: pointer;">
                                                <?php echo htmlspecialchars(basename($request['final_path'])); ?>
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (isset($request['document_type']) && $request['document_type']): ?>
                                    <div class="document-type-info">
                                        📋 <strong>Tipo de documento:</strong> <?php echo htmlspecialchars($request['document_type']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($request['status'] === 'pending'): ?>
                                <div class="request-actions">
                                    <?php if (($requestType === 'update' || $requestType === 'upload') && isset($request['temp_path'])): ?>
                                        <?php
                                            $tempExt = strtolower(pathinfo($request['temp_path'], PATHINFO_EXTENSION));
                                            $viewableExts = ['pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'rtf', 'txt'];
                                        ?>
                                        <a href="<?php echo getProjectUrl('download_request.php?file=' . urlencode(basename($request['temp_path']))); ?>"
                                           class="btn btn-secondary" title="Descargar formato propuesto">
                                            📥 Descargar
                                        </a>
                                        <?php if (in_array($tempExt, $viewableExts)): ?>
                                        <a href="<?php echo getProjectUrl('view_request.php?file=' . urlencode(basename($request['temp_path']))); ?>"
                                           class="btn btn-info" title="Vista previa del documento"
                                           target="_blank">
                                            👁️ Ver
                                        </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    
                                    <button class="btn btn-success"
                                            onclick="openApprovalModal('<?php echo $request['id']; ?>', '<?php echo htmlspecialchars($request['requester_email'] ?? '', ENT_QUOTES); ?>', '<?php echo $requestType; ?>')">
                                        ✅ Aprobar
                                    </button>
                                    
                                    <button class="btn btn-danger" onclick="rejectRequest('<?php echo $request['id']; ?>')">
                                        ❌ Rechazar
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    
                    <?php if (empty($data['requests'])): ?>
                        <div style="text-align: center; padding: 3rem; color: #6c757d;">
                            <div style="font-size: 3rem; margin-bottom: 1rem;">📋</div>
                            <h3>No hay solicitudes</h3>
                            <p>No se han enviado solicitudes de actualizacion o eliminacion.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modal para Aprobar -->
    <div id="approvalModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeApprovalModal()">&times;</span>
            <h3>✅ Aprobar Solicitud</h3>
            <form method="POST">
                <input type="hidden" name="action" value="approve_request">
                <input type="hidden" name="request_id" id="approvalRequestId">

                <div class="form-group">
                    <label>Correo del Solicitante: *</label>
                    <input type="email" name="requester_email" id="approvalRequesterEmail" placeholder="correo@ejemplo.com" required>
                </div>

                <div class="form-group">
                    <label>Mensaje Personalizado (opcional):</label>
                    <textarea name="admin_message" rows="3" placeholder="Agrega comentarios o instrucciones adicionales para el solicitante..."></textarea>
                </div>

                <div style="display: flex; gap: 1rem;">
                    <button type="submit" class="btn btn-success">Aprobar Solicitud</button>
                    <button type="button" class="btn btn-secondary" onclick="closeApprovalModal()">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal para Rechazar -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeRejectModal()">&times;</span>
            <h3>❌ Rechazar Solicitud</h3>
            <form method="POST">
                <input type="hidden" name="action" value="reject_request">
                <input type="hidden" name="request_id" id="rejectRequestId">
                
                <div class="form-group">
                    <label>Motivo del Rechazo:</label>
                    <textarea name="rejection_reason" rows="3" placeholder="Explica por que se rechaza esta solicitud..." required></textarea>
                </div>
                
                <div style="display: flex; gap: 1rem;">
                    <button type="submit" class="btn btn-danger">Rechazar Solicitud</button>
                    <button type="button" class="btn btn-secondary" onclick="closeRejectModal()">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function openApprovalModal(requestId, requesterEmail, requestType) {
            document.getElementById('approvalRequestId').value = requestId;
            document.getElementById('approvalRequesterEmail').value = requesterEmail;
            document.getElementById('approvalModal').style.display = 'block';
        }

        function closeApprovalModal() {
            document.getElementById('approvalModal').style.display = 'none';
        }

        function rejectRequest(requestId) {
            document.getElementById('rejectRequestId').value = requestId;
            document.getElementById('rejectModal').style.display = 'block';
        }

        function closeRejectModal() {
            document.getElementById('rejectModal').style.display = 'none';
        }
        
        function filterRequests(filter) {
            const requests = document.querySelectorAll('.request-item');
            const tabs = document.querySelectorAll('.filter-tab');
            
            tabs.forEach(tab => tab.classList.remove('active'));
            event.target.classList.add('active');
            
            requests.forEach(request => {
                const status = request.dataset.status;
                const type = request.dataset.type;
                
                let show = false;
                
                switch(filter) {
                    case 'all':
                        show = true;
                        break;
                    case 'pending':
                        show = status === 'pending';
                        break;
                    case 'approved':
                        show = status === 'approved';
                        break;
                    case 'rejected':
                        show = status === 'rejected';
                        break;
                    case 'deletion':
                        show = type === 'deletion';
                        break;
                    case 'upload':
                        show = type === 'upload';
                        break;
                    case 'update':
                        show = type === 'update';
                        break;
                }
                
                request.style.display = show ? 'flex' : 'none';
            });
        }
        
        window.onclick = function(event) {
            const rejectModal = document.getElementById('rejectModal');
            if (event.target === rejectModal) {
                closeRejectModal();
            }
        }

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
    </script>
</body>
</html>