<?php

defined('ABSPATH') || exit;

require_once __DIR__ . '/components.php';

function earnix_tools_render(array $tool): void {
    $pages = earnix_tools_pages();
    $primary = ['financial-tools', 'spread-calculator', 'leverage-calculator', 'currency-converter', 'trading-calculators'];
    get_header();
    ?>
    <main id="content" class="earnix-tools earnix-tools--<?php echo esc_attr($tool['kind']); ?>" dir="rtl">
        <div class="earnix-tools__shell">
            <nav class="earnix-tools__nav" aria-label="دسترسی به ابزارهای مالی">
                <?php foreach ($primary as $slug) : ?>
                    <a href="<?php echo esc_url(earnix_tools_url($slug)); ?>"<?php if ($slug === $tool['slug']) : ?> aria-current="page"<?php endif; ?>><?php echo esc_html($pages[$slug]['name']); ?></a>
                <?php endforeach; ?>
            </nav>

            <section class="earnix-tools__hero" aria-labelledby="earnix-tool-title">
                <div class="earnix-tools__hero-copy">
                    <p class="earnix-tools__eyebrow"><?php earnix_tools_icon($tool['icon']); ?> ابزارهای مالی ارنومکس</p>
                    <h1 id="earnix-tool-title"><?php echo esc_html($tool['name']); ?></h1>
                    <?php if (isset($tool['headline'])) : ?><p class="earnix-tools__headline"><?php echo esc_html($tool['headline']); ?></p><?php endif; ?>
                    <p class="earnix-tools__hero-intro"><?php echo esc_html($tool['intro']); ?></p>
                    <div class="earnix-tools__actions">
                        <a class="earnix-tools__action" href="#workspace"><?php echo $tool['kind'] === 'hub' ? 'انتخاب یک ابزار' : 'رفتن به ابزار'; ?></a>
                        <a class="earnix-tools__action earnix-tools__action--quiet" href="#tool-guide">راهنمای استفاده</a>
                    </div>
                </div>
                <div class="earnix-tools__hero-art" aria-hidden="true">
                    <span class="earnix-tools__art-ring"></span>
                    <div class="earnix-tools__art-card"><?php earnix_tools_icon($tool['icon']); ?><span dir="ltr"><?php echo esc_html($tool['code']); ?></span></div>
                </div>
            </section>

            <section class="earnix-tools__workspace" id="workspace" aria-label="ابزارها و داده‌ها">
                <?php
                if ($tool['slug'] === 'compare-financial-institutions' && function_exists('earnix_smart_comparison')) {
                    earnix_smart_comparison();
                }
                if (in_array($tool['kind'], ['spread', 'leverage', 'trade', 'convert', 'policy', 'exchange', 'calendar'], true)) {
                    require __DIR__ . '/calculators.php';
                } else {
                    require __DIR__ . '/directories.php';
                }
                ?>
            </section>

            <div class="earnix-tools__reading" id="tool-guide">
                <nav class="earnix-tools__index" aria-label="بخش‌های راهنما">
                    <h2>در این راهنما</h2>
                    <ol>
                        <?php foreach ($tool['chapters'] as $number => [$heading]) : ?>
                            <li><a href="#tool-chapter-<?php echo (int) ($number + 1); ?>"><?php echo esc_html($heading); ?></a></li>
                        <?php endforeach; ?>
                        <li><a href="#tool-faq">پرسش‌های متداول</a></li>
                    </ol>
                </nav>
                <article class="earnix-tools__guide" aria-labelledby="tool-guide-title">
                    <h2 id="tool-guide-title">راهنمای <?php echo esc_html($tool['name']); ?></h2>
                    <?php foreach ($tool['chapters'] as $number => [$heading, $text]) : ?>
                        <section id="tool-chapter-<?php echo (int) ($number + 1); ?>">
                            <h3><?php echo esc_html($heading); ?></h3><p><?php echo esc_html($text); ?></p>
                        </section>
                    <?php endforeach; ?>
                    <section id="tool-faq" class="earnix-tools__faq">
                        <h3>پرسش‌های متداول</h3>
                        <?php foreach ($tool['faq'] as [$question, $answer]) : ?>
                            <details><summary><?php echo esc_html($question); ?></summary><p><?php echo esc_html($answer); ?></p></details>
                        <?php endforeach; ?>
                    </section>
                </article>
            </div>

            <?php if ($tool['kind'] !== 'hub') : ?>
                <section class="earnix-tools__related" aria-labelledby="related-tools-title">
                    <h2 id="related-tools-title">ابزارهای مرتبط</h2>
                    <?php earnix_tools_cards(array_values(array_diff($primary, [$tool['slug']])), $pages); ?>
                </section>
            <?php endif; ?>
        </div>
    </main>
    <?php
    get_footer();
}

earnix_tools_render(earnix_tools_current());
