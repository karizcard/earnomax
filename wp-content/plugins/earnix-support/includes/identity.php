<?php
namespace Earnix\Support;

defined('ABSPATH') || exit;

final class Identity {
    private const COOKIE = 'earnix_support_guest';
    private const GUEST_TTL = 180 * DAY_IN_SECONDS;

    public static function owner(bool $bootstrap = false): array {
        $user = get_current_user_id();
        if ($user) {
            return ['key' => self::hash('member:' . $user), 'user' => $user];
        }

        $cookie = $_COOKIE[self::COOKIE] ?? '';
        $guests = Store::table('guest_sessions');
        if (is_string($cookie) && preg_match('/\A[a-f0-9]{64}\z/', $cookie)) {
            $key = self::hash('guest:' . $cookie);
            if (Store::row("SELECT token_hash FROM $guests WHERE token_hash=%s AND expires_at>UTC_TIMESTAMP()", [$key])) {
                return ['key' => $key, 'user' => 0];
            }
        }
        if (!$bootstrap) {
            throw new Problem('نشست گفتگو منقضی شده است. صفحه را دوباره باز کنید.', 403);
        }
        $cookie = bin2hex(random_bytes(32));
        $key = self::hash('guest:' . $cookie);
        $expires = time() + self::GUEST_TTL;
        Store::execute("INSERT INTO $guests (token_hash,expires_at) VALUES (%s,%s)", [$key, gmdate('Y-m-d H:i:s', $expires)]);
        setcookie(self::COOKIE, $cookie, [
            'expires' => $expires, 'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
            'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
        return ['key' => $key, 'user' => 0];
    }

    private static function hash(string $value): string {
        return hash_hmac('sha256', 'earnix-support:' . $value, wp_salt('auth'));
    }

    public static function nonce(array $owner): string {
        return wp_create_nonce('earnix_support_customer:' . $owner['key']);
    }

    public static function verify(array $owner, string $nonce): void {
        if (!wp_verify_nonce($nonce, 'earnix_support_customer:' . $owner['key'])) {
            throw new Problem('نشست گفتگو معتبر نیست. صفحه را دوباره باز کنید.', 403);
        }
    }

    public static function phone(string $value): string {
        $digits = preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY);
        $value = strtr($value, array_combine($digits, str_split('01234567890123456789')));
        $value = preg_replace('/[\s\p{Cf}\p{Pd}]+/u', '', $value) ?: '';
        $value = preg_replace('/\A(?:\+98|0098|98)(?=9)/', '0', $value);
        return preg_match('/\A09[0-9]{9}\z/', $value) ? $value : '';
    }

    public static function staff(?int $user = null): bool {
        return $user === null
            ? current_user_can('manage_options') || current_user_can(Store::CAPABILITY)
            : user_can($user, 'manage_options') || user_can($user, Store::CAPABILITY);
    }

    public static function limit(string $scope, int $limit): void {
        $key = 'earnix_sup_' . self::hash('rate:' . $scope . ':' . intdiv(time(), MINUTE_IN_SECONDS));
        $hits = (int) get_transient($key);
        if ($hits >= $limit) {
            throw new Problem('درخواست‌ها زیاد است. کمی صبر کنید و دوباره تلاش کنید.', 429);
        }
        set_transient($key, $hits + 1, MINUTE_IN_SECONDS);
    }
}

final class Input {
    public static function post(): array {
        nocache_headers();
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $origins = array_unique(array_map(static function (string $url): string {
            $site = wp_parse_url($url);
            return $site['scheme'] . '://' . $site['host'] . (isset($site['port']) ? ':' . $site['port'] : '');
        }, [home_url('/'), site_url('/')]));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site'
            || ($origin !== '' && !in_array(strtolower($origin), array_map('strtolower', $origins), true))) {
            throw new Problem('دسترسی به این درخواست مجاز نیست.', 403);
        }
        $payload = $_POST['payload'] ?? '{}';
        if (!is_string($payload) || strlen($payload) > 900000) {
            throw new Problem('اندازهٔ درخواست بیش از حد مجاز است.', 400);
        }
        $data = json_decode(wp_unslash($payload), true);
        if (!is_array($data)) {
            throw new Problem('درخواست نامعتبر است.', 400);
        }
        return $data;
    }

    public static function text(array $data, string $field, int $limit = 4000, bool $multiline = false): string {
        return self::clean($data[$field] ?? '', $limit, $multiline);
    }

    public static function clean(mixed $value, int $limit, bool $multiline = false): string {
        if (!is_string($value)) {
            return '';
        }
        $value = wp_check_invalid_utf8($value);
        $value = wp_strip_all_tags($value, !$multiline);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
        return mb_substr(trim($value), 0, $limit, 'UTF-8');
    }

    public static function id(array $data, string $field): int {
        $value = $data[$field] ?? 0;
        return (is_int($value) || (is_string($value) && ctype_digit($value))) ? max(0, (int) $value) : 0;
    }

    public static function key(array $data): string {
        $key = self::text($data, 'key', 33);
        if (!preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new Problem('شناسهٔ پیام معتبر نیست.', 400);
        }
        return $key;
    }

    public static function files(): array {
        $upload = $_FILES['files'] ?? null;
        if (!$upload) {
            return [];
        }
        $names = $upload['name'] ?? null;
        if (!is_array($names) || count($names) > 3) {
            throw new Problem('حداکثر سه فایل می‌توانید پیوست کنید.', 422);
        }
        $types = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf', 'text/plain'];
        $files = [];
        $total = 0;
        $detector = new \finfo(FILEINFO_MIME_TYPE);
        foreach ($names as $index => $name) {
            $path = $upload['tmp_name'][$index] ?? '';
            if (($upload['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
                throw new Problem('بارگذاری فایل ناموفق بود.', 422);
            }
            $size = filesize($path);
            $total += $size ?: 0;
            if (!$size || $size > 2 * MB_IN_BYTES || $total > 5 * MB_IN_BYTES) {
                throw new Problem('حداکثر اندازهٔ هر فایل ۲ مگابایت و مجموع فایل‌ها ۵ مگابایت است.', 422);
            }
            $type = $detector->file($path);
            if (!in_array($type, $types, true)) {
                throw new Problem('فقط تصویر JPEG، PNG، WebP، فایل PDF یا متن ساده پذیرفته می‌شود.', 422);
            }
            $bytes = file_get_contents($path);
            if (!is_string($bytes)) {
                throw new Problem('خواندن فایل پیوست ناموفق بود.', 422);
            }
            $name = mb_strcut(sanitize_file_name((string) $name), 0, 200, 'UTF-8') ?: 'attachment';
            $files[] = ['name' => $name, 'type' => $type, 'bytes' => $bytes];
        }
        return $files;
    }

    public static function download(int $ticket, int $message, bool $staff): void {
        $table = Store::table('messages');
        $visibility = $staff ? '' : ' AND internal=0';
        $file = Store::row("SELECT file_name,file_type,file_blob FROM $table
            WHERE ticket_id=%d AND id=%d$visibility", [$ticket, $message]);
        if (!$file || !$file['file_blob'] || !$file['file_name']) {
            throw new Problem('فایل پیدا نشد.', 404);
        }
        $contents = base64_decode($file['file_blob'], true);
        if ($contents === false) {
            throw new Problem('فایل در دسترس نیست.', 404);
        }
        header('Content-Type: application/octet-stream');
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($file['file_name']));
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($contents));
        echo $contents; // The authorized response is an attachment, never inline HTML.
        exit;
    }
}
