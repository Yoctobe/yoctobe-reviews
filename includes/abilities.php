<?php
/**
 * Abilities (WordPress 6.9 and later): a connected assistant can read the numbers and change them on the source,
 * through the same checks as the settings page. Only users who can manage options may run them.
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const ABILITY_CATEGORY = 'yoctobe-reviews';

add_action('wp_abilities_api_categories_init', static function (): void {
    wp_register_ability_category(ABILITY_CATEGORY, [
        'label'       => 'Yoctobe Reviews',
        'description' => 'Ratings and review counts shown by the reviews widget.',
    ]);
});

add_action('wp_abilities_api_init', static function (): void {
    $can  = static fn (): bool => current_user_can('manage_options');
    $meta = static fn (bool $readonly): array => [
        'public'       => true,
        'show_in_rest' => true,
        'mcp'          => ['public' => true],
        'annotations'  => ['readonly' => $readonly, 'destructive' => false, 'idempotent' => true],
    ];

    wp_register_ability('yoctobe-reviews/get-listings', [
        'label'               => 'Get review ratings and counts',
        'description'         => 'Returns the rating, review count and link saved for each platform, for the company (trustpilot, google, clutch) and for each product, promed and prolab (g2, capterra, getapp, software-advice). Also says whether this site holds the numbers or reads them from another site, and what the last refresh did. Changes nothing.',
        'category'            => ABILITY_CATEGORY,
        'input_schema'        => ['type' => 'object', 'properties' => [], 'additionalProperties' => false, 'default' => []],
        'output_schema'       => ['type' => 'object'],
        'execute_callback'    => __NAMESPACE__ . '\\ability_state',
        'permission_callback' => $can,
        'meta'                => $meta(true),
    ]);

    wp_register_ability('yoctobe-reviews/update-listings', [
        'label'               => 'Update review ratings and counts',
        'description'         => 'Changes the rating (0 to 5), review count and link of platforms, then clears the page cache. Give only what changes in "listings", as {owner: {platform: {rating, count, url}}}; owner is company, promed or prolab; everything else is kept. A count of 0 hides the score of that listing. Works only on the site that holds the numbers: the other sites read them from it within twelve hours, or at once with "refresh": true on those sites. "source" sets which site this one reads from ("" makes this site hold the numbers) and "pages" switches the reading of listing pages; both are applied before the listings. "refresh": true alone reads the numbers again (the listing pages on the source, the source on the other sites). Call get-listings first.',
        'category'            => ABILITY_CATEGORY,
        'input_schema'        => [
            'type'                 => 'object',
            'properties'           => [
                'listings' => ['type' => 'object', 'description' => 'Only the listings to change.', 'additionalProperties' => true],
                'source'   => ['type' => 'string', 'description' => 'Address (https) of the site this one reads its numbers from. An empty string makes this site the one that holds the numbers.'],
                'pages'    => ['type' => 'boolean', 'description' => 'On the site that holds the numbers: read each listing page twice a day.'],
                'refresh'  => ['type' => 'boolean', 'description' => 'Read the numbers again now.'],
            ],
            'additionalProperties' => false,
            'default'              => [],
        ],
        'output_schema'       => ['type' => 'object'],
        'execute_callback'    => __NAMESPACE__ . '\\ability_update',
        'permission_callback' => $can,
        'meta'                => $meta(false),
    ]);
});

function ability_state(): array
{
    $saved  = get_option(LISTINGS_OPTION, []);
    $owners = [];

    foreach ([COMPANY, ...array_keys(PRODUCTS)] as $owner) {
        $owners[$owner] = owner_platforms($owner);
    }

    return [
        'version'      => VERSION,
        'holds'        => source_url() === '',
        'source'       => source_url(),
        'reads_pages'  => (bool) sync_settings()['pages'],
        'listings'     => is_array($saved) ? $saved : [],
        'platforms'    => $owners,
        'last_refresh' => refresh_status(),
    ];
}

function ability_update(mixed $input = []): array|\WP_Error
{
    $input   = rest_sanitize_object($input);
    $given   = rest_sanitize_object($input['listings'] ?? []);
    $ignored = [];
    $changed = false;

    if (is_string($input['source'] ?? null) && trim($input['source']) !== '' && esc_url_raw(trim($input['source']), ['https']) === '') {
        return new \WP_Error('yoctobe_reviews_source', 'The source must be an https address, or an empty string for this site.', ['status' => 400]);
    }

    if (is_string($input['source'] ?? null) || is_bool($input['pages'] ?? null)) {
        $sync = sync_settings();
        update_option(SYNC_OPTION, sanitize_sync([
            'source' => is_string($input['source'] ?? null) ? $input['source'] : $sync['source'],
            'pages'  => (is_bool($input['pages'] ?? null) ? $input['pages'] : $sync['pages']) ? '1' : '',
        ]));
    }

    if ($given && source_url() !== '') {
        return new \WP_Error('yoctobe_reviews_follower', sprintf('This site reads its numbers from %s. Change them there.', source_url()), ['status' => 409]);
    }

    if ($given) {
        $saved = get_option(LISTINGS_OPTION, []);
        $saved = is_array($saved) ? $saved : [];

        foreach ($given as $owner => $platforms) {
            foreach (rest_sanitize_object($platforms) as $platform => $fields) {
                if (!in_array($owner, [COMPANY, ...array_keys(PRODUCTS)], true) || !in_array($platform, owner_platforms($owner), true)) {
                    $ignored[] = "$owner/$platform";
                    continue;
                }

                foreach (rest_sanitize_object($fields) as $field => $value) {
                    if (in_array($field, LISTING_FIELDS, true) && is_scalar($value)) {
                        $saved[$owner][$platform][$field] = $value;
                    } else {
                        $ignored[] = "$owner/$platform/$field";
                    }
                }
            }
        }

        $changed = store_listings($saved);
    }

    if (!empty($input['refresh'])) {
        refresh();
    }

    purge_page_cache();

    return ability_state() + ['changed' => $changed, 'ignored' => $ignored];
}
