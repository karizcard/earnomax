<?php
defined('ABSPATH') || exit;

const EARNIX_PLAN_ASSESSMENT = 'earnix_assessment';
const EARNIX_PLAN_ACTIVE = '_earnix_financial_planning_active';
const EARNIX_PLAN_MIGRATED = '_earnix_financial_planning_history_migrated';

add_action('init', static function (): void {
    register_post_type(EARNIX_PLAN_ASSESSMENT, [
        'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
        'show_ui' => false, 'show_in_rest' => false, 'rewrite' => false, 'query_var' => false,
        'delete_with_user' => true, 'supports' => false,
    ]);
});

function earnix_plan_id($value): int {
    return is_int($value) || (is_string($value) && ctype_digit($value))
        ? (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
}

function earnix_plan_owned(int $user, int $id): ?WP_Post {
    if (!$user || !$id) {
        return null;
    }
    $post = get_post($id);
    return $post && $post->post_type === EARNIX_PLAN_ASSESSMENT && $post->post_status === 'private'
        && (int) $post->post_author === $user ? $post : null;
}

function earnix_plan_lookup(int $user, array $args = []): WP_Query {
    return new WP_Query($args + [
        'post_type' => EARNIX_PLAN_ASSESSMENT, 'post_status' => 'private', 'author' => $user,
        'orderby' => ['date' => 'DESC', 'ID' => 'DESC'], 'ignore_sticky_posts' => true,
        'update_post_meta_cache' => false, 'update_post_term_cache' => false,
    ]);
}

function earnix_plan_state(WP_Post $post): array {
    return json_decode(base64_decode($post->post_content, true) ?: '', true) ?: [];
}

function earnix_plan_insert(int $user, ?array $draft, ?array $result, string $slug = ''): int|WP_Error {
    $args = [
        'post_type' => EARNIX_PLAN_ASSESSMENT, 'post_status' => 'private', 'post_author' => $user,
        'post_title' => 'Earnix assessment', 'post_name' => $slug,
        'post_content' => base64_encode(wp_json_encode(['draft' => $draft, 'result' => $result])),
        'comment_status' => 'closed', 'ping_status' => 'closed',
    ];
    $created = $result['data']['created'] ?? '';
    if (is_string($created) && $created !== '' && ($time = strtotime($created)) !== false) {
        $args['post_date_gmt'] = gmdate('Y-m-d H:i:s', $time);
        $args['post_date'] = get_date_from_gmt($args['post_date_gmt']);
    }
    return wp_insert_post($args, true);
}

function earnix_plan_store(WP_Post $post, array $state): bool {
    global $wpdb;
    $content = base64_encode(wp_json_encode($state));
    if ($content === $post->post_content) {
        return true;
    }
    // Compare the entire snapshot so concurrent edits or deletion cannot restore stale data.
    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->posts} SET post_content = %s, post_modified = %s, post_modified_gmt = %s
         WHERE ID = %d AND post_type = %s AND post_status = 'private' AND post_author = %d AND BINARY post_content = %s",
        $content, current_time('mysql'), current_time('mysql', true), $post->ID,
        EARNIX_PLAN_ASSESSMENT, $post->post_author, $post->post_content
    ));
    if ($updated === 1) {
        clean_post_cache($post->ID);
    }
    return $updated === 1;
}

function earnix_plan_migrate(int $user): true|WP_Error {
    if (get_user_meta($user, EARNIX_PLAN_MIGRATED, true)) {
        return true;
    }
    global $wpdb;
    $lock = 'earnix-plan-' . md5($wpdb->posts . ':' . $user);
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock)) !== 1) {
        return new WP_Error('earnix_plan_history_busy', 'تاریخچه در حال آماده‌سازی است. دوباره تلاش کنید.', ['status' => 503]);
    }
    try {
        wp_cache_delete($user, 'user_meta');
        if (get_user_meta($user, EARNIX_PLAN_MIGRATED, true)) {
            return true;
        }
        $draft = get_user_meta($user, EARNIX_PLAN_DRAFT, true);
        $result = get_user_meta($user, EARNIX_PLAN_RESULT, true);
        $has_draft = is_array($draft['profile'] ?? null) && isset($draft['step']);
        $has_result = is_array($result['profile'] ?? null) && is_array($result['data'] ?? null);
        $legacy = [];
        if ($has_result) {
            $same = $has_draft && $draft['profile'] === $result['profile'];
            $legacy['result'] = [$same ? $draft : ['profile' => $result['profile'], 'step' => 5], $result];
        }
        if ($has_draft && (!$has_result || $draft['profile'] !== $result['profile'])) {
            $legacy['draft'] = [$draft, null];
        }
        $active = 0;
        foreach ($legacy as $kind => [$saved_draft, $saved_result]) {
            $slug = 'earnix-legacy-' . $kind . '-' . $user;
            $existing = earnix_plan_lookup($user, ['name' => $slug, 'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => true]);
            $active = $existing->posts[0] ?? earnix_plan_insert($user, $saved_draft, $saved_result, $slug);
            if (is_wp_error($active)) {
                return $active;
            }
        }
        if ($active) {
            update_user_meta($user, EARNIX_PLAN_ACTIVE, $active);
        }
        if (!update_user_meta($user, EARNIX_PLAN_MIGRATED, 1)) {
            return new WP_Error('earnix_plan_history_storage', 'آماده‌سازی تاریخچه انجام نشد. دوباره تلاش کنید.', ['status' => 500]);
        }
        return true;
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function earnix_plan_current(int $user): ?WP_Post {
    $active = earnix_plan_owned($user, (int) get_user_meta($user, EARNIX_PLAN_ACTIVE, true));
    if ($active) {
        return $active;
    }
    return earnix_plan_lookup($user, ['posts_per_page' => 1, 'no_found_rows' => true])->posts[0] ?? null;
}
