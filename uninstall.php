<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 * Removes the plugin's settings. FAQs and FAQ categories are content and are kept.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('faqzin_custom_css');
delete_option('faqzin_headless');
