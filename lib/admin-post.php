<?php
/**
 * Says whether the admin panel has a published post with this slug (any date). The daily
 * blog script (automation/daily-blog.ps1) asks this over SSH and skips the day if so, so a
 * post scheduled in /admin is never published a second time as a static file.
 *
 *   php ~/public_html/earthplatter/lib/admin-post.php <slug>    prints "yes" or "no"
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/blog.php';

$slug = (string) ($argv[1] ?? '');
if (!preg_match('/^[a-z0-9-]+$/', $slug)) {
    fwrite(STDERR, "usage: php admin-post.php <slug>\n");
    exit(2);
}
if (ep_db_config() === null) {
    echo "no\n"; // admin panel not set up: nothing scheduled there
    exit(0);
}
try {
    $q = ep_db()->prepare("SELECT published_on FROM ep_posts WHERE slug = ? AND status = 'published'");
    $q->execute([$slug]);
    $date = $q->fetchColumn();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo $date ? "yes\n" : "no\n";
