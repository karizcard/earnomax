<?php
/**
 * Plugin Name: Earnix Homepage Peak Chart
 * Description: Renders the interactive market preview in the homepage hero.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/earnix-peak-chart/market-history.php';
require_once __DIR__ . '/earnix-peak-chart/market-board.php';
require_once __DIR__ . '/earnix-peak-chart/home-directory.php';
require_once __DIR__ . '/earnix-peak-chart/home-editorial.php';

function earnix_peak_gold_quote() {
    $cache_key = 'earnix_peak_gold_quote';
    $quote = get_transient($cache_key);
    if ($quote === false) {
        $quote = [];
        $response = wp_remote_get('https://api.gold-api.com/price/XAU', [
            'timeout' => 4,
            'redirection' => 0,
        ]);

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $payload = json_decode(wp_remote_retrieve_body($response), true);
            $updated_at = $payload['updatedAt'] ?? null;
            $timestamp = is_string($updated_at) ? strtotime($updated_at) : false;
            $price = $payload['price'] ?? null;

            if (($payload['symbol'] ?? null) === 'XAU' && ($payload['currency'] ?? null) === 'USD'
                && is_numeric($price) && is_finite((float) $price) && $price > 0
                && $timestamp && $timestamp <= time() + 60) {
                $quote = ['price' => (float) $price, 'updatedAt' => gmdate(DATE_ATOM, $timestamp)];
            }
        }

        set_transient($cache_key, $quote, 30);
    }

    return $quote ? rest_ensure_response($quote) : new WP_Error(
        'earnix_gold_unavailable',
        'قیمت لحظه‌ای طلا در دسترس نیست.',
        ['status' => 503]
    );
}

add_action('rest_api_init', static function (): void {
    register_rest_route('earnix/v1', '/gold-spot', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => 'earnix_peak_gold_quote',
        'permission_callback' => '__return_true',
    ]);
});

add_action('wp_enqueue_scripts', static function (): void {
    if (!is_front_page()) {
        return;
    }

    $directory = __DIR__ . '/earnix-peak-chart/';
    $url = plugin_dir_url(__FILE__) . 'earnix-peak-chart/';
    // The homepage embeds this saved Elementor template via shortcode. Print its layout CSS with the head styles.
    if (class_exists(\Elementor\Core\Files\CSS\Post::class) && get_post_status(46) === 'publish') {
        \Elementor\Core\Files\CSS\Post::create(46)->enqueue();
    }
    wp_enqueue_style('earnix-peak-chart', $url . 'chart.css', [], (string) filemtime($directory . 'chart.css'));
    wp_enqueue_style('earnix-home-sections', $url . 'home-sections.css', ['earnix-peak-chart'], (string) filemtime($directory . 'home-sections.css'));
    wp_enqueue_script('earnix-peak-chart', $url . 'chart.js', [], (string) filemtime($directory . 'chart.js'), true);
    if (is_preview() || isset($_GET['elementor-preview'])) {
        wp_enqueue_script('earnix-home-news', $url . 'news.js', [], (string) filemtime($directory . 'news.js'), true);
    }
});

add_filter('elementor/frontend/the_content', static function (string $content): string {
    if (!is_front_page() || is_preview() || isset($_GET['elementor-preview'])
        || str_contains($content, 'class="earnix-hero-effects"')) {
        return $content;
    }

    $effects = <<<'HTML'
<div class="earnix-hero-effects" aria-hidden="true">
    <span class="earnix-hero-effects__space">
        <span class="earnix-hero-effects__galaxy"></span>
        <span class="earnix-hero-effects__galaxy"></span>
        <span class="earnix-hero-effects__galaxy"></span>
        <span class="earnix-hero-effects__galaxy"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
        <span class="earnix-hero-effects__meteor"></span>
    </span>
    <span class="earnix-hero-effects__stars"></span>
    <span class="earnix-hero-effects__orbit">
        <svg class="earnix-orbit-trace" viewBox="0 0 100 100" preserveAspectRatio="none" focusable="false">
            <ellipse class="earnix-orbit-dust" cx="49.8" cy="50.7" rx="50.3" ry="49.8" pathLength="100"/>
            <ellipse class="earnix-orbit-spray" cx="50.15" cy="49.45" rx="49.65" ry="50.15" pathLength="100"/>
            <ellipse class="earnix-orbit-beam" cx="50" cy="50" rx="50" ry="50" pathLength="100"/>
            <ellipse class="earnix-orbit-beam-core" cx="50" cy="50" rx="50" ry="50" pathLength="100"/>
            <ellipse class="earnix-orbit-halo" cx="50" cy="50" rx="50" ry="50" pathLength="100"/>
            <ellipse class="earnix-orbit-head" cx="50" cy="50" rx="50" ry="50" pathLength="100"/>
        </svg>
        <svg class="earnix-orbit-trace earnix-orbit-trace--outer" viewBox="0 0 100 100" preserveAspectRatio="none" focusable="false">
            <ellipse class="earnix-orbit-dust" cx="50.2" cy="49.3" rx="49.7" ry="50.2" pathLength="100"/>
            <ellipse class="earnix-orbit-spray" cx="49.85" cy="50.55" rx="50.35" ry="49.85" pathLength="100"/>
            <ellipse class="earnix-orbit-beam" cx="50" cy="50" rx="50" ry="50" pathLength="100"/>
            <ellipse class="earnix-orbit-beam-core" cx="50" cy="50" rx="50" ry="50" pathLength="100"/>
            <ellipse class="earnix-orbit-halo" cx="50" cy="50" rx="50" ry="50" pathLength="100"/>
            <ellipse class="earnix-orbit-head" cx="50" cy="50" rx="50" ry="50" pathLength="100"/>
        </svg>
    </span>
</div>
HTML;

    // Target the saved homepage hero, including when Elementor serves cached markup.
    return preg_replace(
        '~<section\b[^>]*\sdata-id="50cbf868"[^>]*>~',
        '$0' . $effects,
        $content,
        1
    ) ?? $content;
});

function earnix_peak_home_market_tabs(): string {
    $sources = earnix_peak_market_sources();
    ob_start();
    ?>
    <div class="earnix-peak__markets" role="group" aria-label="بازار نمودار">
        <?php foreach (['tehran-dollar', 'tehran-stocks', 'tehran-gold', 'tehran-coin'] as $market) : $source = $sources[$market]; ?>
            <button type="button" data-market="<?php echo esc_attr($market); ?>"
                data-title="<?php echo esc_attr($source['title']); ?>" data-unit="<?php echo esc_attr($source['unit']); ?>"
                data-decimals="<?php echo esc_attr($source['decimals']); ?>"
                <?php if (isset($source['local_id'])) : ?>data-market-quote<?php endif; ?>
                aria-pressed="<?php echo $market === 'tehran-dollar' ? 'true' : 'false'; ?>"><?php echo esc_html($source['button']); ?></button>
        <?php endforeach; ?>
    </div>
    <?php
    return trim(ob_get_clean());
}

function earnix_peak_update_saved_market_tabs(string $content): string {
    if (!is_front_page() || is_preview() || isset($_GET['elementor-preview'])
        || !str_contains($content, 'data-earnix-peak="market"') || str_contains($content, 'data-market="tehran-coin"')) {
        return $content;
    }

    return preg_replace_callback(
        '~(<section\b[^>]*\bdata-earnix-peak="market"[^>]*>(?:(?!</section>).)*?)(<div class="earnix-peak__markets"[^>]*>.*?</div>)~s',
        static fn(array $match): string => $match[1] . earnix_peak_home_market_tabs(),
        $content,
        1
    ) ?? $content;
}

add_filter('elementor/frontend/the_content', 'earnix_peak_update_saved_market_tabs', 20);
add_filter('the_content', 'earnix_peak_update_saved_market_tabs', 99);

add_filter('elementor/widget/render_content', static function (string $content, $widget): string {
    if (!is_front_page() || is_preview() || $widget->get_id() !== '9e9965' || !str_contains($content, 'ex-hero-panel')) {
        return $content;
    }

    $id = wp_unique_id('earnix-peak-');
    $render_plot = static function (string $id, string $label): void {
        ?>
        <div class="earnix-peak__plot">
            <svg class="earnix-peak__svg" viewBox="0 0 360 236" aria-hidden="true" focusable="false">
                <defs>
                    <linearGradient id="<?php echo esc_attr($id); ?>-area" x2="0" y2="1">
                        <stop class="earnix-peak__fill-stop" stop-opacity=".26"/>
                        <stop class="earnix-peak__fill-stop" offset="1" stop-opacity="0"/>
                    </linearGradient>
                    <radialGradient id="<?php echo esc_attr($id); ?>-dot" cx="38%" cy="22%" r="80%">
                        <stop stop-color="#edf8ff"/>
                        <stop class="earnix-peak__dot-mid" offset=".56"/>
                        <stop class="earnix-peak__dot-end" offset="1"/>
                    </radialGradient>
                </defs>
                <path class="earnix-peak__area" fill="url(#<?php echo esc_attr($id); ?>-area)"/>
                <path class="earnix-peak__line" pathLength="1"/>
                <line class="earnix-peak__guide" y2="224" visibility="hidden"/>
                <circle class="earnix-peak__dot" r="6.5" fill="url(#<?php echo esc_attr($id); ?>-dot)" visibility="hidden"/>
            </svg>
            <input class="earnix-peak__points" type="range" dir="ltr" min="0" aria-label="<?php echo esc_attr($label); ?>" disabled>
            <div class="earnix-peak__tooltip" aria-hidden="true" hidden>
                <strong></strong><span></span>
            </div>
        </div>
        <?php
    };
    ob_start();
    ?>
    <div class="earnix-peak-pair" dir="rtl" data-peak-front="market">
    <section class="earnix-peak" aria-labelledby="<?php echo esc_attr($id); ?>-title" data-earnix-peak="market" data-market-history-url="<?php echo esc_url(rest_url('earnix/v1/market-history')); ?>">
        <header class="earnix-peak__header">
            <select class="earnix-peak__period" aria-label="بازهٔ زمانی نمودار">
                <option value="week">هفتگی</option>
                <option value="month" selected>ماهانه</option>
                <option value="year">سالانه</option>
            </select>
            <span class="earnix-peak__status" data-market-state="loading"><i aria-hidden="true"></i><span role="status" data-market-status>در حال دریافت داده</span></span>
        </header>

        <?php $sources = earnix_peak_market_sources(); ?>
        <?php echo earnix_peak_home_market_tabs(); ?>

        <?php $render_plot($id, 'تاریخ و مقدار نقطهٔ نمودار بازار'); ?>

        <div class="earnix-peak__summary">
            <h2 class="earnix-peak__title" id="<?php echo esc_attr($id); ?>-title"><?php echo esc_html($sources['tehran-dollar']['title']); ?></h2>
            <div class="earnix-peak__value" dir="ltr">—</div>
            <p class="earnix-peak__caption"><span data-market-unit><?php echo esc_html($sources['tehran-dollar']['unit']); ?></span><span data-market-date></span></p>
        </div>
    </section>

    <section class="earnix-peak earnix-peak--gold" aria-labelledby="<?php echo esc_attr($id); ?>-gold-title" data-earnix-peak="gold" data-gold-history data-quote-url="<?php echo esc_url(rest_url('earnix/v1/gold-spot')); ?>">
        <header class="earnix-peak__header">
            <span class="earnix-peak__status" data-quote-state="loading"><i aria-hidden="true"></i><span data-quote-status role="status">در حال دریافت نرخ</span></span>
        </header>

        <?php $render_plot($id . '-gold', 'ماه و قیمت تاریخی طلای جهانی'); ?>

        <div class="earnix-peak__summary">
            <h2 class="earnix-peak__title" id="<?php echo esc_attr($id); ?>-gold-title">طلای جهانی</h2>
            <div class="earnix-peak__value" data-history-price dir="ltr" aria-hidden="true">۴٬۱۰۵</div>
            <div class="earnix-peak__value" data-quote-price dir="ltr" hidden></div>
            <p class="earnix-peak__caption">
                دلار به‌ازای هر اونس تروا<br>
                <span data-history-date>میانگین <?php echo esc_html(earnix_solar_date('2026-10-01') . ' تا ' . earnix_solar_date('2026-10-31')); ?><span class="screen-reader-text">، ۴٬۱۰۵</span></span>
                <time data-quote-time hidden></time>
            </p>
        </div>
    </section>

    <section class="earnix-peak earnix-peak--bitcoin" aria-labelledby="<?php echo esc_attr($id); ?>-bitcoin-title" data-earnix-peak="bitcoin"
        data-bitcoin-url="<?php echo esc_url(add_query_arg('market', 'crypto', rest_url('earnix/v1/market-history'))); ?>">
        <header class="earnix-peak__header">
            <span class="earnix-peak__status"><i aria-hidden="true"></i><span data-bitcoin-status>در حال دریافت داده</span></span>
        </header>

        <?php $render_plot($id . '-bitcoin', 'تاریخ و قیمت روزانهٔ بیت‌کوین'); ?>

        <div class="earnix-peak__summary">
            <h2 class="earnix-peak__title" id="<?php echo esc_attr($id); ?>-bitcoin-title">بیت‌کوین</h2>
            <div class="earnix-peak__value" dir="ltr">—</div>
            <p class="earnix-peak__caption">دلار به‌ازای هر بیت‌کوین<br><time data-bitcoin-date></time></p>
        </div>
    </section>
    </div>
    <?php
    return ob_get_clean();
}, 10, 2);
