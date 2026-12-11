<?php
/**
 * Sets up the blog admin panel (/admin): saves the MySQL login, creates the tables,
 * sets the admin username and password, and makes the image folder. Run it on the server
 * from your own computer:
 *
 *   ssh -t vizibix.in@ssh.gb.stackcp.com "php ~/public_html/earthplatter/lib/setup-blog.php"
 *
 * First create the database and its user in StackCP (MySQL Databases); the panel shows the
 * database server's address. Run this again to change the admin password (Enter keeps the
 * saved database login) or after the database password changes.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/blog.php';

function ask(string $question, string $default = '', bool $hidden = false): string
{
    echo $question, $default !== '' ? " [$default]" : '', ': ';
    if ($hidden) {
        shell_exec('stty -echo 2>/dev/null');
    }
    $answer = rtrim((string) fgets(STDIN), "\r\n");
    if ($hidden) {
        shell_exec('stty echo 2>/dev/null');
        echo PHP_EOL;
    } else {
        $answer = trim($answer);
    }
    return $answer !== '' ? $answer : $default;
}

function stop(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

echo "EarthPlatter blog admin setup.\n\n";

// ---- 1. the database login ----
$old = ep_db_config();
$config = $old;
if ($old === null || strtolower(ask('A database login is saved. Change it? (y/n)', 'n')) === 'y') {
    preg_match('/host=([^;]+)/', (string) ($old['dsn'] ?? ''), $h);
    preg_match('/dbname=([^;]+)/', (string) ($old['dsn'] ?? ''), $n);
    echo "Enter the details StackCP shows under MySQL Databases.\n";
    $host = ask('Database server (host)', $h[1] ?? 'localhost');
    $name = ask('Database name', $n[1] ?? '');
    $user = ask('Database user', (string) ($old['user'] ?? ''));
    $pass = ask($old ? 'Database password (Enter keeps the saved one)' : 'Database password', '', true);
    if ($pass === '') {
        $pass = (string) ($old['password'] ?? '');
    }
    if ($name === '' || $user === '' || $pass === '') {
        stop('The database name, user and password are all needed. Nothing was saved.');
    }
    $config = [
        'dsn'      => "mysql:host=$host;dbname=$name;charset=utf8mb4",
        'user'     => $user,
        'password' => $pass,
        'secret'   => (string) ($old['secret'] ?? bin2hex(random_bytes(32))),
    ];
}

echo "\nConnecting to the database... ";
try {
    $db = ep_db($config);
    ep_create_tables($db);
} catch (Throwable $e) {
    echo "failed.\n";
    stop($e->getMessage() . "\nNothing was saved. Check the details in StackCP and run this again.");
}
echo "OK (tables ready)\n";

if ($config !== $old) {
    $dir = ep_private_dir();
    umask(077);
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
        stop("Couldn't create $dir.");
    }
    $php = "<?php\n// MySQL login for the blog admin panel (lib/blog.php). Written by lib/setup-blog.php on "
        . date('Y-m-d') . ".\n// Not in git. Run lib/setup-blog.php again to change it.\nreturn "
        . var_export($config, true) . ";\n";
    if (file_put_contents(ep_db_config_path(), $php, LOCK_EX) === false) {
        stop("Couldn't write " . ep_db_config_path() . '.');
    }
    chmod(ep_db_config_path(), 0600);
    echo 'Saved to ' . ep_db_config_path() . "\n";
}

// ---- 2. folders: login sessions (private) and uploaded images (public) ----
umask(022);
$sessions = ep_private_dir() . '/sessions';
if (!is_dir($sessions)) {
    mkdir($sessions, 0700, true);
}
chmod($sessions, 0700);
$uploads = ep_site_dir() . '/uploads/blog';
if (!is_dir($uploads) && !mkdir($uploads, 0755, true)) {
    stop("Couldn't create $uploads.");
}

// ---- 3. the admin login ----
$admin = $db->query('SELECT username FROM ep_admins ORDER BY id LIMIT 1')->fetch();
if ($admin && strtolower(ask("\nThe admin login is \"{$admin['username']}\". Change its username or password? (y/n)", 'n')) !== 'y') {
    echo "\nDone. Log in at " . EP_SITE . "/admin\n";
    exit(0);
}
echo "\n";
$username = ask('Admin username', $admin['username'] ?? 'admin');
if (!preg_match('/^[A-Za-z0-9._@-]{3,60}$/', $username)) {
    stop('Use 3 to 60 letters, numbers, dots, dashes or @ for the username.');
}
$password = ask('Admin password (at least 10 characters)', '', true);
if (mb_strlen($password) < 10) {
    stop('The password must be at least 10 characters. Nothing was changed.');
}
if (ask('Type the password again', '', true) !== $password) {
    stop('The two passwords are different. Nothing was changed.');
}
$hash = password_hash($password, PASSWORD_DEFAULT);
$now = ep_now()->format('Y-m-d H:i:s');
// One admin: replace whatever login was there.
$db->exec('DELETE FROM ep_admins');
$db->prepare('INSERT INTO ep_admins (username, password_hash, updated_at) VALUES (?, ?, ?)')->execute([$username, $hash, $now]);
// Log out anyone logged in with the old password.
foreach (glob($sessions . '/sess_*') ?: [] as $file) {
    @unlink($file);
}
echo "\nSaved. Log in at " . EP_SITE . "/admin as \"$username\".\n";
