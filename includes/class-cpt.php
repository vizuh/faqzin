<?php
/**
 * Custom Post Type and Taxonomy Registration
 */

if (!defined('ABSPATH')) {
    exit;
}

class FAQzin_CPT {
    
    /**
     * Screen hook of the Re-Order page, set when the page is added.
     */
    private $reorder_hook = '';
    
    public function __construct() {
        add_action('init', array($this, 'register_post_type'));
        add_action('init', array($this, 'register_taxonomy'));
        add_action('wp_head', array($this, 'add_single_faq_schema'));
        // Headless: query-string FAQ URLs (?post_type=faq&p=…, ?taxonomy=faq_category…) are 404s too.
        add_action('template_redirect', array($this, 'headless_not_found'), 1);
        
        // Remove author/date from single FAQ pages
        add_filter('the_author', array($this, 'remove_author'));
        add_filter('the_date', array($this, 'remove_date'));
        add_filter('get_the_date', array($this, 'remove_date'));
        add_filter('the_time', array($this, 'remove_date'));
        add_filter('get_the_time', array($this, 'remove_date'));
        add_filter('the_modified_date', array($this, 'remove_date'));
        add_filter('get_the_modified_date', array($this, 'remove_date'));
        
        // EXCLUDE FAQ assets from ALL optimizers
        add_filter('psb_css_files_to_exclude', array($this, 'exclude_faq_assets_from_psb'));
        add_filter('psb_js_files_to_exclude', array($this, 'exclude_faq_assets_from_psb'));
        add_filter('autoptimize_filter_css_exclude', array($this, 'exclude_faq_assets_string'));
        add_filter('autoptimize_filter_js_exclude', array($this, 'exclude_faq_assets_string'));
        add_filter('rocket_exclude_css', array($this, 'exclude_faq_assets_array'));
        add_filter('rocket_exclude_js', array($this, 'exclude_faq_assets_array'));
        add_filter('litespeed_optimize_css_exclude', array($this, 'exclude_faq_assets_array'));
        add_filter('litespeed_optimize_js_exclude', array($this, 'exclude_faq_assets_array'));
        
        // Add attributes to CSS/JS tags
        add_filter('style_loader_tag', array($this, 'add_no_optimize_to_css'), 10, 2);
        add_filter('script_loader_tag', array($this, 'add_no_optimize_to_js'), 10, 2);
        
        // Body class and single-page styles (late priority, so they load after the theme's)
        add_filter('body_class', array($this, 'add_faq_body_class'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_single_styles'), 99);
        
        // Add H1 title with inline styles
        add_filter('the_content', array($this, 'add_faq_title_to_content'), 1);
        
        // Add Order column
        add_filter('manage_faq_posts_columns', array($this, 'add_order_column'));
        add_action('manage_faq_posts_custom_column', array($this, 'show_order_column'), 10, 2);
        add_filter('manage_edit-faq_sortable_columns', array($this, 'make_order_column_sortable'));
        add_action('pre_get_posts', array($this, 'order_by_menu_order'));
        
        // Drag & Drop functionality in All FAQs
        add_action('admin_enqueue_scripts', array($this, 'enqueue_drag_drop_scripts'));
        add_action('wp_ajax_faqzin_update_order', array($this, 'ajax_update_order'));
        
        // Add Re-Order submenu page
        add_action('admin_menu', array($this, 'add_reorder_submenu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_reorder_scripts'));
    }
    
    /**
     * Exclude FAQ assets from Page Speed Boost (array)
     */
    public function exclude_faq_assets_from_psb($excluded) {
        if (!is_array($excluded)) {
            $excluded = array();
        }
        $excluded[] = 'faqzin';
        $excluded[] = 'faqzin-styles';
        $excluded[] = 'faqzin-accordion';
        $excluded[] = 'faqzin.css';
        $excluded[] = 'faqzin.js';
        $excluded[] = '/assets/faqzin.css';
        $excluded[] = '/assets/faqzin.js';
        return $excluded;
    }
    
    /**
     * Exclude FAQ assets (string format)
     */
    public function exclude_faq_assets_string($exclude) {
        if (is_array($exclude)) {
            return $this->exclude_faq_assets_from_psb($exclude);
        }
        return $exclude . ', faqzin, faqzin-styles, faqzin-accordion, faqzin.css, faqzin.js';
    }
    
    /**
     * Exclude FAQ assets (array format)
     */
    public function exclude_faq_assets_array($excluded) {
        if (!is_array($excluded)) {
            $excluded = array();
        }
        $excluded[] = 'faqzin';
        $excluded[] = 'faqzin-styles';
        $excluded[] = 'faqzin-accordion';
        $excluded[] = '/faqzin.css';
        $excluded[] = '/faqzin.js';
        return $excluded;
    }
    
    /**
     * Add no-optimize attributes to CSS
     */
    public function add_no_optimize_to_css($html, $handle) {
        if (strpos($handle, 'faqzin') !== false) {
            $html = str_replace('<link ', '<link data-no-optimize="1" data-noptimize="1" data-cfasync="false" ', $html);
        }
        return $html;
    }
    
    /**
     * Add no-optimize attributes to JS
     */
    public function add_no_optimize_to_js($html, $handle) {
        if (strpos($handle, 'faqzin') !== false) {
            $html = str_replace('<script ', '<script data-no-optimize="1" data-noptimize="1" data-cfasync="false" ', $html);
        }
        return $html;
    }
    
    /**
     * Headless mode: no FAQ page, list or category archive on WordPress. The post type stays
     * publicly queryable (WPGraphQL needs it), so the query-string URLs are turned into 404s here.
     */
    public function headless_not_found() {
        if (!faqzin_is_headless()) {
            return;
        }
        if (is_singular('faq') || in_array('faq', (array) get_query_var('post_type'), true) || is_tax('faq_category')) {
            global $wp_query;
            $wp_query->set_404();
            status_header(404);
            nocache_headers();
        }
    }
    
    /**
     * Add FAQ body class
     */
    public function add_faq_body_class($classes) {
        if (is_singular('faq')) {
            $classes[] = 'faqzin-single-page';
        }
        return $classes;
    }
    
    /**
     * Single FAQ page styles: hide the theme's author, date and title (the plugin prints its own).
     */
    public function enqueue_single_styles() {
        if (!is_singular('faq') || faqzin_is_headless()) {
            return;
        }
        wp_enqueue_style('faqzin-single', FAQZIN_PLUGIN_URL . 'assets/faqzin-single.css', array(), FAQZIN_VERSION);
    }
    
    /**
     * Add H1 title with inline styles before content
     */
    public function add_faq_title_to_content($content) {
        if (is_singular('faq') && in_the_loop() && is_main_query()) {
            global $post;
            
            $title = '<h1 class="faqzin-single-title" style="font-size:32px;font-weight:700;line-height:1.3;margin:0 0 30px 0;padding:0;color:#333;">' 
                   . esc_html(get_the_title()) 
                   . '</h1>';
            
            // Wrap content with spacing
            $content = '<div style="padding-top:40px;padding-bottom:60px;">' . $title . $content . '</div>';
            
            return $content;
        }
        return $content;
    }
    
    /**
     * Add Re-Order submenu page
     */
    public function add_reorder_submenu() {
        $this->reorder_hook = add_submenu_page(
            'edit.php?post_type=faq',
            __('Re-Order FAQs', 'faqzin'),
            __('Re-Order', 'faqzin'),
            'edit_posts',
            'faqzin-reorder',
            array($this, 'render_reorder_page')
        );

    }
    
    /**
     * Enqueue scripts for Re-Order page
     */
    public function enqueue_reorder_scripts($hook) {
        if (!$this->reorder_hook || $hook !== $this->reorder_hook) {
            return;
        }
        wp_enqueue_script('jquery-ui-sortable');
        wp_add_inline_script('jquery-ui-sortable', "
        jQuery(document).ready(function($) {
            $('#faqzin-sortable').sortable({
                placeholder: 'faqzin-placeholder',
                cursor: 'move',
                opacity: 0.8,
                tolerance: 'pointer',
                start: function(e, ui) {
                    ui.placeholder.height(ui.item.height());
                },
                stop: function(e, ui) {
                    $('#faqzin-sortable li').each(function(index) {
                        $(this).find('.order-number').text(index);
                    });
                }
            });
            
            $('#faqzin-sortable li').hover(
                function() {
                    $(this).css({
                        'background': '#f6f7f7',
                        'border-color': '#2271b1',
                        'box-shadow': '0 2px 8px rgba(0,0,0,0.1)'
                    });
                },
                function() {
                    if (!$(this).hasClass('ui-sortable-helper')) {
                        $(this).css({
                            'background': '#fff',
                            'border-color': '#ddd',
                            'box-shadow': 'none'
                        });
                    }
                }
            );
        });
        ");
        
        wp_register_style('faqzin-admin', false, array(), FAQZIN_VERSION);
        wp_enqueue_style('faqzin-admin');
        wp_add_inline_style('faqzin-admin', "
        .faqzin-placeholder {
            background: #fff3cd !important;
            border: 2px dashed #ffc107 !important;
            height: 60px !important;
            visibility: visible !important;
            border-radius: 4px;
        }
        #faqzin-sortable li.ui-sortable-helper {
            box-shadow: 0 5px 15px rgba(0,0,0,0.3) !important;
            border-color: #2271b1 !important;
        }
        ");
    }
    
    /**
     * Render Re-Order page with drag & drop
     */
    public function render_reorder_page() {
        if (isset($_POST['faqzin_order_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['faqzin_order_nonce'])), 'faqzin_save_order')) {
            if (isset($_POST['faq_order']) && is_array($_POST['faq_order'])) {
                $order = 0;
                foreach (array_map('absint', wp_unslash($_POST['faq_order'])) as $faq_id) {
                    if ('faq' === get_post_type($faq_id) && current_user_can('edit_post', $faq_id)) {
                        wp_update_post(array(
                            'ID' => $faq_id,
                            'menu_order' => $order
                        ));
                    }
                    $order++;
                }
                echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__('Order saved successfully!', 'faqzin') . '</strong></p></div>';
            }
        }
        
        $faqs = get_posts(array(
            'post_type' => 'faq',
            'posts_per_page' => -1,
            'orderby' => 'menu_order',
            'order' => 'ASC',
        ));
        
        if (empty($faqs)) {
            ?>
            <div class="wrap">
                <h1><?php esc_html_e('Re-Order FAQs', 'faqzin'); ?></h1>
                <div class="notice notice-warning">
                    <p><?php esc_html_e('No FAQs found. Please create some FAQs first.', 'faqzin'); ?></p>
                </div>
            </div>
            <?php
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Re-Order FAQs', 'faqzin'); ?></h1>
            <p style="font-size: 14px; color: #666;">
                <strong><?php esc_html_e('Drag and drop FAQs to reorder them. Click "Save Order" when done.', 'faqzin'); ?></strong>
            </p>
            
            <form method="post" action="" id="faqzin-reorder-form">
                <?php wp_nonce_field('faqzin_save_order', 'faqzin_order_nonce'); ?>
                
                <ul id="faqzin-sortable" style="max-width: 900px; padding: 0; margin: 20px 0;">
                    <?php foreach ($faqs as $index => $faq) : ?>
                        <li data-id="<?php echo esc_attr($faq->ID); ?>" style="padding: 20px; margin: 8px 0; background: #fff; border: 1px solid #ddd; border-radius: 4px; cursor: move; list-style: none; display: flex; align-items: center; transition: all 0.3s;">
                            <input type="hidden" name="faq_order[]" value="<?php echo esc_attr($faq->ID); ?>">
                            <span style="display: inline-block; min-width: 50px; font-weight: bold; color: #2271b1; font-size: 18px;" class="order-number">
                                <?php echo esc_html($index); ?>
                            </span>
                            <span class="dashicons dashicons-menu" style="margin: 0 15px; color: #999; font-size: 24px;"></span>
                            <strong style="font-size: 15px; flex-grow: 1;"><?php echo esc_html($faq->post_title); ?></strong>
                            <?php 
                            $categories = get_the_terms($faq->ID, 'faq_category');
                            if ($categories && !is_wp_error($categories)) {
                                echo '<span style="background: #f0f0f1; padding: 4px 10px; border-radius: 3px; font-size: 12px; color: #666;">';
                                echo esc_html($categories[0]->name);
                                echo '</span>';
                            }
                            ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                
                <p style="margin-top: 30px;">
                    <button type="submit" class="button button-primary button-large" style="padding: 10px 30px;">
                        <span class="dashicons dashicons-yes" style="margin-top: 3px;"></span>
                        <?php esc_html_e('Save Order', 'faqzin'); ?>
                    </button>
                    <a href="<?php echo esc_url(admin_url('edit.php?post_type=faq')); ?>" class="button button-secondary button-large" style="margin-left: 10px; padding: 10px 30px;">
                        <?php esc_html_e('Back to All FAQs', 'faqzin'); ?>
                    </a>
                </p>
            </form>
        </div>

        <?php
    }
    
    /**
     * Enqueue drag & drop scripts for All FAQs page
     */
    public function enqueue_drag_drop_scripts($hook) {
        global $post_type;
        
        if ($hook === 'edit.php' && $post_type === 'faq') {
            wp_enqueue_script('jquery-ui-sortable');
            
            wp_add_inline_script('jquery-ui-sortable', 'var faqzinSort = ' . wp_json_encode(array(
                'nonce'   => wp_create_nonce('faqzin_sort_nonce'),
                'message' => __('Order saved successfully!', 'faqzin'),
            )) . ';');
            wp_add_inline_script('jquery-ui-sortable', "
                jQuery(document).ready(function($) {
                    var fixHelper = function(e, ui) {
                        ui.children().each(function() {
                            $(this).width($(this).width());
                        });
                        return ui;
                    };
                    
                    $('#the-list').sortable({
                        helper: fixHelper,
                        handle: '.column-menu_order',
                        cursor: 'move',
                        axis: 'y',
                        opacity: 0.65,
                        placeholder: 'faqzin-placeholder-list',
                        start: function(e, ui) {
                            ui.placeholder.height(ui.helper.height());
                            ui.placeholder.css('visibility', 'visible');
                        },
                        stop: function(e, ui) {
                            $('#the-list tr').each(function(index) {
                                $(this).find('.column-menu_order strong').text(index);
                            });
                        },
                        update: function(event, ui) {
                            var order = $('#the-list').sortable('serialize');
                            
                            $.ajax({
                                url: ajaxurl,
                                type: 'POST',
                                data: {
                                    action: 'faqzin_update_order',
                                    order: order,
                                    nonce: faqzinSort.nonce
                                },
                                success: function(response) {
                                    if (response.success) {
                                        if ($('.faqzin-notice').length === 0) {
                                            var notice = $('<div class=\"notice notice-success is-dismissible faqzin-notice\"><p><strong></strong></p></div>');
                                            notice.find('strong').text(faqzinSort.message);
                                            $('#wpbody-content .wrap h1').after(notice);
                                            setTimeout(function() {
                                                $('.faqzin-notice').fadeOut();
                                            }, 3000);
                                        }
                                    }
                                }
                            });
                        }
                    });
                    
                    $('#the-list .column-menu_order').css('cursor', 'move');
                });
            ");
            
            wp_add_inline_style('wp-admin', "
                .faqzin-placeholder-list {
                    background: #fff3cd !important;
                    border: 2px dashed #ffc107 !important;
                }
                .column-menu_order {
                    cursor: move !important;
                    background: #f0f0f1;
                    text-align: center;
                    font-weight: bold;
                    width: 60px !important;
                    max-width: 60px !important;
                }
                .column-menu_order:hover {
                    background: #e0e0e1;
                }
                .ui-sortable-helper {
                    background: #fff;
                    opacity: 0.8;
                }
            ");
        }
    }
    
    /**
     * AJAX handler to update order
     */
    public function ajax_update_order() {
        check_ajax_referer('faqzin_sort_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied', 403);
        }
        
        if (!isset($_POST['order'])) {
            wp_send_json_error('Invalid data', 400);
        }
        parse_str(sanitize_text_field(wp_unslash($_POST['order'])), $data);
        
        if (!isset($data['post']) || !is_array($data['post'])) {
            wp_send_json_error('Invalid data', 400);
        }
        
        $order = 0;
        foreach (array_map('absint', $data['post']) as $post_id) {
            // Only FAQs, and only those this user may edit; the position still counts.
            if ('faq' === get_post_type($post_id) && current_user_can('edit_post', $post_id)) {
                wp_update_post(array(
                    'ID' => $post_id,
                    'menu_order' => $order
                ));
            }
            $order++;
        }
        
        wp_send_json_success(array('message' => 'Order updated'));
    }
    
    /**
     * Add Order column
     */
    public function add_order_column($columns) {
        $new_columns = array();
        
        foreach ($columns as $key => $value) {
            if ($key === 'title') {
                $new_columns['menu_order'] = __('☰', 'faqzin');
            }
            $new_columns[$key] = $value;
        }
        
        return $new_columns;
    }
    
    /**
     * Display Order value
     */
    public function show_order_column($column, $post_id) {
        if ($column === 'menu_order') {
            $order = get_post_field('menu_order', $post_id);
            echo '<strong>' . esc_html($order) . '</strong>';
        }
    }
    
    /**
     * Make Order column sortable
     */
    public function make_order_column_sortable($columns) {
        $columns['menu_order'] = 'menu_order';
        return $columns;
    }
    
    /**
     * Order FAQs by menu_order by default
     */
    public function order_by_menu_order($query) {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }
        
        if ($query->get('post_type') === 'faq') {
            if (!$query->get('orderby')) {
                $query->set('orderby', 'menu_order');
                $query->set('order', 'ASC');
            }
        }
    }
    
    /**
     * Remove author from single FAQ pages
     */
    public function remove_author($author) {
        if (is_singular('faq')) {
            return '';
        }
        return $author;
    }
    
    /**
     * Remove date from single FAQ pages
     */
    public function remove_date($date) {
        if (is_singular('faq')) {
            return '';
        }
        return $date;
    }
    
    /**
     * Register FAQ Custom Post Type
     */
    public function register_post_type() {
        $labels = array(
            'name'                  => __('FAQs', 'faqzin'),
            'singular_name'         => __('FAQ', 'faqzin'),
            'add_new'               => __('Add New', 'faqzin'),
            'add_new_item'          => __('Add New FAQ', 'faqzin'),
            'edit_item'             => __('Edit FAQ', 'faqzin'),
            'new_item'              => __('New FAQ', 'faqzin'),
            'view_item'             => __('View FAQ', 'faqzin'),
            'search_items'          => __('Search FAQs', 'faqzin'),
            'not_found'             => __('No FAQs found', 'faqzin'),
            'not_found_in_trash'    => __('No FAQs found in Trash', 'faqzin'),
            'all_items'             => __('All FAQs', 'faqzin'),
            'menu_name'             => __('FAQs', 'faqzin'),
            'name_admin_bar'        => __('FAQ', 'faqzin'),
        );
        
        // Headless: no FAQ pages or archive here; WPGraphQL still serves them to the other site.
        $headless = faqzin_is_headless();
        $args = array(
            'labels'                => $labels,
            'public'                => !$headless,
            'publicly_queryable'    => true,
            'exclude_from_search'   => $headless,
            'show_ui'               => true,
            'show_in_menu'          => true,
            'show_in_nav_menus'     => !$headless,
            'query_var'             => !$headless,
            'rewrite'               => $headless ? false : array('slug' => 'faq'),
            'capability_type'       => 'post',
            'has_archive'           => !$headless,
            'hierarchical'          => false,
            'menu_position'         => 25,
            'menu_icon'             => 'dashicons-editor-help',
            'supports'              => array('title', 'editor', 'revisions', 'page-attributes'),
            'show_in_rest'          => true,
            'show_in_graphql'       => true,
            'graphql_single_name'   => 'faq',
            'graphql_plural_name'   => 'faqs',
        );
        
        register_post_type('faq', $args);
    }
    
    /**
     * Register FAQ Category Taxonomy
     */
    public function register_taxonomy() {
        $labels = array(
            'name'                       => __('FAQ Categories', 'faqzin'),
            'singular_name'              => __('FAQ Category', 'faqzin'),
            'search_items'               => __('Search FAQ Categories', 'faqzin'),
            'popular_items'              => __('Popular FAQ Categories', 'faqzin'),
            'all_items'                  => __('All FAQ Categories', 'faqzin'),
            'edit_item'                  => __('Edit FAQ Category', 'faqzin'),
            'update_item'                => __('Update FAQ Category', 'faqzin'),
            'add_new_item'               => __('Add New FAQ Category', 'faqzin'),
            'new_item_name'              => __('New FAQ Category Name', 'faqzin'),
            'separate_items_with_commas' => __('Separate categories with commas', 'faqzin'),
            'add_or_remove_items'        => __('Add or remove categories', 'faqzin'),
            'choose_from_most_used'      => __('Choose from most used categories', 'faqzin'),
            'menu_name'                  => __('Categories', 'faqzin'),
        );
        
        $headless = faqzin_is_headless();
        $args = array(
            'labels'                => $labels,
            'hierarchical'          => true,
            'public'                => !$headless,
            'publicly_queryable'    => true,
            'show_ui'               => true,
            'show_admin_column'     => true,
            'show_in_nav_menus'     => !$headless,
            'show_tagcloud'         => !$headless,
            'show_in_rest'          => true,
            'query_var'             => !$headless,
            'rewrite'               => $headless ? false : array('slug' => 'faq-category'),
            'show_in_graphql'       => true,
            'graphql_single_name'   => 'faqCategory',
            'graphql_plural_name'   => 'faqCategories',
        );
        
        register_taxonomy('faq_category', array('faq'), $args);
    }
    
    /**
     * Add schema.org markup to single FAQ pages
     */
    public function add_single_faq_schema() {
        if (faqzin_is_headless() || !is_singular('faq')) {
            return;
        }
        
        global $post;
        
        if (!$post) {
            return;
        }
        
        $question = get_the_title($post->ID);
        $answer_raw = get_post_field('post_content', $post->ID);
        $answer_text = wp_strip_all_tags($answer_raw);
        
        $schema = array(
            '@context'   => 'https://schema.org',
            '@type'      => array('WebPage', 'QAPage'),
            'mainEntity' => array(
                '@type'          => 'Question',
                'name'           => $question,
                'text'           => $question,
                'answerCount'    => 1,
                'datePublished'  => get_the_date('c', $post->ID),
                'dateModified'   => get_the_modified_date('c', $post->ID),
                'acceptedAnswer' => array(
                    '@type'        => 'Answer',
                    'text'         => $answer_text,
                    'dateCreated'  => get_the_date('c', $post->ID),
                    'upvoteCount'  => 0,
                ),
            ),
        );
        
        // JSON_HEX_TAG writes < and > as \u003C and \u003E, so no title can close the script tag.
        wp_print_inline_script_tag(
            wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_PRETTY_PRINT),
            array('type' => 'application/ld+json')
        );
    }
}

new FAQzin_CPT();