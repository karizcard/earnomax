<?php
defined('ABSPATH') || exit;

$page_url = Earnix_PF_Experiences::list_url($profile['url'], $experience_page, $experience_sort);
$login_url = wp_login_url($page_url . '#ep-comments');
$format_experience = static fn($value): string => preg_replace_callback(
    '/[0-9]+/',
    static fn(array $match): string => Earnix_PF_Render::fa($match[0]),
    (string) $value
);

$render_identity = static function (string $name, string $photo = ''): void {
    preg_match('/^\X/u', $name, $initial);
    ?>
    <span class="ep-experience-avatar" aria-hidden="true">
        <?php if ($photo !== '') : ?>
            <img src="<?php echo esc_url($photo); ?>" alt="" width="44" height="44" loading="lazy" decoding="async">
        <?php else : ?>
            <?php echo esc_html($initial[0] ?? '؟'); ?>
        <?php endif; ?>
    </span>
    <?php
};

ob_start();
if ($viewer->exists()) Earnix_PF_Experiences::form_fields($profile);
$experience_nonce = ob_get_clean();
$form_context = static function (int $comment_id = 0) use ($experience_nonce, $experience_page, $experience_sort): void {
    echo $experience_nonce;
    ?>
    <input type="hidden" name="experience_page" value="<?php echo esc_attr($experience_page); ?>">
    <input type="hidden" name="experience_sort" value="<?php echo esc_attr($experience_sort); ?>">
    <?php if ($comment_id) : ?><input type="hidden" name="experience_comment" value="<?php echo esc_attr($comment_id); ?>"><?php endif;
};

$render_reply_form = static function (int $id, string $name) use ($profile, $page_url, $form_context): void {
    ?>
    <div id="ep-reply-form" class="ep-experience-compose ep-experience-reply-form">
        <form method="post" action="<?php echo esc_url($profile['url']); ?>">
            <?php $form_context(); ?>
            <input type="hidden" name="experience_comment" value="<?php echo esc_attr($id); ?>">
            <label for="ep-experience-reply-input">پاسخ به <strong data-ep-reply-name><bdi><?php echo esc_html($name); ?></bdi></strong></label>
            <textarea id="ep-experience-reply-input" name="earnix_experience" rows="3" maxlength="<?php echo esc_attr(Earnix_PF_Experiences::max_length()); ?>" required></textarea>
            <div class="ep-experience-form-footer">
                <button class="ep-experiences-action" type="submit">ارسال پاسخ</button>
                <a data-ep-cancel-reply href="<?php echo esc_url($page_url . '#comment-' . $id); ?>">انصراف</a>
            </div>
        </form>
    </div>
    <?php
};
