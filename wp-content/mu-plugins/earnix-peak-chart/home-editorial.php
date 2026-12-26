<?php

defined('ABSPATH') || exit;

function earnix_home_editorial_cards(string $kind): string {
    if ($kind === 'news') {
        $cards = [
            ['گزارش‌ها', 'مرور گزارش‌های اقتصادی', 'خلاصهٔ فارسی، تاریخ انتشار و سند اصلی گزارش‌های منتخب.', '/financial-news/#briefs-title', ['economic-reports.webp', 'نمودارهای چاپ‌شدهٔ یک گزارش مالی']],
            ['منابع رسمی', 'بیانیه‌ها و اطلاعیه‌ها', 'انتشارهای فدرال رزرو، بانک مرکزی اروپا و ادارهٔ آمار کار آمریکا.', '/financial-news/#wire-title', ['official-statements-press-room.webp', 'میکروفن‌ها و برگه‌های اطلاعیه روی میز نشست خبری', 358]],
            ['تقویم', 'زمان انتشار گزارش‌ها', 'زمان رویدادهای اقتصادی و نشست‌های بانک مرکزی را به وقت تهران ببینید.', '/economic-calendar/', ['economic-calendar-persian-desk.webp', 'تقویم شمسی رومیزی کنار استکان چای', 358]],
        ];
    } else {
        $cards = [];
        foreach (earnix_editorial_scenarios() as $key => [$market, $title, $setup]) {
            $cards[] = [$market, $title, $setup, '/market-analysis/#scenario-' . $key];
        }
    }
    ob_start();
    ?>
    <ul class="earnix-home-editorial<?php if ($kind === 'news') echo ' earnix-home-editorial--news'; ?>" role="list">
        <?php foreach ($cards as $card) :
            [$label, $title, $description, $path] = $card;
            $photo = $card[4] ?? null;
            ?>
            <li><a class="ex-card" href="<?php echo esc_url(home_url($path)); ?>">
                <?php if ($photo) : ?>
                    <img loading="lazy" decoding="async" class="earnix-home-editorial-photo" src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'news/' . $photo[0]); ?>" width='840' height='<?php echo (int) ($photo[2] ?? 420); ?>' alt="<?php echo esc_attr($photo[1]); ?>">
                <?php endif; ?>
                <span><?php echo esc_html($label); ?></span>
                <h3><?php echo esc_html($title); ?></h3>
                <p><?php echo esc_html($description); ?></p>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?php
    return ob_get_clean();
}

add_filter('elementor/frontend/the_content', static function (string $content): string {
    if (!is_front_page() || is_preview() || isset($_GET['elementor-preview']) || !function_exists('earnix_editorial_scenarios')) {
        return $content;
    }

    // Match only the two saved grids and their nested divs, including when Elementor caches their rendering.
    $updated = preg_replace_callback(
        '~<div\b(?=[^>]*\bdata-id="(75054711|402cf430)")(?&grid)(?(DEFINE)(?<grid>[^>]*>(?:[^<]++|<(?!/?div\b)|<div\b(?&grid))*+</div\s*>))~is',
        static fn(array $match): string => earnix_home_editorial_cards($match[1] === '75054711' ? 'news' : 'analysis'),
        $content
    );

    return strtr($updated ?? $content, [
        'آخرین اخبار مالی' => 'اخبار مالی و منابع رسمی',
        'خبرهای این بخش نمونه هستند و جایگزین محتوای واقعی خواهند شد.' => 'گزارش‌های منتخب، اطلاعیه‌های مراجع رسمی و زمان انتشار داده‌ها را دنبال کنید.',
        'آخرین تحلیل‌های بازار' => 'سناریوهای تحلیل بازار',
        'تحلیل‌های فارکس، ارز دیجیتال، طلا و بورس. تحلیل‌ها توصیه معاملاتی نیستند.' => 'برای بررسی تغییرات بازار، شواهد و شرایط بازبینی هر سناریو را بخوانید.',
    ]);
}, 12);
