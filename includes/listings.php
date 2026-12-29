<?php
/**
 * Rating, review count and link of each directory listing. Their embed codes do not expose these numbers,
 * so they are kept here: typed on the site that holds them, or read from that site (see refresh.php).
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const LISTINGS_OPTION = 'yoctobe_reviews_listings';

const LISTING_FIELDS = ['rating', 'count', 'url'];

function listing(string $owner, string $platform): array
{
    $saved = get_option(LISTINGS_OPTION, []);

    return is_array($saved) ? ($saved[$owner][$platform] ?? []) : [];
}

function sanitize_listings(mixed $input): array
{
    // A site that reads its numbers from another site has no fields for them: saving its settings keeps them.
    if (!is_array($input) && source_url() !== '') {
        $saved = get_option(LISTINGS_OPTION, []);

        return is_array($saved) ? $saved : [];
    }

    $input = is_array($input) ? $input : [];
    $clean = [];

    foreach ([...array_keys(PRODUCTS), COMPANY] as $owner) {
        foreach (owner_platforms($owner) as $platform) {
            foreach (LISTING_FIELDS as $field) {
                $value = $input[$owner][$platform][$field] ?? '';
                $value = is_scalar($value) ? trim((string) $value) : '';
                $value = match ($field) {
                    'rating' => min(5.0, max(0.0, (float) str_replace(',', '.', $value))),
                    'count'  => max(0, (int) $value),
                    'url'    => esc_url_raw($value, ['https']),
                };

                if ($value) {
                    $clean[$owner][$platform][$field] = $value;
                }
            }
        }
    }

    return $clean;
}
