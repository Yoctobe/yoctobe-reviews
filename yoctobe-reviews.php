<?php
/**
 * Plugin Name:       Yoctobe Reviews
 * Description:       Every Google, Trustpilot, Clutch, G2, Capterra, GetApp and Software Advice review of Yoctobe, Promed HIS and Prolab LIS in one display, in English and French.
 * Version:           2.2.1
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Yoctobe
 * Author URI:        https://yoctobe.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Yoctobe\Reviews;

defined('ABSPATH') || exit;

const VERSION     = '2.2.1';
const OPTION      = 'yoctobe_reviews_embeds';
const PLUGIN_FILE = __FILE__;

require __DIR__ . '/includes/catalog.php';
require __DIR__ . '/includes/google.php';
require __DIR__ . '/includes/quotes.php';
require __DIR__ . '/includes/listings.php';
require __DIR__ . '/includes/settings.php';
require __DIR__ . '/includes/shortcode.php';
