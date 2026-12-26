<?php

defined('ABSPATH') || exit;

function arnomax_blog_render_cover(bool $article = false): void {
    $covers = [
        'compare-fund-expense-ratios' => ['fund-expense', 'چند اسکناس ریال ایران'],
        'portfolio-diversification-risk-scenarios' => ['diversification', 'تابلوی معاملات در ساختمان بورس تهران'],
        'real-return-inflation-comparison' => ['inflation', 'خریداران و غرفه‌های میوه در بازار تجریش تهران'],
    ];
    $cover = $covers[get_post_field('post_name')] ?? null;
    $class = $article ? 'arnomax-blog-article-cover' : 'arnomax-blog-thumb';
    if (!$cover) {
        if (has_post_thumbnail()) {
            $attributes = $article ? ['fetchpriority' => 'high'] : ['loading' => 'lazy'];
            the_post_thumbnail($article ? 'large' : 'medium_large', $attributes + ['class' => $class, 'decoding' => 'async']);
        }
        return;
    }

    [$image, $alt] = $cover;
    $url = plugin_dir_url(__FILE__) . 'card-covers/' . $image;
    $sizes = $article ? '(max-width: 820px) calc(100vw - 28px), 780px'
        : 'auto, (max-width: 550px) calc(100vw - 26px), (max-width: 820px) 48vw, 394px';
    ?>
    <img class="<?php echo esc_attr($class); ?>" src="<?php echo esc_url($url . ($article ? '-960.webp' : '-480.webp')); ?>"
         srcset="<?php echo esc_url($url . '-480.webp'); ?> 480w, <?php echo esc_url($url . '-960.webp'); ?> 960w"
         sizes="<?php echo esc_attr($sizes); ?>" width="960" height="540" alt="<?php echo esc_attr($alt); ?>"
         <?php if ($image === 'diversification') : ?>title="مریم کامیاب، خبرگزاری مهر · CC BY 4.0 · برش‌خورده"<?php endif; ?>
         <?php if ($article) : ?>fetchpriority="high"<?php else : ?>loading="lazy"<?php endif; ?> decoding="async">
    <?php if ($image === 'diversification') : ?>
        <span class="screen-reader-text">عکس برش‌خورده از <a href="https://commons.wikimedia.org/wiki/File:Tehran_Stock_Exchange_3513528.jpg">مریم کامیاب، خبرگزاری مهر</a> با مجوز <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a></span>
    <?php endif;
}
