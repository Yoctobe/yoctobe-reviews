<?php
/**
 * Review quotes added by hand, for the directories that allow quoting without a widget.
 * Their content policy requires a verbatim quote under 12 months old, a link and a disclaimer.
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const QUOTE_TYPE      = 'yoctobe_quote';
const QUOTE_PLATFORMS = ['capterra', 'getapp', 'software-advice'];
const QUOTE_FIELDS    = ['platform', 'product', 'headline', 'quote', 'rating', 'date', 'url'];
const QUOTE_NONCE     = 'yoctobe_quote_nonce';
const QUOTE_MAX_AGE   = '-12 months';

add_action('init', static function (): void {
    register_post_type(QUOTE_TYPE, [
        'labels'       => [
            'name'          => 'Review quotes',
            'singular_name' => 'Review quote',
            'add_new_item'  => 'Add review quote',
            'edit_item'     => 'Edit review quote',
        ],
        'public'       => false,
        'show_ui'      => true,
        'menu_icon'    => 'dashicons-format-quote',
        'supports'     => ['title', 'thumbnail'],
        'register_meta_box_cb' => static function (): void {
            add_meta_box('yoctobe-quote', 'Review', __NAMESPACE__ . '\\render_quote_fields', QUOTE_TYPE, 'normal', 'high');
        },
    ]);
});

add_filter('enter_title_here', static fn (string $text, \WP_Post $post): string => $post->post_type === QUOTE_TYPE ? 'Reviewer name, as published' : $text, 10, 2);

add_action('save_post_' . QUOTE_TYPE, static function (int $id): void {
    if (wp_verify_nonce($_POST[QUOTE_NONCE] ?? '', QUOTE_TYPE) && current_user_can('edit_post', $id)) {
        save_quote_fields($id, wp_unslash($_POST[QUOTE_TYPE] ?? []));
    }
});

add_action('transition_post_status', static function (string $new, string $old, \WP_Post $post): void {
    if ($post->post_type === QUOTE_TYPE) {
        add_action('shutdown', __NAMESPACE__ . '\\purge_page_cache');
    }
}, 10, 3);

function save_quote_fields(int $id, array $input): void
{
    foreach (QUOTE_FIELDS as $field) {
        $value = is_string($input[$field] ?? null) ? $input[$field] : '';
        $value = match ($field) {
            'quote'  => sanitize_textarea_field($value),
            'url'    => esc_url_raw($value, ['https']),
            'rating' => (string) min(5, max(1, (int) $value)),
            default  => sanitize_text_field($value),
        };

        update_post_meta($id, "_$field", wp_slash($value));
    }
}

/** A quote is shown only while it meets the directory's rules. */
function quote_is_publishable(array $quote): bool
{
    $date = strtotime($quote['date']);

    return in_array($quote['platform'], QUOTE_PLATFORMS, true)
        && $quote['quote'] !== ''
        && $quote['url'] !== ''
        && $date !== false
        && $date > strtotime(QUOTE_MAX_AGE)
        && $date <= time();
}

/** Publishable quotes, grouped by platform. */
function product_quotes(): array
{
    $grouped = [];

    foreach (get_posts(['post_type' => QUOTE_TYPE, 'posts_per_page' => 50]) as $post) {
        $quote = ['name' => $post->post_title, 'photo' => (string) get_the_post_thumbnail_url($post, 'thumbnail')];

        foreach (QUOTE_FIELDS as $field) {
            $quote[$field] = (string) get_post_meta($post->ID, "_$field", true);
        }

        if (isset(PRODUCTS[$quote['product']]) && quote_is_publishable($quote)) {
            $grouped[$quote['platform']][] = $quote;
        }
    }

    return $grouped;
}

/** Carousel cards, one per quote. */
function render_quotes(array $quotes, array $copy): string
{
    ob_start();
    ?>
    <?php foreach ($quotes as $quote) : ?>
        <li class="yoctobe-reviews__card">
            <div class="yoctobe-reviews__author">
                <?php if ($quote['photo'] !== '') : ?>
                    <img class="yoctobe-reviews__avatar" src="<?php echo esc_url($quote['photo']); ?>" alt="" width="44" height="44" loading="lazy">
                <?php else : ?>
                    <span class="yoctobe-reviews__avatar" aria-hidden="true"><?php echo esc_html(mb_substr($quote['name'], 0, 1)); ?></span>
                <?php endif; ?>
                <span class="yoctobe-reviews__name"><?php echo esc_html($quote['name']); ?></span>
            </div>
            <span class="yoctobe-reviews__stars" role="img" style="--yr-score: <?php echo (int) $quote['rating'] * 20; ?>%" aria-label="<?php echo esc_attr(sprintf($copy['ui']['stars'], (int) $quote['rating'])); ?>">★★★★★</span>
            <blockquote class="yoctobe-reviews__quote" cite="<?php echo esc_url($quote['url']); ?>"><?php echo esc_html($quote['quote']); ?></blockquote>
            <a class="yoctobe-reviews__source" href="<?php echo esc_url($quote['url']); ?>" target="_blank" rel="noopener">
                <img src="<?php echo esc_url(platform_icon_url($quote['platform'])); ?>" alt="" width="16" height="16" loading="lazy">
                <?php echo esc_html(implode(', ', array_filter([PLATFORMS[$quote['platform']], $quote['headline'], wp_date(get_option('date_format'), strtotime($quote['date']))]))); ?>
            </a>
        </li>
    <?php endforeach; ?>
    <?php

    return (string) ob_get_clean();
}

function render_quote_fields(\WP_Post $post): void
{
    $value = static fn (string $field): string => (string) get_post_meta($post->ID, "_$field", true);
    $selects = [
        'platform' => ['Platform', array_intersect_key(PLATFORMS, array_flip(QUOTE_PLATFORMS))],
        'product'  => ['Product', PRODUCTS],
    ];
    $inputs = [
        'headline' => ['Review title', 'text'],
        'rating'   => ['Stars (1 to 5)', 'number'],
        'date'     => ['Review date', 'date'],
        'url'      => ['Link to the review', 'url'],
    ];

    wp_nonce_field(QUOTE_TYPE, QUOTE_NONCE);
    ?>
    <p>Copy the text word for word. Quotes need a link and a date, and hide automatically after 12 months.
        Add a photo (Featured image) only with the reviewer's permission.</p>
    <?php foreach ($selects as $field => [$label, $options]) : ?>
        <p>
            <label for="yoctobe-quote-<?php echo esc_attr($field); ?>"><strong><?php echo esc_html($label); ?></strong></label><br>
            <select id="yoctobe-quote-<?php echo esc_attr($field); ?>" name="<?php echo esc_attr(QUOTE_TYPE . "[$field]"); ?>">
                <?php foreach ($options as $key => $name) : ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected($value($field), $key); ?>><?php echo esc_html($name); ?></option>
                <?php endforeach; ?>
            </select>
        </p>
    <?php endforeach; ?>
    <p>
        <label for="yoctobe-quote-quote"><strong>Quote</strong></label><br>
        <textarea id="yoctobe-quote-quote" name="<?php echo esc_attr(QUOTE_TYPE . '[quote]'); ?>" class="large-text" rows="5"><?php echo esc_textarea($value('quote')); ?></textarea>
    </p>
    <?php foreach ($inputs as $field => [$label, $type]) : ?>
        <p>
            <label for="yoctobe-quote-<?php echo esc_attr($field); ?>"><strong><?php echo esc_html($label); ?></strong></label><br>
            <input type="<?php echo esc_attr($type); ?>" id="yoctobe-quote-<?php echo esc_attr($field); ?>" name="<?php echo esc_attr(QUOTE_TYPE . "[$field]"); ?>" value="<?php echo esc_attr($value($field) ?: ($field === 'rating' ? '5' : '')); ?>" class="regular-text" <?php echo $field === 'rating' ? 'min="1" max="5"' : ''; ?>>
        </p>
    <?php endforeach;
}
