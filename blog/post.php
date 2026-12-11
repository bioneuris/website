<?php
/**
 * Shows a post written in the admin panel. .htaccess sends /blog/YYYY/MM/<slug> here when
 * there is no blog/YYYY/MM/<slug>.html file (the static posts always win). A post that is
 * a draft, not yet due, or filed under another month answers with the 404 page.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/lib/blog.php';

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!preg_match('~^/blog/(\d{4})/(\d{2})/([a-z0-9]+(?:-[a-z0-9]+)*)$~', $path, $m)) {
    ep_not_found();
}

try {
    $q = ep_db()->prepare("SELECT * FROM ep_posts WHERE slug = ? AND status = 'published' AND published_on <= ?");
    $q->execute([$m[3], ep_today()]);
    $post = $q->fetch();
} catch (Throwable $e) {
    error_log('EarthPlatter blog post: ' . $e->getMessage());
    $post = false;
}
if (!$post) {
    ep_not_found();
}
// The date decides the folder: an old address after a date change moves for good.
if (ep_post_path($post) !== $path) {
    header('Location: ' . EP_SITE . ep_post_path($post), true, 301);
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=0, s-maxage=600');
echo ep_render_post($post);
