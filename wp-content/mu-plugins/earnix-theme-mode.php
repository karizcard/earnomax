<?php
/**
 * Plugin Name: Earnix Day and Night Mode
 * Description: Header theme switch and a persistent color preference for the Earnix frontend.
 */

defined('ABSPATH') || exit;

add_action('wp_head', static function (): void {
    // Apply the saved preference before the page styles render.
    wp_print_inline_script_tag(<<<'JS'
try {
    const theme = localStorage.getItem('earnix-theme');
    if (theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) {
        document.documentElement.dataset.earnixTheme = 'dark';
    }
} catch {}
JS);
}, 2);

add_action('wp_enqueue_scripts', static function (): void {
    $directory = __DIR__ . '/earnix-theme-mode/';
    $url = plugin_dir_url(__FILE__) . 'earnix-theme-mode/';
    wp_enqueue_style('earnix-theme-mode', $url . 'theme.css', ['earnix-mega-menu'], (string) filemtime($directory . 'theme.css'));
    wp_enqueue_script('earnix-theme-mode', $url . 'theme.js', [], (string) filemtime($directory . 'theme.js'), true);
}, 20);

add_filter('elementor/frontend/the_content', static function (string $content): string {
    if (is_user_logged_in() || !str_contains($content, 'data-id="6c33cb19"') || !str_contains($content, 'data-id="468c5c28"')) {
        return $content;
    }

    // Keep the original links when grouping the two header widgets.
    $pattern = '~<div\b[^>]*\bdata-id="6c33cb19"[^>]*>\s*(<a\b[^>]*>.*?</a>)\s*</div>\s*'
        . '<div\b[^>]*\bdata-id="468c5c28"[^>]*>\s*(<a\b[^>]*>.*?</a>)\s*</div>~s';
    return preg_replace_callback($pattern, static function (array $links): string {
        $login = $links[1];
        $register = $links[2];
        if (is_page('login') && !str_contains($login, 'aria-current=')) {
            $login = substr_replace($login, ' aria-current="page"', 2, 0);
        }
        if (is_page('register') && !str_contains($register, 'aria-current=')) {
            $register = substr_replace($register, ' aria-current="page"', 2, 0);
        }

        return '<nav class="earnix-auth-switch" dir="rtl" aria-label="ورود و ثبت‌نام">' . $login . $register . '</nav>';
    }, $content, 1) ?? $content;
});

add_filter('elementor/frontend/the_content', static function (string $content): string {
    if (!is_front_page() || !str_contains($content, 'id="exMark-hdr"')) {
        return $content;
    }

    $wordmark = <<<'SVG'
<svg class="earnix-home-wordmark" viewBox="0 0 148 48" width="148" height="48" aria-hidden="true" focusable="false" direction="ltr">
    <defs>
        <linearGradient id="earnixHomeMark" x1="0" y1="40" x2="40" y2="0" gradientUnits="userSpaceOnUse">
            <stop offset="0" stop-color="#0F2D6B"/>
            <stop offset="1" stop-color="#0E9F7E"/>
        </linearGradient>
    </defs>
    <g transform="translate(106 4)">
        <rect class="earnix-wordmark-tile" width="40" height="40" rx="11" fill="url(#earnixHomeMark)"/>
        <g class="earnix-wordmark-glyph" fill="#fff">
            <rect x="10" y="10" width="4" height="20" rx="2"/>
            <rect x="10" y="26" width="20" height="4" rx="2"/>
            <rect x="10" y="18" width="14" height="4" rx="2" opacity=".85"/>
            <rect x="10" y="10" width="9" height="4" rx="2" opacity=".7"/>
        </g>
        <circle class="earnix-wordmark-dot" cx="30.5" cy="11.5" r="3.5" fill="#F5B841"/>
    </g>
    <g fill="currentColor">
        <text lang="fa" x="98" y="25" direction="rtl" text-anchor="start" font-size="23" font-weight="800" textLength="82" lengthAdjust="spacingAndGlyphs" stroke="currentColor" stroke-width=".3" stroke-linejoin="round" paint-order="stroke fill">ارنومکس</text>
        <text lang="en" x="98" y="44" text-anchor="end" font-family="Vazirmatn, Segoe UI, sans-serif" font-size="13" font-weight="600" letter-spacing="1.15" textLength="82" lengthAdjust="spacingAndGlyphs">EARNOMAX</text>
    </g>
</svg>
SVG;

    $pattern = '~<svg\b[^>]*>\s*<defs>\s*<linearGradient\b[^>]*\bid="exMark-hdr"[^>]*>.*?</svg>~s';
    $content = preg_replace($pattern, $wordmark, $content, 1) ?? $content;
    return str_replace('aria-label="Earnomax — صفحه اصلی"', 'aria-label="ارنومکس — صفحه اصلی"', $content);
});

add_action('wp_footer', static function (): void {
    ?>
    <template id="earnix-theme-toggle-template">
        <button class="earnix-theme-toggle" type="button" aria-label="حالت شب" aria-pressed="false" data-earnix-theme-toggle>
            <svg class="earnix-theme-toggle__moon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M20.7 15.3A9.2 9.2 0 0 1 8.7 3.4 9.2 9.2 0 1 0 20.7 15.3Z"/>
            </svg>
            <svg class="earnix-theme-toggle__sun" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <circle cx="12" cy="12" r="4"/>
                <path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.4 1.4m11.2 11.2L19 19M5 19l1.4-1.4M17.6 6.4 19 5"/>
            </svg>
        </button>
    </template>
    <?php
});
