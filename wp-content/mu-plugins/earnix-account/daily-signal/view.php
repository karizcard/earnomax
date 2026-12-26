<?php
defined('ABSPATH') || exit;
$holdings = Earnix_Portfolio::rows(get_current_user_id());
$markets = Earnix_Portfolio::MARKETS;
$seen = [];
?>
<section class="earnix-signal" data-earnix-signal
    data-url="<?php echo esc_url(rest_url('earnix/v1/daily-signal')); ?>"
    data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
    <header class="earnix-signal-header">
        <div>
            <h1>سیگنال روز</h1>
            <p>سناریوهای بازار را برای نمادهایی که در پرتفوی‌تان دارید بررسی کنید.</p>
        </div>
        <a href="<?php echo esc_url(Earnix_Portfolio::url()); ?>">مدیریت پرتفوی <span aria-hidden="true">←</span></a>
    </header>
    <?php if (!$holdings) : ?>
        <div class="earnix-signal-empty">
            <span class="dashicons dashicons-portfolio" aria-hidden="true"></span>
            <h2>پرتفوی شما هنوز خالی است</h2>
            <a href="<?php echo esc_url(Earnix_Portfolio::url()); ?>">ثبت اولین دارایی</a>
        </div>
    <?php else : ?>
        <div class="earnix-signal-grid">
        <?php foreach ($holdings as $id => $holding) :
            $instrument = earnix_signal_instrument($holding);
            $key = $holding['market'] . ':' . ($instrument['key'] ?? earnix_signal_key($holding['name']));
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            ?>
            <article class="earnix-signal-card" data-market="<?php echo esc_attr($holding['market']); ?>">
                <header>
                    <span class="earnix-signal-icon dashicons dashicons-<?php echo esc_attr($markets[$holding['market']]['icon']); ?>" aria-hidden="true"></span>
                    <div>
                        <small><?php echo esc_html($markets[$holding['market']]['label']); ?></small>
                        <h2><bdi><?php echo esc_html($instrument['label'] ?? $holding['name']); ?></bdi></h2>
                    </div>
                    <span class="earnix-signal-symbol"><bdi><?php echo esc_html($instrument['symbol'] ?? ''); ?></bdi></span>
                </header>
                <div data-signal-result aria-live="polite"></div>
                <button type="button" class="earnix-signal-action" data-holding="<?php echo esc_attr((string) $id); ?>">بررسی امروز <span aria-hidden="true">←</span></button>
            </article>
        <?php endforeach; ?>
        </div>
        <p class="earnix-signal-footnote">سناریوها آموزشی و زمان‌دارند. هدف خروج مربوط به همان سناریوی ورود است.</p>
    <?php endif; ?>
</section>
