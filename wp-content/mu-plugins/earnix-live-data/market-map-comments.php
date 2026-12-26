<?php

defined('ABSPATH') || exit;

if (!is_user_logged_in()) {
    return;
}

$market_comment_avatar = static function (string $name, int $user_id): void {
    $photo = $user_id && class_exists(Earnix_Account_Avatar::class) ? Earnix_Account_Avatar::photo_url($user_id) : '';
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

$market_comment_name = static fn(string $name): string => class_exists(Earnix_PF_Experiences::class) ? Earnix_PF_Experiences::public_name($name) : $name;
$market_comment_card = static function (WP_Comment $item, array $args, int $depth) use ($market_comment_avatar, $market_comment_name): void {
    $id = (int) $item->comment_ID;
    $author = $item->user_id ? get_userdata((int) $item->user_id) : false;
    $name = $market_comment_name($author ? $author->display_name : get_comment_author($item));
    $staff = $author && user_can($author, 'moderate_comments');
    $approved = $item->comment_approved === '1';
    $reply = $approved ? get_comment_reply_link([
        'add_below' => 'div-comment', 'reply_text' => 'پاسخ', 'depth' => $depth, 'max_depth' => $args['max_depth'],
    ], $item) : '';
    $reply_markup = new WP_HTML_Tag_Processor($reply ?: '');
    if ($reply_markup->next_tag('A')) {
        $reply_markup->add_class('ep-experience-control');
    }
    $edit = get_edit_comment_link($id);
    ?>
    <li id="comment-<?php echo esc_attr($id); ?>" <?php comment_class($depth > 1 ? 'live-map-comment-reply' : '', $item); ?>>
        <article class="ep-experience-entry<?php if ($depth > 1 && $staff) echo ' ep-experience-staff-reply'; ?>" id="div-comment-<?php echo esc_attr($id); ?>">
            <header class="ep-experience-entry-head">
                <div class="ep-experience-person">
                    <?php $market_comment_avatar($name, (int) $item->user_id); ?>
                    <div>
                        <div class="ep-experience-author">
                            <strong><bdi><?php echo esc_html($name); ?></bdi></strong>
                            <?php if ($staff) : ?><span class="ep-experience-badge"><?php echo user_can($author, 'manage_options') ? 'مدیر سایت' : 'مدیر دیدگاه‌ها'; ?></span><?php endif; ?>
                            <?php if (!$approved) : ?><span class="ep-experience-badge">در انتظار بررسی</span><?php endif; ?>
                        </div>
                        <time datetime="<?php echo esc_attr(get_comment_date(DATE_W3C, $item)); ?>"><?php echo esc_html(get_comment_date('', $item)); ?></time>
                    </div>
                </div>
            </header>
            <div class="ep-experience-text"><?php comment_text($item, $args); ?></div>
            <?php if ($reply || $edit) : ?>
                <div class="ep-experience-controls">
                    <?php echo $reply_markup->get_updated_html(); ?>
                    <?php if ($edit) : ?><a class="ep-experience-control" href="<?php echo esc_url($edit); ?>">ویرایش</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </article>
    <?php
};

if (comments_open() && get_option('thread_comments')) {
    wp_enqueue_script('comment-reply');
}
?>
<div id="comments" class="live-map-comment-thread">
    <?php if (have_comments()) : ?>
        <div class="ep-experience-toolbar">
            <span class="ep-experience-total"><?php echo esc_html(number_format_i18n(get_comments_number())); ?> دیدگاه</span>
        </div>
        <?php the_comments_navigation(); ?>
        <ol class="ep-experiences-list" aria-label="دیدگاه‌های کاربران">
            <?php wp_list_comments(['style' => 'ol', 'type' => 'comment', 'callback' => $market_comment_card]); ?>
        </ol>
        <?php the_comments_navigation(); ?>
    <?php else : ?>
        <p class="ep-experience-empty">هنوز دیدگاهی منتشر نشده است.</p>
    <?php endif; ?>

    <?php
    $viewer = wp_get_current_user();
    $name = $market_comment_name($viewer->display_name);
    ob_start();
    ?>
    <div class="ep-experience-person">
        <?php $market_comment_avatar($name, (int) $viewer->ID); ?>
        <strong><bdi><?php echo esc_html($name); ?></bdi></strong>
    </div>
    <?php
    $identity = ob_get_clean();
    $post_id = get_queried_object_id();
    comment_form([
        'class_container' => 'comment-respond ep-experience-compose',
        'class_submit' => 'ep-experiences-action',
        'title_reply' => 'دیدگاهتان را بنویسید',
        'title_reply_to' => 'پاسخ به %s',
        'title_reply_before' => '<h3 id="reply-title" class="comment-reply-title">',
        'title_reply_after' => '</h3>',
        'cancel_reply_link' => 'انصراف',
        'label_submit' => 'ارسال دیدگاه',
        'logged_in_as' => $identity,
        'comment_field' => '<label for="comment">دیدگاه شما</label><textarea id="comment" name="comment" rows="4" required></textarea>'
            . wp_nonce_field('earnix_market_comment_' . $post_id, 'earnix_market_comment_nonce', false, false),
        'submit_button' => '<button name="%1$s" type="submit" id="%2$s" class="%3$s">%4$s</button>',
        'submit_field' => '<div class="ep-experience-form-footer">%1$s %2$s</div>',
    ], $post_id);
    ?>
</div>
