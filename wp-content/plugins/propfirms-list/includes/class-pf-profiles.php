<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Profiles {
    private const QUERY = 'earnix_profile';
    private const TYPES = [
        'broker' => [41, 'بروکرهای فارکس', 'بروکر فارکس', 'broker-directory'],
        'exchange' => [44, 'صرافی‌های ارز دیجیتال', 'صرافی ارز دیجیتال', 'crypto-exchange-directory'],
        'bourse' => [131, 'کارگزاری‌های بورس', 'کارگزاری بورس', 'stock-broker-directory'],
        'prop' => [128, 'پراپ‌فرم‌ها', 'پراپ‌فرم', 'prop-forms'],
        'funds' => [135, 'صندوق‌های سرمایه‌گذاری', 'صندوق سرمایه‌گذاری', ''],
        'gold_platform' => [133, 'پلتفرم‌های طلا', 'پلتفرم طلا', ''],
    ];

    public static function directory_url(string $type): string {
        $page = self::TYPES[$type][0];
        return get_permalink($page) ?: add_query_arg('page_id', $page, home_url('/'));
    }

    public static function is_institution_post(int $id): bool {
        $categories = array_filter(array_column(self::TYPES, 3));
        return get_post_type($id) === 'post' && has_category($categories, $id);
    }

    private static function source_key(string $source): string {
        $path = ltrim(rtrim((string) wp_parse_url($source, PHP_URL_PATH), ':/'), '/');
        return str_starts_with($path, 'fund/') ? 'funds/' . substr($path, 5) : $path;
    }

    private static function label_key(string $label): string {
        return preg_replace('/[\s\x{200C}]+/u', '', strtr(trim($label), ['ي' => 'ی', 'ك' => 'ک']));
    }

    public static function dataset(string $type): array {
        static $data = [];
        if (!isset($data[$type])) {
            [$file, $key] = $type === 'funds' ? ['investment-funds', 'funds'] : ['gold-platforms', 'platforms'];
            $data[$type] = json_decode(file_get_contents(dirname(__DIR__) . '/data/' . $file . '.json'), true)[$key] ?? [];
        }
        return $data[$type];
    }

    public static function source_url(string $source): string {
        [$type, $slug] = array_pad(explode('/', self::source_key($source), 2), 2, '');
        if (!isset(self::TYPES[$type]) || !preg_match('/^[a-z0-9-]+$/D', $slug)) return '';
        return add_query_arg(self::QUERY, $slug, self::directory_url($type));
    }

    private static function posts(string $category): array {
        static $index = [];
        if (isset($index[$category])) return $index[$category];

        $posts = get_posts([
            'post_type' => 'post', 'post_status' => 'publish', 'category_name' => $category,
            'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'update_post_term_cache' => false,
        ]);
        $by_source = $by_name = [];
        foreach ($posts as $post) {
            $source = self::source_key((string) get_post_meta($post->ID, '_earnix_pf_source_url', true));
            if ($source !== '') $by_source[$source] ??= $post;
            $by_name[self::label_key($post->post_title)] ??= $post;
        }
        return $index[$category] = [$by_source, $by_name];
    }

    private static function find_post(string $type, array $item): ?WP_Post {
        $category = self::TYPES[$type][3];
        if ($category === '') return null;
        [$sources, $names] = self::posts($category);
        return $sources[self::source_key($item['url'])] ?? $names[self::label_key($item['label'])] ?? null;
    }

    public static function menu_url(array $item): string {
        $type = explode('/', self::source_key($item['url']), 2)[0];
        if (!isset(self::TYPES[$type])) return home_url('/financial-institutions/');

        $post = self::find_post($type, $item);
        return $post ? get_permalink($post) : (self::source_url($item['url']) ?: self::directory_url($type));
    }

    public static function current(): ?array {
        static $profile = null;
        static $resolved = false;
        if ($resolved) return $profile;
        $resolved = true;

        $post = get_queried_object();
        if (!$post instanceof WP_Post || $post->post_status !== 'publish' || post_password_required($post)) return null;
        $slug = get_query_var(self::QUERY);
        if (is_singular('post')) return $profile = self::for_experience_target($post);
        if (is_page() && is_string($slug) && $slug !== '') return $profile = self::for_experience_target($post, $slug);
        return null;
    }

    public static function experience_scope(): array {
        return [array_column(self::TYPES, 0), array_values(array_filter(array_column(self::TYPES, 3)))];
    }

    public static function for_experience_target(WP_Post $post, string $slug = ''): ?array {
        if ($post->post_status !== 'publish') return null;
        if ($post->post_type === 'post' && $slug === '') {
            foreach (self::TYPES as $type => [, , , $category]) {
                if ($category === '' || !has_category($category, $post)) continue;
                $source = (string) get_post_meta($post->ID, '_earnix_pf_source_url', true);
                $data = [];
                foreach (Earnix_PF_Meta::FIELDS as $key => $definition) {
                    $data[$key] = Earnix_PF_Meta::read($post->ID, $key);
                }
                $data['status'] = get_post_meta($post->ID, '_earnix_pf_source_status', true);
                return self::profile($type, get_the_title($post), $source, $data, $post);
            }
        }
        if ($post->post_type !== 'page' || !preg_match('/^[a-z0-9-]+$/D', $slug)) {
            return null;
        }

        foreach (self::TYPES as $type => [$page, , , $category]) {
            if ($post->ID !== $page) continue;
            $key = $type . '/' . $slug;
            if ($category === '') {
                foreach (self::dataset($type) as $entry) {
                    if (self::source_key($entry['review']) === $key) {
                        return self::profile($type, $entry['name'], $entry['review'], $entry);
                    }
                }
            } elseif (class_exists(Earnix_Mega_Menu::class)) {
                foreach (Earnix_Mega_Menu::institution_items($page) as $item) {
                    if (self::source_key($item['url']) !== $key) continue;
                    return self::profile($type, $item['label'], $item['url'], []) + [
                        'redirect' => self::find_post($type, $item),
                    ];
                }
            }
            break;
        }
        return null;
    }

    private static function profile(string $type, string $title, string $source, array $data, ?WP_Post $post = null): array {
        static $research, $details;
        $research ??= require __DIR__ . '/profile-research.php';
        $details ??= require __DIR__ . '/profile-detail-data.php';
        $key = self::source_key($source);
        [$page, $directory, $label] = self::TYPES[$type];
        if ($post && !isset($details[$key]) && !isset($research[$key]) && class_exists(Earnix_Mega_Menu::class)) {
            $name = self::label_key($post->post_title);
            $imported_slug = str_replace('-', '', $post->post_name);
            foreach (Earnix_Mega_Menu::institution_items($page) as $item) {
                $menu_key = self::source_key($item['url']);
                $matches = self::label_key($item['label']) === $name
                    || $imported_slug === 'earnixdirectory' . str_replace('-', '', basename($menu_key));
                if (!$matches || (!isset($details[$menu_key]) && !isset($research[$menu_key]))) continue;
                $key = $menu_key;
                if ($source === '') $source = $item['url'];
                break;
            }
        }
        $notes = array_replace($research[$key] ?? [], $details[$key] ?? []);
        $data = array_filter($data, static fn($value) => $value !== null && $value !== '');
        $data += $notes['data'] ?? [];
        $logo = isset($notes['logo_asset'])
            ? plugins_url('assets/images/' . $notes['logo_asset'], dirname(__DIR__) . '/propfirms-list.php')
            : Earnix_PF_Logos::local($source, $post->post_name ?? '');
        $reference = self::reference($type, $key, $post);
        $source = str_ends_with($source, '/:') ? substr($source, 0, -1) : $source;
        if ($reference && !str_contains(self::source_key($source), '/')) $source = $reference['url'];

        return [
            'type' => $type, 'title' => $title, 'directory' => $directory, 'label' => $label,
            'directory_url' => self::directory_url($type), 'source' => $source,
            'url' => $post ? get_permalink($post) : self::source_url($source),
            'logo' => $logo ?: Earnix_PF_Logos::menu($source)
                ?: ($post ? get_the_post_thumbnail_url($post, 'thumbnail') : ''),
            'summary' => $notes['summary'] ?? '', 'research' => $notes, 'reference' => $reference, 'data' => $data, 'post' => $post,
        ];
    }

    private static function reference(string $type, string $key, ?WP_Post $post): array {
        static $catalogs = [];
        if (!isset($catalogs[$type])) {
            $file = dirname(__DIR__) . '/data/profile-reference-' . $type . '.json';
            $catalogs[$type] = is_readable($file) ? json_decode(file_get_contents($file), true) ?: [] : [];
        }
        $catalog = $catalogs[$type];
        $slug = $post->post_name ?? '';
        $key = $catalog['post_keys'][$slug] ?? $key;
        if (!isset($catalog['profiles'][$key])) return [];
        return $catalog['profiles'][$key] + ['captured' => $catalog['captured']];
    }

    public static function related(array $profile): array {
        [, , , $category] = self::TYPES[$profile['type']];
        if ($category !== '') {
            $posts = get_posts([
                'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'category_name' => $category,
                'numberposts' => 4, 'post__not_in' => $profile['post'] ? [$profile['post']->ID] : [],
                'meta_key' => 'featured_order', 'orderby' => ['meta_value_num' => 'ASC', 'ID' => 'ASC'],
                'meta_query' => [
                    'relation' => 'OR',
                    ['key' => '_earnix_pf_source_status', 'compare' => 'NOT EXISTS'],
                    ['key' => '_earnix_pf_source_status', 'value' => ''],
                ],
                'update_post_term_cache' => false,
            ]);
            return array_map(static function (WP_Post $post): array {
                $source = (string) get_post_meta($post->ID, '_earnix_pf_source_url', true);
                return [
                    'title' => get_the_title($post), 'url' => get_permalink($post),
                    'logo' => Earnix_PF_Logos::local($source, $post->post_name)
                        ?: Earnix_PF_Logos::menu($source) ?: get_the_post_thumbnail_url($post, 'thumbnail'),
                ];
            }, $posts);
        }

        $candidates = self::dataset($profile['type']);
        $related = [];
        foreach ($candidates as $entry) {
            $url = self::source_url($entry['review']);
            if (!$url || $url === $profile['url'] || !empty($entry['inactive'])) continue;
            if ($profile['type'] === 'funds' && isset($profile['data']['type']) && ($entry['type'] ?? '') !== $profile['data']['type']) continue;
            $related[] = ['title' => $entry['name'], 'url' => $url, 'logo' => Earnix_PF_Logos::local($entry['review']) ?: Earnix_PF_Logos::menu($entry['review'])];
            if (count($related) === 4) break;
        }
        return $related;
    }

    public static function has_profile_query(): bool {
        return is_page(array_column(self::TYPES, 0)) && isset($GLOBALS['wp_query']->query_vars[self::QUERY]);
    }

    public static function route(): void {
        if (!self::has_profile_query()) return;

        $profile = self::current();
        if (!empty($profile['redirect'])) {
            wp_safe_redirect(get_permalink($profile['redirect']), 301);
            exit;
        }
        if ($profile === null) {
            $GLOBALS['wp_query']->set_404();
            status_header(404);
            nocache_headers();
        }
    }

    public static function title(): string {
        $profile = self::current();
        return 'بررسی ' . $profile['title'] . ' | ' . $profile['label'];
    }

    public static function description(): string {
        $profile = self::current();
        if ($profile['summary'] !== '') return $profile['summary'];
        $fields = [
            'broker' => 'انواع حساب، پلتفرم معاملاتی و شرایط واریز و برداشت',
            'exchange' => 'بازارها، کارمزد معاملات، شبکه‌های انتقال و احراز هویت',
            'bourse' => 'سامانه‌های معاملاتی، خدمات، شعب و نحوه افتتاح حساب',
            'prop' => 'مراحل ارزیابی، سقف حساب و قوانین افت سرمایه',
            'funds' => 'نوع صندوق، مدیر و شیوه معامله واحدها',
            'gold_platform' => 'کارمزد، حداقل خرید و گزینه‌های تحویل',
        ];
        return 'بررسی ' . $profile['title'] . ' در ارنومکس. ' . $fields[$profile['type']] . ' را در این نمایه بخوانید.';
    }
}
