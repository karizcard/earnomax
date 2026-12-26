<?php
/**
 * Plugin Name: Earnix Support Chat
 * Description: Floating support chat with an optional n8n webhook.
 */

defined('ABSPATH') || exit;

const EARNIX_SUPPORT_IMAGE_LIMIT = 2 * 1024 * 1024;

function earnix_support_webhook_url(): string {
    // Set EARNIX_SUPPORT_WEBHOOK_URL in wp-config.php to enable message delivery.
    return defined('EARNIX_SUPPORT_WEBHOOK_URL') ? trim((string) EARNIX_SUPPORT_WEBHOOK_URL) : '';
}

function earnix_support_prepare_image($upload) {
    $invalid = new WP_Error('earnix_chat_attachment', 'یک تصویر JPG یا PNG معتبر تا ۲ مگابایت انتخاب کن.', ['status' => 400]);
    if (!is_array($upload) || ($upload['error'] ?? null) !== UPLOAD_ERR_OK
        || !is_string($upload['name'] ?? null) || !is_string($upload['tmp_name'] ?? null)
        || !is_uploaded_file($upload['tmp_name']) || !function_exists('imagecreatefromstring')) {
        return $invalid;
    }

    $path = $upload['tmp_name'];
    $size = filesize($path);
    if (!$size || $size > EARNIX_SUPPORT_IMAGE_LIMIT) {
        return $invalid;
    }

    $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
    $expected_type = ['jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG][$extension] ?? null;
    $image_info = $expected_type ? @getimagesize($path) : false;
    if (!$image_info || $image_info[2] !== $expected_type || $image_info[0] * $image_info[1] > 8000000) {
        return $invalid;
    }

    $contents = file_get_contents($path);
    $image = is_string($contents) ? @imagecreatefromstring($contents) : false;
    if (!$image) {
        return $invalid;
    }

    // Send a freshly encoded image without the original metadata or trailing bytes.
    $png = $expected_type === IMAGETYPE_PNG;
    ob_start();
    if ($png) {
        imagesavealpha($image, true);
        $encoded = imagepng($image);
    } else {
        $encoded = imagejpeg($image, null, 88);
    }
    $clean = ob_get_clean();
    if (!$encoded || !$clean || strlen($clean) > EARNIX_SUPPORT_IMAGE_LIMIT) {
        return $invalid;
    }

    return [
        'filename' => $png ? 'attachment.png' : 'attachment.jpg',
        'mimeType' => $png ? 'image/png' : 'image/jpeg',
        'data' => base64_encode($clean),
    ];
}

add_action('wp_enqueue_scripts', static function (): void {
    $directory = __DIR__ . '/';
    $url = plugin_dir_url(__FILE__);
    wp_enqueue_style('earnix-support-chat', $url . 'chat.css', [], (string) filemtime($directory . 'chat.css'));
    wp_enqueue_script('earnix-support-chat', $url . 'chat.js', [], (string) filemtime($directory . 'chat.js'), true);
});

add_action('wp_footer', static function (): void {
    $connected = earnix_support_webhook_url() !== '';
    $emoji_groups = [
        'صورتک‌ها' => '😀 😃 😄 😁 😆 😅 😂 🤣 🙂 🙃 🫠 😉 😊 😇 🥰 😍 🤩 😘 😗 ☺️ 😚 😙 🥲 😋 😛 😜 🤪 😝 🤑 🤗 🤭 🫢 🫣 🤫 🤔 🫡 🤐 🤨 😐 😑 😶 🫥 😏 😒 🙄 😬 🤥 😌 😔 😪 🤤 😴 😷 🤒 🤕 🤢 🤮 🤧 🥵 🥶 🥴 😵 🤯 🤠 🥳 🥸 😎 🤓 🧐 😕 🫤 😟 🙁 ☹️ 😮 😯 😲 😳 🥺 🥹 😦 😧 😨 😰 😥 😢 😭 😱 😖 😣 😞 😓 😩 😫 😤 😡 😠 🤬 💀 👻 🤖 😺 😸 😹 😻 🙈 🙉 🙊',
        'دست‌ها و واکنش‌ها' => '👋 🤚 ✋ 🖐️ 🖖 👌 🤌 🤏 ✌️ 🤞 🫰 🤟 🤘 🤙 👈 👉 👆 👇 ☝️ 👍 👎 ✊ 👊 🤛 🤜 👏 🙌 🫶 👐 🤲 🤝 🙏 ✍️ 💅 🤳 💪 🦾 👀 👁️ 👂 🗣️ 👥 🙋 🙆 🙅 🤷 🤦',
        'احساسات و نشانه‌ها' => '❤️ 🩷 🧡 💛 💚 💙 🩵 💜 🤎 🖤 🩶 🤍 💔 ❤️‍🔥 ❤️‍🩹 💕 💞 💓 💗 💖 💘 💝 💟 ❣️ 💯 💢 💥 💫 💦 💨 🕊️ ✨ 🌟 ⭐ 💡 ✅ ❌ ☑️ ➕ ➖ ♻️ ⚠️ ⛔ 🚫 ❗ ❕ ❓ ❔ ⁉️ ℹ️ 🆗 🆕 🆘 🔴 🟠 🟡 🟢 🔵 🟣 ⚫ ⚪ 🔺 🔻 ✔️ ➡️ ⬅️ ⬆️ ⬇️ 🔁 🔄',
        'کار، فناوری و امور مالی' => '💻 🖥️ ⌨️ 🖱️ 📱 ☎️ 📞 📧 ✉️ 📨 📩 📎 📌 📍 📝 📄 📃 📂 📁 🗂️ 🗃️ 📋 📑 📚 📖 🗓️ 📅 🕒 ⏰ ⏳ 🔍 🔎 🔔 🔕 🔗 🔐 🔒 🔓 🔑 🛡️ ⚙️ 🛠️ 🧰 💬 🗨️ 💭 📢 📣 📊 📈 📉 💰 💵 💶 💷 💴 💸 💳 🪙 🏦 🧾 🧮 ⚖️',
        'طبیعت و حیوانات' => '🐶 🐱 🐭 🐹 🐰 🦊 🐻 🐼 🐨 🐯 🦁 🐮 🐷 🐸 🐵 🐔 🐧 🐦 🦉 🦋 🐝 🐢 🐬 🐳 🐠 🦜 🐾 🌱 🌿 🍀 🍃 🍂 🍁 🌴 🌳 🌵 🌷 🌹 🌸 🌻 🌼 💐 🍄 ☀️ 🌤️ ☁️ 🌧️ ⛈️ ❄️ 🌈 🌊 🔥 🌙 🌍 🌎 🌏',
        'خوراکی‌ها و سرگرمی' => '🍎 🍏 🍐 🍊 🍋 🍌 🍉 🍇 🍓 🫐 🍒 🍑 🥭 🍍 🥝 🍅 🥑 🍞 🥐 🧀 🍔 🍟 🍕 🌭 🥪 🌮 🍜 🍝 🍱 🍣 🍦 🍩 🍪 🎂 🍰 🍫 🍿 ☕ 🍵 🧃 🥤 🧋 🎉 🎊 🎈 🎁 🎀 🎄 🎃 🎆 🎇 🎵 🎶 🎧 🎤 🎸 🎹 🎬 📷 🎨 🎮 🧩 🎲 ⚽ 🏀 🎾 🥇 🏆 🚗 🚕 🚌 🚆 ✈️ 🚀 🚲 🏠 🏢 🏖️ 🗺️',
    ];
    ?>
    <div class="earnix-support" dir="rtl" data-support-chat
        data-endpoint="<?php echo $connected ? esc_url(rest_url('earnix/v1/support-chat')) : ''; ?>" hidden>
        <section class="earnix-support__panel" id="earnix-support-panel" role="dialog" aria-labelledby="earnix-support-title" hidden>
            <header class="earnix-support__header">
                <div class="earnix-support__heading">
                    <h2 id="earnix-support-title">پشتیبانی ارنومکس</h2>
                    <?php if (!$connected) : ?>
                        <span class="earnix-support__badge">آزمایشی</span>
                    <?php endif; ?>
                </div>
                <button type="button" class="earnix-support__close" aria-label="بستن پنجرهٔ پشتیبانی" data-support-close>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                </button>
            </header>
            <div class="earnix-support__body">
                <div class="earnix-support__messages" role="log" aria-live="polite" aria-label="پیام‌های گفتگو" data-support-messages>
                    <?php if ($connected) : ?>
                        <p class="earnix-support__message" dir="auto">سلام! چه کمکی می‌تونم بهت بکنم؟</p>
                    <?php else : ?>
                        <p class="earnix-support__message">سلام! این چت آزمایشی‌ه. می‌تونی دربارهٔ مقایسهٔ بروکرها، قیمت طلا یا راه تماس با پشتیبانی بپرسی.</p>
                    <?php endif; ?>
                </div>
                <?php if (!$connected) : ?>
                    <a class="earnix-support__contact" href="<?php echo esc_url(home_url('/contact/')); ?>">تماس با ما <span aria-hidden="true">←</span></a>
                <?php endif; ?>
            </div>
            <form class="earnix-support__form" data-support-form>
                <p class="earnix-support__status" role="status" data-support-status></p>
                <div class="earnix-support__attachment" data-support-attachment hidden>
                    <span data-support-filename dir="auto"></span>
                    <button type="button" aria-label="حذف ضمیمه" data-support-remove>×</button>
                </div>
                <div class="earnix-support__emoji" id="earnix-support-emoji" role="region" aria-label="انتخاب ایموجی" data-support-emoji hidden>
                    <?php foreach ($emoji_groups as $label => $emojis) : ?>
                        <div class="earnix-support__emoji-group" role="group" aria-label="<?php echo esc_attr($label); ?>">
                            <span class="earnix-support__emoji-label" aria-hidden="true"><?php echo esc_html($label); ?></span>
                            <div class="earnix-support__emoji-grid">
                                <?php foreach (explode(' ', $emojis) as $emoji) : ?>
                                    <button type="button" data-emoji="<?php echo esc_attr($emoji); ?>"><?php echo esc_html($emoji); ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="earnix-support__compose">
                    <button type="button" class="earnix-support__tool" aria-label="ضمیمهٔ تصویر" title="JPG یا PNG تا ۲ مگابایت" data-support-attach>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11.5 12 19.5a5 5 0 0 1-7-7l9-9a3 3 0 0 1 4.2 4.2l-9 9a1 1 0 0 1-1.4-1.4l8-8"/></svg>
                    </button>
                    <input type="file" accept=".jpg,.jpeg,.png" aria-label="انتخاب تصویر ضمیمه" data-support-file data-max-bytes="<?php echo esc_attr(EARNIX_SUPPORT_IMAGE_LIMIT); ?>" hidden>
                    <button type="button" class="earnix-support__tool" aria-label="ایموجی‌ها" title="ایموجی‌ها" aria-controls="earnix-support-emoji" aria-expanded="false" data-support-emoji-toggle>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 14a4.5 4.5 0 0 0 8 0M9 9h.01M15 9h.01"/></svg>
                    </button>
                    <input aria-label="پیام شما" name="message" maxlength="1000" placeholder="پیامت رو بنویس…" dir="auto" autocomplete="off" disabled>
                    <button type="submit" disabled>ارسال</button>
                </div>
            </form>
        </section>
        <div class="earnix-support__greeting" data-support-greeting hidden>
            <button type="button" data-support-start aria-controls="earnix-support-panel">سلام! چطور می‌تونم کمکتون کنم؟</button>
            <button type="button" data-support-dismiss aria-label="بستن پیام خوشامدگویی">×</button>
        </div>
        <button type="button" class="earnix-support__toggle" aria-label="گفتگو با پشتیبانی" aria-expanded="false" aria-controls="earnix-support-panel" data-support-toggle>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 18.5 3.5 21v-5.5a8 8 0 0 1-1-4A9 9 0 1 1 12 20a10 10 0 0 1-4-.8l-3 .8"/><path d="M8 11.5h.01m4 0h.01m4 0h.01"/></svg>
        </button>
    </div>
    <?php
});

add_action('rest_api_init', static function (): void {
    $webhook = earnix_support_webhook_url();
    if ($webhook === '') {
        return;
    }

    register_rest_route('earnix/v1', '/support-chat', [
        'methods' => WP_REST_Server::CREATABLE,
        'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $request) use ($webhook) {
            $body = $request->is_json_content_type() ? $request->get_json_params() : $request->get_body_params();
            $files = $request->get_file_params();
            $has_attachment = isset($files['attachment']);
            $message = is_string($body['message'] ?? null) ? trim($body['message']) : '';
            $session = $body['sessionId'] ?? null;
            if ((!$has_attachment && $message === '') || strlen($message) > 4000 || !is_string($session)
                || !preg_match('/^[a-f0-9]{32}$/D', $session)) {
                return new WP_Error('earnix_chat_invalid', 'پیام معتبر نیست.', ['status' => 400]);
            }

            $key = 'earnix_chat_' . substr(wp_hash($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 32);
            $attempts = (int) get_transient($key);
            if ($attempts >= 8) {
                return new WP_Error('earnix_chat_rate', 'کمی صبر کن و دوباره تلاش کن.', ['status' => 429]);
            }
            set_transient($key, $attempts + 1, MINUTE_IN_SECONDS);

            $outgoing = ['action' => 'sendMessage', 'chatInput' => $message, 'sessionId' => $session];
            if ($has_attachment) {
                $attachment = earnix_support_prepare_image($files['attachment']);
                if (is_wp_error($attachment)) {
                    return $attachment;
                }
                $outgoing['attachment'] = $attachment;
            }

            $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
            if (defined('EARNIX_SUPPORT_WEBHOOK_TOKEN') && EARNIX_SUPPORT_WEBHOOK_TOKEN !== '') {
                $headers['Authorization'] = 'Bearer ' . EARNIX_SUPPORT_WEBHOOK_TOKEN;
            }
            $args = [
                'timeout' => 30,
                'redirection' => 0,
                'limit_response_size' => 32000,
                'headers' => $headers,
                'body' => wp_json_encode($outgoing),
            ];
            $scheme = wp_parse_url($webhook, PHP_URL_SCHEME);
            $host = wp_parse_url($webhook, PHP_URL_HOST);
            $response = new WP_Error('earnix_chat_config');
            if (in_array($host, ['localhost', '127.0.0.1'], true) && in_array($scheme, ['http', 'https'], true)) {
                $response = wp_remote_post($webhook, $args);
            } elseif ($scheme === 'https') {
                $response = wp_safe_remote_post($webhook, $args);
            }

            $status = (int) wp_remote_retrieve_response_code($response);
            if ($status >= 200 && $status < 300) {
                $payload = json_decode(wp_remote_retrieve_body($response), true);
                // Chat Trigger returns output; a custom webhook may return reply or text.
                $payload = $payload[0] ?? $payload;
                $reply = $payload['output'] ?? $payload['reply'] ?? $payload['text'] ?? null;
                if (is_string($reply) && trim($reply) !== '') {
                    $result = ['reply' => trim($reply)];
                    if ($has_attachment) {
                        $result['attachmentAccepted'] = ($payload['attachmentAccepted'] ?? false) === true;
                    }
                    return rest_ensure_response($result);
                }
            }

            return new WP_Error('earnix_chat_unavailable', 'پاسخی از پشتیبانی دریافت نشد.', ['status' => 502]);
        },
    ]);
});
