<?php
defined('ABSPATH') || exit;

require_once __DIR__ . '/profile-experiences.php';
require_once __DIR__ . '/profile-ai-summary.php';

add_filter('query_vars', static function (array $vars): array {
    $vars[] = 'earnix_profile';
    return $vars;
});
add_action('template_redirect', [Earnix_PF_Profiles::class, 'route'], 1);
add_filter('redirect_canonical', static function ($redirect) {
    return Earnix_PF_Profiles::has_profile_query() ? false : $redirect;
});
add_filter('template_include', static function (string $template): string {
    return Earnix_PF_Profiles::current() ? __DIR__ . '/profile-template.php' : $template;
}, 50);

function earnix_pf_enqueue_experience_styles(): void {
    $base = dirname(__DIR__);
    wp_enqueue_style('earnix-pf-experiences', plugins_url('assets/css/experiences.css', $base . '/propfirms-list.php'), ['dashicons'], (string) filemtime($base . '/assets/css/experiences.css'));
}

add_action('wp_enqueue_scripts', static function (): void {
    if (!Earnix_PF_Profiles::current()) return;
    $base = dirname(__DIR__);
    $entry = $base . '/propfirms-list.php';
    earnix_pf_enqueue_experience_styles();
    wp_enqueue_style('earnix-pf-profile', plugins_url('assets/css/profiles.css', $entry), ['earnix-pf-experiences'], (string) filemtime($base . '/assets/css/profiles.css'));
    wp_enqueue_script('earnix-pf-profile', plugins_url('assets/js/profiles.js', $entry), [], (string) filemtime($base . '/assets/js/profiles.js'), ['in_footer' => true, 'strategy' => 'defer']);
});

add_filter('document_title_parts', static function (array $parts): array {
    if (Earnix_PF_Profiles::current()) $parts['title'] = Earnix_PF_Profiles::title();
    return $parts;
});
add_filter('rank_math/frontend/title', static function ($title) {
    return Earnix_PF_Profiles::current() ? Earnix_PF_Profiles::title() . ' | ارنومکس' : $title;
});
add_filter('rank_math/frontend/description', static function ($description) {
    return Earnix_PF_Profiles::current() ? Earnix_PF_Profiles::description() : $description;
});
add_filter('rank_math/frontend/canonical', static function ($url) {
    return Earnix_PF_Profiles::current()['url'] ?? $url;
});
add_filter('rank_math/frontend/breadcrumb/html', static function (string $html): string {
    return Earnix_PF_Profiles::current() ? '' : $html;
});
add_filter('get_canonical_url', static function ($url, $post) {
    $profile = Earnix_PF_Profiles::current();
    return $profile && $post->ID === get_queried_object_id() ? $profile['url'] : $url;
}, 10, 2);
add_action('wp_head', static function (): void {
    if (!defined('RANK_MATH_VERSION') && Earnix_PF_Profiles::current()) {
        printf("<meta name=\"description\" content=\"%s\">\n", esc_attr(Earnix_PF_Profiles::description()));
    }
});
add_filter('rank_math/json_ld', static function (array $data): array {
    $profile = Earnix_PF_Profiles::current();
    if (!$profile) return $data;
    // The directory page's metadata describes the list, so build the profile graph from the active URL.
    return [
        'WebPage' => [
            '@type' => 'WebPage', '@id' => $profile['url'] . '#webpage', 'url' => $profile['url'],
            'name' => Earnix_PF_Profiles::title(), 'description' => Earnix_PF_Profiles::description(),
            'inLanguage' => 'fa-IR',
            'about' => ['@type' => 'Thing', 'name' => $profile['title']],
            'breadcrumb' => ['@id' => $profile['url'] . '#breadcrumb'],
        ],
        'BreadcrumbList' => [
            '@type' => 'BreadcrumbList', '@id' => $profile['url'] . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'صفحه اصلی', 'item' => home_url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $profile['directory'], 'item' => $profile['directory_url']],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $profile['title'], 'item' => $profile['url']],
            ],
        ],
    ];
}, 90);
