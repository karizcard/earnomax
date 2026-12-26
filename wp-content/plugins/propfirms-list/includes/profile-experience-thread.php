<?php
defined('ABSPATH') || exit;

$render_experience = static function (WP_Comment $item, int $parent_id = 0, string $parent_name = '') use (
    &$render_experience, $replies, $likes, $viewer, $reply_to, $render_identity, $format_experience, $render_reply_form, $form_context, $profile, $page_url, $login_url
): void {
    $id = (int) $item->comment_ID;
    $removed = Earnix_PF_Experiences::is_removed($item);
    if ($removed && empty($replies[$id])) return;
    $author = $item->user_id ? get_userdata($item->user_id) : false;
    $name = $removed ? 'دیدگاه حذف‌شده' : Earnix_PF_Experiences::public_name($author ? $author->display_name : $item->comment_author);
    $photo = $author && class_exists(Earnix_Account_Avatar::class) ? Earnix_Account_Avatar::photo_url($author->ID) : '';
    $staff = $author && user_can($author, 'moderate_comments');
    $approved = $item->comment_approved === '1';
    $rating = !$removed && !$parent_id ? Earnix_PF_Experiences::rating($item) : 0;
    $liked = !empty($likes[$id]->liked);
    $like_count = (int) ($likes[$id]->total ?? 0);
    $heart_icon = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M20.8 8.6c0 4-8.8 9.1-8.8 9.1S3.2 12.6 3.2 8.6a4.4 4.4 0 0 1 8.8-1 4.4 4.4 0 0 1 8.8 1Z"/></svg>';
    ?>
    <li id="comment-<?php echo esc_attr($id); ?>" class="ep-experience-entry<?php echo $parent_id ? ' ep-experience-reply' : ''; ?><?php echo $staff && $parent_id ? ' ep-experience-staff-reply' : ''; ?>">
        <?php if ($removed) : ?>
            <p class="ep-experience-removed">این دیدگاه حذف شده است.</p>
        <?php else : ?>
            <div class="ep-experience-entry-head">
                <div class="ep-experience-person">
                    <?php $render_identity($name, $photo); ?>
                    <div>
                        <div class="ep-experience-author">
                            <strong><bdi><?php echo esc_html($name); ?></bdi></strong>
                            <?php if ($staff) : ?><span class="ep-experience-badge"><?php echo user_can($author, 'manage_options') ? 'مدیر سایت' : 'مدیر دیدگاه‌ها'; ?></span><?php endif; ?>
                            <?php if (!$approved) : ?><span class="ep-experience-badge">در انتظار بررسی</span><?php endif; ?>
                        </div>
                        <time datetime="<?php echo esc_attr(get_comment_date(DATE_W3C, $item)); ?>"><?php echo esc_html($format_experience(get_comment_date('', $item))); ?></time>
                    </div>
                </div>
                <?php if ($rating) : ?>
                    <div class="ep-experience-score" role="img" aria-label="<?php echo esc_attr($format_experience($rating) . ' از ۵'); ?>">
                        <span aria-hidden="true"><?php echo esc_html(str_repeat('★', $rating)); ?><span class="ep-experience-unfilled"><?php echo esc_html(str_repeat('★', 5 - $rating)); ?></span></span>
                        <bdi aria-hidden="true"><?php echo esc_html($format_experience($rating) . ' / ۵'); ?></bdi>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($parent_id) : ?>
                <p class="ep-experience-recipient"><span class="dashicons dashicons-undo" aria-hidden="true"></span> در پاسخ به <a href="#comment-<?php echo esc_attr($parent_id); ?>"><bdi><?php echo esc_html($parent_name); ?></bdi></a></p>
            <?php endif; ?>
            <div class="ep-experience-text"><?php echo wp_kses_post(wpautop($item->comment_content)); ?></div>
            <div class="ep-experience-controls">
                <?php if ($approved && $viewer->exists()) : ?>
                    <form method="post" action="<?php echo esc_url($profile['url']); ?>">
                        <?php $form_context($id); ?>
                        <button class="ep-experience-like" type="submit" name="experience_action" value="<?php echo $liked ? 'unlike' : 'like'; ?>" aria-label="<?php echo esc_attr('پسندیدن، ' . $format_experience($like_count) . ' پسند'); ?>" aria-pressed="<?php echo $liked ? 'true' : 'false'; ?>">
                            <?php echo $heart_icon; ?>
                            <span data-ep-like-count aria-hidden="true"><?php echo esc_html($format_experience($like_count)); ?></span>
                        </button>
                    </form>
                    <a class="ep-experience-control" data-ep-reply="<?php echo esc_attr($name); ?>" href="<?php echo esc_url(add_query_arg('experience_reply', $id, $page_url) . '#ep-reply-form'); ?>">پاسخ</a>
                <?php elseif ($approved) : ?>
                    <a class="ep-experience-like" href="<?php echo esc_url($login_url); ?>" aria-label="<?php echo esc_attr('ورود برای پسندیدن، ' . $format_experience($like_count) . ' پسند'); ?>">
                        <?php echo $heart_icon; ?>
                        <span aria-hidden="true"><?php echo esc_html($format_experience($like_count)); ?></span>
                    </a>
                    <a class="ep-experience-control" href="<?php echo esc_url($login_url); ?>" aria-label="ورود برای پاسخ دادن">پاسخ</a>
                <?php endif; ?>
                <?php if (Earnix_PF_Experiences::can_delete($item, $viewer)) : ?>
                    <details class="ep-experience-delete">
                        <summary class="ep-experience-control">حذف</summary>
                        <form method="post" action="<?php echo esc_url($profile['url']); ?>">
                            <?php $form_context($id); ?>
                            <p>این دیدگاه حذف شود؟</p>
                            <button class="ep-experience-control" name="experience_action" value="delete" type="submit">تأیید حذف</button>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
            <?php if ($approved && $reply_to === $id) : ?>
                <?php $render_reply_form($id, $name); ?>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($replies[$id])) : ?>
            <ol class="ep-experience-replies" aria-label="پاسخ‌ها">
                <?php foreach ($replies[$id] as $reply) $render_experience($reply, $id, $name); ?>
            </ol>
        <?php endif; ?>
    </li>
    <?php
};
