<?php
/**
 * Plugin Name: Arnomax Magazine
 * Description: Magazine archive and article presentation.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/arnomax-magazine/automation.php';

function arnomax_blog_is_article(): bool {
    return is_singular('post')
        && has_category('financial-education', get_queried_object_id())
        && !post_password_required();
}

function arnomax_blog_is_archive(): bool {
    return is_page('magazine')
        && !is_preview()
        && !isset($_GET['elementor-preview'])
        && !post_password_required()
        && function_exists('earnix_editorial_guides');
}

add_filter('template_include', static function ($template) {
    if (arnomax_blog_is_archive()) {
        return __DIR__ . '/arnomax-magazine/archive.php';
    }
    if (arnomax_blog_is_article() && !isset($_GET['elementor-preview'])) {
        return __DIR__ . '/arnomax-magazine/article.php';
    }
    return $template;
}, 100);

add_action('wp_enqueue_scripts', static function (): void {
    if (!arnomax_blog_is_archive() && !arnomax_blog_is_article()) {
        return;
    }
    $dir = __DIR__ . '/arnomax-magazine/';
    $url = plugin_dir_url(__FILE__) . 'arnomax-magazine/';
    if (arnomax_blog_is_archive()) {
        wp_register_style('arnomax-magazine', false, [], null);
        wp_enqueue_style('arnomax-magazine');
        wp_add_inline_style('arnomax-magazine', (string) file_get_contents($dir . 'magazine.css'));
        wp_enqueue_script('arnomax-magazine-archive', $url . 'archive.js', [], (string) filemtime($dir . 'archive.js'), true);
        return;
    }
    wp_enqueue_style('arnomax-magazine', $url . 'magazine.css', [], (string) filemtime($dir . 'magazine.css'));
    if (arnomax_blog_is_article()) {
        wp_enqueue_script('arnomax-magazine', $url . 'article.js', [], (string) filemtime($dir . 'article.js'), true);
    }
});

add_filter('rank_math/frontend/breadcrumb/items', static function (array $items): array {
    if (!arnomax_blog_is_article() || count($items) < 2) {
        return $items;
    }
    return [reset($items), ['مجلهٔ ارنومکس', home_url('/magazine/')], end($items)];
});

function arnomax_blog_reading_time(string $content): string {
    $plain = wp_strip_all_tags(strip_shortcodes($content), true);
    $words = preg_match_all('/[\p{L}\p{N}]+(?:[\x{200C}\x{200D}][\p{L}\p{N}]+)*/u', $plain);
    return number_format_i18n(max(1, (int) ceil($words / 200))) . ' دقیقه مطالعه';
}

function arnomax_blog_shamsi_date(string $field = 'date'): string {
    $date = get_post_datetime(null, $field);
    if (!$date) return '';

    $year = (int) $date->format('Y');
    $month = (int) $date->format('n');
    $day = (int) $date->format('j');
    $gregorian_month_offsets = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $leap_year_base = $year + ($month > 2 ? 1 : 0);
    $days = 355666 + 365 * $year + intdiv($leap_year_base + 3, 4)
        - intdiv($leap_year_base + 99, 100) + intdiv($leap_year_base + 399, 400)
        + $day + $gregorian_month_offsets[$month - 1];

    // Convert whole Persian calendar cycles, then locate the day within the year.
    $persian_year = -1595 + 33 * intdiv($days, 12053);
    $days %= 12053;
    $persian_year += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $persian_year += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }

    $months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
        'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    $month_index = $days < 186 ? intdiv($days, 31) : 6 + intdiv($days - 186, 30);
    $month_day = 1 + ($days < 186 ? $days % 31 : ($days - 186) % 30);
    $label = $month_day . ' ' . $months[$month_index] . ' ' . $persian_year;
    return strtr($label, array_combine(str_split('0123456789'), preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY)));
}

function arnomax_blog_topics(): array {
    $root = get_category_by_slug('financial-education');
    if (!$root) {
        return [];
    }
    $topics = get_categories(['child_of' => $root->term_id, 'hide_empty' => true]);
    return array_values(array_filter($topics, static function ($topic) use ($root) {
        return (bool) get_posts([
            'category__and' => [(int) $root->term_id, (int) $topic->term_id],
            'fields' => 'ids', 'posts_per_page' => 1,
        ]);
    }));
}

function arnomax_blog_heading_links(string $html): array {
    $toc = [];
    preg_match_all('/\s+id\s*=\s*(?:"([^"]+)"|\x27([^\x27]+)\x27|([^\s>]+))/iu', $html, $ids, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
    $reserved = array_count_values(array_map(static function ($match) {
        return html_entity_decode($match[1] ?? $match[2] ?? $match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }, $ids));
    $html = preg_replace_callback('/<h([23])\b([^>]*)>(.*?)<\/h\1\s*>/isu', static function ($match) use (&$toc, &$reserved) {
        $text = trim(html_entity_decode(wp_strip_all_tags($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($text === '') {
            return $match[0];
        }
        $idAttr = '/\s+id\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))/iu';
        preg_match($idAttr, $match[2], $attribute, PREG_UNMATCHED_AS_NULL);
        $id = html_entity_decode($attribute[1] ?? $attribute[2] ?? $attribute[3] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $attrs = $match[2];
        if ($id === '' || ($reserved[$id] ?? 0) > 1 || preg_match('/\s/u', $id)) {
            $index = count($toc) + 1;
            while (isset($reserved['arnomax-blog-section-' . $index])) {
                ++$index;
            }
            $id = 'arnomax-blog-section-' . $index;
            $reserved[$id] = 1;
            $attrs = preg_replace($idAttr, '', $attrs) . ' id="' . esc_attr($id) . '"';
        }
        $toc[] = ['id' => $id, 'level' => $match[1], 'text' => $text];
        return '<h' . $match[1] . $attrs . '>' . $match[3] . '</h' . $match[1] . '>';
    }, $html);
    return [$html, $toc];
}

function arnomax_blog_faq(int $post_id): array {
    $rows = get_post_meta($post_id, '_arnomax_blog_faq', true);
    if (!is_array($rows)) {
        return [];
    }
    return array_values(array_filter($rows, static function ($row) {
        return is_array($row) && is_string($row['question'] ?? null) && is_string($row['answer'] ?? null)
            && trim($row['question']) !== '' && trim($row['answer']) !== '';
    }));
}
