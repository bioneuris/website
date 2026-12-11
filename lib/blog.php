<?php
/**
 * Blog posts written in the admin panel (/admin, admin.php). Shared by admin.php,
 * blog/post.php (shows a post), blog/index.php (adds the cards to /blog), sitemap.php
 * and lib/setup-blog.php (database login, tables and the admin password).
 *
 * These posts live in the MySQL database, not in git: the server's `git pull` and the
 * daily blog script (automation/daily-blog.ps1) never touch them. The static posts in
 * blog/YYYY/MM/*.html are separate and are not edited here.
 *
 * The database login is in ~/earthplatter-private/db.php (outside the web folder, not in
 * git), written by lib/setup-blog.php. It returns:
 *
 *   return [
 *       'dsn'      => 'mysql:host=...;dbname=...;charset=utf8mb4',
 *       'user'     => '...',
 *       'password' => '...',
 *       'secret'   => '...',   // random, for hashing visitor addresses in the login limit
 *   ];
 *
 * A post is live when its status is "published" and its date has come (India time):
 * a post dated in the future goes live on that day by itself, with no scheduled job.
 */

declare(strict_types=1);

const EP_SITE = 'https://earthplatter.com';
const EP_TZ = 'Asia/Kolkata';

/** The blog categories (originals/content-plan/README.md). */
const EP_CATEGORIES = [
    'The Basics', 'Reference', 'Use Cases', 'Environment', 'FAQ', "Buyer's Guide",
    'Seasonal', 'Product Spotlight', 'Rules & Compliance',
];

/** Product categories a post can point to: products.html section id => name. */
const EP_PRODUCT_LINKS = [
    'plates'      => 'Round Plates',
    'compartment' => 'Compartment Plates & Trays',
    'bowls'       => 'Bowls & Small Plates',
    'clamshells'  => 'Clamshells',
    'containers'  => 'Containers & Bowls with Lid',
    'straws'      => 'Paper Straws',
    'cutlery'     => 'Paper Cutlery',
];

/** Words a post may not use (CLAUDE.md: a supplier, not a manufacturer; never the old name). */
const EP_BANNED = '/\b(bioneuris|manufacturer|manufacturers|manufacturing|our factory|distributor|distributors)\b/i';

if (!function_exists('ep_private_dir')) {
    /** ~/earthplatter-private: two levels above the website folder, outside the web. */
    function ep_private_dir(): string
    {
        return dirname(__DIR__, 3) . '/earthplatter-private';
    }
}

/** The website folder (public_html/earthplatter). */
function ep_site_dir(): string
{
    return dirname(__DIR__);
}

function ep_db_config_path(): string
{
    return ep_private_dir() . '/db.php';
}

/** The saved database settings, or null if setup hasn't been run. */
function ep_db_config(): ?array
{
    $file = ep_db_config_path();
    if (!is_readable($file)) {
        return null;
    }
    $config = require $file;
    if (!is_array($config) || empty($config['dsn']) || !isset($config['user'], $config['password'], $config['secret'])) {
        return null;
    }
    return $config;
}

/** The database connection (one per request). Throws if it can't connect. */
function ep_db(?array $config = null): PDO
{
    static $pdo = null;
    if ($config === null && $pdo !== null) {
        return $pdo;
    }
    $config ??= ep_db_config();
    if ($config === null) {
        throw new RuntimeException('No database login at ' . ep_db_config_path() . '. Run lib/setup-blog.php on the server.');
    }
    $db = new PDO((string) $config['dsn'], (string) $config['user'], (string) $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $db->exec("SET time_zone = '+05:30'");
    }
    return $pdo = $db;
}

/** Creates the tables if they don't exist (lib/setup-blog.php runs this). */
function ep_create_tables(PDO $db): void
{
    $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $id = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tail = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $db->exec("CREATE TABLE IF NOT EXISTS ep_posts (
        id $id,
        slug VARCHAR(120) NOT NULL,
        title VARCHAR(200) NOT NULL,
        seo_title VARCHAR(200) NOT NULL DEFAULT '',
        category VARCHAR(60) NOT NULL,
        description VARCHAR(300) NOT NULL,
        body MEDIUMTEXT NOT NULL,
        cover VARCHAR(255) NOT NULL DEFAULT '',
        cover_alt VARCHAR(200) NOT NULL DEFAULT '',
        products VARCHAR(30) NOT NULL DEFAULT '',
        status VARCHAR(12) NOT NULL DEFAULT 'draft',
        published_on DATE NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE (slug)
    )$tail");
    $db->exec("CREATE TABLE IF NOT EXISTS ep_admins (
        id $id,
        username VARCHAR(60) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE (username)
    )$tail");
    $db->exec("CREATE TABLE IF NOT EXISTS ep_login_attempts (
        id $id,
        who CHAR(64) NOT NULL,
        at DATETIME NOT NULL
    )$tail");
}

/** Now in India time, as a DateTimeImmutable. */
function ep_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(EP_TZ));
}

function ep_today(): string
{
    return ep_now()->format('Y-m-d');
}

function ep_esc(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** "my-post-title" from any title. */
function ep_slugify(string $s): string
{
    $s = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s), '-'));
    return substr($s, 0, 100);
}

/** The post's address path: /blog/YYYY/MM/slug, from its date. */
function ep_post_path(array $post): string
{
    return '/blog/' . substr((string) $post['published_on'], 0, 4) . '/' . substr((string) $post['published_on'], 5, 2) . '/' . $post['slug'];
}

/** "live", "scheduled" or "draft". */
function ep_post_state(array $post): string
{
    if ($post['status'] !== 'published') {
        return 'draft';
    }
    return $post['published_on'] <= ep_today() ? 'live' : 'scheduled';
}

/** Posts that are live today, newest first. Empty if the database can't be reached. */
function ep_live_posts(): array
{
    try {
        $q = ep_db()->prepare("SELECT * FROM ep_posts WHERE status = 'published' AND published_on <= ? ORDER BY published_on DESC, id DESC");
        $q->execute([ep_today()]);
        return $q->fetchAll();
    } catch (Throwable $e) {
        error_log('EarthPlatter blog: ' . $e->getMessage());
        return [];
    }
}

/** "12 December 2026" (or "12 Dec 2026" with $short). */
function ep_date_text(string $ymd, bool $short = false): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $d ? $d->format($short ? 'j M Y' : 'j F Y') : $ymd;
}

// ---------------------------------------------------------------------------
// Post text: a small, safe Markdown. Everything is HTML-escaped first, so nothing
// typed in the editor can add scripts or raw HTML to a page.
//
//   ## Heading   ### Smaller heading   **bold**   *italic*   [link text](/products#plates)
//   - list item   1. numbered item   > quote   --- (a line)   ![alt text](/uploads/...)
//   | table | header |  followed by  |---|---|  and rows
// ---------------------------------------------------------------------------

/** A link or image address that is safe to use, or null. */
function ep_safe_url(string $url, bool $image = false): ?string
{
    $url = trim($url);
    if ($image) {
        return preg_match('~^(/(uploads|assets)/[A-Za-z0-9/_.-]+|https://[^\s"<>]+)$~', $url) ? $url : null;
    }
    return preg_match('~^(https?://|/|#|mailto:|tel:)[^\s"<>]*$~i', $url) ? $url : null;
}

/** Inline formatting for one escaped line: links, bold, italic. */
function ep_md_inline(string $text): string
{
    $text = ep_esc($text);
    $links = [];
    // [text](url): pulled out first so * and _ in addresses are left alone
    $text = (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function (array $m) use (&$links): string {
        $url = ep_safe_url(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === null) {
            return $m[0];
        }
        $external = preg_match('~^https?://~i', $url) && !preg_match('~^https://earthplatter\.com(/|$)~i', $url);
        $links[] = '<a class="inline" href="' . ep_esc($url) . '"' . ($external ? ' rel="noopener"' : '') . '>';
        return "\x01" . (count($links) - 1) . "\x02" . $m[1] . "\x03";
    }, $text);
    $text = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/', '<strong>$1</strong>', $text);
    $text = (string) preg_replace('/(?<![*\w])\*(?=\S)(.+?)(?<=\S)\*(?![*\w])/', '<em>$1</em>', $text);
    $text = (string) preg_replace_callback("/\x01(\d+)\x02/", static fn(array $m): string => $links[(int) $m[1]], $text);
    return str_replace("\x03", '</a>', $text);
}

/** Splits "| a | b |" into its cells. */
function ep_md_cells(string $line): array
{
    $line = trim($line);
    $line = (string) preg_replace('/^\||\|$/', '', $line);
    return array_map('trim', explode('|', $line));
}

/** The post body as HTML. Also returns the h2 headings ([id, text]) for a contents list. */
function ep_markdown(string $md, ?array &$headings = null): string
{
    $headings = [];
    $usedIds = [];
    $lines = preg_split('/\R/', str_replace("\t", '    ', $md)) ?: [];
    $html = [];
    $para = [];
    $list = null; // ['ul'|'ol', items[]]
    $quote = [];
    $table = [];

    $flush = static function () use (&$html, &$para, &$list, &$quote, &$table): void {
        if ($para) {
            $html[] = '<p>' . implode(' ', array_map('ep_md_inline', $para)) . '</p>';
            $para = [];
        }
        if ($list) {
            $items = array_map(static fn(string $i): string => '<li>' . ep_md_inline($i) . '</li>', $list[1]);
            $html[] = '<' . $list[0] . '>' . implode('', $items) . '</' . $list[0] . '>';
            $list = null;
        }
        if ($quote) {
            $html[] = '<blockquote><p>' . implode(' ', array_map('ep_md_inline', $quote)) . '</p></blockquote>';
            $quote = [];
        }
        if ($table) {
            $rows = $table;
            $table = [];
            $head = null;
            if (count($rows) > 1 && preg_match('/^\|?\s*:?-{2,}/', $rows[1])) {
                $head = ep_md_cells($rows[0]);
                $rows = array_slice($rows, 2);
            }
            $out = '<div class="table-wrap"><table>';
            if ($head) {
                $out .= '<thead><tr>' . implode('', array_map(static fn($c) => '<th>' . ep_md_inline($c) . '</th>', $head)) . '</tr></thead>';
            }
            $out .= '<tbody>';
            foreach ($rows as $row) {
                $out .= '<tr>' . implode('', array_map(static fn($c) => '<td>' . ep_md_inline($c) . '</td>', ep_md_cells($row))) . '</tr>';
            }
            $html[] = $out . '</tbody></table></div>';
        }
    };

    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === '') {
            $flush();
            continue;
        }
        if ($table && $trim[0] !== '|') {
            $flush();
        }
        if (preg_match('/^(#{1,4})\s+(.+?)\s*#*$/', $trim, $m)) {
            $flush();
            $level = max(2, strlen($m[1]));
            $level = min($level, 4);
            $base = ep_slugify($m[2]) ?: 'section';
            $id = $base;
            for ($n = 2; isset($usedIds[$id]); $n++) {
                $id = "$base-$n";
            }
            $usedIds[$id] = true;
            if ($level === 2) {
                $headings[] = [$id, $m[2]];
            }
            $html[] = "<h$level id=\"$id\">" . ep_md_inline($m[2]) . "</h$level>";
        } elseif (preg_match('/^!\[([^\]]*)\]\(([^)\s]+)\)$/', $trim, $m)) {
            $flush();
            $url = ep_safe_url($m[2], true);
            if ($url !== null) {
                $size = ep_image_size($url);
                $dims = $size ? ' width="' . $size[0] . '" height="' . $size[1] . '"' : '';
                $caption = $m[1] !== '' ? '<figcaption>' . ep_esc($m[1]) . '</figcaption>' : '';
                $html[] = '<figure><img src="' . ep_esc($url) . '" alt="' . ep_esc($m[1]) . '"' . $dims . ' loading="lazy" decoding="async" />' . $caption . '</figure>';
            }
        } elseif (preg_match('/^(-{3,}|\*{3,})$/', $trim)) {
            $flush();
            $html[] = '<hr />';
        } elseif ($trim[0] === '|') {
            if (!$table) {
                $flush();
            }
            $table[] = $trim;
        } elseif (preg_match('/^[-*+]\s+(.+)$/', $trim, $m) || preg_match('/^\d+[.)]\s+(.+)$/', $trim, $n)) {
            $type = isset($m[1]) ? 'ul' : 'ol';
            $item = $m[1] ?? $n[1];
            if ($para || $quote || ($list && $list[0] !== $type)) {
                $flush();
            }
            $list ??= [$type, []];
            $list[1][] = $item;
            unset($m, $n);
        } elseif ($list && preg_match('/^\s{2,}\S/', $line)) {
            $list[1][count($list[1]) - 1] .= ' ' . $trim;
        } elseif (preg_match('/^>\s?(.*)$/', $trim, $m)) {
            if ($para || $list) {
                $flush();
            }
            $quote[] = $m[1];
        } else {
            if ($list || $quote) {
                $flush();
            }
            $para[] = $trim;
        }
    }
    $flush();
    return implode("\n", $html);
}

/** [width, height] of an image on this site (/uploads or /assets), or null. */
function ep_image_size(string $url): ?array
{
    if (!preg_match('~^/(uploads|assets)/[A-Za-z0-9/_.-]+$~', $url) || str_contains($url, '..')) {
        return null;
    }
    $size = @getimagesize(ep_site_dir() . $url);
    return $size ? [(int) $size[0], (int) $size[1]] : null;
}

/** The card on /blog, in the same shape as the static ones in blog/index.html. */
function ep_card_html(array $post): string
{
    return '          <li><a class="card" href="' . ep_esc(ep_post_path($post)) . "\">\n"
        . '            <span class="meta"><span class="tag">' . ep_esc($post['category']) . '</span><time datetime="' . ep_esc($post['published_on']) . '">' . ep_esc(ep_date_text($post['published_on'], true)) . "</time></span>\n"
        . '            <h3>' . ep_esc($post['title']) . "</h3>\n"
        . '            <p>' . ep_esc($post['description']) . "</p>\n"
        . "          </a></li>\n";
}

/**
 * The full page for one post. $preview adds noindex and a banner (the admin panel's
 * "View" for drafts and scheduled posts).
 */
function ep_render_post(array $post, bool $preview = false): string
{
    $path = ep_post_path($post);
    $url = EP_SITE . $path;
    $title = $post['seo_title'] !== '' ? $post['seo_title'] : $post['title'] . ' | EarthPlatter';
    $headings = [];
    $body = ep_markdown((string) $post['body'], $headings);
    $published = (string) $post['published_on'];
    $modified = substr((string) $post['updated_at'], 0, 10);
    if ($modified < $published) {
        $modified = $published;
    }

    $image = EP_SITE . '/assets/share.jpg';
    $imageSize = [1200, 630];
    $imageAlt = 'EarthPlatter logo above bagasse plates, bowls, a clamshell, containers, a cup and cutlery';
    $cover = '';
    if ($post['cover'] !== '' && ($size = ep_image_size((string) $post['cover']))) {
        $image = EP_SITE . $post['cover'];
        $imageSize = $size;
        $imageAlt = $post['cover_alt'] !== '' ? $post['cover_alt'] : $post['title'];
        $cover = '<figure class="cover"><img src="' . ep_esc($post['cover']) . '" alt="' . ep_esc((string) $post['cover_alt']) . '" width="' . $size[0] . '" height="' . $size[1] . '" fetchpriority="high" /></figure>';
    }

    $schema = [
        '@context' => 'https://schema.org',
        '@graph' => [
            ['@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => EP_SITE . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => EP_SITE . '/blog'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $post['title'], 'item' => $url],
            ]],
            ['@type' => 'Article',
                'headline' => mb_substr((string) $post['title'], 0, 110),
                'description' => $post['description'],
                'image' => $image,
                'author' => ['@type' => 'Organization', 'name' => 'EarthPlatter'],
                'publisher' => ['@type' => 'Organization', 'name' => 'EarthPlatter', 'logo' => ['@type' => 'ImageObject', 'url' => EP_SITE . '/assets/earthplatter-logo-512.png']],
                'datePublished' => $published,
                'dateModified' => $modified,
                'mainEntityOfPage' => $url,
            ],
        ],
    ];
    // Question headings ("## Can I ...?") with the text under them become FAQPage data,
    // as in the hand-written posts. Only when there are at least two.
    $faq = [];
    if (preg_match_all('~<h([23]) id="[^"]*">([^<]*\?)</h\1>\s*((?:<(?:p|ul|ol|blockquote)>.*?</(?:p|ul|ol|blockquote)>\s*)+)~s', $body, $qs, PREG_SET_ORDER)) {
        foreach ($qs as $q) {
            $plain = static fn(string $h): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('</li>', '</li> ', $h)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $faq[] = ['@type' => 'Question', 'name' => $plain($q[2]), 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $plain($q[3])]];
        }
    }
    if (count($faq) >= 2) {
        $schema['@graph'][] = ['@type' => 'FAQPage', 'mainEntity' => $faq];
    }
    // "</" can't end the script block early: JSON_HEX_TAG escapes < and >
    $json = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_PRETTY_PRINT);

    $toc = '';
    if (count($headings) >= 3) {
        $items = '';
        foreach ($headings as [$id, $text]) {
            $items .= '<li><a href="#' . $id . '">' . strip_tags(ep_md_inline($text)) . '</a></li>'; // already escaped
        }
        $toc = '<nav class="toc" aria-labelledby="toc-title"><h2 id="toc-title">On this page</h2><ol>' . $items . '</ol></nav>';
    }

    $productsLink = '';
    if (isset(EP_PRODUCT_LINKS[$post['products']])) {
        $productsLink = ' <a class="btn btn-quiet" href="/products#' . $post['products'] . '">See ' . ep_esc(EP_PRODUCT_LINKS[$post['products']]) . '</a>';
    }

    $e = 'ep_esc';
    $robots = $preview ? "\n  <meta name=\"robots\" content=\"noindex, nofollow\" />" : '';
    $analytics = $preview ? '' : "\n  <!-- Google Analytics 4: see assets/analytics.js -->\n  <script async src=\"https://www.googletagmanager.com/gtag/js?id=G-5B1P791977\"></script>\n  <script src=\"/assets/analytics.js\" defer></script>";
    $banner = '';
    if ($preview) {
        $state = ep_post_state($post);
        $note = $state === 'live' ? 'This post is live.' : ($state === 'scheduled' ? 'Scheduled: this post goes live on ' . ep_date_text($published) . '.' : 'Draft: only you can see this preview.');
        $banner = '<div class="preview-bar">' . $e($note) . ' <a href="/admin?edit=' . (int) $post['id'] . '">Back to editing</a></div>';
    }

    return <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />{$analytics}{$robots}
  <title>{$e($title)}</title>
  <meta name="description" content="{$e($post['description'])}" />
  <link rel="canonical" href="{$e($url)}" />
  <!-- link previews (WhatsApp, LinkedIn, Facebook, X) -->
  <meta property="og:type" content="article" />
  <meta property="og:site_name" content="EarthPlatter" />
  <meta property="og:title" content="{$e($title)}" />
  <meta property="og:description" content="{$e($post['description'])}" />
  <meta property="og:url" content="{$e($url)}" />
  <meta property="og:image" content="{$e($image)}" />
  <meta property="og:image:width" content="{$imageSize[0]}" />
  <meta property="og:image:height" content="{$imageSize[1]}" />
  <meta property="og:image:alt" content="{$e($imageAlt)}" />
  <meta name="twitter:card" content="summary_large_image" />
  <script type="application/ld+json">
{$json}
  </script>
  <meta name="theme-color" content="#fdfcf8" />
  <link rel="icon" type="image/png" href="/assets/favicon.png" />
  <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Lora:wght@600;700&family=Karla:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link href="/assets/site.css" rel="stylesheet" />
  <!-- shared colours, base, header and footer: assets/site.css. This page is made by lib/blog.php (ep_render_post). -->
  <style>
    body { min-height: 100vh; display: flex; flex-direction: column; }
    main { flex: 1; padding: 56px 0 80px; }
    .doc { max-width: 760px; }
    .pill { display: inline-block; padding: 6px 14px; border-radius: 999px; background: var(--green-tint); color: var(--green-dark); font-size: 12.5px; font-weight: 700; letter-spacing: .06em; margin-bottom: 16px; }
    h1 { font-size: clamp(2rem, 4vw, 2.8rem); line-height: 1.1; margin-bottom: 10px; }
    .updated { margin: 0 0 24px; font-size: 14.5px; color: var(--ink-soft); }
    .doc p, .doc li { font-size: 16.5px; line-height: 1.75; color: var(--ink-soft); }
    .doc p { margin: 0 0 14px; }
    .doc strong { color: var(--ink); }
    .doc h2 { font-size: 1.6rem; line-height: 1.25; margin: 36px 0 12px; scroll-margin-top: 90px; }
    .doc h3 { font-family: 'Karla', sans-serif; font-size: 19px; font-weight: 700; margin: 28px 0 8px; scroll-margin-top: 90px; }
    .doc h4 { font-family: 'Karla', sans-serif; font-size: 17px; font-weight: 700; margin: 22px 0 6px; }
    .doc ul, .doc ol { margin: 0 0 16px; padding-left: 22px; }
    .doc li { margin-bottom: 6px; }
    .doc blockquote { margin: 20px 0; padding: 4px 0 4px 20px; border-left: 3px solid var(--green); }
    .doc blockquote p { color: var(--ink); }
    .doc hr { border: 0; border-top: 1px solid var(--line); margin: 32px 0; }
    .doc figure { margin: 24px 0; }
    .doc figure img { width: 100%; height: auto; border-radius: 18px; border: 1px solid var(--line); background: var(--surface); }
    .doc figcaption { margin-top: 8px; font-size: 14px; color: var(--ink-soft); }
    .doc .cover { margin: 0 0 28px; }
    .table-wrap { overflow-x: auto; margin: 0 0 20px; border: 1px solid var(--line); border-radius: 14px; background: var(--surface); }
    .doc table { width: 100%; border-collapse: collapse; font-size: 15px; }
    .doc th, .doc td { text-align: left; padding: 10px 14px; border-bottom: 1px solid var(--line); vertical-align: top; }
    .doc th { background: var(--green-tint); color: var(--green-dark); font-weight: 700; }
    .doc tr:last-child td { border-bottom: 0; }
    .toc { margin: 0 0 32px; padding: 20px 26px; background: var(--surface); border: 1px solid var(--line); border-radius: 18px; }
    .toc h2 { font-family: 'Karla', sans-serif; font-size: 13px !important; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--ink-soft); margin: 0 0 8px !important; }
    .toc ol { margin: 0; padding-left: 20px; }
    .toc li { font-size: 15px !important; line-height: 1.6 !important; margin: 0; }
    .cta-box { margin: 36px 0 0; padding: 26px 30px; background: var(--surface); border: 1px solid var(--line); border-radius: 22px; box-shadow: 0 24px 48px -36px rgba(43, 42, 34, .3); }
    .cta-box p { margin: 0 0 14px; }
    .btn { display: inline-block; text-decoration: none; font-weight: 700; font-size: 15px; padding: 12px 20px; border-radius: 999px; background: var(--green); color: #fff; margin: 4px 6px 0 0; }
    .btn-quiet { background: var(--green-tint); color: var(--green-dark); }
    .doc a.inline { font-weight: 700; }
    .preview-bar { position: sticky; top: 0; z-index: 50; padding: 10px 24px; background: #fff4d6; border-bottom: 1px solid #ecd9a0; font-size: 14.5px; font-weight: 600; text-align: center; }

    @media (max-width: 600px) {
      main { padding: 32px 0 56px; }
      .doc p, .doc li { font-size: 16px; }
      .toc, .cta-box { padding: 16px 18px; }
    }
  </style>
</head>
<body>
  {$banner}
  <a class="skip" href="#main">Skip to content</a>

  <header class="top">
    <div class="wrap">
      <a class="brand" href="/" aria-label="EarthPlatter home"><img class="brand-mark" src="/assets/earthplatter-emblem.webp" alt="" width="40" height="40" /><img class="brand-name" src="/assets/earthplatter-wordmark.webp" alt="" width="128" height="19" /></a>
      <nav class="nav" aria-label="Main">
        <a class="hide-sm" href="/">Our Journey</a>
        <a href="/about">About</a>
        <a href="/products">Products</a>
        <a href="/blog" aria-current="page">Blog</a>
        <a class="cta" href="/contact">Contact</a>
      </nav>
    </div>
  </header>

  <main id="main" tabindex="-1">
    <article class="wrap">
      <div class="doc">
        <span class="pill">{$e($post['category'])}</span>
        <h1>{$e($post['title'])}</h1>
        <p class="updated">Published <time datetime="{$e($published)}">{$e(ep_date_text($published))}</time></p>
        {$cover}
        {$toc}
{$body}

        <div class="cta-box">
          <p>Need bagasse tableware for your business or event? Tell us the sizes and quantities and we'll send a quote, delivered across India from Ahmedabad.</p>
          <a class="btn" href="/contact?product=Bulk%20order">Get a bulk quote</a>{$productsLink}
        </div>
      </div>
    </article>
  </main>

  <footer>
    <div class="wrap">
      <span>© EarthPlatter · Ahmedabad, Gujarat, India</span>
      <span><a href="/">Our journey</a> · <a href="/about">About</a> · <a href="/products">Products</a> · <a href="/blog">Blog</a> · <a href="/contact">Contact</a> · <a href="/privacy">Privacy</a> · <a href="https://instagram.com/earthplatterbiodegradable" target="_blank" rel="noopener">Instagram</a></span>
    </div>
  </footer>
</body>
</html>

HTML;
}

/** Sends the site's 404 page and stops. */
function ep_not_found(): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    readfile(ep_site_dir() . '/404.html');
    exit;
}
