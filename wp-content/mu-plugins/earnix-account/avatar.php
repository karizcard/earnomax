<?php
defined('ABSPATH') || exit;

final class Earnix_Account_Avatar {
    private const META = '_earnix_account_avatar';
    private const DIRECTORY = 'earnix-avatars';
    private const SIZE = 320;
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MAX_PIXELS = 12000000;
    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    private static function filename(int $user_id): string {
        $filename = get_user_meta($user_id, self::META, true);
        return is_string($filename) && preg_match('/\A[a-f0-9-]{36}\.png\z/', $filename) ? $filename : '';
    }

    private static function directory(): string {
        return trailingslashit(wp_get_upload_dir()['basedir']) . self::DIRECTORY;
    }

    public static function photo_url(int $user_id): string {
        $filename = self::filename($user_id);
        return $filename === '' ? '' : trailingslashit(wp_get_upload_dir()['baseurl']) . self::DIRECTORY . '/' . $filename;
    }

    public static function render(WP_User $user, bool $preview = false): void {
        $url = self::photo_url($user->ID);
        preg_match('/^\X/u', trim($user->display_name), $initial);
        ?>
        <span class="earnix-account-avatar" aria-hidden="true" <?php if ($preview) echo 'data-earnix-preview-avatar'; ?>>
            <span class="earnix-account-avatar-initial" <?php if ($url !== '') echo 'hidden'; ?>><?php echo esc_html($initial[0] ?? '؟'); ?></span>
            <?php if ($url !== '' || $preview) : ?>
                <img alt="" <?php if ($url !== '') : ?>src="<?php echo esc_url($url); ?>"<?php else : ?>hidden<?php endif; ?>>
            <?php endif; ?>
        </span>
        <?php
    }

    public static function handle_request(): void {
        check_admin_referer('earnix_account_photo', '_earnix_photo_nonce');
        $user_id = get_current_user_id();
        $action = $_POST['earnix_photo_action'] ?? '';
        $current = self::filename($user_id);

        if ($action === 'remove') {
            if ($current === '' || delete_user_meta($user_id, self::META, $current)) {
                self::delete_file($current);
                $result = 'photo_removed';
            } else {
                $result = 'photo_error';
            }
        } elseif ($action === 'save') {
            $result = self::save($user_id, $current, $_FILES['earnix_profile_photo'] ?? []);
        } else {
            $result = 'photo_error';
        }

        wp_safe_redirect(add_query_arg('account_status', $result, Earnix_Account::url('settings')), 303);
        exit;
    }

    public static function has_photo(int $user_id): bool {
        return self::filename($user_id) !== '';
    }

    private static function save(int $user_id, string $current, array $file): string {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return 'photo_size';
        }

        $temporary = $file['tmp_name'] ?? '';
        if ($error !== UPLOAD_ERR_OK || !is_string($temporary) || !is_uploaded_file($temporary)) {
            return 'photo_invalid';
        }

        $bytes = filesize($temporary);
        if ($bytes === false || $bytes > self::MAX_BYTES) {
            return 'photo_size';
        }

        $image = wp_getimagesize($temporary);
        if (!$image || !in_array($image['mime'], self::MIME_TYPES, true)) {
            return 'photo_invalid';
        }
        if ($image[0] * $image[1] > self::MAX_PIXELS) {
            return 'photo_size';
        }

        $editor = wp_get_image_editor($temporary);
        if (is_wp_error($editor)) {
            return 'photo_error';
        }
        $editor->maybe_exif_rotate();
        $size = $editor->get_size();
        if (max($size) > self::SIZE && is_wp_error($editor->resize(self::SIZE, self::SIZE, min($size) >= self::SIZE))) {
            return 'photo_error';
        }

        $directory = self::directory();
        if (!wp_mkdir_p($directory)) {
            return 'photo_error';
        }

        $filename = wp_generate_uuid4() . '.png';
        $destination = trailingslashit($directory) . $filename;
        $saved = $editor->save($destination, 'image/png');
        if (is_wp_error($saved) || wp_normalize_path($saved['path']) !== wp_normalize_path($destination) || $saved['mime-type'] !== 'image/png') {
            if (!is_wp_error($saved)) {
                wp_delete_file_from_directory($saved['path'], $directory);
            }
            self::delete_file($filename);
            return 'photo_error';
        }

        $stored = $current === ''
            ? add_user_meta($user_id, self::META, $filename, true)
            : update_user_meta($user_id, self::META, $filename, $current);
        if (!$stored) {
            self::delete_file($filename);
            return 'photo_error';
        }

        self::delete_file($current);
        return 'photo_saved';
    }

    private static function delete_file(string $filename): void {
        if ($filename !== '') {
            $directory = self::directory();
            wp_delete_file_from_directory(trailingslashit($directory) . $filename, $directory);
        }
    }
}
