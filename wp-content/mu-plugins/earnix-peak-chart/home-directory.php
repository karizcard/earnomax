<?php

defined('ABSPATH') || exit;

final class Earnix_Home_Directory {
    private const SECTIONS = [
        '2ba63b15' => 'featured', '1b8a372a' => 'broker',
        '4ee89be9' => 'exchange', '789bd04c' => 'prop',
    ];

    private const GROUPS = [
        'broker' => ['broker-directory', 'بروکر فارکس', 'بروکرها', 'brokers'],
        'exchange' => ['crypto-exchange-directory', 'صرافی ارز دیجیتال', 'صرافی‌های ارز دیجیتال', 'crypto-exchanges'],
        'prop' => ['prop-forms', 'پراپ‌فرم', 'پراپ‌فرم‌ها', 'prop-firms'],
    ];

    public static function wire_template(array $elements, int $post_id): array {
        if ($post_id !== 46 || !is_front_page()) {
            return $elements;
        }

        foreach ($elements as &$element) {
            $type = self::SECTIONS[$element['id'] ?? ''] ?? null;
            if (!$type) continue;
            $element['elements'] = [[
                'id' => $element['elements'][0]['id'],
                'elType' => 'widget',
                'widgetType' => 'shortcode',
                'settings' => ['shortcode' => '[earnix_home_directory type="' . $type . '"]'],
                'elements' => [],
            ]];
        }
        unset($element);
        return $elements;
    }

    private static function profiles(string $type): array {
        static $profiles = [];
        return $profiles[$type] ??= get_posts([
            'post_type' => 'post',
            'post_status' => 'publish',
            'category_name' => self::GROUPS[$type][0],
            'numberposts' => $type === 'broker' ? 4 : 3,
            'ignore_sticky_posts' => true,
            'update_post_term_cache' => false,
            'meta_key' => 'featured_order',
            'orderby' => ['meta_value_num' => 'ASC', 'ID' => 'ASC'],
            // The directory stores inactive entries, warnings and similar flags in this field.
            'meta_query' => [
                'relation' => 'OR',
                ['key' => '_earnix_pf_source_status', 'compare' => 'NOT EXISTS'],
                ['key' => '_earnix_pf_source_status', 'value' => ''],
            ],
        ]);
    }

    private static function value(?string $value, string $suffix): string {
        if ($value === null || $value === '') return 'ثبت نشده';
        if (!is_numeric($value)) return $value . $suffix;
        if ($suffix === ' دلار') $value = number_format((float) $value, 0, '٫', '٬');
        return Earnix_PF_Render::fa($value) . $suffix;
    }

    private static function identity(WP_Post $post): void {
        $title = get_the_title($post);
        $logo = get_the_post_thumbnail_url($post, 'thumbnail') ?: Earnix_PF_Meta::read($post->ID, 'logo_url');
        if (!$logo || wp_parse_url($logo, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            $file = match ($post->post_name) {
                'earnix-broker-1-trendo' => 'trendo.svg',
                'earnix-directory-sarmayegozare-bartar-sgb' => 'sarmayegozare-bartar.webp',
                default => '',
            };
            $logo = $file ? plugin_dir_url(__FILE__) . 'logos/' . $file : '';
            if ($logo === '' && class_exists(Earnix_PF_Logos::class)) {
                $source = (string) get_post_meta($post->ID, '_earnix_pf_source_url', true);
                $logo = Earnix_PF_Logos::local($source, $post->post_name);
            }
        }
        $initial = Earnix_PF_Meta::read($post->ID, 'en_name') ?: $title;
        ?>
        <span class="home-profile-mark" aria-hidden="true">
            <?php if ($logo) : ?>
                <img src="<?php echo esc_url($logo); ?>" alt="" width="48" height="48" loading="lazy" decoding="async">
            <?php else : ?><?php echo esc_html(mb_substr($initial, 0, 1)); ?><?php endif; ?>
        </span>
        <?php
    }

    private static function card(WP_Post $post, string $type): void {
        $read = static fn(string $field) => Earnix_PF_Meta::read($post->ID, $field);
        $fields = match ($type) {
            'broker' => ['حداقل واریز' => ['min_deposit', ' دلار'], 'پلتفرم معاملاتی' => ['broker_platforms', '']],
            'exchange' => ['کارمزد میکر' => ['exchange_maker_fee', '٪'], 'بازارهای معاملاتی' => ['exchange_markets', ''], 'موقعیت' => ['exchange_region', '']],
            'prop' => ['مراحل ارزیابی' => ['eval_steps', ''], 'حداکثر بالانس' => ['max_balance', ' دلار'], 'افت مجاز کل' => ['max_drawdown', '٪']],
        };
        $rating = $read('rating');
        ?>
        <a class="home-profile home-profile--<?php echo esc_attr($type); ?>" href="<?php echo esc_url(get_permalink($post)); ?>">
            <div class="home-profile-top">
                <?php self::identity($post); ?>
                <div><span><?php echo esc_html(self::GROUPS[$type][1]); ?></span><h3><?php echo esc_html(get_the_title($post)); ?></h3></div>
                <?php if ($rating > 0) : ?><span class="home-profile-rating" aria-label="<?php echo esc_attr('امتیاز کاربران ' . self::value($rating, ' از ۵')); ?>"><span aria-hidden="true">★</span> <?php echo esc_html(self::value($rating, '')); ?></span><?php endif; ?>
            </div>
            <dl>
                <?php foreach ($fields as $label => [$field, $suffix]) : ?>
                    <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html(self::value($read($field), $suffix)); ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <span class="home-profile-action">نمایه و جزئیات <span aria-hidden="true">←</span></span>
        </a>
        <?php
    }

    private static function table(array $profiles): void {
        ?>
        <div class="home-directory-table" role="region" aria-label="جدول مقایسه بروکرها" tabindex="0">
            <table>
                <thead><tr><th scope="col">بروکر</th><th scope="col">حداقل واریز</th><th scope="col">پلتفرم معاملاتی</th><th scope="col">حساب ECN</th><th scope="col">امتیاز کاربران</th></tr></thead>
                <tbody>
                    <?php foreach ($profiles as $post) :
                        $read = static fn(string $field) => Earnix_PF_Meta::read($post->ID, $field);
                        $rating = $read('rating');
                        ?>
                        <tr>
                            <th scope="row"><a href="<?php echo esc_url(get_permalink($post)); ?>"><?php self::identity($post); ?><?php echo esc_html(get_the_title($post)); ?></a></th>
                            <td><?php echo esc_html(self::value($read('min_deposit'), ' دلار')); ?></td>
                            <td><?php echo esc_html(self::value($read('broker_platforms'), '')); ?></td>
                            <td><?php echo $read('broker_ecn') ? 'گزارش شده' : 'ثبت نشده'; ?></td>
                            <td><?php echo esc_html($rating > 0 ? self::value($rating, ' از ۵') : 'ثبت نشده'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function render(array|string $attributes = []): string {
        $type = shortcode_atts(['type' => 'featured'], $attributes)['type'];
        if (!class_exists(Earnix_PF_Meta::class) || !isset(self::GROUPS[$type]) && $type !== 'featured') return '';

        $featured = $type === 'featured';
        $compare = $type === 'broker';
        $posts = $featured ? [] : self::profiles($type);
        [$heading, $lead, $link, $route] = match ($type) {
            'featured' => ['مؤسسات مالی برگزیده', 'سه نمایه از فهرست ارنومکس برای شروع بررسی.', 'همهٔ مؤسسات', 'financial-institutions'],
            'broker' => ['مقایسهٔ بروکرهای فارکس', 'حداقل واریز، پلتفرم، حساب ECN و امتیاز کاربران را از روی نمایه‌های ثبت‌شده کنار هم ببینید.', 'فهرست کامل بروکرها', 'brokers'],
            'exchange' => ['صرافی‌های ارز دیجیتال', 'کارمزد میکر و بازارهای ثبت‌شده را در نمایهٔ هر صرافی مرور کنید.', 'همهٔ صرافی‌ها', 'crypto-exchanges'],
            'prop' => ['پراپ‌فرم‌ها', 'مراحل ارزیابی، سقف بالانس و افت مجاز هر پراپ‌فرم را در فهرست ارنومکس بررسی کنید.', 'همهٔ پراپ‌فرم‌ها', 'prop-firms'],
        };
        $cards = [];
        if ($featured) {
            foreach (array_keys(self::GROUPS) as $group) {
                $post = self::profiles($group)[0] ?? null;
                if ($post) $cards[] = [$post, $group];
            }
        } elseif (!$compare) {
            foreach ($posts as $post) $cards[] = [$post, $type];
        }

        ob_start();
        ?>
        <div class="home-directory home-directory--<?php echo esc_attr($type); ?>" id="home-directory-<?php echo esc_attr($type); ?>" dir="rtl">
            <header class="home-directory-head">
                <div><h2><?php echo esc_html($heading); ?></h2><p><?php echo esc_html($lead); ?></p></div>
                <a class="home-directory-link" href="<?php echo esc_url(home_url('/' . $route . '/')); ?>"><?php echo esc_html($link); ?> <span aria-hidden="true">←</span></a>
            </header>
            <?php if ($compare && $posts) : ?>
                <?php self::table($posts); ?>
            <?php elseif ($cards) : ?>
                <div class="home-directory-cards">
                    <?php foreach ($cards as [$post, $group]) self::card($post, $group); ?>
                </div>
            <?php else : ?>
                <p>در این بخش هنوز نمایه‌ای برای نمایش در دسترس نیست.</p>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

add_shortcode('earnix_home_directory', [Earnix_Home_Directory::class, 'render']);
add_filter('elementor/frontend/builder_content_data', [Earnix_Home_Directory::class, 'wire_template'], 10, 2);
add_filter('elementor/element/is_dynamic_content', static function (bool $dynamic, array $element): bool {
    $shortcode = $element['settings']['shortcode'] ?? '';
    return $dynamic || str_starts_with($shortcode, '[earnix_home_directory ')
        || (is_front_page() && preg_match('/^\[elementor-template\s+id=["\']?46["\']?\]/', trim($shortcode)));
}, 10, 2);
