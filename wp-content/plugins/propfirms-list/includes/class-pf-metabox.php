<?php
defined('ABSPATH') || exit;

final class Earnix_PF_Metabox {
    public static function add(): void {
        add_meta_box('earnix-pf', 'فیلدهای پراپ', [self::class, 'render'], 'post');
    }

    public static function render(WP_Post $post): void {
        wp_nonce_field('earnix_pf_save', 'earnix_pf_nonce');
        foreach (Earnix_PF_Meta::FIELDS as $key => [$type, $label]) {
            $value = Earnix_PF_Meta::read($post->ID, $key);
            $input = substr($key, -4) === '_url' ? 'url' : 'text';
            if ($type === 'boolean') {
                $input = 'checkbox';
            } elseif ($type === 'number' || $type === 'integer') {
                $input = 'number';
            }
            ?>
            <p><label><?php echo esc_html($label); ?>
                <input type="<?php echo esc_attr($input); ?>" name="earnix_pf[<?php echo esc_attr($key); ?>]"
                    value="<?php echo esc_attr($type === 'boolean' ? '1' : (string) $value); ?>"
                    <?php if ($type === 'boolean') checked((bool) $value); ?>
                    <?php if ($input === 'number') : ?> min="0" step="<?php echo $type === 'integer' ? '1' : 'any'; ?>"<?php endif; ?>>
            </label></p>
            <?php
        }
    }

    public static function save(int $id): void {
        $nonce = $_POST['earnix_pf_nonce'] ?? '';
        if (!is_string($nonce) || !wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'earnix_pf_save')
            || wp_is_post_revision($id) || wp_is_post_autosave($id) || !current_user_can('edit_post', $id)) {
            return;
        }
        $fields = isset($_POST['earnix_pf']) && is_array($_POST['earnix_pf']) ? wp_unslash($_POST['earnix_pf']) : [];
        foreach (Earnix_PF_Meta::FIELDS as $key => [$type]) {
            $value = $fields[$key] ?? '';
            if (!is_string($value)) {
                continue;
            }
            if ($type === 'boolean') {
                if ($value === '' && !metadata_exists('post', $id, $key)) {
                    continue;
                }
                $value = $value === '1';
            } elseif (trim($value) === '') {
                delete_post_meta($id, $key);
                continue;
            }
            update_post_meta($id, $key, $value);
        }
    }
}
