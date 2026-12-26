<?php
defined('ABSPATH') || exit;

[$experiences, $has_next_experiences, $replies, $likes, $public_count] = Earnix_PF_Experiences::listing(
    $profile, $experience_page, $viewer->ID, $experience_sort
);
?>
<div data-ep-experience-list data-page="<?php echo esc_attr($experience_page); ?>" data-sort="<?php echo esc_attr($experience_sort); ?>">
    <div class="ep-experience-toolbar">
        <nav class="ep-experience-sort" data-ep-list-nav aria-label="مرتب‌سازی دیدگاه‌ها">
            <span class="ep-experience-sort-label"><span class="dashicons dashicons-sort" aria-hidden="true"></span> مرتب‌سازی</span>
            <?php foreach (Earnix_PF_Experiences::SORT_OPTIONS as $option => $label) : ?>
                <a data-ep-sort="<?php echo esc_attr($option); ?>" href="<?php echo esc_url(Earnix_PF_Experiences::list_url($profile['url'], 1, $option) . '#ep-comments'); ?>"<?php if ($option === $experience_sort) echo ' aria-current="true"'; ?>><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>
        <span class="ep-experience-total"><?php echo esc_html($format_experience(number_format_i18n($public_count))); ?> دیدگاه</span>
    </div>

    <?php if ($experiences) : ?>
        <?php require __DIR__ . '/profile-experience-thread.php'; ?>
        <ol class="ep-experiences-list" aria-label="دیدگاه‌های منتشرشده">
            <?php foreach ($experiences as $experience) $render_experience($experience); ?>
        </ol>
    <?php else : ?>
        <p class="ep-experience-empty"><?php
            if ($experience_sort === 'rated' && $experience_page === 1) echo 'هنوز دیدگاه امتیازداری منتشر نشده است.';
            elseif ($experience_page === 1) echo 'هنوز دیدگاهی منتشر نشده. تجربهٔ اول را شما بنویسید.';
            else echo 'دیدگاهی در این صفحه وجود ندارد.';
        ?></p>
    <?php endif; ?>

    <?php if ($experience_page > 1 || $has_next_experiences) : ?>
        <nav class="ep-experiences-pages" data-ep-list-nav aria-label="صفحه‌بندی دیدگاه‌ها">
            <?php if ($experience_page > 1) :
                $previous = Earnix_PF_Experiences::list_url($profile['url'], $experience_page - 1, $experience_sort);
                ?>
                <a href="<?php echo esc_url($previous . '#ep-comments'); ?>">صفحهٔ قبل</a>
            <?php endif; ?>
            <?php if ($has_next_experiences) : ?>
                <a href="<?php echo esc_url(Earnix_PF_Experiences::list_url($profile['url'], $experience_page + 1, $experience_sort) . '#ep-comments'); ?>">صفحهٔ بعد</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php if ($viewer->exists()) : ?>
        <template data-ep-reply-template><?php $render_reply_form(0, ''); ?></template>
    <?php endif; ?>
</div>
