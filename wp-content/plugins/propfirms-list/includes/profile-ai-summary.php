<?php
defined('ABSPATH') || exit;

final class Earnix_PF_AI_Summary {
    private const META = '_earnix_ai_review_summary';
    private const PROFILE_META = '_earnix_experience_profile';
    private const VIRTUAL_TYPE = 'earnix_experience';
    private const BATCH = 16;
    private const REVIEW_TEXT_LIMIT = 1200;
    private const SUMMARY_VERSION = '2:';

    public static function register(): void {
        $permission = static fn(): bool => current_user_can('edit_others_posts');
        $id = ['type' => 'integer', 'minimum' => 1];
        $slug = ['type' => 'string', 'pattern' => '^[a-z0-9-]{0,160}$', 'default' => ''];
        register_rest_route('earnix/v1', '/review-summary/jobs', [
            'methods' => 'GET', 'permission_callback' => $permission,
            'callback' => [self::class, 'jobs'],
            'args' => ['after_post' => ['type' => 'integer', 'minimum' => 0, 'default' => 0], 'after_slug' => $slug],
        ]);
        register_rest_route('earnix/v1', '/review-summary/result', [
            'methods' => 'POST', 'permission_callback' => $permission,
            'callback' => [self::class, 'save'],
            'args' => [
                'post_id' => $id + ['required' => true],
                'slug' => $slug,
                'version' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$', 'required' => true],
                'summary' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2400, 'required' => true],
                'context' => ['type' => 'string', 'maxLength' => 420, 'default' => ''],
            ],
        ]);
    }

    private static function meta_key(string $slug): string {
        return $slug === '' ? self::META : self::META . '_' . $slug;
    }

    public static function displayed(array $profile): array {
        $id = $profile['post'] ? $profile['post']->ID : get_queried_object_id();
        $slug = $profile['post'] ? '' : (string) get_query_var('earnix_profile');
        return self::for_post($id, $slug);
    }

    public static function for_post(int $id, string $slug = ''): array {
        $value = get_post_meta($id, self::meta_key($slug), true);
        return is_array($value) ? $value : [];
    }

    public static function render(array $ai_summary, callable $format, bool $market = false): void {
        require __DIR__ . '/profile-ai-summary-box.php';
    }

    private static function private_response(array $data): WP_REST_Response {
        return new WP_REST_Response($data, 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }

    public static function jobs(WP_REST_Request $request): WP_REST_Response|WP_Error {
        global $wpdb;
        [$directory_ids, $categories] = Earnix_PF_Profiles::experience_scope();
        $page_params = implode(',', array_fill(0, count($directory_ids), '%d'));
        $term_params = implode(',', array_fill(0, count($categories), '%s'));
        $market_ids = function_exists('earnix_live_map_post_ids') ? earnix_live_map_post_ids() : [];
        $market_scope = '';
        if ($market_ids) {
            $market_params = implode(',', array_fill(0, count($market_ids), '%d'));
            $market_scope = " OR (p.post_type = 'page' AND p.ID IN ({$market_params}))";
        }
        $after_post = (int) $request['after_post'];
        $after_slug = (string) $request['after_slug'];
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID AS post_id, '' AS slug
             FROM {$wpdb->posts} p
             WHERE p.ID > %d AND p.post_status = 'publish' AND p.post_password = ''
               AND ((p.post_type = 'post' AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr
                 JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'category'
                 JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug IN ({$term_params})
                 WHERE tr.object_id = p.ID)){$market_scope})
               AND EXISTS (SELECT 1 FROM {$wpdb->comments} c WHERE c.comment_post_ID = p.ID AND c.comment_parent = 0
                 AND c.comment_approved = '1' AND c.comment_type IN ('', 'comment') AND c.comment_content <> '')
             UNION ALL
             SELECT DISTINCT c.comment_post_ID, cm.meta_value
             FROM {$wpdb->comments} c
             JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID AND p.post_status = 'publish' AND p.post_password = ''
             JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = %s
             WHERE c.comment_post_ID IN ({$page_params}) AND c.comment_type = %s
               AND c.comment_parent = 0 AND c.comment_approved = '1' AND c.comment_content <> ''
               AND cm.meta_value REGEXP '^[a-z0-9-]{1,160}$'
               AND (c.comment_post_ID > %d OR (c.comment_post_ID = %d AND cm.meta_value > %s))
             ORDER BY post_id, slug LIMIT %d",
            [$after_post, ...$categories, ...$market_ids, self::PROFILE_META, ...$directory_ids, self::VIRTUAL_TYPE, $after_post, $after_post, $after_slug, self::BATCH + 1]
        ), ARRAY_A);
        if (!is_array($rows) || $wpdb->last_error !== '') {
            return new WP_Error('earnix_summary_jobs', 'خواندن صف خلاصه‌ها ممکن نشد.', ['status' => 503]);
        }
        $has_next = count($rows) > self::BATCH;
        if ($has_next) array_pop($rows);
        if ($rows) _prime_post_caches(array_unique(array_column($rows, 'post_id')));

        $jobs = [];
        foreach ($rows as $row) {
            $id = (int) $row['post_id'];
            $slug = $row['slug'];
            $snapshot = self::snapshot($id, $slug);
            if (!$snapshot) continue;
            $existing = get_post_meta($id, self::meta_key($slug), true);
            if (($existing['version'] ?? '') === $snapshot['version']) continue;
            $jobs[] = ['post_id' => $id, 'slug' => $slug] + $snapshot;
        }
        $last = $rows ? end($rows) : null;
        return self::private_response([
            'jobs' => $jobs,
            'next' => $has_next && $last ? ['post_id' => (int) $last['post_id'], 'slug' => $last['slug']] : null,
        ]);
    }

    private static function snapshot(int $id, string $slug): array {
        $post = get_post($id);
        if (!$post || $post->post_password !== '') return [];
        $map = $slug === '' && $post->post_type === 'page' && $post->post_status === 'publish' && function_exists('earnix_live_map_pages')
            ? earnix_live_map_pages()[$post->post_name] ?? null
            : null;
        $profile = $map ? ['title' => $map['name'], 'label' => 'دیدگاه‌های نقشهٔ بازار', 'summary' => ''] : Earnix_PF_Profiles::for_experience_target($post, $slug);
        if (!$profile || !empty($profile['redirect'])) return [];

        $query = [
            'post_id' => $id, 'parent' => 0, 'status' => 'approve',
            'type' => $slug === '' ? 'comment' : self::VIRTUAL_TYPE,
            'orderby' => ['comment_date_gmt' => 'DESC', 'comment_ID' => 'DESC'],
            'update_comment_post_cache' => false,
        ];
        if ($slug !== '') $query += ['meta_key' => self::PROFILE_META, 'meta_value' => $slug];
        $reviews = [];
        foreach (get_comments($query) as $comment) {
            $text = html_entity_decode(wp_strip_all_tags($comment->comment_content), ENT_QUOTES, 'UTF-8');
            $text = preg_replace('~https?://\S+|[\w.+-]+@[\w.-]+\.\w+|(?<!\p{Nd})\+?(?:\p{Nd}[\s().-]?){7,}\p{Nd}(?!\p{Nd})~iu', '…', $text);
            $text = trim((string) preg_replace('/\s+/u', ' ', $text));
            if ($text === '') continue;
            $rating = $map ? null : Earnix_PF_Experiences::rating($comment);
            $reviews[] = ['text' => mb_substr($text, 0, self::REVIEW_TEXT_LIMIT), 'rating' => $rating ?: null];
        }
        if (!$reviews) return [];
        $input = [
            'institution' => wp_strip_all_tags($profile['title']),
            'category' => $profile['label'],
            'reviews' => $reviews,
            'profile_context' => mb_substr(wp_strip_all_tags($profile['summary']), 0, 650),
        ];
        return $input + ['version' => hash('sha256', self::SUMMARY_VERSION . wp_json_encode($input))];
    }

    public static function save(WP_REST_Request $request): WP_REST_Response|WP_Error {
        $id = (int) $request['post_id'];
        $slug = (string) $request['slug'];
        $snapshot = self::snapshot($id, $slug);
        if (!$snapshot || $snapshot['version'] !== $request['version']) {
            return new WP_Error('earnix_summary_stale', 'دیدگاه‌ها تغییر کرده‌اند و خلاصه به‌روز نیست.', ['status' => 409]);
        }
        $summary = sanitize_textarea_field($request['summary']);
        if ($summary === '') return new WP_Error('earnix_summary_empty', 'خلاصه خالی است.', ['status' => 422]);
        $key = self::meta_key($slug);
        if ((get_post_meta($id, $key, true)['version'] ?? '') === $snapshot['version']) {
            return self::private_response(['saved' => true]);
        }
        $data = [
            'version' => $snapshot['version'], 'summary' => $summary,
            'context' => $snapshot['profile_context'] === '' ? '' : sanitize_textarea_field($request['context']),
            'sample' => count($snapshot['reviews']), 'updated' => time(),
        ];
        if (!update_post_meta($id, $key, wp_slash($data)) && get_post_meta($id, $key, true) !== $data) {
            return new WP_Error('earnix_summary_save', 'ذخیرهٔ خلاصه ممکن نشد.', ['status' => 503]);
        }
        self::purge($id, $slug);
        return self::private_response(['saved' => true]);
    }

    public static function invalidate(int $comment_id, ?WP_Comment $comment = null): void {
        $comment ??= get_comment($comment_id);
        if (!$comment || (int) $comment->comment_parent !== 0) return;
        if (!in_array($comment->comment_type, ['', 'comment', self::VIRTUAL_TYPE], true)) return;
        $slug = $comment->comment_type === self::VIRTUAL_TYPE
            ? (string) get_comment_meta($comment_id, self::PROFILE_META, true) : '';
        if ($comment->comment_type === self::VIRTUAL_TYPE && $slug === '') return;
        if (delete_post_meta((int) $comment->comment_post_ID, self::meta_key($slug))) {
            self::purge((int) $comment->comment_post_ID, $slug);
        }
    }

    private static function purge(int $id, string $slug): void {
        if (!class_exists(WPO_Page_Cache::class)) return;
        $url = get_permalink($id);
        if ($url) WPO_Page_Cache::delete_cache_by_url($slug === '' ? $url : add_query_arg('earnix_profile', $slug, $url));
    }
}

add_action('rest_api_init', [Earnix_PF_AI_Summary::class, 'register']);
add_action('edit_comment', static function (int $id): void {
    $comment = get_comment($id);
    if ($comment && $comment->comment_approved === '1') Earnix_PF_AI_Summary::invalidate($id, $comment);
});
add_action('delete_comment', static function (int $id, WP_Comment $comment): void {
    if ($comment->comment_approved === '1') Earnix_PF_AI_Summary::invalidate($id, $comment);
}, 10, 2);
add_action('transition_comment_status', static function (string $new, string $old, WP_Comment $comment): void {
    if ($old === 'approved' && $new !== 'approved') Earnix_PF_AI_Summary::invalidate((int) $comment->comment_ID, $comment);
}, 10, 3);
