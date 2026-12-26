<?php

defined('ABSPATH') || exit;

$about_slug = earnix_about_current_page();
$about_pages = earnix_about_pages();
$about_page = $about_pages[$about_slug];
[$phone, $phone_label] = earnix_about_support_phone();
$url = static function (string $target) use ($phone): string {
    if ($target === 'phone') {
        return $phone;
    }
    return $target[0] === '#' ? $target : home_url('/' . $target . '/');
};
$render_link = static function (array $link, string $class) use ($url): void {
    ?>
    <a class="<?php echo esc_attr($class); ?>" href="<?php echo esc_url($url($link[1])); ?>"><?php echo esc_html($link[0]); ?></a>
    <?php
};
$uploads = wp_get_upload_dir();

get_header();
?>
<main id="content" class="earnix-about earnix-about--<?php echo esc_attr($about_slug); ?>" dir="rtl">
    <div class="earnix-about__shell">
        <section class="earnix-about__hero" aria-labelledby="earnix-about-title">
            <div class="earnix-about__hero-copy">
                <p class="earnix-about__label"><?php echo esc_html($about_page['title']); ?></p>
                <h1 id="earnix-about-title"><?php echo esc_html($about_page['headline']); ?></h1>
                <p class="earnix-about__intro"><?php echo esc_html($about_page['intro']); ?></p>
                <div class="earnix-about__actions">
                    <?php $render_link($about_page['primary'], 'earnix-about__button'); ?>
                    <?php if (isset($about_page['secondary'])) : ?>
                        <?php $render_link($about_page['secondary'], 'earnix-about__button earnix-about__button--ghost'); ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="earnix-about__visual" aria-hidden="true">
                <div class="earnix-about__orbit"></div>
                <div class="earnix-about__mark">
                    <img src="<?php echo esc_url($uploads['baseurl'] . '/2026/11/earnix-organization-logo-150x150.png'); ?>" alt="" width="76" height="76">
                </div>
                <span class="earnix-about__signal earnix-about__signal--one"></span>
                <span class="earnix-about__signal earnix-about__signal--two"></span>
            </div>
        </section>

        <nav class="earnix-about__nav" aria-label="صفحه‌های درباره ارنومکس">
            <?php foreach ($about_pages as $nav_slug => $related) : ?>
                <a href="<?php echo esc_url($url($nav_slug)); ?>" <?php if ($nav_slug === $about_slug) : ?>aria-current="page"<?php endif; ?>><?php echo esc_html($related['title']); ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if (isset($about_page['sections'])) : ?>
            <div class="earnix-about__document">
                <nav class="earnix-about__index earnix-about__surface" aria-label="موضوعات این صفحه">
                    <h2>در این صفحه</h2>
                    <ul>
                        <?php foreach ($about_page['sections'] as [$section_id, $section_title]) : ?>
                            <li><a href="#<?php echo esc_attr($section_id); ?>"><?php echo esc_html($section_title); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
                <div class="earnix-about__surface earnix-about__article">
                    <p class="earnix-about__callout"><?php echo esc_html($about_page['callout']); ?></p>
                    <?php foreach ($about_page['sections'] as [$section_id, $section_title, $section_body]) : ?>
                        <section id="<?php echo esc_attr($section_id); ?>">
                            <h2><?php echo esc_html($section_title); ?></h2>
                            <p><?php echo esc_html($section_body); ?></p>
                        </section>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else : ?>
            <?php if ($about_slug === 'contact') : ?>
                <div class="earnix-about__contact">
                    <div class="earnix-about__surface">
                        <h2>شماره پشتیبانی</h2>
                        <a class="earnix-about__phone" href="<?php echo esc_url($phone); ?>"><bdi dir="ltr"><?php echo esc_html($phone_label); ?></bdi></a>
                    </div>
                    <div class="earnix-about__surface">
                        <h2>نشانی</h2>
                        <address>تهران، خیابان مطهری، خیابان صحاف‌زاده، پلاک ۶۱</address>
                    </div>
                </div>
            <?php endif; ?>

            <section class="earnix-about__section" id="topics">
                <h2><?php echo esc_html($about_page['section']); ?></h2>
                <div class="earnix-about__cards">
                    <?php foreach ($about_page['cards'] as $card) : ?>
                        <div class="earnix-about__card earnix-about__surface">
                            <h3><?php echo esc_html($card[0]); ?></h3>
                            <p><?php echo esc_html($card[1]); ?></p>
                            <?php if (isset($card[2])) : ?>
                                <?php $render_link([$card[3], $card[2]], 'earnix-about__text-link'); ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <?php if (isset($about_page['steps'])) : ?>
                <section class="earnix-about__steps earnix-about__surface">
                    <h2><?php echo esc_html($about_page['steps_title']); ?></h2>
                    <ol>
                        <?php foreach ($about_page['steps'] as [$section_title, $section_body]) : ?>
                            <li><h3><?php echo esc_html($section_title); ?></h3><p><?php echo esc_html($section_body); ?></p></li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>

            <?php if (!empty($about_page['questions'])) : ?>
                <section class="earnix-about__faq earnix-about__section" id="faq">
                    <h2>پرسش‌های متداول</h2>
                    <div class="earnix-about__surface">
                        <?php foreach ($about_page['questions'] as $question) : ?>
                            <details>
                                <summary><?php echo esc_html($question[0]); ?></summary>
                                <div><p><?php echo esc_html($question[1]); ?></p>
                                    <?php if (isset($question[2])) : ?>
                                        <?php $render_link([$question[3], $question[2]], 'earnix-about__text-link'); ?>
                                    <?php endif; ?>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>
<?php get_footer(); ?>
