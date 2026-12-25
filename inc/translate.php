<?php
/**
 * Generic AI translation provider-chain helper.
 *
 * One entry point — wps_translate($text, $target_lang, $context) — that tries a
 * provider chain and falls back gracefully:
 *
 *   1. Claude (Anthropic Messages API) — when an API key is configured.
 *   2. DeepL — when an API key is configured.
 *   3. Returns the INPUT UNCHANGED ('pending') — translation never blocks a flow.
 *
 * Contract: this module NEVER throws and NEVER blocks. A missing key, an
 * unreachable API, a rate limit, or a malformed response all degrade to the
 * next provider, and finally to the original text. Successful translations are
 * cached per (provider-chain-state, target_lang, context, text) hash via a
 * transient, so re-translating identical text does not re-spend API tokens.
 *
 * The system prompt and any romanization fix-ups are filters with generic/empty
 * defaults; no glossary or API keys ship with the theme.
 *
 * Configuration (any one of, checked in this order per provider):
 *   - ACF Options field:  wps_anthropic_api_key / wps_deepl_api_key  ('option')
 *   - wp-config constant:  WPS_ANTHROPIC_API_KEY / WPS_DEEPL_API_KEY
 *   - wp_option:           wps_anthropic_api_key / wps_deepl_api_key
 *
 * Filters:
 *   - wps_translate_system_prompt  (string $default, string $context) — Claude system prompt.
 *   - wps_translate_romanize_map   (array $map) — [wrong => right] word-boundary fix-ups; ships EMPTY.
 *   - wps_translate_model          (string $model) — Anthropic model id.
 *   - wps_translate_cache_ttl      (int $seconds) — transient lifetime (default 30 days).
 *   - wps_translate_skip           (bool $skip, string $text, string $target_lang, string $context)
 *
 * @package wp-starter
 */

defined('ABSPATH') || exit;

const WPS_TRANSLATE_CACHE_PREFIX = 'wps_xlat_';
const WPS_TRANSLATE_ANTHROPIC_ENDPOINT = 'https://api.anthropic.com/v1/messages';
const WPS_TRANSLATE_ANTHROPIC_VERSION = '2023-06-01';

// ── Key resolution (mirrors inc/form-handler.php: ACF option → constant → option) ──

if (!function_exists('wps_translate_resolve_key')) {
    /**
     * Resolve a provider API key from ACF Options, then a wp-config constant,
     * then a wp_option. Returns '' when nothing is configured.
     *
     * @param string $acf_field  ACF Options field name + wp_option key.
     * @param string $constant   wp-config.php constant name.
     */
    function wps_translate_resolve_key(string $acf_field, string $constant): string {
        if (function_exists('get_field')) {
            $acf_key = get_field($acf_field, 'option');
            if (is_string($acf_key) && trim($acf_key) !== '') {
                return trim($acf_key);
            }
        }
        if (defined($constant) && constant($constant)) {
            return (string) constant($constant);
        }
        $key = get_option($acf_field, '');
        return is_string($key) ? trim($key) : '';
    }
}

if (!function_exists('wps_anthropic_api_key')) {
    function wps_anthropic_api_key(): string {
        return wps_translate_resolve_key('wps_anthropic_api_key', 'WPS_ANTHROPIC_API_KEY');
    }
}

if (!function_exists('wps_deepl_api_key')) {
    function wps_deepl_api_key(): string {
        return wps_translate_resolve_key('wps_deepl_api_key', 'WPS_DEEPL_API_KEY');
    }
}

if (!function_exists('wps_translate_is_configured')) {
    /** True when ANY provider in the chain has a key. */
    function wps_translate_is_configured(): bool {
        return wps_anthropic_api_key() !== '' || wps_deepl_api_key() !== '';
    }
}

// ── Small helpers ──────────────────────────────────────────────────────────────

if (!function_exists('wps_translate_strlen')) {
    /** mb_strlen when available, else strlen. */
    function wps_translate_strlen(string $text): int {
        return function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
    }
}

if (!function_exists('wps_translate_apply_romanize_map')) {
    /**
     * Apply a [wrong => right] word-boundary replacement map to translated text.
     * Ships EMPTY by default — projects add fix-ups via the
     * `wps_translate_romanize_map` filter (e.g. enforcing a place-name spelling).
     */
    function wps_translate_apply_romanize_map(string $text): string {
        $map = apply_filters('wps_translate_romanize_map', []);
        if (!is_array($map) || !$map) {
            return $text;
        }
        foreach ($map as $wrong => $right) {
            if (!is_string($wrong) || $wrong === '' || !is_string($right)) {
                continue;
            }
            $replaced = preg_replace('/\b' . preg_quote($wrong, '/') . '\b/u', $right, $text);
            if (is_string($replaced)) {
                $text = $replaced;
            }
        }
        return $text;
    }
}

if (!function_exists('wps_translate_default_system_prompt')) {
    /** Generic, provider-agnostic faithful-translation system prompt. */
    function wps_translate_default_system_prompt(): string {
        return <<<SYS
You are a professional translator. Translate the supplied text faithfully and completely into the requested target language. Preserve meaning, register, formatting, numbers, names, and any markup or HTML tags exactly. Do not summarise, paraphrase, localise, or add commentary.

You will receive a JSON object whose values are the source text. Return JSON only — no commentary, no markdown fences. The returned object must use the SAME keys as the input, with each value replaced by its translation.
SYS;
    }
}

// ── Public entry point ───────────────────────────────────────────────────────────

if (!function_exists('wps_translate')) {
    /**
     * Translate a single string via the provider chain (Claude → DeepL → input).
     *
     * Returns the translated string, or the ORIGINAL $text unchanged when no
     * provider can translate it (treat an unchanged return as "pending").
     *
     * @param string $text         Source text.
     * @param string $target_lang  Target language. Free-form for Claude (e.g. "English",
     *                              "German"); for DeepL pass a DeepL target code
     *                              (e.g. "EN-US", "DE") or a 2-letter code.
     * @param string $context      Optional context hint passed to the provider.
     */
    function wps_translate(string $text, string $target_lang, string $context = ''): string {
        $text = trim($text);
        if ($text === '' || wps_translate_strlen($text) < 2) {
            return $text;
        }
        if ($target_lang === '') {
            return $text;
        }
        if (apply_filters('wps_translate_skip', false, $text, $target_lang, $context)) {
            return $text;
        }

        // Cache key folds in which providers are available so a key change busts stale misses.
        $chain_state = (wps_anthropic_api_key() !== '' ? 'a' : '') . (wps_deepl_api_key() !== '' ? 'd' : '');
        $cache_key = WPS_TRANSLATE_CACHE_PREFIX . md5($chain_state . '|' . $target_lang . '|' . $context . '|' . $text);

        $cached = get_transient($cache_key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $translated = '';
        if (wps_anthropic_api_key() !== '') {
            $translated = wps_anthropic_translate($text, $target_lang, $context);
        }
        if ($translated === '' && wps_deepl_api_key() !== '') {
            $translated = wps_deepl_translate($text, $target_lang, $context);
        }

        if ($translated === '') {
            return $text; // pending — no provider succeeded
        }

        $ttl = (int) apply_filters('wps_translate_cache_ttl', 30 * DAY_IN_SECONDS);
        set_transient($cache_key, $translated, $ttl > 0 ? $ttl : 30 * DAY_IN_SECONDS);
        return $translated;
    }
}

// ── Provider: Anthropic (Claude) ───────────────────────────────────────────────────

if (!function_exists('wps_anthropic_translate')) {
    /**
     * Translate one string via the Anthropic Messages API. Returns '' on any failure.
     * Uses a structured JSON request/response so the model output is parseable.
     */
    function wps_anthropic_translate(string $text, string $target_lang, string $context = ''): string {
        $api_key = wps_anthropic_api_key();
        if ($api_key === '' || $text === '') {
            return '';
        }

        $system_prompt = (string) apply_filters(
            'wps_translate_system_prompt',
            wps_translate_default_system_prompt(),
            $context
        );

        // Single-item JSON object so the model returns parseable, key-matched output.
        $payload = ['text' => $text];
        $user_message  = 'Target language: ' . $target_lang . "\n";
        if ($context !== '') {
            $user_message .= 'Context: ' . $context . "\n";
        }
        $user_message .= "\nTranslate each value in the following JSON object. Respond with a JSON object using the same keys.\n\n";
        $user_message .= wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $body = [
            'model'      => (string) apply_filters('wps_translate_model', 'claude-opus-4-8'),
            'max_tokens' => 8192,
            'system'     => $system_prompt,
            'messages'   => [
                ['role' => 'user', 'content' => $user_message],
            ],
        ];

        $body_json = wp_json_encode($body);
        if ($body_json === false) {
            return '';
        }

        $response = wp_remote_post(WPS_TRANSLATE_ANTHROPIC_ENDPOINT, [
            'timeout' => 60,
            'headers' => [
                'x-api-key'         => $api_key,
                'anthropic-version' => WPS_TRANSLATE_ANTHROPIC_VERSION,
                'content-type'      => 'application/json',
            ],
            'body' => $body_json,
        ]);

        if (is_wp_error($response)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('wps_anthropic_translate: HTTP error — ' . $response->get_error_message());
            }
            return '';
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw  = (string) wp_remote_retrieve_body($response);
        if ($code !== 200) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('wps_anthropic_translate: API returned ' . $code . ' — ' . substr($raw, 0, 500));
            }
            return '';
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['content'][0]['text'])) {
            return '';
        }

        // Strip ```json … ``` fences the model occasionally wraps output in.
        $out_text = (string) $data['content'][0]['text'];
        $out_text = (string) preg_replace('/^```(?:json)?\s*/m', '', $out_text);
        $out_text = (string) preg_replace('/\s*```$/m', '', $out_text);
        $out_text = trim($out_text);

        $parsed = json_decode($out_text, true);
        if (!is_array($parsed) || !isset($parsed['text']) || !is_string($parsed['text'])) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('wps_anthropic_translate: failed to parse model output — ' . substr($out_text, 0, 500));
            }
            return '';
        }

        return wps_translate_apply_romanize_map($parsed['text']);
    }
}

// ── Provider: DeepL ───────────────────────────────────────────────────────────────

if (!function_exists('wps_deepl_api_base')) {
    /**
     * DeepL endpoint base. Keys ending ":fx" are Free-tier keys → api-free.deepl.com.
     */
    function wps_deepl_api_base(): string {
        $key = wps_deepl_api_key();
        $is_free = function_exists('str_ends_with')
            ? str_ends_with($key, ':fx')
            : (substr($key, -3) === ':fx');
        return $is_free ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
    }
}

if (!function_exists('wps_deepl_translate')) {
    /**
     * Translate one string via DeepL. Returns '' on any failure.
     * `tag_handling=html` keeps embedded markup intact.
     */
    function wps_deepl_translate(string $text, string $target_lang, string $context = ''): string {
        $api_key = wps_deepl_api_key();
        if ($api_key === '' || $text === '') {
            return '';
        }

        $body = [
            'text'         => [$text],
            'target_lang'  => strtoupper($target_lang),
            'tag_handling' => 'html',
        ];
        if ($context !== '') {
            $body['context'] = $context; // DeepL context param — not billed
        }

        $body_json = wp_json_encode($body);
        if ($body_json === false) {
            return '';
        }

        $response = wp_remote_post(wps_deepl_api_base() . '/v2/translate', [
            'timeout' => 60,
            'headers' => [
                'Authorization' => 'DeepL-Auth-Key ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body' => $body_json,
        ]);

        if (is_wp_error($response)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('wps_deepl_translate: HTTP error — ' . $response->get_error_message());
            }
            return '';
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw  = (string) wp_remote_retrieve_body($response);
        if ($code !== 200) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('wps_deepl_translate: API returned ' . $code . ' — ' . substr($raw, 0, 500));
            }
            return '';
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['translations'][0]['text']) || !is_string($data['translations'][0]['text'])) {
            return '';
        }

        return wps_translate_apply_romanize_map($data['translations'][0]['text']);
    }
}
