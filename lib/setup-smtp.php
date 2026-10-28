<?php
/**
 * Saves the SMTP login that the contact form (enquiry.php) sends with, then tests it.
 * Run it on the server from your own computer:
 *
 *   ssh -t vizibix.in@ssh.gb.stackcp.com "php ~/public_html/earthplatter/lib/setup-smtp.php"
 *
 * It asks for the mailbox password (Enter keeps the other settings as they are), logs in to
 * the SMTP server to check it, saves ~/earthplatter-private/smtp.php readable only by this
 * account, and can send a test email. Run it again whenever the mailbox password changes.
 */

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/mailer.php';

/** Asks a question on the terminal; an empty answer gives $default. */
function ask(string $question, string $default = '', bool $hidden = false): string
{
    echo $question, $default !== '' ? " [$default]" : '', ': ';
    $canHide = $hidden && function_exists('shell_exec');
    if ($canHide) {
        shell_exec('stty -echo 2>/dev/null');
    }
    $answer = rtrim((string) fgets(STDIN), "\r\n");
    if ($canHide) {
        shell_exec('stty echo 2>/dev/null');
        echo PHP_EOL;
    }
    if (!$hidden) {
        $answer = trim($answer);
    }
    return $answer !== '' ? $answer : $default;
}

function stop(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$old = ep_smtp_config() ?? [];
echo "SMTP login for the EarthPlatter contact form.\n";
echo $old ? 'Saved settings found. ' : '', "Press Enter to keep the value in [brackets].\n\n";

$config = [
    'host'     => ask('SMTP server', (string) ($old['host'] ?? 'smtp.stackmail.com')),
    'port'     => (int) ask('Port (465 = SSL, 587 = STARTTLS)', (string) ($old['port'] ?? 465)),
    'username' => ask('Login (the mailbox address)', (string) ($old['username'] ?? 'contact@earthplatter.com')),
];
$password = ask($old ? 'Password (Enter keeps the saved one)' : 'Password', '', true);
$config['password'] = $password !== '' ? $password : (string) ($old['password'] ?? '');
$config['from'] = ask('Send enquiries from', (string) ($old['from'] ?? $config['username']));
$to = ask('Send enquiries to (separate several with commas)', implode(', ', (array) ($old['to'] ?? 'contact@earthplatter.com')));
$config['to'] = array_values(array_filter(array_map('trim', explode(',', $to))));
if (count($config['to']) === 1) {
    $config['to'] = $config['to'][0];
}

if ($config['password'] === '') {
    stop('A password is needed. Nothing was saved.');
}
if ($config['port'] <= 0) {
    stop('The port must be a number, such as 465 or 587. Nothing was saved.');
}
foreach (array_merge([$config['from']], (array) $config['to']) as $address) {
    if (!PHPMailer::validateAddress($address)) {
        stop("\"$address\" isn't an email address. Nothing was saved.");
    }
}

echo "\nLogging in to {$config['host']}:{$config['port']} as {$config['username']}... ";
try {
    $mail = ep_mailer($config);
    $mail->smtpConnect();
    $mail->smtpClose();
} catch (Throwable $e) {
    echo "failed.\n";
    stop($e->getMessage() . "\nNothing was saved. Check the password and settings, then run this again.");
}
echo "OK\n";

$dir = ep_private_dir();
umask(077);
if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
    stop("Couldn't create $dir.");
}
chmod($dir, 0700);
$file = ep_smtp_config_path();
$php = "<?php\n// SMTP login for the contact form (enquiry.php). Written by lib/setup-smtp.php on "
    . date('Y-m-d') . ".\n// Not in git. Run lib/setup-smtp.php again to change it.\nreturn "
    . var_export($config, true) . ";\n";
if (file_put_contents($file, $php, LOCK_EX) === false) {
    stop("Couldn't write $file.");
}
chmod($file, 0600);
echo "Saved to $file\n";

$recipients = implode(', ', (array) $config['to']);
if (strtolower(ask("\nSend a test email to $recipients? (y/n)", 'y')) !== 'y') {
    exit(0);
}
try {
    $mail = ep_mailer($config);
    $mail->Subject = 'EarthPlatter website: SMTP test';
    $mail->Body = "This is a test from lib/setup-smtp.php on the web server.\n\n"
        . "If you can read it, enquiries from the contact form on earthplatter.com will reach this inbox.\n";
    $mail->send();
} catch (Throwable $e) {
    stop('Sending failed: ' . $e->getMessage());
}
echo "Sent. Check the inbox (and the spam folder).\n";
