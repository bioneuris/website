<?php
/**
 * Shared by enquiry.php (the contact form) and lib/setup-smtp.php (saves the SMTP login).
 *
 * The SMTP login is not in git. On the server it lives in ~/earthplatter-private/smtp.php:
 * the account's home folder is two levels above the website folder
 * (~/public_html/earthplatter), so the file is outside the web folder. It returns:
 *
 *   return [
 *       'host'     => 'smtp.stackmail.com',
 *       'port'     => 465,                          // 465 = SSL, 587 = STARTTLS
 *       'username' => 'contact@earthplatter.com',
 *       'password' => '...',
 *       'from'     => 'contact@earthplatter.com',   // the mailbox above
 *       'to'       => 'contact@earthplatter.com',   // where enquiries go (or a list)
 *   ];
 *
 * lib/setup-smtp.php writes it for you.
 */

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

/** ~/earthplatter-private: the SMTP login and the form's spam counter. */
function ep_private_dir(): string
{
    return dirname(__DIR__, 3) . '/earthplatter-private';
}

function ep_smtp_config_path(): string
{
    return ep_private_dir() . '/smtp.php';
}

/** The saved SMTP settings, or null if the file is missing or incomplete. */
function ep_smtp_config(): ?array
{
    $file = ep_smtp_config_path();
    if (!is_readable($file)) {
        return null;
    }
    $config = require $file;
    if (!is_array($config)) {
        return null;
    }
    foreach (['host', 'port', 'username', 'password', 'from', 'to'] as $key) {
        if (empty($config[$key])) {
            return null;
        }
    }
    return $config;
}

/** A PHPMailer that sends through the SMTP server in $config, from 'from' to 'to'. */
function ep_mailer(array $config): PHPMailer
{
    $mail = new PHPMailer(true); // failures throw exceptions
    $mail->isSMTP();
    $mail->Host = (string) $config['host'];
    $mail->Port = (int) $config['port'];
    $mail->SMTPSecure = $mail->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPAuth = true;
    $mail->Username = (string) $config['username'];
    $mail->Password = (string) $config['password'];
    $mail->Timeout = 20;
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->XMailer = ' '; // no X-Mailer header
    $mail->setFrom((string) $config['from'], 'EarthPlatter website');
    foreach ((array) $config['to'] as $to) {
        $mail->addAddress((string) $to);
    }
    return $mail;
}
