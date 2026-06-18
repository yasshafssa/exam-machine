<?php
define('SMTP_HOST', getenv('EVENTHUB_SMTP_HOST') ?: 'localhost');
define('SMTP_PORT', (int)(getenv('EVENTHUB_SMTP_PORT') ?: 1025));
define('SMTP_USER', getenv('EVENTHUB_SMTP_USER') ?: 'eventhub@example.test');
define('SMTP_PASS', getenv('EVENTHUB_SMTP_PASS') ?: '');
define('SMTP_FROM_NAME', 'EventHub Pro - ENSA Marrakech');
define('SMTP_ENCRYPTION', getenv('EVENTHUB_SMTP_ENCRYPTION') ?: '');

$autoload = __DIR__ . '/../vendor/autoload.php';
$direct = __DIR__ . '/../lib/PHPMailer/src/PHPMailer.php';
if (is_file($autoload)) {
    require_once $autoload;
} elseif (is_file($direct)) {
    require_once __DIR__ . '/../lib/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/../lib/PHPMailer/src/SMTP.php';
    require_once __DIR__ . '/../lib/PHPMailer/src/Exception.php';
}

if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
    class EventHubLocalMailer
    {
        public string $Subject = '';
        public string $Body = '';
        public string $AltBody = '';
        private array $to = [];
        private array $attachments = [];

        public function isSMTP(): void {}
        public function isHTML(bool $value = true): void {}
        public function setFrom(string $email, string $name = ''): void {}
        public function addAddress(string $email, string $name = ''): void
        {
            $this->to[] = trim($name . ' <' . $email . '>');
        }
        public function addAttachment(string $path, string $name = ''): void
        {
            $this->attachments[] = $name ?: basename($path);
        }
        public function send(): bool
        {
            $dir = __DIR__ . '/../mail/outbox';
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }
            $file = $dir . '/mail_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.html';
            $content = "<!-- To: " . implode(', ', $this->to) . "\nSubject: {$this->Subject}\nAttachments: " . implode(', ', $this->attachments) . " -->\n" . $this->Body;
            file_put_contents($file, $content);
            return true;
        }
    }
}

function createMailer()
{
    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = SMTP_USER !== '';
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        if (SMTP_ENCRYPTION !== '') {
            $mail->SMTPSecure = SMTP_ENCRYPTION;
        }
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
        $mail->isHTML(true);
        return $mail;
    }

    $mail = new EventHubLocalMailer();
    $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
    $mail->isHTML(true);
    return $mail;
}

function logMail(PDO $pdo, string $type, string $to, ?int $eventId, string $status, ?string $error = null): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO mail_logs (type, recipient, event_id, status, error_message, created_at)
             VALUES (:type, :recipient, :event_id, :status, :error, NOW())'
        );
        $stmt->execute([
            ':type' => $type,
            ':recipient' => $to,
            ':event_id' => $eventId,
            ':status' => $status,
            ':error' => $error,
        ]);
    } catch (Throwable $e) {
        error_log('[EventHub] mail log failed: ' . $e->getMessage());
    }
}

function logMailError(PDO $pdo, string $type, string $to, string $error, ?int $eventId = null): void
{
    logMail($pdo, $type, $to, $eventId, 'failed', $error);
}
