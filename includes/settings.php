<?php
/**
 * Settings → Reviews: where the numbers come from, Google keys, and the numbers and embed code of each listing.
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
    register_setting(SETTINGS_PAGE, SYNC_OPTION, [
        'type'              => 'array',
        'sanitize_callback' => __NAMESPACE__ . '\\sanitize_sync',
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

/** Page caches keep the old numbers in the pages they stored: empty them when the numbers change. */
function purge_page_cache(): void
{
    if (has_action('litespeed_purge_all')) {
        do_action('litespeed_purge_all');
    }

    if (function_exists('wp_cache_clear_cache')) {
        wp_cache_clear_cache();
    }

    if (function_exists('rocket_clean_domain')) {
        rocket_clean_domain();
    }

    if (function_exists('w3tc_flush_all')) {
        w3tc_flush_all();
    }

    if (isset($GLOBALS['wp_fastest_cache']) && method_exists($GLOBALS['wp_fastest_cache'], 'deleteCache')) {
        $GLOBALS['wp_fastest_cache']->deleteCache(true);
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
    $source = source_url();
    ?>
    <div class="wrap">
        <h1>Reviews</h1>
        <?php if (isset($_GET['refreshed'])) : // phpcs:ignore -- a flag, nothing is read from it. ?>
            <div class="notice notice-success is-dismissible"><p>The numbers were read again. See the result under "Keeping the numbers current".</p></div>
        <?php endif; ?>
        <p>The widget <code>[yoctobe_reviews]</code> shows, for each platform, a rating, a review count and a link, or the platform's own embed code.
            The numbers are entered once, on the site that holds them. Every other site reads them from it.</p>
        <p>
            <strong>Trustpilot, G2, Capterra, GetApp, Software Advice, Clutch:</strong> read from each listing's page twice a day, on the site that holds the numbers. Some of them stop robots; the last refresh below says which answered. For those, type the numbers when a review arrives, or paste the embed code.<br>
            <strong>Google:</strong> read from Google in the visitor's browser, and kept there for a day.
        </p>

        <form method="post" action="options.php">
            <?php settings_fields(SETTINGS_PAGE); ?>
            <?php render_sync_fields(); ?>
            <?php render_google_fields(); ?>
            <?php if ($source !== '') : ?>
                <div class="notice notice-info inline"><p>The ratings and review counts below are read from <strong><?php echo esc_html(site_host($source)); ?></strong>. Change them there. Embed codes and the Google key are set here.</p></div>
            <?php endif; ?>
            <?php render_embed_fields(COMPANY, 'Yoctobe (company)'); ?>
            <?php foreach (PRODUCTS as $product => $name) : ?>
                <?php render_embed_fields($product, $name); ?>
            <?php endforeach; ?>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

function render_sync_fields(): void
{
    $settings = sync_settings();
    $status   = refresh_status();
    $names    = [COMPANY => 'Yoctobe'] + PRODUCTS;
    $line     = static function (bool $ok, string $label, string $message): void {
        printf('<p><strong>%s</strong> <span style="color:%s">%s</span></p>', esc_html($label), $ok ? '#008a20' : '#b32d2e', esc_html($message));
    };
    ?>
    <h2 class="title">Keeping the numbers current</h2>
    <table class="form-table" role="presentation">
        <tr>
            <th scope="row"><label for="yoctobe-reviews-source">Read the numbers from</label></th>
            <td>
                <input type="url" id="yoctobe-reviews-source" name="<?php echo esc_attr(SYNC_OPTION . '[source]'); ?>" value="<?php echo esc_attr($settings['source']); ?>" class="regular-text code" placeholder="https://yoctobe.com" spellcheck="false">
                <p class="description">The site that holds the ratings and review counts. Leave empty on that site itself. A site that names another one reads its numbers from it twice a day.</p>
            </td>
        </tr>
        <tr>
            <th scope="row">Listing pages</th>
            <td>
                <label><input type="checkbox" name="<?php echo esc_attr(SYNC_OPTION . '[pages]'); ?>" value="1" <?php checked($settings['pages']); ?>> Read the rating and review count of each listing from its page twice a day</label>
                <p class="description">Used on the site that holds the numbers, for every listing that has a link: Trustpilot, G2, Capterra, GetApp, Software Advice, Clutch. When a platform refuses the request, its saved numbers stay.</p>
            </td>
        </tr>
        <tr>
            <th scope="row">Last refresh</th>
            <td>
                <?php if (isset($status['sync'])) : ?>
                    <?php $line((bool) $status['sync']['ok'], wp_date('j M Y, H:i', (int) $status['sync']['at']) . ':', (string) $status['sync']['message']); ?>
                <?php elseif (isset($status['pages'])) : ?>
                    <p><?php echo esc_html(wp_date('j M Y, H:i', (int) $status['pages']['at'])); ?></p>
                    <?php foreach ((array) $status['pages']['results'] as $key => $result) : ?>
                        <?php [$owner, $platform] = explode('/', (string) $key) + ['', '']; ?>
                        <?php $line((bool) $result['ok'], ($names[$owner] ?? $owner) . ' · ' . (PLATFORMS[$platform] ?? $platform) . ':', (string) $result['message']); ?>
                    <?php endforeach; ?>
                <?php else : ?>
                    <p>Not run yet.</p>
                <?php endif; ?>
                <p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=' . REFRESH_ACTION), REFRESH_ACTION)); ?>">Read the numbers again now</a></p>
            </td>
        </tr>
    </table>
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
    <p>The score typed under Yoctobe (company) shows until Google answers. Review text loads from Google when a visitor clicks the score.</p>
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
    $locked = source_url() !== ''; // Read from another site: shown, not editable, and not sent with the form.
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
                <input <?php echo $attributes; ?> <?php echo $locked ? 'disabled' : 'name="' . esc_attr(LISTINGS_OPTION . "[$owner][$platform][$field]") . '"'; ?> value="<?php echo esc_attr((string) ($values[$field] ?? '')); ?>">
            </label>
        <?php endforeach; ?>
    </p>
    <?php
}
