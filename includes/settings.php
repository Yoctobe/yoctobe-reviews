<?php
/**
 * Settings → Reviews: Google keys and one embed code per product and platform.
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const SETTINGS_PAGE = 'yoctobe-reviews';

add_action('admin_menu', static function (): void {
    add_options_page('Reviews', 'Reviews', 'manage_options', SETTINGS_PAGE, __NAMESPACE__ . '\\render_settings_page');
});

add_action('admin_init', static function (): void {
    register_setting(SETTINGS_PAGE, OPTION, [
        'type'              => 'array',
        'default'           => [],
        'sanitize_callback' => __NAMESPACE__ . '\\sanitize_embeds',
    ]);
    register_setting(SETTINGS_PAGE, GOOGLE_OPTION, [
        'type'              => 'array',
        'default'           => [],
        'sanitize_callback' => __NAMESPACE__ . '\\sanitize_google',
    ]);
    register_setting(SETTINGS_PAGE, LISTINGS_OPTION, [
        'type'              => 'array',
        'default'           => [],
        'sanitize_callback' => __NAMESPACE__ . '\\sanitize_listings',
    ]);
});

add_filter('plugin_action_links_' . plugin_basename(PLUGIN_FILE), static function (array $links): array {
    $url = admin_url('options-general.php?page=' . SETTINGS_PAGE);

    return ['settings' => sprintf('<a href="%s">Settings</a>', esc_url($url))] + $links;
});

foreach (['add_option_', 'update_option_', 'delete_option_'] as $event) {
    add_action($event . OPTION, __NAMESPACE__ . '\\purge_page_cache');
    add_action($event . GOOGLE_OPTION, __NAMESPACE__ . '\\purge_page_cache');
    add_action($event . LISTINGS_OPTION, __NAMESPACE__ . '\\purge_page_cache');
}

function purge_page_cache(): void
{
    do_action('litespeed_purge_all');

    if (function_exists('wp_cache_clear_cache')) {
        wp_cache_clear_cache();
    }
}

/** Keeps known products and platforms only. Scripts require the unfiltered_html capability. */
function sanitize_embeds(mixed $input): array
{
    $input = is_array($input) ? $input : [];
    $clean = [];

    foreach ([...array_keys(PRODUCTS), COMPANY] as $product) {
        foreach (owner_platforms($product) as $platform) {
            $code = $input[$product][$platform] ?? '';
            $code = is_string($code) ? trim($code) : '';

            if ($code !== '') {
                $clean[$product][$platform] = current_user_can('unfiltered_html') ? $code : wp_kses_post($code);
            }
        }
    }

    return $clean;
}

function render_settings_page(): void
{
    ?>
    <div class="wrap">
        <h1>Reviews</h1>
        <p>For each platform, enter the rating, review count and listing link, or paste its embed code. Update the numbers when new reviews arrive. The same widget, <code>[yoctobe_reviews]</code>, shows everything entered here.</p>
        <p>
            <strong>Capterra, GetApp, Software Advice:</strong> vendor account → Reviews → Badges → Copy Embed Code.<br>
            <strong>G2:</strong> my.G2 → Content Studio → Badges or Marketing Assets.<br>
            <strong>Clutch:</strong> vendor dashboard → Marketing Collateral → Widgets.<br>
            <strong>Trustpilot:</strong> type the score from your Trustpilot page.
        </p>

        <form method="post" action="options.php">
            <?php settings_fields(SETTINGS_PAGE); ?>
            <?php render_google_fields(); ?>
            <?php render_embed_fields(COMPANY, 'Yoctobe (company)'); ?>
            <?php foreach (PRODUCTS as $product => $name) : ?>
                <?php render_embed_fields($product, $name); ?>
            <?php endforeach; ?>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

function render_google_fields(): void
{
    $settings = google_settings();
    $fields   = ['api_key' => 'API key', 'place_id' => 'Place ID'];
    ?>
    <h2 class="title">Google reviews (company)</h2>
    <p>
        Enable <strong>Maps JavaScript API</strong> and <strong>Places API (New)</strong> in Google Cloud.
        The key is visible to visitors: restrict it to this website and those two APIs, and set a daily quota.
        <a href="https://developers.google.com/maps/documentation/places/web-service/place-id" target="_blank" rel="noopener">Find the Place ID</a>.
    </p>
    <p>Type Google's score under Yoctobe (company). Review text loads from Google when a visitor clicks the score.</p>
    <table class="form-table" role="presentation">
        <?php foreach ($fields as $field => $label) : ?>
            <tr>
                <th scope="row"><label for="yoctobe-reviews-google-<?php echo esc_attr($field); ?>"><?php echo esc_html($label); ?></label></th>
                <td>
                    <input
                        type="text"
                        id="yoctobe-reviews-google-<?php echo esc_attr($field); ?>"
                        name="<?php echo esc_attr(GOOGLE_OPTION . "[$field]"); ?>"
                        value="<?php echo esc_attr($settings[$field]); ?>"
                        class="regular-text code"
                        autocomplete="off"
                        spellcheck="false"
                    >
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    <?php
}

function render_embed_fields(string $product, string $name): void
{
    $embeds = product_embeds($product);
    ?>
    <h2 class="title"><?php echo esc_html($name); ?></h2>
    <table class="form-table" role="presentation">
        <?php foreach (owner_platforms($product) as $platform) : ?>
            <?php $label = PLATFORMS[$platform]; ?>
            <?php $id = "yoctobe-reviews-$product-$platform"; ?>
            <tr>
                <th scope="row"><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label></th>
                <td>
                    <?php render_listing_fields($product, $platform); ?>
                    <?php if ($platform !== GOOGLE) : ?>
                    <textarea
                        id="<?php echo esc_attr($id); ?>"
                        name="<?php echo esc_attr(OPTION . "[$product][$platform]"); ?>"
                        class="large-text code"
                        rows="3"
                        aria-label="<?php echo esc_attr("$label embed code"); ?>"
                        placeholder="Embed code"
                        spellcheck="false"
                    ><?php echo esc_textarea($embeds[$platform] ?? ''); ?></textarea>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    <?php
}

function render_listing_fields(string $owner, string $platform): void
{
    $values = listing($owner, $platform);
    $fields = [
        'rating' => ['Rating', 'type="number" step="0.1" min="0" max="5" class="small-text"'],
        'count'  => ['Reviews', 'type="number" min="0" class="small-text"'],
        'url'    => ['Link', 'type="url" class="regular-text code"'],
    ];
    ?>
    <p>
        <?php foreach (LISTING_FIELDS as $field) : ?>
            <?php [$label, $attributes] = $fields[$field]; ?>
            <label>
                <?php echo esc_html($label); ?>
                <input <?php echo $attributes; ?> name="<?php echo esc_attr(LISTINGS_OPTION . "[$owner][$platform][$field]"); ?>" value="<?php echo esc_attr((string) ($values[$field] ?? '')); ?>">
            </label>
        <?php endforeach; ?>
    </p>
    <?php
}
