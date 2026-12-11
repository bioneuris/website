<?php
/**
 * /blog on the live site (.htaccess serves this file there). It sends blog/index.html,
 * which the daily blog script keeps up to date, with the cards of the posts written in the
 * admin panel added in date order, each in its month's section (a new month section is
 * added where needed). If the database can't be reached, blog/index.html goes out as it is.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/lib/blog.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=0, s-maxage=600');

$html = (string) file_get_contents(__DIR__ . '/index.html');

foreach (ep_db_config() ? ep_live_posts() : [] as $post) {
    $path = ep_post_path($post);
    if (str_contains($html, 'href="' . $path . '"')) {
        continue;
    }
    $ym = substr($post['published_on'], 0, 7);
    $card = ep_card_html($post);
    $sectionStart = strpos($html, '<section class="month" aria-labelledby="m-' . $ym . '">');

    if ($sectionStart === false) {
        // A new month section, above the first older month (or after the last one).
        $month = DateTimeImmutable::createFromFormat('!Y-m', $ym)->format('F Y');
        $section = '<section class="month" aria-labelledby="m-' . $ym . "\">\n"
            . '        <h2 class="month-head" id="m-' . $ym . '">' . $month . "</h2>\n"
            . "        <ul class=\"grid\">\n" . $card . "        </ul>\n      </section>\n\n      ";
        $at = false;
        if (preg_match_all('/<section class="month" aria-labelledby="m-(\d{4}-\d{2})">/', $html, $all, PREG_OFFSET_CAPTURE)) {
            foreach ($all[1] as $i => [$otherYm]) {
                if ($otherYm < $ym) {
                    $at = $all[0][$i][1];
                    break;
                }
            }
            if ($at === false) {
                $last = end($all[0]);
                $at = strpos($html, '</section>', $last[1]) + strlen('</section>');
                $section = "\n\n      " . rtrim($section);
            }
        }
        if ($at !== false) {
            $html = substr_replace($html, $section, $at, 0);
        }
        continue;
    }

    // Within the month: before the first card with an older date (newest first).
    $sectionEnd = strpos($html, '</ul>', $sectionStart);
    $at = $sectionEnd;
    if (preg_match_all('/<li><a class="card"[^>]*>\s*<span class="meta">.*?<time datetime="(\d{4}-\d{2}-\d{2})"/s', substr($html, $sectionStart, $sectionEnd - $sectionStart), $cards, PREG_OFFSET_CAPTURE)) {
        foreach ($cards[1] as $i => [$date]) {
            if ($date < $post['published_on']) {
                $at = $sectionStart + $cards[0][$i][1];
                break;
            }
        }
    }
    if ($at === $sectionEnd) {
        // after the last card: at the start of the closing </ul>'s line
        $at = strrpos(substr($html, 0, $sectionEnd), "\n") + 1;
        $html = substr_replace($html, $card, $at, 0);
    } else {
        $html = substr_replace($html, ltrim($card) . '          ', $at, 0);
    }
}

echo $html;
