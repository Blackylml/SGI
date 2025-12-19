<?php
require_once 'vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$mail = new PHPMailer(true);
$result = '';
$success = false;

try {
    // Configuración del servidor SMTP
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->Port = 587;
    $mail->SMTPAuth = true;
    $mail->SMTPSecure = 'tls';
    $mail->Username = 'itfamisa@itfamisa.net';
    $mail->Password = 'rkpo mwwk bhcv iwkw';

    // Configuración del correo
    $mail->setFrom('itfamisa@itfamisa.net', 'Sistema de Gestión Integral');
    $mail->addAddress('marcosp@famisa.net');
    $mail->CharSet = 'UTF-8';
    $mail->isHTML(false);

    // Contenido del correo
    $mail->Subject = 'Prueba de Envío de Correo - Sistema de Gestión Integral';
    $mail->Body = "Estimado,\n\nEste es un correo de prueba del Sistema de Gestión Integral.\n\nSi recibes este mensaje, significa que el sistema de envío de correos está funcionando correctamente.\n\nFecha y hora: " . date('Y-m-d H:i:s') . "\n\nAtentamente,\nSistema de Gestión Integral";

    // Enviar el correo
    $mail->send();
    $success = true;
    $result = '✅ Correo enviado exitosamente a marcosp@famisa.net';

} catch (Exception $e) {
    $success = false;
    $result = '❌ Error al enviar correo: ' . $mail->ErrorInfo;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prueba de Correo - SGI</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            width: 100%;
            max-width: 500px;
            padding: 40px;
            text-align: center;
        }

        h1 {
            color: #333;
            margin-bottom: 20px;
            font-size: 1.8rem;
        }

        .result {
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .result.success {
            background: #d4edda;
            color: #155724;
            border: 2px solid #28a745;
        }

        .result.error {
            background: #f8d7da;
            color: #721c24;
            border: 2px solid #dc3545;
        }

        .details {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin: 20px 0;
            text-align: left;
            font-family: 'Courier New', monospace;
            font-size: 0.9rem;
        }

        .details p {
            margin: 8px 0;
            color: #555;
        }

        .button {
            display: inline-block;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1rem;
            text-decoration: none;
            margin-top: 20px;
            transition: transform 0.2s;
        }

        .button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🧪 Prueba de Envío de Correo</h1>

        <div class="result <?php echo $success ? 'success' : 'error'; ?>">
            <?php echo $result; ?>
        </div>

        <div class="details">
            <p><strong>Destinatario:</strong> marcosp@famisa.net</p>
            <p><strong>Remitente:</strong> sgi@famisa.net</p>
            <p><strong>Servidor SMTP:</strong> smtp.office365.com:587</p>
            <p><strong>Encriptación:</strong> TLS</p>
            <p><strong>Hora de prueba:</strong> <?php echo date('Y-m-d H:i:s'); ?></p>
        </div>

        <a href="index.php" class="button">← Volver al Sistema</a>
    </div>
</body>
</html>
