<?php
/**
 * Musawo - email through SMTP (PHPMailer).
 *
 * .env: SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_ENCRYPTION (tls|ssl|none),
 *       SMTP_FROM_EMAIL, SMTP_FROM_NAME
 *
 * When SMTP_HOST is empty nothing is sent. The message is written to
 * storage/logs/mail-YYYY-MM-DD.log instead, which is handy in development
 * (password-reset links can be read from the log).
 */

use PHPMailer\PHPMailer\PHPMailer;

function mail_configured(): bool
{
    return (string) env('SMTP_HOST', '') !== '';
}

/**
 * Send one email.
 * Returns ['ok' => bool, 'skipped' => bool, 'error' => ?string].
 */
function send_mail(string $toEmail, string $toName, string $subject, string $html, ?string $text = null): array
{
    $text = $text ?? trim(html_entity_decode(strip_tags(preg_replace('#<(br|/p|/h\d|/tr|/div)[^>]*>#i', "\n", $html) ?? $html), ENT_QUOTES, 'UTF-8'));

    if (!mail_configured()) {
        $entry = '[' . now() . '] TO: ' . $toEmail . ' | SUBJECT: ' . $subject . PHP_EOL . $text . PHP_EOL . str_repeat('-', 60) . PHP_EOL;
        @file_put_contents(storage_path('logs/mail-' . date('Y-m-d') . '.log'), $entry, FILE_APPEND | LOCK_EX);
        return ['ok' => false, 'skipped' => true, 'error' => 'SMTP is not configured. The email was written to the mail log.'];
    }

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) env('SMTP_HOST');
        $mail->Port = (int) env('SMTP_PORT', 587);
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 10;
        $user = (string) env('SMTP_USER', '');
        if ($user !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $user;
            $mail->Password = (string) env('SMTP_PASS', '');
        }
        $encryption = strtolower((string) env('SMTP_ENCRYPTION', 'tls'));
        if ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        $mail->setFrom((string) env('SMTP_FROM_EMAIL', 'no-reply@musawo.local'), (string) env('SMTP_FROM_NAME', 'Musawo'));
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body = $html;
        $mail->AltBody = $text;
        $mail->send();
        return ['ok' => true, 'skipped' => false, 'error' => null];
    } catch (Throwable $ex) {
        app_log('error', 'Email failed: ' . $ex->getMessage(), ['to' => $toEmail, 'subject' => $subject]);
        return ['ok' => false, 'skipped' => false, 'error' => mb_substr($ex->getMessage(), 0, 500)];
    }
}

/** Branded HTML wrapper used by every Musawo email. All dynamic values are escaped here. */
function mail_template(string $heading, array $paragraphs, ?string $actionText = null, ?string $actionUrl = null): string
{
    $body = '';
    foreach ($paragraphs as $paragraph) {
        $body .= '<p style="margin:0 0 14px;line-height:1.5;color:#1f2d2b;font-size:15px;">' . nl2br(e($paragraph)) . '</p>';
    }
    $button = '';
    if ($actionText !== null && $actionUrl !== null) {
        $button = '<p style="margin:22px 0;"><a href="' . e($actionUrl) . '" style="background:#0f766e;color:#ffffff;'
            . 'text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">' . e($actionText) . '</a></p>'
            . '<p style="margin:0 0 14px;font-size:12px;color:#5b6b68;">If the button does not work, copy this link into your browser:<br>'
            . e($actionUrl) . '</p>';
    }
    return '<!doctype html><html><body style="margin:0;padding:24px;background:#f4f8f7;font-family:Arial,Helvetica,sans-serif;">'
        . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;">'
        . '<div style="background:#0f766e;color:#ffffff;padding:18px 24px;font-size:20px;font-weight:700;">Musawo</div>'
        . '<div style="padding:24px;"><h1 style="margin:0 0 16px;font-size:19px;color:#134e4a;">' . e($heading) . '</h1>'
        . $body . $button
        . '<p style="margin:24px 0 0;font-size:12px;color:#5b6b68;">Musawo emergency medical routing, Mbarara University of Science and Technology. '
        . 'This is an automated message. In an emergency, do not reply to this email: use the app or call the emergency number.</p>'
        . '</div></div></body></html>';
}

/** Password-reset email with a one-hour link to the dashboard reset page (also used by app users). */
function mail_password_reset(array $user, string $token): array
{
    $url = full_url('/dashboard/reset-password.php', ['token' => $token]);
    $html = mail_template('Reset your password', [
        'Hello ' . $user['full_name'] . ',',
        'We received a request to reset your Musawo password. The link below works once and expires in 60 minutes.',
        'If you did not ask for this, you can ignore this email. Your password stays the same.',
    ], 'Choose a new password', $url);
    return send_mail($user['email'], $user['full_name'], 'Reset your Musawo password', $html);
}

/** Email-verification message with a 48-hour link. */
function mail_email_verification(array $user, string $token): array
{
    $url = full_url('/dashboard/verify-email.php', ['token' => $token]);
    $html = mail_template('Confirm your email address', [
        'Hello ' . $user['full_name'] . ',',
        'Welcome to Musawo. Please confirm that this email address is yours. The link expires in 48 hours.',
        'You can already use the app. Confirming your email lets us send you password resets and account notices.',
    ], 'Confirm my email', $url);
    return send_mail($user['email'], $user['full_name'], 'Confirm your Musawo email address', $html);
}

/** Generic notification email used by notify() for account events. */
function mail_notification(array $user, string $title, string $body, ?string $actionUrl = null, ?string $actionText = null): array
{
    $html = mail_template($title, ['Hello ' . $user['full_name'] . ',', $body], $actionUrl !== null ? ($actionText ?? 'Open Musawo') : null, $actionUrl);
    return send_mail($user['email'], $user['full_name'], 'Musawo: ' . $title, $html);
}
