<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('yoctobe_reviews_embeds');
delete_option('yoctobe_reviews_google');
delete_option('yoctobe_reviews_listings');
delete_option('yoctobe_reviews_sync');
delete_option('yoctobe_reviews_status');
delete_option('yoctobe_reviews_update_log');
delete_transient('yoctobe_reviews_latest');
wp_clear_scheduled_hook('yoctobe_reviews_refresh');
wp_clear_scheduled_hook('yoctobe_reviews_update_check');
