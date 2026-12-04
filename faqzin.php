<?php
/**
 * Plugin Name: FAQzin
 * Plugin URI: https://vizuh.com
 * Description: Professional FAQ Manager with Schema, HTML5 Accordion, Divi & Elementor Ready, and a headless mode for WPGraphQL sites
 * Version: 2.1.2
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Vizuh
 * Author URI: https://vizuh.com
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: faqzin
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

define('FAQZIN_VERSION', '2.1.2');
define('FAQZIN_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('FAQZIN_PLUGIN_URL', plugin_dir_url(__FILE__));

/**
 * Headless mode (FAQs → Settings): FAQs are edited here and shown by another site that reads
 * them over WPGraphQL, so WordPress publishes no FAQ pages, archives or schema of its own.
 */
function faqzin_is_headless() {
    return (bool) apply_filters('faqzin_headless', (bool) get_option('faqzin_headless', false));
}

class FAQzin_Manager {
    private static $instance = null;
    
    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }
    
    private function includes() {
        require_once FAQZIN_PLUGIN_DIR . 'includes/class-cpt.php';
        require_once FAQZIN_PLUGIN_DIR . 'includes/class-fields.php';
        require_once FAQZIN_PLUGIN_DIR . 'includes/class-graphql.php';
        require_once FAQZIN_PLUGIN_DIR . 'includes/class-shortcode.php';
        require_once FAQZIN_PLUGIN_DIR . 'includes/class-settings.php';
        if (defined('WP_CLI') && WP_CLI) {
            require_once FAQZIN_PLUGIN_DIR . 'includes/class-cli.php';
        }
    }
    
    private function init_hooks() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
    }
    
    public function enqueue_assets() {
        global $post;
        // Pages whose content holds the shortcode get the assets in <head>. The shortcode also
        // calls faqzin_enqueue_assets() itself, for widgets and page-builder templates, which
        // WordPress then prints in the footer.
        if (is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'faqzin')) {
            faqzin_enqueue_assets();
        }
    }
}

/**
 * Loads the FAQ list styles, the accordion script and the Custom CSS from Settings, once.
 */
function faqzin_enqueue_assets() {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    wp_enqueue_style('faqzin-styles', FAQZIN_PLUGIN_URL . 'assets/faqzin.css', array(), FAQZIN_VERSION);
    wp_enqueue_script('faqzin-accordion', FAQZIN_PLUGIN_URL . 'assets/faqzin.js', array('jquery'), FAQZIN_VERSION, true);

    $custom_css = get_option('faqzin_custom_css', '');
    if (!empty($custom_css)) {
        wp_add_inline_style('faqzin-styles', wp_strip_all_tags($custom_css));
    }
}

// Initialize plugin
function faqzin_manager() {
    return FAQzin_Manager::instance();
}

faqzin_manager();
