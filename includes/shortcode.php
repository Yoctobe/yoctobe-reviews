<?php
/**
 * [yoctobe_reviews lang="en|fr" compact="1" show_count="1"]
 * The same widget on every site: a score per source, details on click.
 *
 * compact is the proof line used above a booking calendar: the same live scores,
 * without the heading, the panels, the "others" toggle or the links. Nothing there
 * opens, because anything that expands would push the calendar off the first screen,
 * which is the only reason this variant exists. The Google score still refreshes.
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const SHORTCODE     = 'yoctobe_reviews';
const SCORES_AT_TOP = 3;

add_action('init', static function (): void {
    wp_register_style(SHORTCODE, plugins_url('assets/reviews.css', PLUGIN_FILE), [], VERSION);
    add_shortcode(SHORTCODE, __NAMESPACE__ . '\\render_shortcode');
});

function render_shortcode(array|string $attributes): string
{
    $attributes = shortcode_atts(['lang' => '', 'compact' => '', 'show_count' => '', 'display-count' => ''], $attributes, SHORTCODE);
    $sources    = collect_sources();

    if (!$sources) {
        return '';
    }

    wp_enqueue_style(SHORTCODE);
    wp_enqueue_script(SCRIPT);

    return render_section(
        $sources,
        resolve_language($attributes['lang']),
        filter_var($attributes['compact'], FILTER_VALIDATE_BOOLEAN),
        filter_var($attributes['show_count'] ?: $attributes['display-count'], FILTER_VALIDATE_BOOLEAN)
    );
}

/**
 * [platform => [rating, count, url, listings, quotes, embeds]] for every source with something to show,
 * in display order. A product platform adds up both products.
 */
function collect_sources(): array
{
    $quotes  = product_quotes();
    $sources = [];

    foreach (array_keys(PLATFORMS) as $platform) {
        $owners   = in_array($platform, COMPANY_PLATFORMS, true) ? [COMPANY] : array_keys(PRODUCTS);
        $listings = array_filter(array_combine($owners, array_map(static fn (string $owner): array => listing($owner, $platform), $owners)));
        [$rating, $count] = source_score($listings);

        $source = [
            'rating'   => $rating,
            'count'    => $count,
            'url'      => current(array_column($listings, 'url')) ?: '',
            'listings' => $listings,
            'quotes'   => $quotes[$platform] ?? [],
            'embeds'   => array_filter(array_map(static fn (string $owner): string => product_embeds($owner)[$platform] ?? '', $owners)),
        ];

        $company_link = $owners === [COMPANY] && $source['url'];
        $google       = $platform === GOOGLE && google_is_configured();

        if ($count || $company_link || $google || $source['quotes'] || $source['embeds']) {
            $sources[$platform] = $source;
        }
    }

    return $sources;
}

/** Review count, and average rating weighted by it, across the listings of one source. */
function source_score(array $listings): array
{
    $rated  = array_filter($listings, static fn (array $listing): bool => isset($listing['rating'], $listing['count']));
    $count  = array_sum(array_column($rated, 'count'));
    $rating = $count ? array_sum(array_map(static fn (array $listing): float => $listing['rating'] * $listing['count'], $rated)) / $count : 0;

    return [$rating, $count];
}

function section_title(array $sources, array $copy): string
{
    $company  = array_intersect(array_keys($sources), COMPANY_PLATFORMS);
    $products = array_diff(array_keys($sources), COMPANY_PLATFORMS);

    return match (true) {
        !$products => $copy['title_company'],
        !$company  => $copy['title_group'],
        default    => $copy['title_mixed'],
    };
}

function render_section(array $sources, string $language, bool $compact = false, bool $show_count = false): string
{
    $copy   = COPY[$language];
    $id     = wp_unique_id('yoctobe-reviews-');
    $google = isset($sources[GOOGLE]) && google_is_configured() ? google_config() : null;
    $config = ['language' => $language, 'text' => $copy['ui'], 'google' => $google, 'showCount' => $show_count];
    // The full widget keeps the extra scores behind its "others" button. The compact line
    // has no button, so showing them all would make it taller than the block it replaces:
    // it keeps the first few and drops the rest.
    $shown = $compact ? array_slice($sources, 0, SCORES_AT_TOP, true) : $sources;

    ob_start();
    ?>
    <section class="yoctobe-reviews<?php echo $compact ? ' yoctobe-reviews--compact' : ''; ?>" lang="<?php echo esc_attr($language); ?>" <?php echo $compact ? 'aria-label="' . esc_attr(section_title($sources, $copy)) . '"' : 'aria-labelledby="' . esc_attr($id) . '"'; ?> data-config="<?php echo esc_attr((string) wp_json_encode($config)); ?>">
        <?php if (!$compact) : ?>
            <h2 class="yoctobe-reviews__title" id="<?php echo esc_attr($id); ?>"><?php echo esc_html(section_title($sources, $copy)); ?></h2>
        <?php endif; ?>
        <div class="yoctobe-reviews__scores">
            <?php foreach (array_keys($shown) as $position => $platform) : ?>
                <?php echo render_score($platform, $shown[$platform], $copy, "$id-$platform", !$compact && $position >= SCORES_AT_TOP, $compact, $show_count); // Escaped in render_score(). ?>
            <?php endforeach; ?>
        </div>
        <?php if (!$compact && count($sources) > SCORES_AT_TOP) : ?>
            <p class="yoctobe-reviews__toggle">
                <button type="button" class="btn btn-style-bordered btn-style-round btn-size-small btn-color-primary yoctobe-reviews__others" aria-expanded="false"><?php echo esc_html($copy['ui']['others']); ?></button>
            </p>
        <?php endif; ?>
        <?php foreach (($compact ? [] : $sources) as $platform => $source) : ?>
            <?php if (opens_panel($platform, $source)) : ?>
                <?php echo render_panel($platform, $source, $copy, "$id-$platform", $show_count); // Escaped in render_panel(). ?>
            <?php endif; ?>
            <?php foreach ($source['embeds'] as $embed) : ?>
                <div class="yoctobe-reviews__embed" data-platform="<?php echo esc_attr($platform); ?>"><?php echo $embed; // Sanitised on save, see sanitize_embeds(). ?></div>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <?php if ($google && !$compact) : ?>
            <p class="yoctobe-reviews__links">
                <a href="<?php echo esc_url(google_url('reviews')); ?>" target="_blank" rel="noopener"><?php echo esc_html($copy['ui']['all']); ?></a>
                <a href="<?php echo esc_url(google_url('writereview')); ?>" target="_blank" rel="noopener"><?php echo esc_html($copy['write']); ?></a>
            </p>
        <?php endif; ?>
    </section>
    <?php

    return (string) ob_get_clean();
}

/** Google opens its reviews, a product platform its breakdown; company directories are plain links. */
function opens_panel(string $platform, array $source): bool
{
    if ($platform === GOOGLE) {
        return google_is_configured();
    }

    return !in_array($platform, COMPANY_PLATFORMS, true) && ($source['count'] || $source['quotes']);
}

function render_score(string $platform, array $source, array $copy, string $panel, bool $extra, bool $compact = false, bool $show_count = false): string
{
    if ($platform === 'trustpilot' && $source['count']) {
        return render_trustpilot($source, $copy, $extra, $show_count);
    }

    [$tag, $attributes] = match (true) {
        !$compact && opens_panel($platform, $source) => ['button', sprintf(' type="button" aria-expanded="false" aria-controls="%s"', esc_attr($panel))],
        (bool) $source['url']           => ['a', sprintf(' href="%s" target="_blank" rel="noopener"', esc_url($source['url']))],
        default                         => ['span', ''],
    };
    $label = $platform === GOOGLE ? $copy['ui']['google'] : PLATFORMS[$platform];

    ob_start();
    ?>
    <<?php echo $tag . $attributes; ?> class="yoctobe-reviews__score-card" data-platform="<?php echo esc_attr($platform); ?>"<?php echo $extra ? ' data-extra hidden' : ''; ?>>
        <img class="yoctobe-reviews__icon" src="<?php echo esc_url(platform_icon_url($platform)); ?>" alt="" width="28" height="28">
        <?php if ($source['count']) : ?>
            <strong class="yoctobe-reviews__score"><?php echo esc_html(number_format($source['rating'], 1, $copy['decimal'])); ?></strong>
            <span class="yoctobe-reviews__detail">
                <span class="yoctobe-reviews__stars" aria-hidden="true" style="--yr-score: <?php echo (int) round($source['rating'] * 20); ?>%">★★★★★</span>
                <span class="yoctobe-reviews__label"><?php echo esc_html(count_label($platform, $source['count'], $copy, $show_count)); ?></span>
            </span>
        <?php else : ?>
            <span class="yoctobe-reviews__name"><?php echo esc_html($label); ?></span>
        <?php endif; ?>
    </<?php echo $tag; ?>>
    <?php

    return (string) ob_get_clean();
}

/** Trustpilot's own layout: logo, its star boxes and the TrustScore, with no card around them. */
function render_trustpilot(array $source, array $copy, bool $extra, bool $show_count = false): string
{
    $stars = max(1, round($source['rating'] * 2) / 2); // Trustpilot draws 1 to 5 stars, in halves.
    $asset = static fn (string $file): string => plugins_url("assets/trustpilot/$file.svg", PLUGIN_FILE);
    $count = sprintf($copy['ui'][$source['count'] === 1 ? 'countOne' : 'count'], $source['count']);

    return sprintf(
        '<a class="yoctobe-reviews__trustpilot" data-platform="trustpilot" href="%1$s" target="_blank" rel="noopener"%2$s>'
        // Trustpilot's wordmark is near-black. On a dark page it disappears, so their white
        // variant is shipped too and the stylesheet shows whichever the page needs.
        . '<img class="yoctobe-reviews__tp-logo" src="%3$s" alt="Trustpilot" width="98" height="24">'
        . '<img class="yoctobe-reviews__tp-logo yoctobe-reviews__tp-logo--light" src="%8$s" alt="" aria-hidden="true" width="98" height="24">'
        . '<img class="yoctobe-reviews__tp-stars" src="%4$s" alt="%5$s" width="128" height="24">'
        . '<span class="yoctobe-reviews__label">TrustScore <strong>%6$s</strong>%7$s</span></a>',
        esc_url($source['url']),
        $extra ? ' data-extra hidden' : '',
        esc_url($asset('logo')),
        esc_url($asset("stars-$stars")),
        esc_attr(sprintf($copy['ui']['stars'], number_format($stars, $stars === floor($stars) ? 0 : 1, $copy['decimal']))),
        esc_html(number_format($source['rating'], 1, $copy['decimal'])),
        $show_count ? ' | ' . esc_html($count) : '',
        esc_url($asset('logo-white'))
    );
}

function count_label(string $platform, int $count, array $copy, bool $show_count = false): string
{
    if (!$show_count) {
        return $platform === GOOGLE ? $copy['ui']['google'] : PLATFORMS[$platform];
    }

    $key = ($platform === GOOGLE ? 'googleCount' : 'count') . ($count === 1 ? 'One' : '');

    return sprintf($copy['ui'][$key], $count) . ($platform === GOOGLE ? '' : ' · ' . PLATFORMS[$platform]);
}

/** Hidden until its score is clicked. assets/reviews.js fills the Google cards then. */
function render_panel(string $platform, array $source, array $copy, string $id, bool $show_count = false): string
{
    ob_start();
    ?>
    <div class="yoctobe-reviews__panel" id="<?php echo esc_attr($id); ?>" data-platform="<?php echo esc_attr($platform); ?>" hidden>
        <?php if ($platform === GOOGLE) : ?>
            <ul class="yoctobe-reviews__cards"></ul>
            <p class="yoctobe-reviews__notice" hidden></p>
        <?php else : ?>
            <ul class="yoctobe-reviews__breakdown">
                <?php foreach (PRODUCTS as $product => $name) : ?>
                    <?php $listing = $source['listings'][$product] ?? []; ?>
                    <?php [$rating, $count] = source_score([$listing]); ?>
                    <li>
                        <strong><?php echo esc_html($name); ?></strong>
                        <?php if ($count) : ?>
                            <span class="yoctobe-reviews__stars" aria-hidden="true" style="--yr-score: <?php echo (int) round($rating * 20); ?>%">★★★★★</span>
                            <span><?php echo esc_html(number_format($rating, 1, $copy['decimal']) . ($show_count ? ' · ' . sprintf($copy['ui'][$count === 1 ? 'countOne' : 'count'], $count) : '')); ?></span>
                        <?php else : ?>
                            <span><?php echo esc_html($copy['ui']['none']); ?></span>
                        <?php endif; ?>
                        <?php if (isset($listing['url'])) : ?>
                            <a href="<?php echo esc_url($listing['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html(sprintf($copy['ui']['view'], PLATFORMS[$platform])); ?></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($source['quotes']) : ?>
                <ul class="yoctobe-reviews__cards"><?php echo render_quotes($source['quotes'], $copy); // Escaped in render_quotes(). ?></ul>
                <p class="yoctobe-reviews__notice"><?php echo esc_html($copy['disclaimer']); ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php

    return (string) ob_get_clean();
}
