<?php
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../pdf/ticket.php';

class SendConfirmation
{
    public static function send(PDO $pdo, array $event, int $registrationId, string $name, string $email, string $token): bool
    {
        $baseUrl = self::baseUrl();
        $ticketLink = $baseUrl . '/pdf/ticket.php?registration_id=' . $registrationId . '&token=' . urlencode($token);
        $unsubscribeLink = $baseUrl . '/events/unsubscribe.php?token=' . urlencode($token);

        $template = __DIR__ . '/templates/confirmation.html';
        $html = is_file($template) ? file_get_contents($template) : self::fallbackTemplate();
        $html = str_replace([
            '{{PARTICIPANT_NAME}}',
            '{{EVENT_TITLE}}',
            '{{EVENT_DATE}}',
            '{{EVENT_LOCATION}}',
            '{{UNSUBSCRIBE_LINK}}',
            '{{TICKET_LINK}}',
            '{{YEAR}}',
        ], [
            htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'),
            date('d/m/Y H:i', strtotime($event['event_date'])),
            htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($unsubscribeLink, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($ticketLink, ENT_QUOTES, 'UTF-8'),
            date('Y'),
        ], $html);

        $ticketPath = sys_get_temp_dir() . '/ticket_' . $registrationId . '.pdf';
        generateTicketPDF($pdo, $registrationId, $token, 'F', $ticketPath);

        try {
            $mail = createMailer();
            $mail->addAddress($email, $name);
            $mail->Subject = 'Confirmation inscription - ' . $event['title'];
            $mail->Body = $html;
            $mail->AltBody = strip_tags($html);
            $mail->addAttachment($ticketPath, 'ticket_' . $registrationId . '.pdf');
            $mail->send();
            logMail($pdo, 'confirmation', $email, (int)$event['id'], 'sent');
            @unlink($ticketPath);
            return true;
        } catch (Throwable $e) {
            logMailError($pdo, 'confirmation', $email, $e->getMessage(), (int)$event['id']);
            @unlink($ticketPath);
            return false;
        }
    }

    private static function baseUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/eventhub_mvp/index.html')), '/\\');
        return $scheme . '://' . $host . ($base === '' ? '' : $base);
    }

    private static function fallbackTemplate(): string
    {
        return '<h1>Confirmation EventHub Pro</h1><p>Bonjour {{PARTICIPANT_NAME}}, votre inscription a {{EVENT_TITLE}} est confirmee.</p><p>{{EVENT_DATE}} - {{EVENT_LOCATION}}</p><p><a href="{{TICKET_LINK}}">Ticket PDF</a> | <a href="{{UNSUBSCRIBE_LINK}}">Desinscription</a></p>';
    }
}
