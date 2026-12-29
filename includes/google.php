<?php
/**
 * Google reviews of the company, loaded by the visitor's browser. The server stores nothing from
 * Google; the score typed in by hand shows until Google answers.
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const GOOGLE        = 'google';
const GOOGLE_OPTION = 'yoctobe_reviews_google';
const SCRIPT        = 'yoctobe_reviews';

add_action('init', static function (): void {
    wp_register_script(SCRIPT, plugins_url('assets/reviews.js', PLUGIN_FILE), [], VERSION, ['strategy' => 'defer', 'in_footer' => true]);
});

function google_settings(): array
{
    $saved = get_option(GOOGLE_OPTION, []);

    return (is_array($saved) ? $saved : []) + ['api_key' => '', 'place_id' => ''];
}

function google_is_configured(): bool
{
    $settings = google_settings();

    return $settings['api_key'] !== '' && $settings['place_id'] !== '';
}

function sanitize_google(mixed $input): array
{
    $input = is_array($input) ? $input : [];
    $clean = static fn (string $field): string => is_string($input[$field] ?? null)
        ? (string) preg_replace('/[^A-Za-z0-9_-]/', '', $input[$field])
        : '';

    return ['api_key' => $clean('api_key'), 'place_id' => $clean('place_id')];
}

/** What assets/reviews.js needs to load the rating and reviews. */
function google_config(): array
{
    $settings = google_settings();

    return ['key' => $settings['api_key'], 'placeId' => $settings['place_id']];
}

/** $page is Google's "reviews" or "writereview" screen for the company. */
function google_url(string $page): string
{
    return "https://search.google.com/local/$page?placeid=" . google_settings()['place_id'];
}
