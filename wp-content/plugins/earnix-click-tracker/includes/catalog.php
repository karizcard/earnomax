<?php
namespace Earnix\ClickTracker;

defined('ABSPATH') || exit;

final class Catalog {
    public const CATEGORIES = [
        'brokers' => 'بروکرهای فارکس',
        'crypto-exchanges' => 'صرافی‌های ارز دیجیتال',
        'prop-firms' => 'پراپ‌فرم‌ها',
        'stock-brokers' => 'کارگزاری‌های بورس',
        'investment-funds' => 'صندوق‌های سرمایه‌گذاری',
        'gold-platforms' => 'پلتفرم‌های طلا',
    ];

    private const POSTS = [
        'brokers' => 'broker-directory',
        'crypto-exchanges' => 'crypto-exchange-directory',
        'prop-firms' => 'prop-forms',
        'stock-brokers' => 'stock-broker-directory',
    ];

    private const JSON = [
        'investment-funds' => ['investment-funds.json', 'funds'],
        'gold-platforms' => ['gold-platforms.json', 'platforms'],
    ];

    public static function source(string $category): string {
        if (!isset(self::CATEGORIES[$category])) {
            return '';
        }
        $page = get_page_by_path($category, OBJECT, 'page');
        return $page && $page->post_status === 'publish' ? (string) get_permalink($page) : '';
    }

    public static function item(string $category, string $key): ?array {
        if (isset(self::POSTS[$category]) && ctype_digit($key) && class_exists('Earnix_PF_Meta')) {
            $post = get_post((int) $key);
            if (!$post || $post->post_type !== 'post' || $post->post_status !== 'publish'
                || !has_category(self::POSTS[$category], $post)) {
                return null;
            }
            return self::entry(get_the_title($post), (string) \Earnix_PF_Meta::read($post->ID, 'website_url'));
        }
        if (!isset(self::JSON[$category])) {
            return null;
        }

        [$file, $group] = self::JSON[$category];
        $path = WP_PLUGIN_DIR . '/propfirms-list/data/' . $file;
        if (!is_readable($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        foreach ($data[$group] ?? [] as $record) {
            $slug = basename(rtrim(wp_parse_url($record['review'] ?? '', PHP_URL_PATH) ?: '', '/'));
            if ($slug === $key && empty($record['inactive'])) {
                return self::entry($record['name'] ?? '', $record['website'] ?? '');
            }
        }
        return null;
    }

    private static function entry(string $name, string $website): ?array {
        $url = esc_url_raw($website, ['http', 'https']);
        if (!$url || !wp_parse_url($url, PHP_URL_HOST) || strlen($url) > 2048) {
            return null;
        }
        return ['name' => mb_substr(sanitize_text_field($name), 0, 255), 'url' => $url];
    }
}
