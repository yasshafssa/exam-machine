<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/mailer.php';

$to = trim((string)($_GET['to'] ?? ''));
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'error' => 'Ajoutez ?to=votre@email.com dans l URL',
        'mail_mode' => mailDeliveryMode(),
        'smtp_configured' => SMTP_CONFIGURED,
    ]);
    exit;
}

try {
    $mail = createMailer();
    $mail->addAddress($to);
    $mail->Subject = 'Test EventHub Pro SMTP';
    $mail->Body = '<h1>Test OK</h1><p>L envoi email fonctionne.</p>';
    $mail->AltBody = 'Test OK';
    $mail->send();
    echo json_encode(['success' => true, 'message' => 'Email envoye !', 'to' => $to]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
