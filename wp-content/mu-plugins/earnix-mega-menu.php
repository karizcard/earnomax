<?php
/**
 * Plugin Name: Earnix Mega Navigation
 * Description: Adds directory shortcuts and topic panels to the existing Earnix header menu.
 */
defined('ABSPATH') || exit;

final class Earnix_Mega_Menu {
    private const VERSION = '1.0.23';
    private const MENU_ID = 7;
    private const INSTITUTIONS_ID = 157;
    private const WIDGET_SUFFIX = '-39f9218b';
    private const ABOUT_ICONS = [
        'contact' => 'email-alt',
        'cooperation' => 'groups',
        'editorial-policy' => 'edit-page',
        'privacy-policy' => 'lock',
        'terms' => 'media-document',
        'advertising' => 'megaphone',
    ];

    public static function enqueue(): void {
        $base = plugin_dir_url(__FILE__) . 'earnix-mega-menu/';
        wp_enqueue_style('earnix-mega-menu', $base . 'menu.css', ['dashicons'], (string) filemtime(__DIR__ . '/earnix-mega-menu/menu.css'));
        wp_enqueue_script('earnix-mega-menu', $base . 'menu.js', ['jquery'], self::VERSION, true);
    }

    private static function data(): array {
        static $data;
        if ($data === null) {
            $data = json_decode(file_get_contents(__DIR__ . '/earnix-mega-menu/menu-data.json'), true) ?: [];
        }
        return $data;
    }

    private static function menu_items(): array {
        static $items;
        if ($items === null) $items = wp_get_nav_menu_items(self::MENU_ID) ?: [];
        return $items;
    }

    private static function about_menu_items(): array {
        static $items;
        if ($items !== null) return $items;

        $items = ['parents' => [], 'icons' => []];
        foreach (self::menu_items() as $item) {
            if (!$item->menu_item_parent) continue;
            $slug = $item->object === 'page'
                ? get_post_field('post_name', (int) $item->object_id)
                : basename(rtrim((string) wp_parse_url($item->url, PHP_URL_PATH), '/'));
            if (!isset(self::ABOUT_ICONS[$slug])) continue;

            $items['parents'][(int) $item->menu_item_parent] = true;
            $items['icons'][(int) $item->ID] = self::ABOUT_ICONS[$slug];
        }
        return $items;
    }

    public static function about_classes(array $classes, WP_Post $item, $args, int $depth): array {
        if ($depth === 0 && substr($args->menu_id ?? '', -strlen(self::WIDGET_SUFFIX)) === self::WIDGET_SUFFIX
            && isset(self::about_menu_items()['parents'][$item->ID])) {
            $classes[] = 'em-about-menu';
        }
        return $classes;
    }

    public static function about_title(string $title, WP_Post $item, $args, int $depth): string {
        if ($depth !== 1 || substr($args->menu_id ?? '', -strlen(self::WIDGET_SUFFIX)) !== self::WIDGET_SUFFIX) return $title;
        $icon = self::about_menu_items()['icons'][$item->ID] ?? '';
        return $icon === '' ? $title : '<span class="em-about-icon dashicons dashicons-' . esc_attr($icon)
            . '" aria-hidden="true"></span><span class="em-about-label">' . $title . '</span>';
    }

    private static function url_key(string $url): string {
        return untrailingslashit(preg_replace('~^https?://~i', '', $url));
    }

    public static function institution_items(int $page): array {
        foreach (self::data()['menus'] ?? [] as $menu) {
            if ((int) $menu['id'] !== self::INSTITUTIONS_ID) continue;
            foreach ($menu['groups'] as $group) {
                if ((int) $group['page'] === $page) return array_merge($group['featured'] ?? [], $group['items']);
            }
        }
        return [];
    }

    public static function brand_logo(string $url): string {
        if (wp_parse_url($url, PHP_URL_HOST) !== 'iranbroker.net') {
            return '';
        }

        static $logos;
        if ($logos === null) {
            $logos = json_decode(file_get_contents(__DIR__ . '/earnix-mega-menu/brand-logos.json'), true) ?: [];
        }

        $path = wp_parse_url($url, PHP_URL_PATH);
        $file = $logos[$path]['file'] ?? '';
        if ($file === '') {
            return '';
        }

        return plugin_dir_url(__FILE__) . 'earnix-mega-menu/logos/' . $file;
    }

    private static function page(int $id): ?string {
        return get_post_status($id) === 'publish' ? get_permalink($id) : null;
    }

    public static function add_top_links(string $markup, $args): string {
        if (substr($args->menu_id ?? '', -strlen(self::WIDGET_SUFFIX)) !== self::WIDGET_SUFFIX) return $markup;
        $urls = array_fill_keys(array_map(static function ($item) {
            return self::url_key($item->url);
        }, self::menu_items()), true);
        $icons = ['groups', 'dashboard', 'lightbulb'];
        $compact = '';
        foreach (self::data()['top'] ?? [] as $i => $item) {
            $page = !empty($item['page_slug']) ? get_page_by_path($item['page_slug']) : null;
            $local = $page ? self::page($page->ID) : null;
            $destination = $local ?: $item['url'];
            if (isset($urls[self::url_key($destination)])) continue;

            $current = $local && is_page($page->ID);
            $class = $current ? 'elementor-item elementor-item-active' : 'elementor-item';
            $attributes = !$local ? ' target="_blank" rel="noopener noreferrer"' : ($current ? ' aria-current="page"' : '');
            $link = '<a class="' . $class . '" href="' . esc_url($destination) . '"' . $attributes
                . '><i class="dashicons dashicons-' . esc_attr($icons[$i] ?? 'external') . '" aria-hidden="true"></i><span>'
                . esc_html($item['label']) . '</span>' . ($local ? '' : '<span class="em-sr"> (بیرونی، پنجره جدید)</span>') . '</a>';
            $markup .= '<li class="menu-item earnix-mega-added">' . $link . '</li>';
            $compact .= $link;
        }
        if ($compact !== '') {
            $markup .= '<li class="menu-item em-compact-extra"><details><summary>بیشتر <span aria-hidden="true">⌄</span></summary>'
                . '<div class="em-compact-links">' . $compact . '</div></details></li>';
        }
        return $markup;
    }

    private static function resolve(array $item): array {
        if (!empty($item['symbol']) && function_exists('earnix_live_catalog') && isset(earnix_live_catalog()[$item['symbol']])) {
            $symbols = get_page_by_path('trading-symbols', OBJECT, 'page');
            if ($symbols && ($url = self::page($symbols->ID))) {
                return $item + ['href' => add_query_arg('symbol', $item['symbol'], $url), 'external' => false];
            }
        }
        if (!empty($item['page']) && ($url = self::page((int) $item['page']))) return $item + ['href' => $url, 'external' => false];
        if (!empty($item['page_slug'])) {
            $page = get_page_by_path($item['page_slug'], OBJECT, 'page');
            if ($page && ($url = self::page($page->ID))) return $item + ['href' => $url, 'external' => false];
        }
        if (!empty($item['category'])) {
            $term = get_category_by_slug($item['category']);
            if ($term && $term->count > 0) {
                $url = get_term_link($term);
                if (!is_wp_error($url)) return $item + ['href' => $url, 'external' => false];
            }
        }
        return $item + ['href' => $item['url'], 'external' => true];
    }

    private static function groups(array $menu): array {
        $original = self::menu_items();
        $live_cards = (int) $menu['id'] === 264 && function_exists('earnix_live_menu_cards') ? earnix_live_menu_cards() : [];
        $original_urls = array_fill_keys(array_map(static function ($item) {
            return self::url_key($item->url);
        }, $original), true);
        $ret = [];
        foreach ($menu['groups'] as $group) {
            if ((int) $menu['id'] === self::INSTITUTIONS_ID) {
                $local = static function (array $item) use ($group): array {
                    $href = class_exists(Earnix_PF_Profiles::class)
                        ? Earnix_PF_Profiles::menu_url($item)
                        : (self::page((int) $group['page']) ?: home_url('/financial-institutions/'));
                    return $item + ['href' => $href, 'external' => false];
                };
                $group['items'] = array_map($local, $group['items']);
                $group['featured'] = array_map($local, $group['featured'] ?? []);
                $ret[] = $group;
                continue;
            }
            if (!empty($group['existing'])) {
                $group['items'] = [];
                foreach ($original as $item) {
                    if ((int) $item->menu_item_parent !== $menu['id']) continue;
                    $slug = $live_cards && $item->object === 'page' ? get_post_field('post_name', (int) $item->object_id) : '';
                    $group['items'][] = ['label' => $item->title, 'href' => $item->url, 'external' => false] + ($live_cards[$slug] ?? []);
                }
                if ($live_cards) {
                    $listed_urls = array_column($group['items'], 'href');
                    foreach (earnix_live_map_pages() as $slug => $map) {
                        $href = earnix_live_url($slug);
                        if (!in_array($href, $listed_urls, true)) {
                            $group['items'][] = ['label' => $map['name'], 'href' => $href, 'external' => false, 'icon' => $map['icon'], 'description' => 'ویژهٔ اعضا'];
                        }
                    }
                }
            } else {
                $items = [];
                foreach ($group['items'] as $item) {
                    $item = self::resolve($item);
                    $key = self::url_key($item['href']);
                    if (isset($original_urls[$key]) || isset($items[$key])) continue;
                    $items[$key] = $item;
                }
                $group['items'] = array_values($items);
            }
            $group['featured'] = array_map([self::class, 'resolve'], $group['featured'] ?? []);
            if ($group['items'] || $group['featured']) $ret[] = $group;
        }
        return $ret;
    }

    public static function render(): void {
        if (is_page(['login', 'register', 'forgot-password', 'reset-password'])) return;
        foreach (self::data()['menus'] ?? [] as $menu) {
            $groups = self::groups($menu);
            if (!$groups) continue;
            $menu_id = (int) $menu['id'];
            $heading = 'em-heading-' . $menu_id;
            $institutions = $menu_id === self::INSTITUTIONS_ID;
            ?>
            <section class="em-panel<?php echo !empty($menu['horizontal']) ? ' em-panel--horizontal' : ''; ?>" id="earnix-mega-<?php echo $menu_id; ?>" dir="rtl"
                aria-labelledby="<?php echo esc_attr($heading); ?>" hidden>
                <div class="em-head">
                    <div class="em-head-title">
                        <?php if ($institutions) : ?><span class="em-head-icon"><?php self::icon('building'); ?></span><?php endif; ?>
                        <div>
                            <h2 id="<?php echo esc_attr($heading); ?>"><?php echo esc_html($menu['title']); ?></h2>
                            <p><?php echo esc_html($menu['subtitle']); ?></p>
                        </div>
                    </div>
                    <?php if ($menu_id === 264) : ?>
                        <div class="em-live-actions"><a href="<?php echo esc_url(self::page(211) ?: home_url('/live-data/')); ?>">میز بازار</a><button class="em-close" type="button" aria-label="بستن زیرمنو"><i class="dashicons dashicons-no-alt" aria-hidden="true"></i></button></div>
                    <?php else : ?>
                        <button class="em-close" type="button" aria-label="بستن زیرمنو"><i class="dashicons dashicons-no-alt" aria-hidden="true"></i></button>
                    <?php endif; ?>
                </div>
                <template class="em-panel-content"><div class="em-layout">
                    <div class="em-rail" role="group" aria-label="بخش‌های زیرمنو">
                        <?php foreach ($groups as $i => $group) : ?>
                            <button type="button" class="em-tab" aria-pressed="<?php echo $i === 0 ? 'true' : 'false'; ?>"
                                <?php if ($institutions) : ?>data-em-tone="<?php echo esc_attr($group['tone'] ?? 'forex'); ?>"<?php endif; ?>
                                aria-controls="<?php echo esc_attr($heading . '-' . $i); ?>">
                                <?php self::icon($group['icon']); ?>
                                <span><?php echo esc_html($group['title']); ?></span>
                                <i class="dashicons dashicons-arrow-left-alt2 em-arrow" aria-hidden="true"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <?php foreach ($groups as $i => $group) : ?>
                        <section class="em-body" id="<?php echo esc_attr($heading . '-' . $i); ?>"
                            <?php if ($institutions) : ?>data-em-tone="<?php echo esc_attr($group['tone'] ?? 'forex'); ?>"<?php endif; ?>
                            <?php echo $i ? 'hidden' : ''; ?>>
                            <div class="em-body-head">
                                <h3>
                                    <?php if ($institutions) : ?><span class="em-section-icon"><?php self::icon($group['icon']); ?></span><?php endif; ?>
                                    <?php echo esc_html($group['title']); ?>
                                </h3>
                                <?php if (!empty($group['page']) && ($url = self::page((int) $group['page']))) : ?>
                                    <a class="em-all" href="<?php echo esc_url($url); ?>">
                                        <?php if ($institutions) : ?>فهرست کامل<?php else : ?>مشاهده همه <span aria-hidden="true">←</span><?php endif; ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                            <?php if ($group['featured']) : ?>
                                <?php if ($institutions) : ?><h4 class="em-featured-title">برگزیده‌ها</h4><?php endif; ?>
                                <div class="em-featured">
                                    <?php foreach ($group['featured'] as $item) self::link($item, $group['icon']); ?>
                                </div>
                            <?php endif; ?>
                            <div class="em-links">
                                <?php foreach ($group['items'] as $item) self::link($item, $group['icon']); ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div></template>
            </section>
            <?php
        }
    }

    private static function icon(string $icon): void {
        printf('<i class="dashicons dashicons-%s" aria-hidden="true"></i>', esc_attr($icon));
    }

    private static function link(array $item, string $icon): void {
        $symbol = $item['symbol'] ?? '';
        $code = $symbol && function_exists('earnix_live_catalog') ? (earnix_live_catalog()[$symbol][0] ?? '') : '';
        $brand_logo = self::brand_logo($item['url'] ?? '');
        $logo = $brand_logo ?: ($item['logo'] ?? '');
        ?>
        <a class="em-link" href="<?php echo esc_url($item['href']); ?>" <?php if ($item['external']) echo 'target="_blank" rel="noopener noreferrer"'; ?>>
            <?php if ($code !== '') : ?><bdi class="em-live-symbol"><?php echo esc_html($code); ?></bdi>
            <?php else : ?>
                <span class="em-icon<?php if ($brand_logo !== '') echo ' em-icon--brand'; ?>"><?php self::icon($item['icon'] ?? $icon); ?>
                    <?php if ($logo !== '') : ?><img src="<?php echo esc_url($logo); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" referrerpolicy="no-referrer"><?php endif; ?>
                </span>
            <?php endif; ?>
            <span class="em-link-text">
                <span><?php echo esc_html($item['label']); ?></span>
                <?php if (!empty($item['description'])) : ?><small><?php echo esc_html($item['description']); ?></small><?php endif; ?>
            </span>
            <?php if ($item['external']) : ?><small class="em-external">بیرونی <span aria-hidden="true">↗</span></small><?php endif; ?>
        </a>
        <?php
    }
}

add_action('wp_enqueue_scripts', [Earnix_Mega_Menu::class, 'enqueue']);
add_filter('wp_nav_menu_items', [Earnix_Mega_Menu::class, 'add_top_links'], 10, 2);
add_filter('nav_menu_css_class', [Earnix_Mega_Menu::class, 'about_classes'], 10, 4);
add_filter('nav_menu_item_title', [Earnix_Mega_Menu::class, 'about_title'], 10, 4);
add_action('wp_footer', [Earnix_Mega_Menu::class, 'render'], 15);
