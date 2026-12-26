<?php
defined('ABSPATH') || exit;

function earnix_notification_comment_url(WP_Comment $comment): string {
    $url = (string) get_permalink($comment->comment_post_ID);
    $profile = get_comment_meta($comment->comment_ID, '_earnix_experience_profile', true);
    if ($profile) $url = add_query_arg('earnix_profile', $profile, $url);
    return $url !== '' ? $url . '#ep-comments' : '';
}

function earnix_notification_comment_published(WP_Comment $comment, bool $was_pending = false): void {
    $id = (int) $comment->comment_ID;
    if ($comment->comment_type !== 'earnix_experience' && !get_comment_meta($id, '_earnix_experience', true)
        && (!class_exists(Earnix_PF_Profiles::class) || !Earnix_PF_Profiles::is_institution_post((int) $comment->comment_post_ID))) return;
    $author = (int) $comment->user_id;
    $url = earnix_notification_comment_url($comment);
    if (!$comment->comment_parent) {
        Earnix_Notifications::send($author, "experience-published:{$id}", 'review',
            'دیدگاهتان منتشر شد', 'تجربه‌ای که دربارهٔ این مؤسسه ثبت کردید تأیید شد.', $url);
        return;
    }
    if ($was_pending) {
        Earnix_Notifications::send($author, "experience-published:{$id}", 'review',
            'پاسختان منتشر شد', 'پاسخی که در بخش دیدگاه‌ها ثبت کردید تأیید شد.', $url);
    }
    $parent = get_comment($comment->comment_parent);
    if ($parent && (int) $parent->user_id !== $author) {
        Earnix_Notifications::send((int) $parent->user_id, "experience-reply:{$id}", 'reply',
            'پاسخ تازه به دیدگاه شما', 'در صفحهٔ مؤسسه، کسی به دیدگاه شما پاسخ داده است.', $url);
    }
}

add_action('comment_post', static function (int $id, $approved): void {
    if ((string) $approved !== '1') return;
    $comment = get_comment($id);
    if ($comment) earnix_notification_comment_published($comment);
}, 10, 2);

add_action('transition_comment_status', static function (string $new, string $old, WP_Comment $comment): void {
    if ($new === 'approved' && $old !== 'approved') earnix_notification_comment_published($comment, $old === 'unapproved');
}, 10, 3);

add_action('earnix_experience_liked', static function (WP_Comment $comment, int $actor): void {
    $recipient = (int) $comment->user_id;
    if (!$recipient || $recipient === $actor) return;
    Earnix_Notifications::send($recipient, "experience-like:{$comment->comment_ID}:{$actor}", 'like',
        'دیدگاهتان پسندیده شد', 'یکی از کاربران تجربه یا پاسخ شما را پسندید.', earnix_notification_comment_url($comment));
}, 10, 2);

add_action('earnix_support_notification', static function (array $ticket, string $event, int $version): void {
    if (empty($ticket['user_id']) || !class_exists(Earnix_Account::class)) return;
    $is_reply = $event === 'reply';
    $status = \Earnix\Support\Store::STATUSES[$ticket['status']] ?? '';
    Earnix_Notifications::send((int) $ticket['user_id'], "support:{$ticket['id']}:{$event}:{$version}", 'support',
        $is_reply ? 'پاسخ تازه از پشتیبانی' : 'وضعیت تیکت تغییر کرد',
        $is_reply ? 'پشتیبانی به گفت‌وگوی شما پاسخ داده است.' : 'وضعیت جدید تیکت: ' . $status,
        add_query_arg('ticket', (int) $ticket['id'], Earnix_Account::url('support')));
}, 10, 3);

add_action('wp_login', static function (string $login, WP_User $user): void {
    Earnix_Notifications::send($user->ID, 'account-welcome', 'account', 'به ارنومکس خوش آمدید',
        'پاسخ‌های دیدگاه و پیام‌های پشتیبانی را از همین بخش پیگیری کنید.',
        class_exists(Earnix_Account::class) ? Earnix_Account::url() : home_url('/'));
}, 10, 2);
