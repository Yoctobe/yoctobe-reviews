<?php
/**
 * Keeping the numbers current without typing them on every site.
 *
 * One site holds the numbers: the source. Every other site reads them from the source twice a day, so a rating
 * is entered once and shows everywhere.
 *
 * On the source, the rating and review count of each listing are read from its public page twice a day:
 * Trustpilot, G2, Capterra, GetApp, Software Advice and Clutch. A platform that refuses the request, or whose
 * page holds no score, keeps the numbers already saved, and the settings page says so. Numbers can also be
 * typed, or set through the update-listings ability (see abilities.php).
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const SYNC_OPTION    = 'yoctobe_reviews_sync';
const STATUS_OPTION  = 'yoctobe_reviews_status';
const REFRESH_HOOK   = 'yoctobe_reviews_refresh';
const REFRESH_ACTION = 'yoctobe_reviews_refresh_now';
const REST_SPACE     = 'yoctobe-reviews/v1';
const DEFAULT_SOURCE = 'https://yoctobe.com';

function site_host(string $url): string
{
    return (string) preg_replace('/^www\./', '', strtolower((string) wp_parse_url($url, PHP_URL_HOST)));
}

/** Hosts a listing link may point to, by platform: only these pages are ever requested. */
const PLATFORM_HOSTS = [
    'trustpilot'      => 'trustpilot.com',
    'g2'              => 'g2.com',
    'capterra'        => 'capterra.com',
    'getapp'          => 'getapp.com',
    'software-advice' => 'softwareadvice.com',
    'clutch'          => 'clutch.co',
];

/**
 * ['source' => address of the site that holds the numbers, or '' when it is this one, 'pages' => bool].
 * Until the settings are saved once, yoctobe.com is the source and every other site reads from it.
 */
function sync_settings(): array
{
    $saved = get_option(SYNC_OPTION);

    if (!is_array($saved)) {
        $saved = ['source' => site_host(home_url()) === site_host(DEFAULT_SOURCE) ? '' : DEFAULT_SOURCE, 'pages' => true];
    }

    return $saved + ['source' => '', 'pages' => false];
}

/** Address of the source, or '' when this site is the source. */
function source_url(): string
{
    return (string) sync_settings()['source'];
}

function sanitize_sync(mixed $input): array
{
    $input  = is_array($input) ? $input : [];
    $source = is_string($input['source'] ?? null) ? untrailingslashit(esc_url_raw(trim($input['source']), ['https'])) : '';

    if ($source !== '' && site_host($source) === site_host(home_url())) {
        $source = '';
    }

    return ['source' => $source, 'pages' => !empty($input['pages'])];
}

/* ---------- The source answers with its numbers ---------- */

add_action('rest_api_init', static function (): void {
    register_rest_route(REST_SPACE, '/listings', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true', // The same numbers are printed on every page that shows the widget.
        'callback'            => static function (): \WP_REST_Response {
            $saved    = get_option(LISTINGS_OPTION, []);
            $response = new \WP_REST_Response(['version' => VERSION, 'listings' => is_array($saved) ? $saved : []]);
            $response->header('Cache-Control', 'no-store');
            $response->header('X-LiteSpeed-Cache-Control', 'no-cache');

            return $response;
        },
    ]);
});

/* ---------- Twice a day, and on request ---------- */

add_action('init', static function (): void {
    if (!wp_next_scheduled(REFRESH_HOOK)) {
        wp_schedule_event(time() + 60, 'twicedaily', REFRESH_HOOK);
    }
});

register_deactivation_hook(PLUGIN_FILE, static function (): void {
    wp_clear_scheduled_hook(REFRESH_HOOK);
});

add_action(REFRESH_HOOK, __NAMESPACE__ . '\\refresh');

foreach (['add_option_', 'update_option_'] as $event) {
    add_action($event . SYNC_OPTION, static function (): void {
        wp_schedule_single_event(time(), REFRESH_HOOK, ['settings']);
    });
}

add_action('admin_post_' . REFRESH_ACTION, static function (): void {
    if (!current_user_can('manage_options')) {
        wp_die('Not allowed.', 403);
    }

    check_admin_referer(REFRESH_ACTION);
    refresh();
    wp_safe_redirect(admin_url('options-general.php?page=' . SETTINGS_PAGE . '&refreshed=1'));
    exit;
});

/**
 * What the last refresh did. On a site that follows another: ['sync' => ['ok', 'at', 'message']].
 * On the source: ['pages' => ['at' => time, 'results' => ['owner/platform' => ['ok', 'message']]]].
 */
function refresh_status(): array
{
    $saved = get_option(STATUS_OPTION, []);

    return is_array($saved) ? $saved : [];
}

/** Reads the numbers again: from the source on a site that follows one, from the listing pages on the source. */
function refresh(): array
{
    if (source_url() !== '') {
        $status = ['sync' => pull_from_source()];
    } elseif (sync_settings()['pages']) {
        $status = ['pages' => refresh_pages()];
    } else {
        $status = [];
    }

    update_option(STATUS_OPTION, $status, false);

    return $status;
}

function outcome(bool $ok, string $message): array
{
    return ['ok' => $ok, 'at' => time(), 'message' => $message];
}

function request(string $url, string $accept): array|\WP_Error
{
    return wp_safe_remote_get($url, [
        'timeout'             => 15,
        'redirection'         => 3,
        'limit_response_size' => 2 * MB_IN_BYTES,
        'user-agent'          => 'Mozilla/5.0 (compatible; YoctobeReviews/' . VERSION . '; +' . home_url('/') . ')',
        'headers'             => ['Accept' => $accept, 'Accept-Language' => 'en-GB,en;q=0.9'],
    ]);
}

/** Stores the listings when they differ from what is saved. Page caches are emptied by the option hooks. */
function store_listings(array $listings): bool
{
    $before = get_option(LISTINGS_OPTION, []);
    $clean  = sanitize_listings($listings);

    if ($clean == $before) { // Loose on purpose: "4.5" and 4.5 are the same number.
        return false;
    }

    update_option(LISTINGS_OPTION, $clean);

    return true;
}

/* ---------- A site that follows the source ---------- */

function pull_from_source(): array
{
    $source   = source_url();
    $response = request($source . '/wp-json/' . REST_SPACE . '/listings', 'application/json');

    if (is_wp_error($response)) {
        return outcome(false, sprintf('%s could not be reached: %s', site_host($source), $response->get_error_message()));
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $data = json_decode((string) wp_remote_retrieve_body($response), true);

    if ($code !== 200 || !is_array($data) || !is_array($data['listings'] ?? null)) {
        return outcome(false, $code === 404
            ? sprintf('%s does not publish its numbers yet. It needs Yoctobe Reviews 3.0 or later.', site_host($source))
            : sprintf('%s answered %d without the numbers. The ones saved here stay.', site_host($source), $code));
    }

    if (!sanitize_listings($data['listings'])) {
        return outcome(false, sprintf('%s has no numbers yet. The ones saved here stay.', site_host($source)));
    }

    return outcome(true, store_listings($data['listings'])
        ? sprintf('New numbers read from %s.', site_host($source))
        : sprintf('Same numbers as %s.', site_host($source)));
}

/* ---------- The listing pages, on the source ---------- */

/** Trustpilot's page data: {"businessUnit":{..."trustScore":3.8,..."numberOfReviews":2 or {"total":2}...}}. */
function parse_trustpilot(string $html): ?array
{
    if (!preg_match('#<script id="__NEXT_DATA__"[^>]*>(.*?)</script>#s', $html, $match)) {
        return null;
    }

    $unit = json_decode($match[1], true)['props']['pageProps']['businessUnit'] ?? null;

    if (!is_array($unit)) {
        return null;
    }

    $count = is_array($unit['numberOfReviews'] ?? null) ? ($unit['numberOfReviews']['total'] ?? null) : ($unit['numberOfReviews'] ?? null);

    return valid_score($unit['trustScore'] ?? null, $count, 5);
}

/** [rating out of 5, review count], or null when the numbers are not a real score. */
function valid_score(mixed $rating, mixed $count, mixed $best): ?array
{
    if (!is_numeric($rating) || !is_numeric($count)) {
        return null;
    }

    $best   = is_numeric($best) && (float) $best > 0 ? (float) $best : 5.0;
    $rating = round((float) $rating * 5 / $best, 1);

    return $rating >= 1 && $rating <= 5 && (int) $count >= 1 ? [$rating, (int) $count] : null;
}

/**
 * The score a page gives to search engines: the "aggregateRating" of its structured data. A page may also rate
 * the alternatives it lists, deeper in the same data, so the one nearest the top is taken.
 */
function parse_structured_rating(string $html): ?array
{
    if (preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#si', $html, $blocks)) {
        $queue = array_filter(array_map(static fn (string $json): mixed => json_decode($json, true), $blocks[1]), 'is_array');

        for ($seen = 0; $queue && $seen < 5000; $seen++) {
            $node = array_shift($queue);
            $rate = $node['aggregateRating'] ?? null;

            if (is_array($rate)) {
                $found = valid_score($rate['ratingValue'] ?? null, $rate['reviewCount'] ?? $rate['ratingCount'] ?? null, $rate['bestRating'] ?? 5);

                if ($found) {
                    return $found;
                }
            }

            foreach ($node as $child) {
                if (is_array($child)) {
                    $queue[] = $child;
                }
            }
        }
    }

    // The same object written outside a structured-data block.
    if (preg_match('/"aggregateRating"\s*:\s*\{[^}]*\}/', $html, $match)
        && preg_match('/"ratingValue"\s*:\s*"?([0-9.]+)/', $match[0], $rating)
        && preg_match('/"(?:reviewCount|ratingCount)"\s*:\s*"?([0-9]+)/', $match[0], $reviews)) {
        return valid_score($rating[1], $reviews[1], preg_match('/"bestRating"\s*:\s*"?([0-9.]+)/', $match[0], $best) ? $best[1] : 5);
    }

    return null;
}

/** One listing page: ['ok' => bool, 'message' => string, 'score' => [rating, count] when found]. */
function read_listing_page(string $platform, string $url): array
{
    $name = PLATFORMS[$platform];
    $host = PLATFORM_HOSTS[$platform] ?? '';

    if ($host === '' || !preg_match('/(^|\.)' . preg_quote($host, '/') . '$/', site_host($url))) {
        return ['ok' => false, 'message' => "The link is not a $name page."];
    }

    $response = request($url, 'text/html');

    if (is_wp_error($response)) {
        return ['ok' => false, 'message' => "$name could not be reached: " . $response->get_error_message()];
    }

    $code = (int) wp_remote_retrieve_response_code($response);

    if ($code !== 200) {
        return ['ok' => false, 'message' => sprintf('%s refused the request (answer %d). The saved numbers stay.', $name, $code)];
    }

    $html  = (string) wp_remote_retrieve_body($response);
    $score = ($platform === 'trustpilot' ? parse_trustpilot($html) : null) ?? parse_structured_rating($html);

    if (!$score) {
        return ['ok' => false, 'message' => "The $name page holds no score: no review yet, or a check for robots. The saved numbers stay."];
    }

    return ['ok' => true, 'message' => sprintf('%s from %d %s', number_format($score[0], 1), $score[1], $score[1] === 1 ? 'review' : 'reviews'), 'score' => $score];
}

/** Every listing that has a link, except Google, which the visitor's browser reads. */
function refresh_pages(): array
{
    if (function_exists('set_time_limit')) {
        @set_time_limit(180); // phpcs:ignore -- up to nine pages, one after the other.
    }

    $saved   = get_option(LISTINGS_OPTION, []);
    $saved   = is_array($saved) ? $saved : [];
    $results = [];

    foreach ([COMPANY, ...array_keys(PRODUCTS)] as $owner) {
        foreach (owner_platforms($owner) as $platform) {
            $url = (string) ($saved[$owner][$platform]['url'] ?? '');

            if ($platform === GOOGLE || $url === '') {
                continue;
            }

            $read = read_listing_page($platform, $url);

            if (isset($read['score'])) {
                [$rating, $count] = $read['score'];
                $before           = $saved[$owner][$platform];
                $saved[$owner][$platform] = ['rating' => $rating, 'count' => $count, 'url' => $url];
                $read['message'] .= ($before['rating'] ?? null) == $rating && ($before['count'] ?? null) == $count ? '.' : ' (new).'; // phpcs:ignore -- "4.5" and 4.5 are the same number.
            }

            $results["$owner/$platform"] = ['ok' => $read['ok'], 'message' => $read['message']];
        }
    }

    store_listings($saved);

    return ['at' => time(), 'results' => $results];
}
