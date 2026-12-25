<?php
/**
 * Keeps usernames private.
 *
 * WordPress shows login names and author slugs (usually the same thing) in several public
 * places. This module closes them:
 *
 *  - author pages, /author/<name>/ and ?author=N: always redirect to the homepage,
 *    whether or not the author exists
 *  - the users sitemap
 *  - the REST users endpoints, also through ?_embed, unless the account can edit posts
 *    or list users
 *  - oEmbed author fields, author links and comment classes
 *  - display names in feeds and pages: replaced by the site name when equal to the login
 *
 * Not covered: wp-login.php still says whether a username exists, and plugins may print
 * user data on their own. See docs/WORKFLOW.md → "Username privacy".
 */
defined('ABSPATH') || exit;

/** Whether the current user needs user data for their work (block editor, Users screen). */
function wps_can_view_users(): bool {
    return current_user_can('edit_posts') || current_user_can('list_users');
}

// ── Author pages ─────────────────────────────────────────────────────────────
// Decided before the query runs, so an existing and a made-up author can't be told
// apart, and before core's canonical redirect, which would add the slug to the URL.
// Lists in wp-admin and REST collections use ?author=<id> as a normal filter.
add_action('parse_request', function (WP $wp): void {
    if (is_admin() || !empty($wp->query_vars['rest_route'])) {
        return;
    }
    if (isset($wp->query_vars['author']) || isset($wp->query_vars['author_name'])) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
}, 1);

// ── Users sitemap ────────────────────────────────────────────────────────────
add_filter('wp_sitemaps_add_provider', fn($provider, string $name) => $name === 'users' ? false : $provider, 10, 2);

// ── REST users endpoints ─────────────────────────────────────────────────────
// Checked on the resolved route, not the URL: that also covers other spellings of the
// URL and the internal request WordPress makes for ?_embed=author.
add_filter('rest_pre_dispatch', function ($result, WP_REST_Server $server, WP_REST_Request $request) {
    if (!preg_match('~^/wp/v2/users(?:$|/([^/]*))~i', $request->get_route(), $match) || wps_can_view_users()) {
        return $result;
    }
    // Every account may read and edit its own profile.
    if (is_user_logged_in() && in_array(strtolower($match[1] ?? ''), ['me', (string) get_current_user_id()], true)) {
        return $result;
    }
    return new WP_Error('rest_user_forbidden', __('Authentication required.', 'wp-starter'), ['status' => rest_authorization_required_code()]);
}, 10, 3);

// ── oEmbed ───────────────────────────────────────────────────────────────────
add_filter('oembed_response_data', function (array $data): array {
    unset($data['author_url'], $data['author_name']);
    return $data;
}, 20);

// ── Names, links and classes in public output ────────────────────────────────

/** wp-admin and the editor keep the real values for people who work with them. */
function wps_is_user_data_context(): bool {
    return (is_admin() || wp_is_serving_rest_request()) && wps_can_view_users();
}

/**
 * The name to print for a user: the site name when $name is their login or author slug.
 *
 * @param mixed $name    Name WordPress is about to print.
 * @param mixed $user_id User it belongs to, 0 for none.
 * @return mixed
 */
function wps_public_user_name($name, $user_id) {
    $user = (int) $user_id > 0 ? get_userdata((int) $user_id) : false;
    if (!$user || !is_string($name) || wps_is_user_data_context()) {
        return $name;
    }
    $same = strcasecmp($name, $user->user_login) === 0 || strcasecmp($name, $user->user_nicename) === 0;
    return $same ? (string) get_bloginfo('name') : $name;
}

// Feeds, bylines and the core author blocks.
add_filter('the_author', fn($name) => wps_public_user_name($name, $GLOBALS['authordata']->ID ?? 0));
add_filter('the_modified_author', fn($name) => wps_public_user_name($name, get_post_meta((int) get_the_ID(), '_edit_last', true)));
add_filter('get_the_author_display_name', 'wps_public_user_name', 10, 2);
add_filter('get_the_author_nickname', 'wps_public_user_name', 10, 2);

// Comments by registered users, in templates, comment feeds and REST.
add_filter('get_comment_author', fn($name, $id, $comment) => wps_public_user_name($name, $comment->user_id ?? 0), 10, 3);
add_filter('rest_prepare_comment', function (WP_REST_Response $response, WP_Comment $comment): WP_REST_Response {
    $data = $response->get_data();
    if (is_array($data) && isset($data['author_name'])) {
        $data['author_name'] = wps_public_user_name($data['author_name'], $comment->user_id);
        $response->set_data($data);
    }
    return $response;
}, 10, 2);

// Author pages redirect to the homepage, so link there directly.
add_filter('author_link', fn(string $link): string => wps_is_user_data_context() ? $link : home_url('/'));

add_filter('comment_class', fn(array $classes): array => array_values((array) preg_grep('/^comment-author-/', $classes, PREG_GREP_INVERT)), 20);
