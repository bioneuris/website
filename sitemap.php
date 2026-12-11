<?php
/**
 * /sitemap.xml on the live site (.htaccess serves this file there): sitemap.xml, which the
 * daily blog script keeps up to date, plus the posts written in the admin panel. If the
 * database can't be reached, sitemap.xml goes out as it is.
 */

declare(strict_types=1);

require __DIR__ . '/lib/blog.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=0, s-maxage=600');

$xml = (string) file_get_contents(__DIR__ . '/sitemap.xml');
$lines = '';
$newest = '';
foreach (ep_db_config() ? ep_live_posts() : [] as $post) {
    $loc = EP_SITE . ep_post_path($post);
    if (str_contains($xml, '<loc>' . $loc . '</loc>')) {
        continue;
    }
    $mod = max($post['published_on'], substr((string) $post['updated_at'], 0, 10));
    $lines .= '  <url><loc>' . ep_esc($loc) . '</loc><lastmod>' . $mod . "</lastmod></url>\n";
    $newest = max($newest, $mod);
}
if ($lines !== '') {
    $xml = str_replace('</urlset>', $lines . '</urlset>', $xml);
    // /blog changes when a post is added
    $xml = (string) preg_replace_callback('~(<loc>' . preg_quote(EP_SITE, '~') . '/blog</loc><lastmod>)(\d{4}-\d{2}-\d{2})~',
        static fn(array $m): string => $m[1] . max($m[2], $newest), $xml);
}
echo $xml;
