<?php
/**
 * The blog admin panel, at https://earthplatter.com/admin (.htaccess serves this file there).
 * Log in, write a post, and press Publish: it goes live at /blog/YYYY/MM/<slug>, with its card
 * on /blog and an entry in /sitemap.xml. A post dated in the future goes live on that day.
 * Posts are kept in MySQL (lib/blog.php); setup and the password: lib/setup-blog.php.
 *
 * Safety: one admin login (password hashed), at most 5 wrong passwords per visitor in
 * 15 minutes and 50 in an hour in total, sessions stored in ~/earthplatter-private/sessions,
 * a cookie only sent to /admin over HTTPS, a CSRF token on every form, and no caching.
 */

declare(strict_types=1);

require __DIR__ . '/lib/blog.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, private');
header('Referrer-Policy: same-origin');

const IDLE_LIMIT = 7200;      // logged out after 2 hours without activity
const SESSION_LIMIT = 43200;  // and after 12 hours in any case

// ---------------------------------------------------------------------------
// Page layout
// ---------------------------------------------------------------------------

function page(string $title, string $content, string $script = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    $e = 'ep_esc';
    $nav = !empty($_SESSION['admin'])
        ? '<nav class="bar-nav"><a href="/admin">Posts</a><a href="/admin?new=1">New post</a><a href="/blog" target="_blank" rel="noopener">View blog</a>'
          . '<form method="post" action="/admin"><input type="hidden" name="action" value="logout" />' . csrf_field() . '<button class="link" type="submit">Log out</button></form></nav>'
        : '';
    echo <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="robots" content="noindex, nofollow" />
  <title>{$e($title)} · EarthPlatter admin</title>
  <link rel="icon" type="image/png" href="/assets/favicon.png" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Lora:wght@600;700&family=Karla:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link href="/assets/site.css" rel="stylesheet" />
  <style>
    body { min-height: 100vh; }
    .bar { background: var(--surface); border-bottom: 1px solid var(--line); }
    .bar .wrap { display: flex; align-items: center; justify-content: space-between; gap: 16px; min-height: 64px; flex-wrap: wrap; }
    .bar-brand { display: flex; align-items: center; gap: 10px; text-decoration: none; color: var(--ink); font-weight: 700; }
    .bar-brand img { width: 34px; height: 34px; }
    .bar-nav { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }
    .bar-nav a, .link { font: inherit; font-weight: 600; font-size: 15px; color: var(--ink-soft); text-decoration: none; padding: 8px 12px; border-radius: 999px; background: none; border: 0; cursor: pointer; }
    .bar-nav a:hover, .link:hover { background: var(--green-tint); color: var(--green-dark); }
    .bar-nav form { margin: 0; }
    main { padding: 36px 0 80px; }
    h1 { font-size: clamp(1.7rem, 3vw, 2.2rem); margin: 0 0 20px; }
    .card { background: var(--surface); border: 1px solid var(--line); border-radius: 18px; padding: 24px; }
    .login { max-width: 400px; margin: 40px auto; }
    label { display: block; font-weight: 700; font-size: 14.5px; margin: 0 0 6px; }
    .hint { font-weight: 400; color: var(--ink-soft); font-size: 13.5px; }
    input[type=text], input[type=password], input[type=date], select, textarea {
      width: 100%; font: inherit; font-size: 16px; padding: 10px 12px; border: 1px solid #d6d3c6; border-radius: 10px; background: #fff; color: var(--ink); }
    input:focus, select:focus, textarea:focus { outline: 2px solid var(--green); outline-offset: 0; border-color: var(--green); }
    textarea { min-height: 460px; line-height: 1.6; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 15px; resize: vertical; }
    .field { margin: 0 0 18px; }
    .row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .btn { display: inline-flex; align-items: center; gap: 6px; font: inherit; font-weight: 700; font-size: 15px; padding: 11px 20px; border-radius: 999px; border: 1px solid transparent; background: var(--green); color: #fff; cursor: pointer; text-decoration: none; }
    .btn:hover { background: var(--green-dark); }
    .btn-quiet { background: var(--green-tint); color: var(--green-dark); }
    .btn-quiet:hover { background: #d6e7d1; }
    .btn-danger { background: #fff; color: #a33a2b; border-color: #e5c2bb; }
    .btn-danger:hover { background: #fbecea; }
    .btn-small { padding: 7px 14px; font-size: 14px; }
    .actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
    .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 20px; font-weight: 600; }
    .msg-ok { background: var(--green-tint); color: var(--green-dark); }
    .msg-err { background: #fbecea; color: #8d2f22; }
    .msg ul { margin: 6px 0 0; padding-left: 20px; font-weight: 500; }
    table.posts { width: 100%; border-collapse: collapse; background: var(--surface); border: 1px solid var(--line); border-radius: 16px; overflow: hidden; }
    .posts th, .posts td { text-align: left; padding: 12px 14px; border-bottom: 1px solid var(--line); vertical-align: middle; }
    .posts th { font-size: 13px; text-transform: uppercase; letter-spacing: .05em; color: var(--ink-soft); background: #faf9f4; }
    .posts td a.t { font-weight: 700; color: var(--ink); text-decoration: none; }
    .posts td a.t:hover { color: var(--green-dark); text-decoration: underline; }
    .badge { display: inline-block; font-size: 12.5px; font-weight: 700; padding: 3px 10px; border-radius: 999px; }
    .b-live { background: var(--green-tint); color: var(--green-dark); }
    .b-scheduled { background: #fff4d6; color: #7a5a00; }
    .b-draft { background: #eeede7; color: var(--ink-soft); }
    .empty { padding: 40px; text-align: center; color: var(--ink-soft); }
    .editor-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 24px; align-items: start; }
    .side { position: sticky; top: 16px; display: grid; gap: 16px; }
    .tabs { display: flex; gap: 4px; margin: 0 0 8px; }
    .tabs button { font: inherit; font-weight: 700; font-size: 14px; padding: 7px 14px; border-radius: 999px; border: 0; background: none; color: var(--ink-soft); cursor: pointer; }
    .tabs button[aria-selected=true] { background: var(--green-tint); color: var(--green-dark); }
    .toolbar { display: flex; flex-wrap: wrap; gap: 4px; padding: 6px; border: 1px solid #d6d3c6; border-bottom: 0; border-radius: 10px 10px 0 0; background: #faf9f4; }
    .toolbar button { font: inherit; font-size: 14px; font-weight: 700; min-width: 36px; padding: 6px 10px; border: 1px solid transparent; border-radius: 8px; background: none; color: var(--ink); cursor: pointer; }
    .toolbar button:hover { background: #fff; border-color: var(--line); }
    .toolbar + textarea { border-radius: 0 0 10px 10px; }
    .preview { min-height: 460px; padding: 8px 28px 28px; border: 1px solid var(--line); border-radius: 10px; background: #fff; }
    .preview h2 { font-size: 1.6rem; margin: 30px 0 10px; }
    .preview h3 { font-family: 'Karla', sans-serif; font-size: 19px; margin: 24px 0 8px; }
    .preview p, .preview li { font-size: 16.5px; line-height: 1.75; color: var(--ink-soft); }
    .preview strong { color: var(--ink); }
    .preview blockquote { margin: 20px 0; padding-left: 18px; border-left: 3px solid var(--green); }
    .preview figure { margin: 20px 0; } .preview figure img { border-radius: 14px; height: auto; }
    .preview figcaption { font-size: 14px; color: var(--ink-soft); margin-top: 6px; }
    .preview table { width: 100%; border-collapse: collapse; } .preview th, .preview td { border: 1px solid var(--line); padding: 8px 12px; text-align: left; }
    .preview th { background: var(--green-tint); }
    .count { float: right; font-weight: 400; font-size: 13px; color: var(--ink-soft); }
    .count.bad { color: #a33a2b; font-weight: 700; }
    .cover-box img { width: 100%; height: auto; border-radius: 12px; margin: 0 0 10px; border: 1px solid var(--line); }
    .help { font-size: 14px; color: var(--ink-soft); line-height: 1.6; }
    .help code { background: #f1efe6; padding: 1px 5px; border-radius: 5px; font-size: 13px; }
    .help p { margin: 0 0 8px; }
    .url { font-size: 13.5px; color: var(--ink-soft); word-break: break-all; margin: 6px 0 0; }
    .sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
    @media (max-width: 960px) { .editor-layout { grid-template-columns: 1fr; } .side { position: static; } }
    @media (max-width: 600px) { .row { grid-template-columns: 1fr; } .posts .hide-sm { display: none; } .preview { padding: 4px 16px 16px; } }
  </style>
</head>
<body>
  <header class="bar"><div class="wrap">
    <a class="bar-brand" href="/admin"><img src="/assets/earthplatter-emblem.webp" alt="" width="34" height="34" />EarthPlatter blog admin</a>
    {$nav}
  </div></header>
  <main><div class="wrap">
{$content}
  </div></main>
  {$script}
</body>
</html>
HTML;
    exit;
}

function fail_page(string $message): void
{
    http_response_code(503);
    page('Not available', '<div class="card login"><h1>Admin not available</h1><p>' . ep_esc($message) . '</p></div>');
}

function json_reply(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function redirect(string $to): void
{
    header('Location: ' . $to, true, 303);
    exit;
}

function flash(string $text, bool $ok = true): void
{
    $_SESSION['flash'] = [$text, $ok];
}

function take_flash(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    [$text, $ok] = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<div class="msg ' . ($ok ? 'msg-ok' : 'msg-err') . '" role="status">' . ep_esc($text) . '</div>';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '" />';
}

/** A hash of the visitor's connection, for the login limit (no IP address is stored). */
function visitor_key(string $secret): string
{
    return hash_hmac('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''), $secret);
}

// ---------------------------------------------------------------------------
// Start: database and session
// ---------------------------------------------------------------------------

$config = ep_db_config();
if ($config === null) {
    fail_page('The admin panel isn’t set up yet. Run lib/setup-blog.php on the server (see CLAUDE.md).');
}
try {
    $db = ep_db();
} catch (Throwable $e) {
    error_log('EarthPlatter admin: ' . $e->getMessage());
    fail_page('The database can’t be reached right now. Please try again in a few minutes.');
}

$sessionDir = ep_private_dir() . '/sessions';
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0700, true);
}
session_save_path($sessionDir);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', (string) SESSION_LIMIT);
session_name('ep_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

$now = time();
if (!empty($_SESSION['admin'])) {
    if ($now - ($_SESSION['seen'] ?? 0) > IDLE_LIMIT || $now - ($_SESSION['since'] ?? 0) > SESSION_LIMIT) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('You were logged out after a while without activity. Please log in again.', false);
    } else {
        $_SESSION['seen'] = $now;
    }
}
$loggedIn = !empty($_SESSION['admin']);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_POST['action'] ?? '');
$wantsJson = in_array($action, ['preview', 'upload'], true);

// ---------------------------------------------------------------------------
// Every POST: same site, a valid CSRF token
// ---------------------------------------------------------------------------

if ($method === 'POST') {
    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        json_reply(413, ['error' => 'That file is too big. Images can be up to 2 MB.']);
    }
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $token = (string) ($_POST['csrf'] ?? '');
    if (($origin !== '' && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== $host)
        || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        if ($wantsJson) {
            json_reply(403, ['error' => 'Your session has expired. Reload the page and log in again.']);
        }
        flash('That form had expired, so nothing was changed. Please try again.', false);
        redirect('/admin');
    }
}

// ---------------------------------------------------------------------------
// Log in / log out
// ---------------------------------------------------------------------------

if ($method === 'POST' && $action === 'login') {
    $who = visitor_key((string) $config['secret']);
    $stamp = static fn(int $ago): string => ep_now()->modify("-$ago seconds")->format('Y-m-d H:i:s');
    $db->prepare('DELETE FROM ep_login_attempts WHERE at < ?')->execute([$stamp(86400)]);
    $mine = $db->prepare('SELECT COUNT(*) FROM ep_login_attempts WHERE who = ? AND at > ?');
    $mine->execute([$who, $stamp(900)]);
    $all = $db->prepare('SELECT COUNT(*) FROM ep_login_attempts WHERE at > ?');
    $all->execute([$stamp(3600)]);
    if ((int) $mine->fetchColumn() >= 5 || (int) $all->fetchColumn() >= 50) {
        flash('Too many wrong passwords. Please wait 15 minutes and try again.', false);
        redirect('/admin');
    }
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $q = $db->prepare('SELECT * FROM ep_admins WHERE username = ?');
    $q->execute([$username]);
    $admin = $q->fetch();
    // Check a dummy hash for unknown names, so both cases take the same time.
    $hash = $admin['password_hash'] ?? password_hash(random_bytes(16), PASSWORD_DEFAULT);
    if (!password_verify($password, $hash) || !$admin) {
        $db->prepare('INSERT INTO ep_login_attempts (who, at) VALUES (?, ?)')->execute([$who, ep_now()->format('Y-m-d H:i:s')]);
        flash('Wrong username or password.', false);
        redirect('/admin');
    }
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $db->prepare('UPDATE ep_admins SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
    }
    $db->prepare('DELETE FROM ep_login_attempts WHERE who = ?')->execute([$who]);
    session_regenerate_id(true);
    $_SESSION = ['admin' => $admin['username'], 'since' => $now, 'seen' => $now, 'csrf' => bin2hex(random_bytes(32))];
    redirect('/admin');
}

if ($method === 'POST' && $action === 'logout') {
    $_SESSION = [];
    session_regenerate_id(true);
    flash('Logged out.');
    redirect('/admin');
}

if (!$loggedIn) {
    if ($wantsJson) {
        json_reply(401, ['error' => 'You were logged out. Reload the page and log in again.']);
    }
    $content = '<div class="card login"><h1>Log in</h1>' . take_flash() . '
      <form method="post" action="/admin">
        <input type="hidden" name="action" value="login" />' . csrf_field() . '
        <div class="field"><label for="username">Username</label><input type="text" id="username" name="username" autocomplete="username" required autofocus /></div>
        <div class="field"><label for="password">Password</label><input type="password" id="password" name="password" autocomplete="current-password" required /></div>
        <button class="btn" type="submit">Log in</button>
      </form></div>';
    page('Log in', $content);
}

// ---------------------------------------------------------------------------
// Logged in from here on
// ---------------------------------------------------------------------------

function find_post(PDO $db, int $id): ?array
{
    $q = $db->prepare('SELECT * FROM ep_posts WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

/** Live preview of the body while writing. */
if ($method === 'POST' && $action === 'preview') {
    json_reply(200, ['html' => ep_markdown((string) ($_POST['body'] ?? ''))]);
}

/** An uploaded image: shrunk to at most 1600px wide, saved as WebP in uploads/blog/YYYY/MM/. */
if ($method === 'POST' && $action === 'upload') {
    $file = $_FILES['image'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        json_reply(400, ['error' => in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'That image is too big. Images can be up to 2 MB.' : 'The image didn’t upload. Please try again.']);
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        json_reply(400, ['error' => 'Please choose a JPG, PNG, WebP or GIF image.']);
    }
    if ($info[0] * $info[1] > 30_000_000) {
        json_reply(400, ['error' => 'That image is too large in pixels. Please use a smaller copy.']);
    }
    ini_set('memory_limit', '256M');
    $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
    if (!$src) {
        json_reply(400, ['error' => 'That image couldn’t be read.']);
    }
    // Phone photos are often stored sideways with a rotation note (EXIF).
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($file['tmp_name']);
        $turn = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
        if ($turn !== 0 && ($rotated = imagerotate($src, $turn, 0))) {
            $src = $rotated;
        }
    }
    imagepalettetotruecolor($src);
    $w = imagesx($src);
    $h = imagesy($src);
    if ($w > 1600) {
        $nw = 1600;
        $nh = (int) round($h * 1600 / $w);
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $src = $out;
        [$w, $h] = [$nw, $nh];
    }
    imagesavealpha($src, true);
    $folder = '/uploads/blog/' . ep_now()->format('Y/m');
    if (!is_dir(ep_site_dir() . $folder) && !@mkdir(ep_site_dir() . $folder, 0755, true)) {
        json_reply(500, ['error' => 'The image folder couldn’t be created on the server.']);
    }
    $base = ep_slugify((string) pathinfo((string) $file['name'], PATHINFO_FILENAME)) ?: 'image';
    $url = $folder . '/' . substr($base, 0, 60) . '-' . bin2hex(random_bytes(3)) . '.webp';
    if (!imagewebp($src, ep_site_dir() . $url, 82)) {
        json_reply(500, ['error' => 'The image couldn’t be saved.']);
    }
    @chmod(ep_site_dir() . $url, 0644);
    json_reply(200, ['url' => $url, 'width' => $w, 'height' => $h]);
}

if ($method === 'POST' && $action === 'delete') {
    $post = find_post($db, (int) ($_POST['id'] ?? 0));
    if ($post) {
        $db->prepare('DELETE FROM ep_posts WHERE id = ?')->execute([$post['id']]);
        flash('Deleted "' . $post['title'] . '".');
    }
    redirect('/admin');
}

// ---- Save (draft, publish/schedule, unpublish) ----
$errors = [];
$form = null;
if ($method === 'POST' && $action === 'save') {
    $id = (int) ($_POST['id'] ?? 0);
    $existing = $id ? find_post($db, $id) : null;
    if ($id && !$existing) {
        flash('That post no longer exists.', false);
        redirect('/admin');
    }
    $do = (string) ($_POST['do'] ?? 'draft');
    $clean = static fn(string $key, int $max): string => mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) ($_POST[$key] ?? ''))), 0, $max);
    $form = [
        'id'           => $id,
        'title'        => $clean('title', 200),
        'seo_title'    => $clean('seo_title', 200),
        'slug'         => strtolower($clean('slug', 120)),
        'category'     => $clean('category', 60),
        'description'  => $clean('description', 300),
        'body'         => str_replace(["\r\n", "\r"], "\n", (string) ($_POST['body'] ?? '')),
        'cover'        => $clean('cover', 255),
        'cover_alt'    => $clean('cover_alt', 200),
        'products'     => $clean('products', 30),
        'published_on' => $clean('published_on', 10),
        'status'       => $existing['status'] ?? 'draft',
        'updated_at'   => $existing['updated_at'] ?? '',
    ];
    $status = $do === 'publish' ? 'published' : ($do === 'unpublish' ? 'draft' : ($existing['status'] ?? 'draft'));

    if (mb_strlen($form['title']) < 3) {
        $errors[] = 'Write a title.';
    }
    if ($form['slug'] === '') {
        $form['slug'] = ep_slugify($form['title']);
    }
    if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $form['slug']) || strlen($form['slug']) > 100) {
        $errors[] = 'The web address may use only small letters, numbers and dashes (like "bagasse-bowls-for-soup").';
    }
    if (!in_array($form['category'], EP_CATEGORIES, true)) {
        $errors[] = 'Choose a category.';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $form['published_on']);
    if (!$date || $date->format('Y-m-d') !== $form['published_on']) {
        $errors[] = 'Choose a date.';
    }
    if ($form['products'] !== '' && !isset(EP_PRODUCT_LINKS[$form['products']])) {
        $form['products'] = '';
    }
    if ($form['cover'] !== '' && (!str_starts_with($form['cover'], '/uploads/blog/') || !ep_image_size($form['cover']))) {
        $errors[] = 'The cover image is missing on the server. Upload it again.';
    }
    if (mb_strlen($form['body']) > 200000) {
        $errors[] = 'The post is too long.';
    }
    // Unique address: no other database post, and no static post file, with the same name.
    $dupe = $db->prepare('SELECT id FROM ep_posts WHERE slug = ? AND id <> ?');
    $dupe->execute([$form['slug'], $id]);
    if ($dupe->fetch() || glob(ep_site_dir() . '/blog/*/*/' . $form['slug'] . '.html')) {
        $errors[] = 'Another post already uses the web address "' . $form['slug'] . '". Change it.';
    }
    if ($status === 'published') {
        if (mb_strlen($form['description']) < 50) {
            $errors[] = 'Write a short description of at least 50 characters (it shows on Google and on the /blog card).';
        }
        if (str_word_count(strip_tags(ep_markdown($form['body']))) < 50) {
            $errors[] = 'The post needs some text before it can be published.';
        }
        if (preg_match(EP_BANNED, $form['title'] . ' ' . $form['seo_title'] . ' ' . $form['description'] . ' ' . $form['body'], $m)) {
            $errors[] = 'The post uses "' . $m[0] . '". EarthPlatter is a supplier: don’t use manufacturer, factory or distributor words, or the old name.';
        }
    }

    if (!$errors) {
        $stamp = ep_now()->format('Y-m-d H:i:s');
        $values = [$form['slug'], $form['title'], $form['seo_title'], $form['category'], $form['description'], $form['body'],
            $form['cover'], $form['cover_alt'], $form['products'], $status, $form['published_on'], $stamp];
        if ($existing) {
            $db->prepare('UPDATE ep_posts SET slug = ?, title = ?, seo_title = ?, category = ?, description = ?, body = ?, cover = ?, cover_alt = ?, products = ?, status = ?, published_on = ?, updated_at = ? WHERE id = ?')
                ->execute([...$values, $id]);
        } else {
            $db->prepare('INSERT INTO ep_posts (slug, title, seo_title, category, description, body, cover, cover_alt, products, status, published_on, updated_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$values, $stamp]);
            $id = (int) $db->lastInsertId();
        }
        $saved = find_post($db, $id);
        $state = ep_post_state($saved);
        flash(match (true) {
            $do === 'unpublish' => 'Unpublished. The post is a draft again and no longer on the site.',
            $state === 'live' => 'Published! It’s live at earthplatter.com' . ep_post_path($saved) . ' (the /blog list updates within 10 minutes).',
            $state === 'scheduled' => 'Scheduled. It goes live by itself on ' . ep_date_text($saved['published_on']) . '.',
            default => 'Draft saved.',
        });
        redirect('/admin?edit=' . $id);
    }
}

// ---- View a post as it will look (drafts and scheduled posts too) ----
if (isset($_GET['view'])) {
    $post = find_post($db, (int) $_GET['view']);
    if (!$post) {
        redirect('/admin');
    }
    header('Content-Type: text/html; charset=utf-8');
    echo ep_render_post($post, true);
    exit;
}

// ---- The editor ----
if ($form !== null || isset($_GET['edit']) || isset($_GET['new'])) {
    if ($form === null) {
        $form = isset($_GET['edit']) ? find_post($db, (int) $_GET['edit']) : null;
        if (isset($_GET['edit']) && !$form) {
            flash('That post no longer exists.', false);
            redirect('/admin');
        }
        $form ??= ['id' => 0, 'title' => '', 'seo_title' => '', 'slug' => '', 'category' => '', 'description' => '', 'body' => '',
            'cover' => '', 'cover_alt' => '', 'products' => '', 'published_on' => ep_today(), 'status' => 'draft', 'updated_at' => ''];
    }
    $e = 'ep_esc';
    $id = (int) $form['id'];
    $state = $id ? ep_post_state($form) : 'draft';
    $wasLive = $id && $state === 'live';

    $msg = take_flash();
    if ($errors) {
        $msg .= '<div class="msg msg-err" role="alert">Not saved yet:<ul><li>' . implode('</li><li>', array_map('ep_esc', $errors)) . '</li></ul></div>';
    }
    $cats = '<option value="">Choose…</option>';
    foreach (EP_CATEGORIES as $c) {
        $cats .= '<option' . ($form['category'] === $c ? ' selected' : '') . '>' . $e($c) . '</option>';
    }
    $prods = '<option value="">None</option>';
    foreach (EP_PRODUCT_LINKS as $k => $name) {
        $prods .= '<option value="' . $k . '"' . ($form['products'] === $k ? ' selected' : '') . '>' . $e($name) . '</option>';
    }
    $badge = ['live' => '<span class="badge b-live">Live</span>', 'scheduled' => '<span class="badge b-scheduled">Scheduled</span>', 'draft' => '<span class="badge b-draft">Draft</span>'][$state];
    $isPublished = ($form['status'] ?? '') === 'published';
    $buttons = '<button class="btn" type="submit" name="do" value="publish" id="publish">' . ($isPublished ? 'Update' : 'Publish') . '</button>';
    $buttons .= $isPublished
        ? '<button class="btn btn-quiet" type="submit" name="do" value="unpublish">Unpublish</button>'
        : '<button class="btn btn-quiet" type="submit" name="do" value="draft">Save draft</button>';
    $viewLink = $id ? '<a class="btn btn-quiet btn-small" href="/admin?view=' . $id . '" target="_blank" rel="noopener">View page</a>' : '';
    $liveLink = $wasLive ? '<a class="btn btn-quiet btn-small" href="' . $e(ep_post_path($form)) . '" target="_blank" rel="noopener">Open live post</a>' : '';
    $coverImg = $form['cover'] !== '' ? '<img src="' . $e($form['cover']) . '" alt="" />' : '';
    $deleteForm = $id ? '<form method="post" action="/admin" onsubmit="return confirm(\'Delete this post for good? This can’t be undone.\')">'
        . '<input type="hidden" name="action" value="delete" /><input type="hidden" name="id" value="' . $id . '" />' . csrf_field()
        . '<button class="btn btn-danger btn-small" type="submit">Delete post</button></form>' : '';
    $movedNote = $wasLive ? '<p class="hint">This post is live: changing its date or web address moves it to a new address.</p>' : '';

    $content = <<<HTML
<h1>{$e($id ? 'Edit post' : 'New post')} {$badge}</h1>
{$msg}
<form method="post" action="/admin" id="editor">
  <input type="hidden" name="action" value="save" />
  <input type="hidden" name="id" value="{$id}" />
  <input type="hidden" name="csrf" value="{$e(csrf_token())}" />
  <input type="hidden" name="cover" id="cover" value="{$e($form['cover'])}" />
  <div class="editor-layout">
    <div>
      <div class="field"><label for="title">Title <span class="count" id="title-count"></span></label>
        <input type="text" id="title" name="title" value="{$e($form['title'])}" maxlength="200" required placeholder="e.g. How many bagasse plates do I need for a wedding?" /></div>
      <div class="field"><label for="description">Short description <span class="hint">(Google and the /blog card show it; 120–160 characters is best)</span> <span class="count" id="desc-count"></span></label>
        <input type="text" id="description" name="description" value="{$e($form['description'])}" maxlength="300" /></div>
      <div class="field">
        <div class="tabs" role="tablist"><button type="button" role="tab" aria-selected="true" id="tab-write">Write</button><button type="button" role="tab" aria-selected="false" id="tab-preview">Preview</button></div>
        <div id="write-pane">
          <div class="toolbar" aria-label="Formatting">
            <button type="button" data-md="h2" title="Heading">H2</button>
            <button type="button" data-md="h3" title="Smaller heading">H3</button>
            <button type="button" data-md="bold" title="Bold"><b>B</b></button>
            <button type="button" data-md="italic" title="Italic"><i>I</i></button>
            <button type="button" data-md="link" title="Link">Link</button>
            <button type="button" data-md="ul" title="Bulleted list">• List</button>
            <button type="button" data-md="ol" title="Numbered list">1. List</button>
            <button type="button" data-md="quote" title="Quote">“ Quote</button>
            <button type="button" data-md="table" title="Table">Table</button>
            <button type="button" data-md="image" title="Upload an image">Image</button>
          </div>
          <label class="sr" for="body">Post text</label>
          <textarea id="body" name="body" spellcheck="true">{$e($form['body'])}</textarea>
          <p class="url"><span id="word-count"></span></p>
        </div>
        <div id="preview-pane" class="preview" hidden></div>
      </div>
    </div>
    <div class="side">
      <div class="card">
        <div class="actions">{$buttons}</div>
        <p class="url" id="when-note"></p>
        <div class="actions" style="margin-top:10px">{$viewLink}{$liveLink}</div>
      </div>
      <div class="card">
        <div class="field"><label for="published_on">Date <span class="hint">(a future date schedules it)</span></label>
          <input type="date" id="published_on" name="published_on" value="{$e($form['published_on'])}" required /></div>
        <div class="field"><label for="category">Category</label><select id="category" name="category" required>{$cats}</select></div>
        <div class="field"><label for="slug">Web address</label>
          <input type="text" id="slug" name="slug" value="{$e($form['slug'])}" maxlength="100" pattern="[a-z0-9]+(-[a-z0-9]+)*" />
          <p class="url" id="url-preview"></p>{$movedNote}</div>
        <div class="field"><label for="products">Product button <span class="hint">(at the end of the post)</span></label><select id="products" name="products">{$prods}</select></div>
        <div class="field" style="margin:0"><label for="seo_title">Google title <span class="hint">(optional; the title is used if empty)</span> <span class="count" id="seo-count"></span></label>
          <input type="text" id="seo_title" name="seo_title" value="{$e($form['seo_title'])}" maxlength="200" /></div>
      </div>
      <div class="card cover-box">
        <label>Cover image <span class="hint">(optional; also the WhatsApp/LinkedIn preview)</span></label>
        <div id="cover-preview">{$coverImg}</div>
        <div class="field"><label for="cover_alt" class="hint">Describe the image</label><input type="text" id="cover_alt" name="cover_alt" value="{$e($form['cover_alt'])}" maxlength="200" /></div>
        <div class="actions"><button class="btn btn-quiet btn-small" type="button" id="cover-pick">Upload cover</button><button class="btn btn-quiet btn-small" type="button" id="cover-remove">Remove</button></div>
      </div>
      <div class="card help">
        <p><strong>Formatting</strong></p>
        <p><code>## Heading</code> &nbsp; <code>**bold**</code> &nbsp; <code>*italic*</code></p>
        <p><code>[link text](/products#plates)</code></p>
        <p><code>- item</code> for a list, <code>1. item</code> for numbers, <code>&gt; quote</code></p>
        <p>Leave an empty line between paragraphs. Link to a product category and to <code>/contact</code>.</p>
        <p>Write EarthPlatter as a <strong>supplier</strong>: never manufacturer, factory or distributor.</p>
      </div>
    </div>
  </div>
</form>
<div class="actions" style="margin-top:24px">{$deleteForm}</div>
<input type="file" id="file" accept="image/jpeg,image/png,image/webp,image/gif" hidden />
HTML;

    $today = ep_today();
    $script = '<script>' . str_replace(['__TODAY__', '__PUBLISHED__'], [$today, $isPublished ? 'true' : 'false'], <<<'JS'
(() => {
  const $ = (id) => document.getElementById(id);
  const form = $('editor'), body = $('body'), title = $('title'), slug = $('slug'), date = $('published_on');
  const csrf = form.querySelector('[name=csrf]').value;
  const today = '__TODAY__', published = __PUBLISHED__;
  let dirty = false, slugTouched = slug.value !== '';
  form.addEventListener('input', () => { dirty = true; });
  form.addEventListener('submit', () => { dirty = false; });
  window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  const slugify = (s) => s.normalize('NFKD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 100);
  const months = ['01','02','03','04','05','06','07','08','09','10','11','12'];
  function update() {
    if (!slugTouched) slug.value = slugify(title.value);
    const d = date.value || today;
    $('url-preview').textContent = 'earthplatter.com/blog/' + d.slice(0, 4) + '/' + d.slice(5, 7) + '/' + (slug.value || '…');
    const count = (el, out, lo, hi) => { const n = el.value.length; out.textContent = n + ' characters'; out.classList.toggle('bad', n > 0 && (n < lo || n > hi)); };
    count($('description'), $('desc-count'), 50, 170);
    count(title, $('title-count'), 3, 90);
    count($('seo_title'), $('seo-count'), 0, 65);
    const words = (body.value.match(/[A-Za-z0-9’']+/g) || []).length;
    $('word-count').textContent = words + ' words' + (words < 800 ? ' (aim for 800–1,500)' : '');
    const future = date.value > today;
    const pub = $('publish');
    pub.textContent = future ? (published ? 'Update (scheduled)' : 'Schedule') : (published ? 'Update' : 'Publish');
    $('when-note').textContent = future ? 'Goes live by itself on ' + new Date(date.value + 'T00:00').toLocaleDateString('en-IN', { day: 'numeric', month: 'long', year: 'numeric' }) + '.' : (published ? '' : 'Publishing makes it live right away.');
  }
  slug.addEventListener('input', () => { slugTouched = slug.value !== ''; slug.value = slug.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'); update(); });
  form.addEventListener('input', update);
  update();

  // ---- toolbar ----
  function wrap(before, after, placeholder) {
    const s = body.selectionStart, e = body.selectionEnd, sel = body.value.slice(s, e) || placeholder;
    body.setRangeText(before + sel + after, s, e, 'end');
    body.setSelectionRange(s + before.length, s + before.length + sel.length);
    body.focus(); dirty = true; update();
  }
  function lines(prefix, numbered) {
    const s = body.value.lastIndexOf('\n', body.selectionStart - 1) + 1, e = body.selectionEnd;
    const text = body.value.slice(s, e) || 'List item';
    const out = text.split('\n').map((l, i) => (numbered ? (i + 1) + '. ' : prefix) + l.replace(/^(#{1,4}\s+|[-*+]\s+|\d+[.)]\s+|>\s?)/, '')).join('\n');
    body.setRangeText(out, s, e, 'select'); body.focus(); dirty = true; update();
  }
  function block(text) {
    const s = body.selectionStart, before = body.value.slice(0, s);
    const pad = before === '' || before.endsWith('\n\n') ? '' : (before.endsWith('\n') ? '\n' : '\n\n');
    body.setRangeText(pad + text + '\n\n', s, body.selectionEnd, 'end'); body.focus(); dirty = true; update();
  }
  const actions = {
    h2: () => lines('## '), h3: () => lines('### '),
    bold: () => wrap('**', '**', 'bold text'), italic: () => wrap('*', '*', 'italic text'),
    link: () => wrap('[', '](/products)', 'link text'),
    ul: () => lines('- '), ol: () => lines('', true), quote: () => lines('> '),
    table: () => block('| Size | Best for |\n|---|---|\n| 7" plate | Snacks and sweets |\n| 10" plate | Full meals |'),
    image: () => pick((img) => block('![Describe the image](' + img.url + ')')),
  };
  document.querySelectorAll('[data-md]').forEach((b) => b.addEventListener('click', () => actions[b.dataset.md]()));

  // ---- preview ----
  async function post(data) {
    data.append('csrf', csrf);
    const res = await fetch('/admin', { method: 'POST', body: data, credentials: 'same-origin' });
    const out = await res.json().catch(() => ({ error: 'The server didn’t answer. Please try again.' }));
    if (!res.ok || out.error) throw new Error(out.error || 'Something went wrong.');
    return out;
  }
  function tab(preview) {
    $('tab-write').setAttribute('aria-selected', String(!preview));
    $('tab-preview').setAttribute('aria-selected', String(preview));
    $('write-pane').hidden = preview; $('preview-pane').hidden = !preview;
  }
  $('tab-write').addEventListener('click', () => tab(false));
  $('tab-preview').addEventListener('click', async () => {
    tab(true);
    const pane = $('preview-pane');
    pane.textContent = 'Loading preview…';
    const data = new FormData(); data.append('action', 'preview'); data.append('body', body.value);
    try { pane.innerHTML = (await post(data)).html || '<p>Nothing written yet.</p>'; } catch (err) { pane.textContent = err.message; }
  });

  // ---- images: big photos are shrunk in the browser first (the server takes up to 2 MB) ----
  let onPicked = null;
  function pick(callback) { onPicked = callback; $('file').value = ''; $('file').click(); }
  async function shrink(file) {
    if (file.size < 1.5e6 || file.type === 'image/gif') return file;
    const img = await createImageBitmap(file);
    const scale = Math.min(1, 2000 / img.width);
    const c = document.createElement('canvas');
    c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
    return new Promise((ok) => c.toBlob((b) => ok(new File([b], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' })), 'image/jpeg', 0.9));
  }
  $('file').addEventListener('change', async () => {
    const file = $('file').files[0];
    if (!file || !onPicked) return;
    const data = new FormData(); data.append('action', 'upload');
    try {
      data.append('image', await shrink(file));
      onPicked(await post(data));
    } catch (err) { alert(err.message); }
  });
  $('cover-pick').addEventListener('click', () => pick((img) => {
    $('cover').value = img.url;
    $('cover-preview').innerHTML = '';
    const el = document.createElement('img'); el.src = img.url; el.alt = '';
    $('cover-preview').append(el); dirty = true;
  }));
  $('cover-remove').addEventListener('click', () => { $('cover').value = ''; $('cover-preview').innerHTML = ''; dirty = true; });
})();
JS) . '</script>';
    page($id ? 'Edit: ' . $form['title'] : 'New post', $content, $script);
}

// ---- The list of posts ----
$posts = $db->query('SELECT id, slug, title, category, status, published_on, updated_at FROM ep_posts ORDER BY published_on DESC, id DESC')->fetchAll();
$rows = '';
foreach ($posts as $p) {
    $state = ep_post_state($p);
    $badge = ['live' => '<span class="badge b-live">Live</span>', 'scheduled' => '<span class="badge b-scheduled">Scheduled</span>', 'draft' => '<span class="badge b-draft">Draft</span>'][$state];
    $open = $state === 'live'
        ? '<a href="' . ep_esc(ep_post_path($p)) . '" target="_blank" rel="noopener">Open</a>'
        : '<a href="/admin?view=' . (int) $p['id'] . '" target="_blank" rel="noopener">Preview</a>';
    $rows .= '<tr><td><a class="t" href="/admin?edit=' . (int) $p['id'] . '">' . ep_esc($p['title']) . '</a></td>'
        . '<td>' . $badge . '</td><td class="hide-sm">' . ep_esc($p['category']) . '</td>'
        . '<td>' . ep_esc(ep_date_text($p['published_on'], true)) . '</td><td>' . $open . '</td></tr>';
}
$table = $rows !== ''
    ? '<table class="posts"><thead><tr><th>Title</th><th>Status</th><th class="hide-sm">Category</th><th>Date</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>'
    : '<div class="card empty"><p>No posts yet.</p><a class="btn" href="/admin?new=1">Write the first post</a></div>';
$content = '<div class="actions" style="justify-content:space-between;margin-bottom:20px"><h1 style="margin:0">Blog posts</h1><a class="btn" href="/admin?new=1">+ New post</a></div>'
    . take_flash() . $table
    . '<p class="help" style="margin-top:20px">This list shows the posts written here. The posts published by the daily blog script are files in the website’s code and are edited there, not here.</p>';
page('Posts', $content);
