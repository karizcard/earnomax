<?php

defined('ABSPATH') || exit;

$earnix_slug = earnix_trader_page_slug();
$earnix_links = [
    'trader-community' => 'انجمن معامله‌گران',
    'market-radar' => 'رادار بازار',
    'traia' => 'ترایا',
];
$earnix_icon = static function (string $name): void {
    ?><span class="dashicons dashicons-<?php echo esc_attr($name); ?>" aria-hidden="true"></span><?php
};
$earnix_cards = static function (array $items) use ($earnix_icon): void {
    ?>
    <div class="trader-pages__cards">
        <?php foreach ($items as [$symbol, $title, $description, $href, $label]) : ?>
            <article class="trader-pages__card">
                <div class="trader-pages__card-icon"><?php $earnix_icon($symbol); ?></div>
                <h3><?php echo esc_html($title); ?></h3>
                <p><?php echo esc_html($description); ?></p>
                <a href="<?php echo esc_url($href); ?>"><?php echo esc_html($label); ?></a>
            </article>
        <?php endforeach; ?>
    </div>
    <?php
};

get_header();
?>
<main id="content" class="trader-pages trader-pages--<?php echo esc_attr($earnix_slug); ?>" dir="rtl">
    <div class="trader-pages__shell">
        <nav class="trader-pages__nav" aria-label="صفحه‌های معامله‌گران ارنومکس">
            <?php foreach ($earnix_links as $route => $label) : ?>
                <a href="<?php echo esc_url(home_url('/' . $route . '/')); ?>"<?php if ($route === $earnix_slug) : ?> aria-current="page"<?php endif; ?>><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php require __DIR__ . '/' . $earnix_slug . '.php'; ?>
    </div>
</main>
<?php get_footer(); ?>
