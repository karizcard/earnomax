<?php
defined('ABSPATH') || exit;

add_action('application_password_did_authenticate', static function ($user): void {
    if ($user->has_cap('arnomax_magazine_api')) {
        $GLOBALS['arnomax_blog_authenticated_api_user'] = $user->ID;
    }
});

function arnomax_blog_api_permission(): bool {
    $user = get_current_user_id();
    return $user > 0 && current_user_can('arnomax_magazine_api')
        && ($GLOBALS['arnomax_blog_authenticated_api_user'] ?? 0) === $user;
}

add_action('rest_api_init', static function (): void {
    foreach (['context' => ['GET', 'arnomax_blog_api_context'], 'write' => ['POST', 'arnomax_blog_api_write']] as $path => [$method, $handler]) {
        register_rest_route('arnomax-magazine/v1', '/' . $path, [
            'methods' => $method, 'callback' => $handler, 'permission_callback' => 'arnomax_blog_api_permission',
        ]);
    }
});

function arnomax_blog_api_category(WP_REST_Request $request) {
    $slug = $request->get_param('category');
    $category = get_category_by_slug('financial-education');
    if (!$category || !is_string($slug) || !hash_equals($category->slug, $slug)) {
        return new WP_Error('magazine_category', 'Category does not match the magazine.', ['status' => 400]);
    }
    return $category;
}

function arnomax_blog_api_context(WP_REST_Request $request) {
    $category = arnomax_blog_api_category($request);
    if (is_wp_error($category)) {
        return $category;
    }
    $posts = get_posts([
        'category__in' => [(int) $category->term_id],
        'post_status' => ['draft', 'pending', 'publish'],
        'posts_per_page' => -1,
        'orderby' => 'modified',
        'order' => 'DESC',
    ]);
    $catalog = [];
    $review = null;
    foreach ($posts as $post) {
        $candidate = [
            'id' => $post->ID,
            'slug' => $post->post_name,
            'title' => get_the_title($post),
            'keyword' => (string) get_post_meta($post->ID, 'rank_math_focus_keyword', true),
            'meta_title' => (string) get_post_meta($post->ID, 'rank_math_title', true),
            'meta_description' => (string) get_post_meta($post->ID, 'rank_math_description', true),
            'excerpt' => wp_trim_words(wp_strip_all_tags($post->post_excerpt ?: $post->post_content), 36),
            'status' => $post->post_status,
            'path' => $post->post_status === 'publish' ? '/' . $post->post_name . '/' : null,
        ];
        $catalog[] = $candidate;
        if ($post->post_status !== 'publish' || $post->post_password !== '' || !arnomax_blog_api_exclusive($post->ID, $category)) {
            continue;
        }
        $last_review = (int) get_post_meta($post->ID, '_arnomax_blog_reviewed_at', true);
        $modified = strtotime($post->post_modified_gmt . ' UTC') ?: 0;
        if ($modified >= time() - 90 * DAY_IN_SECONDS || $last_review >= time() - 90 * DAY_IN_SECONDS) {
            continue;
        }
        $review = $candidate + ['version' => $post->post_modified_gmt, 'html' => $post->post_content];
    }
    $guides = [];
    foreach (earnix_editorial_guides() as $key => $guide) {
        $guides[] = ['title' => $guide[1], 'excerpt' => $guide[2], 'path' => '/magazine/#read-' . $key];
    }
    $pages = [];
    foreach (['magazine','brokers','financial-institutions','financial-tools','spread-calculator','prop-firms','regulators','scam-alerts'] as $slug) {
        $page = get_page_by_path($slug);
        if ($page && $page->post_status === 'publish') {
            $pages[] = ['title' => get_the_title($page), 'path' => '/' . $slug . '/'];
        }
    }
    return ['category' => ['id' => (int) $category->term_id, 'slug' => $category->slug],
        'posts' => $catalog, 'guides' => $guides, 'pages' => $pages, 'review' => $review];
}

function arnomax_blog_api_exclusive(int $post_id, WP_Term $root): bool {
    $terms = wp_get_post_categories($post_id);
    if (!in_array((int) $root->term_id, $terms, true)) {
        return false;
    }
    foreach ($terms as $term) {
        if ($term !== (int) $root->term_id && !cat_is_ancestor_of($root->term_id, $term)) {
            return false;
        }
    }
    return true;
}

function arnomax_blog_api_write(WP_REST_Request $request) {
    $category = arnomax_blog_api_category($request);
    if (is_wp_error($category)) {
        return $category;
    }
    $article = $request->get_param('article');
    $status = $request->get_param('status');
    $review = $request->get_param('review');
    $run_id = sanitize_text_field((string) $request->get_param('run_id'));
    if (!is_array($article) || $status !== 'draft' || $run_id === '') {
        return new WP_Error('magazine_payload', 'An article, draft status and execution ID are required.', ['status' => 400]);
    }
    $slug = sanitize_title((string) ($article['slug'] ?? ''));
    $keyword = sanitize_text_field((string) ($article['keyword'] ?? ''));
    $html = wp_kses_post((string) ($article['html'] ?? ''));
    $alt = sanitize_text_field((string) ($article['alt'] ?? ''));
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+){1,6}$/D', $slug) || strlen($slug) > 85
        || $keyword === '' || $html === '' || preg_match('/<h1\b/i', $html)
        || trim((string) ($article['title'] ?? '')) === '' || $alt === '' || strlen($html) > 165000) {
        return new WP_Error('magazine_content', 'Article content failed the WordPress validation.', ['status' => 400]);
    }
    global $wpdb;
    $lock = 'arnomax_magazine_' . $category->term_id;
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) {
        return new WP_Error('magazine_busy', 'A magazine write is already running.', ['status' => 409]);
    }
    try {
        $existing = get_page_by_path($slug, OBJECT, ['post', 'page']);
        if ($existing) {
            if ($existing->post_type === 'post' && arnomax_blog_api_exclusive($existing->ID, $category)
                && get_post_meta($existing->ID, '_arnomax_blog_api_run', true) === $run_id) {
                return arnomax_blog_api_result($existing->ID, 'already_saved');
            }
            return new WP_Error('magazine_duplicate', 'This permalink already exists.', ['status' => 409]);
        }
        $duplicate_keywords = get_posts([
            'category__in' => [(int) $category->term_id],
            'post_status' => ['draft', 'pending', 'publish'],
            'meta_key' => 'rank_math_focus_keyword',
            'meta_value' => $keyword,
            'fields' => 'ids', 'numberposts' => 1,
        ]);
        if ($duplicate_keywords) {
            return new WP_Error('magazine_duplicate_keyword', 'This focus keyword already exists in the magazine.', ['status' => 409]);
        }
        $image_payload = $request->get_param('image_base64');
        $cover = $image_payload === null ? arnomax_blog_api_legacy_cover($slug) : arnomax_blog_api_optimize_image($image_payload);
        if (is_wp_error($cover)) {
            return $cover;
        }
        $post_id = wp_insert_post(wp_slash([
            'post_type' => 'post', 'post_status' => 'draft', 'post_name' => $slug,
            'post_title' => sanitize_text_field((string) $article['title']),
            'post_excerpt' => sanitize_textarea_field((string) ($article['excerpt'] ?? '')),
            'post_content' => $html, 'post_category' => [(int) $category->term_id],
            'post_author' => get_current_user_id(),
        ]), true);
        if (is_wp_error($post_id)) {
            return $post_id;
        }
        $media_alt = $image_payload === null ? 'نمودار مفهومی بازار با خط سبز روی زمینهٔ تیره' : $alt;
        $media = arnomax_blog_api_image($post_id, $slug, $media_alt, $cover);
        if (is_wp_error($media)) {
            wp_delete_post($post_id, true);
            return $media;
        }
        arnomax_blog_api_seo($post_id, $article, $media);
        update_post_meta($post_id, '_arnomax_blog_api_run', $run_id);
        $result = arnomax_blog_api_result($post_id, 'saved');
        $result['review'] = arnomax_blog_api_review($review, $category, $status);
        return $result;
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function arnomax_blog_api_result(int $post_id, string $state): array {
    return ['id' => $post_id, 'status' => get_post_status($post_id), 'state' => $state,
        'url' => get_post_status($post_id) === 'publish' ? get_permalink($post_id)
            : add_query_arg(['p' => $post_id, 'preview' => 'true'], home_url('/')),
        'edit_url' => admin_url('post.php?post=' . $post_id . '&action=edit'),
        'media_id' => get_post_thumbnail_id($post_id)];
}

function arnomax_blog_api_seo(int $post_id, array $article, int $media): void {
    update_post_meta($post_id, 'rank_math_robots', ['index', 'follow']);
    foreach (['meta_title' => 'title', 'meta_description' => 'description', 'keyword' => 'focus_keyword'] as $key => $field) {
        update_post_meta($post_id, 'rank_math_' . $field, sanitize_text_field((string) ($article[$key] ?? '')));
    }
    foreach (['facebook', 'twitter'] as $network) {
        update_post_meta($post_id, 'rank_math_' . $network . '_title', sanitize_text_field((string) $article['meta_title']));
        update_post_meta($post_id, 'rank_math_' . $network . '_description', sanitize_text_field((string) $article['meta_description']));
        update_post_meta($post_id, 'rank_math_' . $network . '_image_id', $media);
    }
    update_post_meta($post_id, 'rank_math_twitter_card_type', 'summary_large_image');
    $faq = [];
    foreach ((array) ($article['faq'] ?? []) as $row) {
        if (is_array($row) && isset($row['question'], $row['answer'])) {
            $faq[] = ['question' => sanitize_text_field($row['question']), 'answer' => sanitize_textarea_field($row['answer'])];
        }
    }
    update_post_meta($post_id, '_arnomax_blog_faq', $faq);
    if (!empty($article['tags']) && is_array($article['tags'])) {
        wp_set_post_tags($post_id, array_map('sanitize_text_field', array_slice($article['tags'], 0, 6)));
    }
}

add_filter('rank_math/frontend/robots', static function (array $robots): array {
    if (arnomax_blog_is_article() && (is_preview() || get_post_status(get_queried_object_id()) !== 'publish')) {
        $robots['index'] = 'noindex';
        $robots['follow'] = 'nofollow';
    }
    return $robots;
});

function arnomax_blog_api_review($review, WP_Term $category, string $status): array {
    if (!$review || !is_array($review)) {
        return ['status' => 'no_eligible_post'];
    }
    $id = absint($review['id'] ?? 0);
    $post = get_post($id);
    if (!$post || $post->post_type !== 'post' || $post->post_status !== 'publish' || $post->post_password !== ''
        || !arnomax_blog_api_exclusive($id, $category)
        || $post->post_modified_gmt !== ($review['version'] ?? '')
        || strtotime($post->post_modified_gmt . ' UTC') >= time() - 90 * DAY_IN_SECONDS) {
        return ['status' => 'skipped_post_changed', 'id' => $id];
    }
    $patches = $review['patches'] ?? null;
    if (!is_array($patches) || count($patches) > 3) {
        return ['status' => 'skipped_invalid_patch', 'id' => $id];
    }
    if ($patches === []) {
        update_post_meta($id, '_arnomax_blog_reviewed_at', time());
        return ['status' => 'current', 'id' => $id];
    }
    $html = $post->post_content;
    foreach ($patches as $patch) {
        $before = $patch['before'] ?? '';
        $after = wp_kses_post((string) ($patch['after'] ?? ''));
        if (!is_string($before) || $before === '' || strlen($before) > 7000 || trim($after) === ''
            || strlen($after) > 7000 || substr_count($html, $before) !== 1 || preg_match('/<h1\b/i', $after)) {
            return ['status' => 'skipped_invalid_patch', 'id' => $id];
        }
        $html = str_replace($before, $after, $html);
    }
    if ($html === $post->post_content) {
        return ['status' => 'skipped_no_diff', 'id' => $id];
    }
    $summary = sanitize_textarea_field((string) ($review['summary'] ?? ''));
    if ($summary === '') {
        return ['status' => 'skipped_missing_summary', 'id' => $id];
    }
    $snapshot = ['content' => $post->post_content, 'modified_gmt' => $post->post_modified_gmt, 'summary' => $summary];
    if ($status === 'publish') {
        if (!add_post_meta($id, '_arnomax_blog_review_snapshot', wp_slash($snapshot))) {
            return ['status' => 'snapshot_failed', 'id' => $id];
        }
        $updated = wp_update_post(wp_slash(['ID' => $id, 'post_content' => $html]), true);
    } else {
        $updated = wp_insert_post(wp_slash([
            'post_type' => 'post', 'post_status' => 'draft', 'post_title' => $post->post_title . ' — پیشنهاد به‌روزرسانی',
            'post_content' => $html, 'post_excerpt' => $post->post_excerpt, 'post_author' => get_current_user_id(),
            'post_category' => wp_get_post_categories($id),
            'meta_input' => ['_arnomax_blog_review_for' => $id, '_arnomax_blog_review_snapshot' => $snapshot],
        ]), true);
    }
    if (is_wp_error($updated) || !$updated) {
        return ['status' => 'save_failed', 'id' => $id];
    }
    update_post_meta($id, '_arnomax_blog_reviewed_at', time());
    return ['status' => $status === 'draft' ? 'proposed' : 'updated', 'id' => $id,
        'result_id' => $updated, 'summary' => $summary];
}

function arnomax_blog_api_optimize_image($encoded) {
    if (!function_exists('imagewebp')) {
        return new WP_Error('magazine_webp', 'GD with WebP support is required.', ['status' => 500]);
    }
    $limit = 5 * MB_IN_BYTES;
    $source = is_string($encoded) && strlen($encoded) <= 4 * (int) ceil($limit / 3)
        ? base64_decode($encoded, true) : false;
    $info = $source && strlen($source) <= $limit ? @getimagesizefromstring($source) : false;
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
        || $info[0] < 1200 || $info[0] > 2048 || $info[1] < 675 || $info[0] <= $info[1]) {
        return new WP_Error('magazine_image_input', 'A valid landscape cover of at least 1200 × 675 is required.', ['status' => 400]);
    }
    $original = @imagecreatefromstring($source);
    if (!$original) {
        return new WP_Error('magazine_image_decode', 'The generated cover could not be decoded.', ['status' => 400]);
    }
    [$width, $height] = $info;
    $crop_width = min($width, (int) round($height * 16 / 9));
    $crop_height = min($height, (int) round($width * 9 / 16));
    $image = imagecreatetruecolor(1200, 675);
    imagefill($image, 0, 0, 0xffffff);
    imagecopyresampled($image, $original, 0, 0, intdiv($width - $crop_width, 2),
        intdiv($height - $crop_height, 2), 1200, 675, $crop_width, $crop_height);

    $hash = arnomax_blog_api_image_hash($image);
    global $wpdb;
    $existing = $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s",
        '_arnomax_blog_cover_hash'));
    foreach ($existing as $prior) {
        if (strlen($prior) === 64 && substr_count($hash ^ $prior, "\x01") <= 4) {
            return new WP_Error('magazine_image_duplicate', 'The cover is too similar to a previously generated cover.', ['status' => 409]);
        }
    }

    foreach ([84, 76, 68, 60, 54] as $quality) {
        ob_start();
        $success = imagewebp($image, null, $quality);
        $bytes = ob_get_clean();
        if ($success && $bytes && strlen($bytes) <= 240 * KB_IN_BYTES) {
            return ['bytes' => $bytes, 'hash' => $hash];
        }
    }
    return new WP_Error('magazine_webp_encode', 'Could not encode the cover within the WebP size budget.', ['status' => 500]);
}

function arnomax_blog_api_image_hash(GdImage $image): string {
    // Compare neighbouring luminance values so a near-copy survives re-encoding.
    $scaled = imagescale($image, 9, 8);
    $hash = '';
    for ($y = 0; $y < 8; ++$y) {
        $previous = 0;
        for ($x = 0; $x < 9; ++$x) {
            $rgb = imagecolorat($scaled, $x, $y);
            $value = 299 * (($rgb >> 16) & 255) + 587 * (($rgb >> 8) & 255) + 114 * ($rgb & 255);
            if ($x > 0) {
                $hash .= $value > $previous ? '1' : '0';
            }
            $previous = $value;
        }
    }
    return $hash;
}

function arnomax_blog_api_legacy_cover(string $slug) {
    if (!function_exists('imagewebp')) {
        return new WP_Error('magazine_webp', 'GD with WebP support is required.', ['status' => 500]);
    }
    $image = imagecreatetruecolor(1200, 675);
    $hash = hash('sha256', $slug);
    $accent = imagecolorallocate($image, 65 + hexdec(substr($hash, 0, 1)) * 4, 195, 176);
    for ($y = 0; $y < 675; ++$y) {
        $shade = (int) ($y / 24);
        $color = imagecolorallocate($image, 12 + $shade, 23 + $shade, 43 + $shade);
        imageline($image, 0, $y, 1200, $y, $color);
    }
    $grid = imagecolorallocate($image, 43, 66, 87);
    for ($x = 100; $x < 1200; $x += 125) {
        imageline($image, $x, 95, $x, 580, $grid);
    }
    for ($y = 105; $y < 590; $y += 95) {
        imageline($image, 95, $y, 1105, $y, $grid);
    }
    imagesetthickness($image, 5);
    $previous = 450;
    for ($index = 1; $index <= 8; ++$index) {
        $next = 245 + hexdec(substr($hash, 2 * $index, 2)) - $index * 15;
        $x = 98 + $index * 125;
        imageline($image, $x - 125, $previous, $x, $next, $accent);
        imagefilledellipse($image, $x, $next, 12, 12, $accent);
        $previous = $next;
    }
    ob_start();
    $encoded = imagewebp($image, null, 83);
    $bytes = ob_get_clean();
    return $encoded && $bytes ? ['bytes' => $bytes] : new WP_Error(
        'magazine_webp_encode', 'Could not encode the cover image.', ['status' => 500]
    );
}

function arnomax_blog_api_image(int $post_id, string $slug, string $alt, array $cover) {
    $upload = wp_upload_bits($slug . '.webp', null, $cover['bytes']);
    if ($upload['error']) {
        return new WP_Error('magazine_image_upload', 'Could not upload the cover image.', ['status' => 500]);
    }
    $id = wp_insert_attachment(['post_mime_type' => 'image/webp',
        'post_title' => get_the_title($post_id), 'guid' => $upload['url']], $upload['file'], $post_id, true);
    if (is_wp_error($id)) {
        wp_delete_file($upload['file']);
        return $id;
    }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $metadata = wp_generate_attachment_metadata($id, $upload['file']);
    if (empty($metadata['width']) || empty($metadata['height']) || empty($metadata['sizes'])) {
        wp_delete_attachment($id, true);
        return new WP_Error('magazine_image_sizes', 'WordPress could not generate responsive image sizes.', ['status' => 500]);
    }
    wp_update_attachment_metadata($id, $metadata);
    update_post_meta($id, '_wp_attachment_image_alt', $alt);
    if (!set_post_thumbnail($post_id, $id)) {
        wp_delete_attachment($id, true);
        return new WP_Error('magazine_thumbnail', 'Could not set the featured image.', ['status' => 500]);
    }
    if (isset($cover['hash'])) {
        update_post_meta($id, '_arnomax_blog_cover_hash', $cover['hash']);
    }
    return $id;
}

add_filter('rank_math/json_ld', static function (array $graph): array {
    if (!arnomax_blog_is_article()) {
        return $graph;
    }
    $post_id = get_queried_object_id();
    $types = [];
    foreach ($graph as $entity) {
        if (is_array($entity)) {
            $types = array_merge($types, (array) ($entity['@type'] ?? []));
        }
    }
    if (!array_intersect(['Article', 'BlogPosting', 'NewsArticle'], $types) && get_post_status($post_id) === 'publish') {
        $url = get_permalink($post_id);
        $author = (int) get_post_field('post_author', $post_id);
        $entity = [
            '@type' => 'BlogPosting', '@id' => $url . '#article', 'url' => $url,
            'headline' => get_the_title($post_id), 'datePublished' => get_post_time(DATE_W3C, false, $post_id),
            'dateModified' => get_post_modified_time(DATE_W3C, false, $post_id), 'inLanguage' => 'fa-IR',
            'mainEntityOfPage' => $url,
            'author' => ['@type' => 'Person', 'name' => get_the_author_meta('display_name', $author),
                'url' => get_author_posts_url($author)],
        ];
        if (has_post_thumbnail($post_id)) {
            $entity['image'] = get_the_post_thumbnail_url($post_id, 'full');
        }
        foreach ($graph as $existing) {
            if (is_array($existing) && in_array('Organization', (array) ($existing['@type'] ?? []), true)
                && !empty($existing['@id'])) {
                $entity['publisher'] = ['@id' => $existing['@id']];
                break;
            }
        }
        $graph['arnomaxMagazineArticle'] = $entity;
    }
    $faq = arnomax_blog_faq($post_id);
    if ($faq && !in_array('FAQPage', $types, true)) {
        $graph['arnomaxMagazineFaq'] = [
            '@type' => 'FAQPage', '@id' => get_permalink($post_id) . '#faq',
            'mainEntity' => array_map(static function (array $row): array {
                return ['@type' => 'Question', 'name' => $row['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $row['answer']]];
            }, $faq),
        ];
    }
    return $graph;
}, 99);
