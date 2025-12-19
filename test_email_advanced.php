<?php
require_once 'vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$results = [];

// Configuración de Google Gmail
$tests = [
    [
        'name' => 'Google Gmail (smtp.gmail.com:587 TLS)',
        'host' => 'smtp.gmail.com',
        'port' => 587,
        'secure' => 'tls',
        'username' => 'itfamisa@itfamisa.net',
        'password' => 'rkpo mwwk bhcv iwkw'
    ],
    [
        'name' => 'Google Gmail (smtp.gmail.com:465 SSL)',
        'host' => 'smtp.gmail.com',
        'port' => 465,
        'secure' => 'ssl',
        'username' => 'itfamisa@itfamisa.net',
        'password' => 'rkpo mwwk bhcv iwkw'
    ]
];

foreach ($tests as $test) {
    $mail = new PHPMailer(true);
    $status = '';
    $success = false;

    try {
        $mail->SMTPDebug = 0;
        $mail->isSMTP();
        $mail->Host = $test['host'];
        $mail->Port = $test['port'];
        $mail->SMTPAuth = true;
        $mail->SMTPSecure = $test['secure'];
        $mail->Username = $test['username'];
        $mail->Password = $test['password'];
        $mail->setFrom('itfamisa@itfamisa.net', 'Sistema de Gestión Integral');
        $mail->addAddress('marcosp@famisa.net');
        $mail->CharSet = 'UTF-8';
        $mail->isHTML(false);
        $mail->Subject = 'Prueba de Envío de Correo - SGI';
        $mail->Body = "Estimado,\n\nEste es un correo de prueba.\n\nFecha: " . date('Y-m-d H:i:s') . "\n\nAtentamente,\nSGI";

        $mail->send();
        $success = true;
        $status = '✅ EXITOSO';

    } catch (Exception $e) {
        $success = false;
        $status = '❌ Error: ' . $mail->ErrorInfo;
    }

    $results[] = [
        'name' => $test['name'],
        'success' => $success,
        'status' => $status
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnóstico de Correo - SGI</title>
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
            max-width: 700px;
            padding: 40px;
        }

        h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 1.8rem;
            text-align: center;
        }

        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 30px;
            font-size: 0.95rem;
        }

        .test-item {
            padding: 20px;
            margin: 15px 0;
            border-radius: 10px;
            border-left: 5px solid #ddd;
        }

        .test-item.success {
            background: #d4edda;
            border-left-color: #28a745;
        }

        .test-item.error {
            background: #f8d7da;
            border-left-color: #dc3545;
        }

        .test-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
            font-size: 1rem;
        }

        .test-status {
            color: #555;
            font-size: 0.95rem;
            font-family: 'Courier New', monospace;
        }

        .info-box {
            background: #e7f3ff;
            border: 2px solid #2196f3;
            border-radius: 10px;
            padding: 20px;
            margin: 30px 0;
            color: #1565c0;
        }

        .info-box h3 {
            margin-bottom: 10px;
            font-size: 1rem;
        }

        .info-box ul {
            margin-left: 20px;
            line-height: 1.8;
        }

        .info-box li {
            margin: 5px 0;
            font-size: 0.95rem;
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

        .summary {
            text-align: center;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 10px;
            margin: 20px 0;
        }

        .summary strong {
            font-size: 1.1rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔍 Diagnóstico de Configuración SMTP</h1>
        <p class="subtitle">Probando diferentes configuraciones de Office 365</p>

        <?php
        $successCount = count(array_filter($results, fn($r) => $r['success']));
        ?>

        <div class="summary">
            <strong>Resultados: <?php echo $successCount; ?>/<?php echo count($results); ?> configuraciones exitosas</strong>
        </div>

        <?php foreach ($results as $result): ?>
            <div class="test-item <?php echo $result['success'] ? 'success' : 'error'; ?>">
                <div class="test-name"><?php echo $result['name']; ?></div>
                <div class="test-status"><?php echo $result['status']; ?></div>
            </div>
        <?php endforeach; ?>

        <div class="info-box">
            <h3>⚠️ Posibles soluciones:</h3>
            <ul>
                <li><strong>Verificar credenciales:</strong> Asegúrate que el usuario y contraseña sean correctos</li>
                <li><strong>Autenticación de dos factores:</strong> Si la cuenta tiene 2FA, necesitas usar una "Contraseña de aplicación" en lugar de la contraseña normal</li>
                <li><strong>Permisos SMTP:</strong> Verifica que la cuenta tenga permisos para enviar correos por SMTP</li>
                <li><strong>Intentos fallidos:</strong> Si hay muchos intentos fallidos, la cuenta podría estar bloqueada temporalmente</li>
                <li><strong>Contraseña de aplicación:</strong> Si tienes 2FA activo, ve a Account Security y crea una "contraseña de aplicación"</li>
            </ul>
        </div>

        <div style="text-align: center;">
            <a href="index.php" class="button">← Volver al Sistema</a>
        </div>
    </div>
</body>
</html>
