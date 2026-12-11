<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Mail sender backed by PHPMailer.
 *
 * Sends via SMTP when MAIL_HOST is configured. Falls back to writing the
 * message to storage/mail/ when no SMTP is configured yet, so reset links
 * are still retrievable during local setup/dev.
 */
final class Mailer
{
    public static function send(string $toEmail, string $toName, string $subject, string $html): bool
    {
        $cfg = app_config()['mail'];

        if (empty($cfg['host'])) {
            self::logToFile($toEmail, $subject, $html);
            return true;
        }

        $mail = new PHPMailer(true);

        try {
            // --- Server settings ---
            $mail->isSMTP();
            $mail->Host       = $cfg['host'];
            $mail->Port       = (int)$cfg['port'];
            $mail->SMTPAuth   = !empty($cfg['username']);
            $mail->Username   = $cfg['username'] ?? '';
            $mail->Password   = $cfg['password'] ?? '';
            $mail->CharSet    = 'UTF-8';

            $encryption = strtolower($cfg['encryption'] ?? '');
            if ($encryption === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($encryption === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPAutoTLS = false;
            }

            // Timeout so a bad SMTP config doesn't hang the request forever.
            $mail->Timeout = 10;

            // --- Recipients ---
            $mail->setFrom($cfg['from_address'], $cfg['from_name'] ?? '');
            $mail->addAddress($toEmail, $toName);

            // --- Content ---
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = self::htmlToPlainText($html);

            $mail->send();
            return true;
        } catch (PHPMailerException $e) {
            error_log('Mailer error: ' . $mail->ErrorInfo);
            self::logToFile($toEmail, $subject, $html);
            return false;
        } catch (Throwable $e) {
            error_log('Mailer error: ' . $e->getMessage());
            self::logToFile($toEmail, $subject, $html);
            return false;
        }
    }

    private static function logToFile(string $toEmail, string $subject, string $html): void
    {
        $dir = __DIR__ . '/../storage/mail';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . date('Y-m-d_His') . '_' . preg_replace('/[^a-z0-9]+/i', '_', $toEmail) . '.html';
        file_put_contents($file, "Subject: $subject\nTo: $toEmail\n\n" . $html);
    }

    /** Very small HTML->text fallback for the AltBody part. */
    private static function htmlToPlainText(string $html): string
    {
        $text = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $text = preg_replace('/<\/p>/i', "\n\n", $text);
        $text = strip_tags($text);
        return trim(html_entity_decode($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
}