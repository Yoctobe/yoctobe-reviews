<?php
/**
 * Products, review platforms, copy and stored embed codes.
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const PRODUCTS = [
    'promed' => 'Promed HIS',
    'prolab' => 'Prolab LIS',
];

/** In display order; the first three are shown, the rest sit behind "More". */
const PLATFORMS = [
    'trustpilot'      => 'Trustpilot',
    'g2'              => 'G2',
    'google'          => 'Google',
    'capterra'        => 'Capterra',
    'getapp'          => 'GetApp',
    'software-advice' => 'Software Advice',
    'clutch'          => 'Clutch',
];

/** Platforms that rate the company as a whole. All others rate a product. */
const COMPANY           = 'company';
const COMPANY_PLATFORMS = ['trustpilot', 'google', 'clutch'];

const COPY = [
    'en' => [
        'decimal'     => '.',
        'write'       => 'Write a review',
        'title_group' => 'Our software, rated by its users',
        'disclaimer'    => 'The reviews constitute the subjective opinions of individual end users based on their own experiences and do not represent the views of Capterra, Inc., Nubera EBusiness S.L., Software Advice, Inc., or its affiliates.',
        'title_company' => 'Yoctobe, rated by its clients',
        'title_mixed'   => 'Rated by our clients and users',
        'ui'            => [
            'stars'    => '%s out of 5 stars',
            'count'    => '%s reviews',
            'countOne' => '%s review',
            'googleCount'    => '%s Google reviews',
            'googleCountOne' => '%s Google review',
            'source'   => 'View on Google',
            'google'   => 'Google reviews',
            'others'   => 'More',
            'fewer'    => 'Less',
            'none'     => 'No reviews yet',
            'view'     => 'View on %s',
            'unavailable' => 'Google reviews are unavailable right now.',
            'all'      => 'Read our reviews on Google',
            'more'     => 'Read more',
            'less'     => 'Show less',
            'previous' => 'Previous review',
            'next'     => 'Next review',
            'notice'   => 'Sorted by relevance by Google. Google does not verify reviews, but removes fake content it identifies.',
        ],
    ],
    'fr' => [
        'decimal'     => ',',
        'write'       => 'Écrire un avis',
        'title_group' => 'Nos logiciels, notés par leurs utilisateurs',
        'disclaimer'    => 'Les avis expriment l’opinion subjective d’utilisateurs, fondée sur leur propre expérience, et ne représentent pas le point de vue de Capterra, Inc., Nubera EBusiness S.L., Software Advice, Inc. ou de leurs sociétés affiliées.',
        'title_company' => 'Yoctobe, noté par ses clients',
        'title_mixed'   => 'Notés par nos clients et utilisateurs',
        'ui'            => [
            'stars'    => '%s sur 5 étoiles',
            'count'    => '%s avis',
            'countOne' => '%s avis',
            'googleCount'    => '%s avis Google',
            'googleCountOne' => '%s avis Google',
            'source'   => 'Voir sur Google',
            'google'   => 'Avis Google',
            'others'   => 'Voir plus',
            'fewer'    => 'Voir moins',
            'none'     => 'Pas encore d’avis',
            'view'     => 'Voir sur %s',
            'unavailable' => 'Les avis Google sont momentanément indisponibles.',
            'all'      => 'Lire nos avis sur Google',
            'more'     => 'Lire la suite',
            'less'     => 'Réduire',
            'previous' => 'Avis précédent',
            'next'     => 'Avis suivant',
            'notice'   => 'Avis triés par pertinence par Google. Google ne les vérifie pas, mais supprime les faux contenus qu’il détecte.',
        ],
    ],
];

/** Platform keys that can hold an embed code for a product or for the company. */
function owner_platforms(string $owner): array
{
    return $owner === COMPANY
        ? COMPANY_PLATFORMS
        : array_values(array_diff(array_keys(PLATFORMS), COMPANY_PLATFORMS));
}

function platform_icon_url(string $platform): string
{
    return plugins_url("assets/icons/$platform.png", PLUGIN_FILE);
}

/** Embed codes that have been filled in, keyed by platform. */
function product_embeds(string $product): array
{
    $saved = get_option(OPTION, []);

    return array_filter(is_array($saved) ? ($saved[$product] ?? []) : []);
}

/** Explicit language first, then Polylang, then the WordPress locale. */
function resolve_language(string $requested): string
{
    if (isset(COPY[$requested])) {
        return $requested;
    }

    $current = function_exists('pll_current_language') ? pll_current_language() : '';

    return str_starts_with($current ?: determine_locale(), 'fr') ? 'fr' : 'en';
}
