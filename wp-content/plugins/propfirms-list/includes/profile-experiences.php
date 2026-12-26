<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/profile-experience-likes.php';

final class Earnix_PF_Experiences {
    private const TYPE = 'earnix_experience';
    private const PROFILE_META = '_earnix_experience_profile';
    private const RATING_META = '_earnix_experience_rating';
    private const PAGE_SIZE = 8;
    private const MAX_LENGTH = 2000;
    public const SORT_OPTIONS = [
        'newest' => 'جدیدترین',
        'helpful' => 'مفیدترین',
        'rated' => 'دیدگاه‌های امتیازدار',
    ];

    private static function target(array $profile): array {
        return $profile['post']
            ? [$profile['post']->ID, '']
            : [get_queried_object_id(), (string) get_query_var('earnix_profile')];
    }

    private static function nonce_action(array $profile): string {
        return 'earnix_experience:' . implode(':', self::target($profile));
    }

    private static function query(array $profile, int $viewer): array {
        [$post_id, $slug] = self::target($profile);
        $query = [
            'post_id' => $post_id,
            'status' => 'approve',
            'type' => $slug === '' ? 'comment' : self::TYPE,
            'orderby' => ['comment_date_gmt' => 'DESC', 'comment_ID' => 'DESC'],
            'update_comment_post_cache' => false,
        ];
        if ($viewer) $query['include_unapproved'] = [$viewer];
        if ($slug !== '') {
            $query['meta_key'] = self::PROFILE_META;
            $query['meta_value'] = $slug;
        }

        return $query;
    }

    public static function listing(array $profile, int $page, int $viewer, string $sort): array {
        $query = self::query($profile, $viewer);
        $roots = $query + [
            'parent' => 0,
            'number' => self::PAGE_SIZE + 1,
            'offset' => ($page - 1) * self::PAGE_SIZE,
        ];
        if ($sort === 'helpful') {
            $roots['orderby'] = ['earnix_helpful' => 'DESC'] + $roots['orderby'];
        } elseif ($sort === 'rated') {
            $roots['meta_query'] = [[
                'key' => self::RATING_META, 'value' => [1, 5], 'compare' => 'BETWEEN', 'type' => 'NUMERIC',
            ]];
        }
        $comments = get_comments($roots);
        $has_next = count($comments) > self::PAGE_SIZE;
        if ($has_next) array_pop($comments);
        $parents = wp_list_pluck($comments, 'comment_ID');
        $by_parent = [];
        $visible = $comments;
        while ($parents) {
            // WordPress adds comment_parent = 0 when hierarchical mode has no explicit parent.
            $replies = get_comments([
                'parent__in' => $parents,
                'hierarchical' => false,
                'orderby' => ['comment_date_gmt' => 'ASC', 'comment_ID' => 'ASC'],
            ] + $query);
            $parents = [];
            foreach ($replies as $reply) {
                $by_parent[$reply->comment_parent][] = $reply;
                $visible[] = $reply;
                $parents[] = $reply->comment_ID;
            }
        }
        $comments = array_filter($comments, static fn(WP_Comment $comment): bool =>
            !self::is_removed($comment) || !empty($by_parent[$comment->comment_ID])
        );
        $users = array_unique(array_filter(wp_list_pluck($visible, 'user_id')));
        if ($users) cache_users($users);
        $likes = Earnix_PF_Experience_Likes::for_comments(wp_list_pluck($visible, 'comment_ID'), $viewer);
        $count = get_comments([
            'parent' => 0, 'count' => true, 'orderby' => 'earnix_public_count',
        ] + self::query($profile, 0));
        return [$comments, $has_next, $by_parent, $likes, (int) $count];
    }

    public static function exclude_removed_from_count(array $clauses, WP_Comment_Query $query): array {
        if (($query->query_vars['orderby'] ?? '') !== 'earnix_public_count') return $clauses;
        global $wpdb;
        $clauses['fields'] = "COUNT(DISTINCT {$wpdb->comments}.comment_ID)";
        $clauses['where'] .= " AND {$wpdb->comments}.comment_content <> ''";
        return $clauses;
    }

    public static function rating(WP_Comment $comment): int {
        $rating = (int) get_comment_meta($comment->comment_ID, self::RATING_META, true);
        return $rating >= 1 && $rating <= 5 ? $rating : 0;
    }

    public static function is_removed(WP_Comment $comment): bool {
        return (int) $comment->user_id === 0 && $comment->comment_content === '' && $comment->comment_author === '';
    }

    public static function can_delete(WP_Comment $comment, WP_User $user): bool {
        return $user->exists() && !self::is_removed($comment)
            && ((int) $comment->user_id === $user->ID || user_can($user, 'moderate_comments'));
    }

    private static function belongs_to_profile(WP_Comment $comment, array $profile): bool {
        [$post_id, $slug] = self::target($profile);
        if ((int) $comment->comment_post_ID !== $post_id) return false;
        return $slug === ''
            ? in_array($comment->comment_type, ['', 'comment'], true)
            : $comment->comment_type === self::TYPE && get_comment_meta($comment->comment_ID, self::PROFILE_META, true) === $slug;
    }

    public static function page_number($value): int {
        return is_string($value) && ctype_digit($value) ? max(1, min(100000, (int) $value)) : 1;
    }

    public static function sort($value): string {
        return is_string($value) && isset(self::SORT_OPTIONS[$value]) ? $value : 'newest';
    }

    public static function list_url(string $url, int $page, string $sort): string {
        if ($sort !== 'newest') $url = add_query_arg('experience_sort', $sort, $url);
        if ($page > 1) $url = add_query_arg('experience_page', $page, $url);
        return $url;
    }

    private static function render_list(array $profile, int $experience_page, string $experience_sort): string {
        $viewer = wp_get_current_user();
        $reply_to = 0;
        ob_start();
        require __DIR__ . '/profile-experience-context.php';
        require __DIR__ . '/profile-experience-list.php';
        return ob_get_clean();
    }

    public static function list_request(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || ($_GET['experience_fragment'] ?? '') !== '1') return;
        $profile = Earnix_PF_Profiles::current();
        if (!$profile) return;
        nocache_headers();
        wp_send_json(['html' => self::render_list(
            $profile, self::page_number($_GET['experience_page'] ?? ''), self::sort($_GET['experience_sort'] ?? '')
        )]);
    }

    public static function submit(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['_earnix_experience_nonce'])) return;
        $profile = Earnix_PF_Profiles::current();
        if (!$profile) return;

        $user = wp_get_current_user();
        $json = ($_SERVER['HTTP_X_EARNIX_EXPERIENCE'] ?? '') === '1';
        $nonce = $_POST['_earnix_experience_nonce'];
        if (!$user->exists() || !is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), self::nonce_action($profile))) {
            self::reject('برای انجام این کار دوباره وارد حساب شوید و صفحه را تازه کنید.', 403, $json);
        }

        $action = $_POST['experience_action'] ?? 'publish';
        $raw_id = $_POST['experience_comment'] ?? '';
        $id = is_string($raw_id) && ctype_digit($raw_id) ? (int) $raw_id : 0;
        $comment = $id ? get_comment($id) : null;
        if (($id || $action !== 'publish') && (!$comment || !self::belongs_to_profile($comment, $profile) || self::is_removed($comment))) {
            self::reject('دیدگاه در این صفحه در دسترس نیست.', 404, $json);
        }

        $approved = $comment && $comment->comment_approved === '1';
        $anchor = 'ep-comments';
        if ($action === 'delete' && $comment && self::can_delete($comment, $user) && in_array($comment->comment_approved, ['0', '1'], true)) {
            $result = self::delete($comment) ? 'deleted' : 'failed';
            if ($approved && $result === 'deleted' && class_exists(WPO_Page_Cache::class)) {
                WPO_Page_Cache::delete_cache_by_url($profile['url']);
            }
        } elseif (($action === 'like' || $action === 'unlike') && $approved) {
            $result = Earnix_PF_Experience_Likes::set($id, $user->ID, $action === 'like') ? '' : 'failed';
            if ($result === '') {
                $anchor = 'comment-' . $id;
                if ($action === 'like') do_action('earnix_experience_liked', $comment, $user->ID);
            }
        } elseif ($action === 'publish' && (!$comment || $approved)) {
            $result = self::publish($profile, $user, $id);
        } else {
            self::reject('اجازهٔ انجام این کار را ندارید.', 403, $json);
        }

        $page = self::page_number($_POST['experience_page'] ?? '');
        $sort = self::sort($_POST['experience_sort'] ?? '');
        if ($json) {
            nocache_headers();
            if ($result === '') {
                if ($sort === 'helpful') wp_send_json(['html' => self::render_list($profile, $page, $sort)]);
                $likes = Earnix_PF_Experience_Likes::for_comments([$id], $user->ID);
                wp_send_json([
                    'liked' => !empty($likes[$id]->liked),
                    'count' => (int) ($likes[$id]->total ?? 0),
                ]);
            }
            if (in_array($result, ['pending', 'published', 'deleted'], true)) {
                wp_send_json(['message' => self::message($result), 'html' => self::render_list($profile, $page, $sort)]);
            }
            wp_send_json(['message' => self::message($result)], $result === 'failed' ? 500 : 422);
        }
        $url = self::list_url($profile['url'], $page, $sort);
        if ($result !== '') $url = add_query_arg('experience_status', $result, $url);
        nocache_headers();
        wp_safe_redirect($url . '#' . $anchor, 303);
        exit;
    }

    private static function reject(string $message, int $status, bool $json): void {
        if ($json) {
            nocache_headers();
            wp_send_json(['message' => $message], $status);
        }
        wp_die($message, '', ['response' => $status, 'back_link' => true]);
    }

    public static function message($status): string {
        return match ($status) {
            'pending' => 'دیدگاهتان ثبت شد و پس از بررسی منتشر می‌شود.',
            'published' => 'پاسخ شما منتشر شد.',
            'deleted' => 'دیدگاه حذف شد.',
            'rating_required' => 'برای ثبت تجربه، یک امتیاز از ۱ تا ۵ انتخاب کنید.',
            'invalid' => 'متن تجربه را وارد کنید و آن را حداکثر در ۲٬۰۰۰ نویسه بنویسید.',
            'failed' => 'انجام این کار ممکن نشد. کمی بعد دوباره تلاش کنید.',
            default => '',
        };
    }

    private static function delete(WP_Comment $comment): bool {
        $id = (int) $comment->comment_ID;
        if ($comment->comment_approved === '0') {
            return (bool) wp_delete_comment($id, true);
        }
        // Preserve the position of published replies while removing the author's content.
        $updated = wp_update_comment(wp_slash([
            'comment_ID' => $id,
            'comment_content' => '',
            'comment_author' => '',
            'comment_author_email' => '',
            'comment_author_url' => '',
            'comment_author_IP' => '',
            'comment_agent' => '',
            'user_id' => 0,
        ]), true);
        if (is_wp_error($updated) || !$updated) return false;
        delete_comment_meta($id, self::RATING_META);
        Earnix_PF_Experience_Likes::remove_comment($id);
        return true;
    }

    private static function publish(array $profile, WP_User $user, int $parent): string {
        $input = $_POST['earnix_experience'] ?? '';
        $content = is_string($input) ? sanitize_textarea_field(wp_unslash($input)) : '';
        $star = $_POST['experience_rating'] ?? '';
        if (!$parent && (!is_string($star) || !in_array($star, ['1', '2', '3', '4', '5'], true))) return 'rating_required';
        if ($content !== '' && mb_strlen($content, 'UTF-8') <= self::MAX_LENGTH) {
            [$post_id, $slug] = self::target($profile);
            $data = [
                'comment_post_ID' => $post_id,
                'comment_parent' => $parent,
                'comment_type' => $slug === '' ? 'comment' : self::TYPE,
                'comment_content' => $content,
                'comment_author' => self::public_name($user->display_name),
                'comment_author_email' => $user->user_email,
                'comment_author_url' => '',
                'user_id' => $user->ID,
            ];
            $data['comment_meta'] = ['_earnix_experience' => 1];
            if ($slug !== '') $data['comment_meta'][self::PROFILE_META] = $slug;
            if (!$parent) $data['comment_meta'][self::RATING_META] = (int) $star;

            $staff_reply = $parent && user_can($user, 'moderate_comments');
            $moderate = static function ($status) use ($staff_reply) {
                return is_wp_error($status) || in_array($status, ['spam', 'trash'], true) ? $status : (int) $staff_reply;
            };
            add_filter('pre_comment_approved', $moderate, PHP_INT_MAX);
            try {
                $comment = wp_new_comment(wp_slash($data), true);
            } finally {
                remove_filter('pre_comment_approved', $moderate, PHP_INT_MAX);
            }
            if (is_wp_error($comment) || !$comment) return 'failed';
            return wp_get_comment_status($comment) === 'approved' ? 'published' : 'pending';
        }
        return 'invalid';
    }

    public static function public_name(string $name): string {
        $name = trim($name);
        if ($name === '' || str_contains($name, '@')
            || preg_match('/^\+?[\p{Nd}\s()-]{7,}$/u', $name)) {
            return 'کاربر ارنومکس';
        }
        return $name;
    }

    public static function form_fields(array $profile): void {
        wp_nonce_field(self::nonce_action($profile), '_earnix_experience_nonce', false);
    }

    public static function max_length(): int {
        return self::MAX_LENGTH;
    }

    public static function comment_link(string $url, WP_Comment $comment): string {
        if ($comment->comment_type !== self::TYPE) return $url;
        $slug = get_comment_meta($comment->comment_ID, self::PROFILE_META, true);
        return is_string($slug) && $slug !== ''
            ? add_query_arg('earnix_profile', $slug, get_permalink($comment->comment_post_ID)) . '#ep-comments'
            : $url;
    }
}

add_action('template_redirect', [Earnix_PF_Experiences::class, 'submit'], 2);
add_filter('comments_clauses', [Earnix_PF_Experiences::class, 'exclude_removed_from_count'], 10, 2);
add_action('template_redirect', [Earnix_PF_Experiences::class, 'list_request'], 2);
add_action('template_redirect', static function (): void {
    if (is_user_logged_in() && Earnix_PF_Profiles::current()) nocache_headers();
}, 3);
add_filter('get_comment_link', [Earnix_PF_Experiences::class, 'comment_link'], 10, 2);
add_filter('comments_template_query_args', static function (array $args): array {
    $args['type__not_in'] = [...(array) ($args['type__not_in'] ?? []), 'earnix_experience'];
    return $args;
});
