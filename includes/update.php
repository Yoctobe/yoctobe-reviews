<?php
/**
 * Updates from GitHub. The site reads the version number of the published plugin about once an hour. When it is
 * newer, WordPress's own updater downloads and installs it. Nothing has to be uploaded to the site.
 * This works while the repository is public; with a private one, nothing is found and nothing happens.
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const REPO         = 'yoctobe/yoctobe-reviews';
const UPDATE_HOOK  = 'yoctobe_reviews_update_check';
const VERSION_LINE = '/^ \* Version:\s*(\d+(?:\.\d+){1,3})\s*$/m';

function latest_version(bool $fresh = false): string
{
    $version = $fresh ? false : get_transient('yoctobe_reviews_latest');

    if ($version === false) {
        $response = wp_remote_get('https://raw.githubusercontent.com/' . REPO . '/main/yoctobe-reviews.php', ['timeout' => 10, 'limit_response_size' => 4096]);
        $version  = wp_remote_retrieve_response_code($response) === 200 && preg_match(VERSION_LINE, wp_remote_retrieve_body($response), $match) ? $match[1] : '';
        set_transient('yoctobe_reviews_latest', $version, $version ? 30 * MINUTE_IN_SECONDS : 10 * MINUTE_IN_SECONDS);
    }

    return (string) $version;
}

add_filter('update_plugins_github.com', static function (mixed $update, array $data, string $file): mixed {
    if ($file !== plugin_basename(PLUGIN_FILE)) {
        return $update;
    }

    $version = latest_version();

    return $version ? [
        'slug'         => dirname($file),
        'version'      => $version,
        'url'          => 'https://github.com/' . REPO,
        'package'      => 'https://github.com/' . REPO . '/archive/refs/heads/main.zip',
        'requires'     => '6.4',
        'requires_php' => '8.0',
    ] : $update;
}, 10, 3);

add_filter('auto_update_plugin', static fn (mixed $on, mixed $item): mixed => isset($item->plugin) && $item->plugin === plugin_basename(PLUGIN_FILE) ? true : $on, 10, 2);

/** GitHub names the folder after the branch. Keep the folder this site already uses, and refuse a wrong or older package. */
add_filter('upgrader_source_selection', static function (mixed $source, mixed $remote, mixed $upgrader, mixed $extra = []): mixed {
    global $wp_filesystem;

    if (is_wp_error($source) || empty($extra['plugin']) || $extra['plugin'] !== plugin_basename(PLUGIN_FILE) || !$wp_filesystem) {
        return $source;
    }

    $main = trailingslashit($source) . 'yoctobe-reviews.php';
    $code = $wp_filesystem->exists($main) ? (string) $wp_filesystem->get_contents($main) : '';

    if (!preg_match(VERSION_LINE, $code, $match) || !$wp_filesystem->exists(trailingslashit($source) . 'includes/shortcode.php')) {
        return new \WP_Error('yoctobe_reviews_package', 'The downloaded package is not Yoctobe Reviews.');
    }

    if (version_compare($match[1], VERSION, '<')) {
        return new \WP_Error('yoctobe_reviews_stale', 'The downloaded package is older than the installed version.');
    }

    $wanted = trailingslashit($remote) . dirname($extra['plugin']);

    if (untrailingslashit($source) !== $wanted) {
        if (!$wp_filesystem->move(untrailingslashit($source), $wanted, true)) {
            return new \WP_Error('yoctobe_reviews_folder', 'The package folder could not be renamed.');
        }

        $source = trailingslashit($wanted);
    }

    return $source;
}, 20, 4);

add_action('init', static function (): void {
    if (!wp_next_scheduled(UPDATE_HOOK)) {
        wp_schedule_event(time() + wp_rand(60, 900), 'hourly', UPDATE_HOOK);
    }
});

register_deactivation_hook(PLUGIN_FILE, static function (): void {
    wp_clear_scheduled_hook(UPDATE_HOOK);
});

add_action(UPDATE_HOOK, static function (): void {
    $version = latest_version(true);

    if (!$version || !version_compare($version, VERSION, '>')) {
        return;
    }

    require_once ABSPATH . 'wp-admin/includes/admin.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    delete_site_transient('update_plugins');
    wp_update_plugins();
    $list = get_site_transient('update_plugins');
    $file = plugin_basename(PLUGIN_FILE);

    if (empty($list->response[$file]) || !\WP_Upgrader::create_lock('yoctobe_reviews_update', 10 * MINUTE_IN_SECONDS)) {
        return;
    }

    $done = (new \WP_Automatic_Updater())->update('plugin', $list->response[$file]);
    \WP_Upgrader::release_lock('yoctobe_reviews_update');
    $result = is_wp_error($done) ? $done->get_error_message() : ($done ? 'installed' : 'not installed');
    update_option('yoctobe_reviews_update_log', gmdate('Y-m-d H:i') . ' UTC: ' . VERSION . " to $version: $result", false);
});

/** Address to call right after a release, so the site does not wait for the hourly check. At most one check a minute. */
add_action('rest_api_init', static function (): void {
    register_rest_route(REST_SPACE, '/update', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => static function (): \WP_REST_Response {
            if (!get_transient('yoctobe_reviews_ping')) {
                set_transient('yoctobe_reviews_ping', 1, MINUTE_IN_SECONDS);
                wp_schedule_single_event(time() - 1, UPDATE_HOOK, ['ping']);
                spawn_cron();
            }

            $response = new \WP_REST_Response(['installed' => VERSION, 'last' => (string) get_option('yoctobe_reviews_update_log', '')]);
            $response->header('Cache-Control', 'no-store');
            $response->header('X-LiteSpeed-Cache-Control', 'no-cache');

            return $response;
        },
    ]);
});
