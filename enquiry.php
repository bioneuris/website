<?php
/**
 * The contact form's endpoint. contact.html posts each enquiry here as JSON, and this
 * script emails it to our mailbox through StackMail's SMTP server (lib/mailer.php says
 * where the login is kept). It answers {"success":true}, or {"success":false,"message":…}
 * with an error status. contact.html shows the message of a 4xx answer to the visitor.
 *
 * Spam guards: the hidden _honey field, a same-site Origin check, and at most
 * 5 enquiries an hour from one visitor and 50 an hour in total.
 */

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

require __DIR__ . '/lib/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

// field => [how messages name it, most characters allowed, required]
const FIELDS = [
    'name'        => ['your name', 100, true],
    'email'       => ['your email address', 254, true],
    'company'     => ['the company name', 150, false],
    'designation' => ['the designation', 100, false],
    'phone'       => ['your phone number', 40, true],
    'country'     => ['the country', 60, false],
    'subject'     => ['the subject', 200, true],
    'message'     => ['your requirements', 5000, true],
];

/** Sends the JSON answer and stops. */
function reply(int $status, string $message = ''): void
{
    http_response_code($status);
    $out = ['success' => $status < 300];
    if ($message !== '') {
        $out['message'] = $message;
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Counts the last hour's enquiries and says whether one more may be sent.
 * Visitors are told apart by a hash of their connection (StackCDN sits in front of the
 * server, so that's REMOTE_ADDR plus X-Forwarded-For), salted with a random key that is
 * replaced whenever the count empties, so no IP address is stored.
 */
function allow_another_enquiry(): bool
{
    $fh = @fopen(ep_private_dir() . '/enquiry-count.json', 'c+');
    if ($fh === false) {
        return true; // can't keep count: never block a real customer over it
    }
    flock($fh, LOCK_EX);
    $log = json_decode((string) stream_get_contents($fh), true);
    $now = time();
    $hits = array_values(array_filter(
        is_array($log['hits'] ?? null) ? $log['hits'] : [],
        static fn($hit) => is_array($hit) && ($hit[0] ?? 0) > $now - 3600
    ));
    $salt = $hits && is_string($log['salt'] ?? null) ? $log['salt'] : bin2hex(random_bytes(16));
    $visitor = hash_hmac('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''), $salt);
    $mine = count(array_filter($hits, static fn($hit) => ($hit[1] ?? '') === $visitor));
    $allowed = $mine < 5 && count($hits) < 50;
    if ($allowed) {
        $hits[] = [$now, $visitor];
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) json_encode(['salt' => $salt, 'hits' => $hits]));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $allowed;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    reply(405, 'Please use the form on the contact page.');
}

// Browsers send Origin with every POST: it must be this site.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if ($origin !== '' && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== $host) {
    reply(403, 'Please use the form on earthplatter.com.');
}

$raw = (string) file_get_contents('php://input', false, null, 0, 32769);
if (strlen($raw) > 32768) {
    reply(413, 'Your message is too long. Please shorten it.');
}
$data = json_decode($raw, true);
if (!is_array($data)) {
    reply(400, 'Sorry, we couldn’t read the form. Please try again.');
}

// Only bots fill the hidden field: tell them it worked and send nothing.
$honey = $data['_honey'] ?? '';
if (!is_string($honey) || trim($honey) !== '') {
    reply(200);
}

$f = [];
foreach (FIELDS as $key => [$label, $max, $required]) {
    $value = $data[$key] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        reply(400, "Please check $label.");
    }
    // Control characters become spaces; only the message keeps its line breaks and tabs.
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = trim((string) preg_replace($key === 'message' ? '/[\x00-\x08\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', ' ', $value));
    if ($required && $value === '') {
        reply(400, "Please enter $label.");
    }
    if (mb_strlen($value) > $max) {
        reply(400, "Please shorten $label.");
    }
    $f[$key] = $value;
}
if (!PHPMailer::validateAddress($f['email'])) {
    reply(400, 'Please enter a valid email address.');
}

$config = ep_smtp_config();
if ($config === null) {
    error_log('EarthPlatter enquiry: no SMTP login at ' . ep_smtp_config_path() . '. Run lib/setup-smtp.php on the server.');
    reply(500, 'Sorry, our form isn’t working right now.');
}

if (!allow_another_enquiry()) {
    reply(429, 'You’ve sent several messages in a short time. Please try again in an hour.');
}

// ---- the email ----
$esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$orDash = static fn(string $s): string => $s !== '' ? $s : '-';
$country = $f['country'] !== '' ? ' (' . $f['country'] . ')' : '';
$tel = (string) preg_replace('/[^\d+]/', '', $f['phone']);
$when = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('j M Y, g:i a') . ' IST';

$rows = [
    'Name'        => $esc($f['name']),
    'Email'       => '<a href="mailto:' . $esc($f['email']) . '" style="color:#275324">' . $esc($f['email']) . '</a>',
    'Phone'       => '<a href="tel:' . $esc($tel) . '" style="color:#275324">' . $esc($f['phone']) . '</a>' . $esc($country),
    'Company'     => $esc($orDash($f['company'])),
    'Designation' => $esc($orDash($f['designation'])),
    'Subject'     => $esc($f['subject']),
    'Requirements' => nl2br($esc($f['message']), false),
];
$cells = '';
foreach ($rows as $label => $value) {
    $cells .= '<tr><th align="left" valign="top" style="width:130px;padding:10px 12px;background:#eef3ea;border:1px solid #dce5d6;color:#275324">'
        . $label . '</th><td style="padding:10px 12px;border:1px solid #dce5d6">' . $value . '</td></tr>';
}
$footer = 'Sent from the contact form on earthplatter.com, ' . $when . '. Reply to this email to answer ' . $f['name'] . '.';
$html = '<!doctype html><html><body style="margin:0;padding:24px;background:#fdfcf8;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1f2a22">'
    . '<h1 style="margin:0 0 16px;font-size:20px;color:#275324">New enquiry from earthplatter.com</h1>'
    . '<table cellpadding="0" cellspacing="0" style="border-collapse:collapse;width:100%;max-width:640px;background:#ffffff">' . $cells . '</table>'
    . '<p style="margin:16px 0 0;font-size:13px;color:#5d6b60">' . $esc($footer) . '</p>'
    . '</body></html>';
$text = "New enquiry from earthplatter.com\n\n"
    . 'Name: ' . $f['name'] . "\n"
    . 'Email: ' . $f['email'] . "\n"
    . 'Phone: ' . $f['phone'] . $country . "\n"
    . 'Company: ' . $orDash($f['company']) . "\n"
    . 'Designation: ' . $orDash($f['designation']) . "\n"
    . 'Subject: ' . $f['subject'] . "\n\n"
    . "Requirements:\n" . $f['message'] . "\n\n"
    . $footer . "\n";

try {
    $mail = ep_mailer($config);
    $mail->addReplyTo($f['email'], $f['name']);
    $mail->Subject = 'EarthPlatter website enquiry: ' . $f['subject'];
    $mail->isHTML(true);
    $mail->Body = $html;
    $mail->AltBody = $text;
    $mail->send();
} catch (Throwable $e) {
    error_log('EarthPlatter enquiry: sending failed: ' . $e->getMessage());
    reply(502, 'Sorry, your message couldn’t be sent.');
}

reply(200);
