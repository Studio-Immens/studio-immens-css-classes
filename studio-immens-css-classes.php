<?php
/*
Plugin Name: ClassyBlocks — Custom CSS Classes, Design System & Live Preview for Gutenberg
Plugin URI: https://studioimmens.com/classyblocks-pro/
Description: Stop fighting with CSS. Create reusable classes with live preview, apply in one click, and ship sites faster with 9 built-in frameworks (Bootstrap, Tailwind). Zero bloat.
Version: 2.3.8
Requires at least:  5.8  
Tested up to:       7.0  
Requires PHP:       7.4
Author: Studio Immens
Text Domain: studio-immens-css-classes
Domain Path: /languages
License: GPLv2 or later
*/
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Register with WP Consent API to declare support and follow guidelines.
 */
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

// === FILE PRINCIPALE: studio-immens-css-classes.php ===
define('SI_CSS_CLASS_PATH', plugin_dir_path(__FILE__));
define('SI_CSS_CLASS_URL', plugin_dir_url(__FILE__));
define('SI_CSS_CLASS_VERSION', '2.3.7');


// Frameworks CSS versions
define('SI_CSS_BOOTSTRAP_VERSION', '5.3.3');
define('SI_CSS_MATERIALIZE_VERSION', '1.0.0');
define('SI_CSS_PURE_VERSION', '3.0.0');
define('SI_CSS_BULMA_VERSION', '1.0.0');
define('SI_CSS_UIKIT_VERSION', '3.20.4');
define('SI_CSS_SPECTRE_VERSION', '0.5.9');
define('SI_CSS_SEMANTIC_VERSION', '2.5.0');
define('SI_CSS_FOUNDATION_VERSION', '6.8.1');
define('SI_CSS_TAILWIND_VERSION', '3.4.1');

require_once SI_CSS_CLASS_PATH . 'includes/class-pack-manager.php';

class StudioImmens_CSS_Classes {
    private static $block_css = '';
    public $pack_manager = null;

    public function __construct() {
        add_action('init', function() {
            load_plugin_textdomain('studio-immens-css-classes', false, dirname(plugin_basename(__FILE__)) . '/languages');
        });
        add_action('init', function() {
            wp_register_style('sicc-custom-css', false, [], SI_CSS_CLASS_VERSION);
        });
        // Verifica compatibilità minima con WordPress
        if (version_compare(get_bloginfo('version'), '5.0', '<')) {
            add_action('admin_notices', [$this, 'sicc_compatibility_notice']);
            return;
        }

        $uploads_dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'studioimmens_cc';
        $uploads_dir_url = trailingslashit( wp_upload_dir()['baseurl'] ) . 'studioimmens_cc/';

        wp_mkdir_p( $uploads_dir );

        define('SI_CSS_CLASS_UPLOAD_PATH', $uploads_dir );
        define('SI_CSS_CLASS_UPLOAD_URL', $uploads_dir_url );

        // Admin
        add_action('admin_menu', [$this, 'sicc_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'sicc_admin_scripts']);
        add_action('admin_head', [$this, 'sicc_admin_menu_icon_style']);
        
        // Editor
        add_action('init', [$this, 'sicc_register_blocks_server_side']);
        add_action('enqueue_block_editor_assets', [$this, 'sicc_editor_assets']);

        add_action('wp_head', [$this, 'sicc_output_block_css'], 100);
        add_action('admin_head', [$this, 'sicc_output_block_css'], 100);

        add_action('wp_ajax_nopriv_sicc_get_css_classes', function() {
            wp_send_json_error('Not logged in', 401);
        });

        // Aggiungi handler AJAX
        add_action('wp_ajax_sicc_save_css_class', [$this, 'sicc_ajax_save_class']);
        add_action('wp_ajax_sicc_get_css_classes', [$this, 'sicc_ajax_get_classes']);
        add_action('wp_ajax_sicc_edit_css_class', [$this, 'sicc_ajax_edit_class']);
        add_action('wp_ajax_sicc_delete_css_class', [$this, 'sicc_ajax_delete_class']);

        // Gestione Export/Import/Reset
        add_action('admin_init', [$this, 'sicc_handle_tools_actions']);

        // Pack Manager
        $this->pack_manager = new SICC_Pack_Manager();
        add_action('wp_ajax_sicc_get_packs', [$this, 'sicc_ajax_get_packs']);
        add_action('wp_ajax_sicc_import_pack', [$this, 'sicc_ajax_import_pack']);
        add_action('wp_ajax_sicc_export_pack', [$this, 'sicc_ajax_export_pack']);
        add_action('wp_ajax_sicc_create_pack', [$this, 'sicc_ajax_create_pack']);
        add_action('wp_ajax_sicc_delete_pack', [$this, 'sicc_ajax_delete_pack']);
        add_action('sicc_regenerate_css', [$this, 'sicc_css_constructor']);

        add_action('admin_init', [$this, 'sicc_css_register_settings']);

        add_action('wp_footer', [$this, 'sicc_css_frontend']);
        add_action('admin_footer', [$this, 'sicc_css_frontend']);

        // Lead capture
        add_action('wp_ajax_sicc_lead_submit', [$this, 'sicc_lead_submit']);

        // Review trigger
        add_action('admin_notices', [$this, 'sicc_review_notice']);

        // Esegui la generazione e l'evaluator solo se necessario (es. attivazione o admin)
        if ( is_admin() ) {
            $this::sicc_css_framework_evaluator();
        }
    }

    public function sicc_lead_submit() {
        check_ajax_referer('sicc_lead_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized', 403);
        }
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $name  = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        if (empty($email)) {
            wp_send_json_error('Email is required.', 400);
        }
        $leads = get_option('sicc_leads', []);
        $leads[] = array(
            'name'       => $name,
            'email'      => $email,
            'source'     => 'classyblocks',
            'lead_magnet'=> '10 Advanced CSS Techniques for Gutenberg',
            'timestamp'  => current_time('mysql'),
        );
        update_option('sicc_leads', $leads);
        $webhook_url = get_option('sicc_lead_webhook_url', '');
        if (!empty($webhook_url)) {
            wp_remote_post($webhook_url, array(
                'body'    => array(
                    'name'       => $name,
                    'email'      => $email,
                    'source'     => 'classyblocks',
                    'lead_magnet'=> '10 Advanced CSS Techniques for Gutenberg',
                ),
                'timeout' => 10,
            ));
        }
        wp_send_json_success(array('message' => 'Thank you! Check your email for the free guide.'));
    }

    public function sicc_register_lead_settings() {
        register_setting('sicc_css_settings_group', 'sicc_lead_webhook_url');
    }

    public function sicc_review_notice() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'studioimmens-css') === false) {
            return;
        }

        if (get_option('sicc_review_dismissed', false)) {
            return;
        }

        if (!get_option('sicc_review_triggered', false)) {
            $save_count = absint(get_option('sicc_css_save_count', 0));
            if ($save_count >= 3) {
                update_option('sicc_review_triggered', true);
            } else {
                return;
            }
        }

        if (isset($_GET['sicc_dismiss_review'])) {
            update_option('sicc_review_dismissed', true);
            return;
        }

        $review_url = 'https://wordpress.org/support/plugin/studio-immens-css-classes/reviews/#new-post';
        $dismiss_url = add_query_arg('sicc_dismiss_review', '1');
        ?>
        <div class="notice notice-info">
            <p>
                <strong>ClassyBlocks</strong> has helped you style your Gutenberg blocks faster.
                If it saved you time, please leave a <strong>5-star review</strong> on WordPress.org — it helps us keep the plugin free and updated.
            </p>
            <p>
                <a href="<?php echo esc_url($review_url); ?>" target="_blank" class="button button-primary">Leave a Review ★</a>
                <a href="<?php echo esc_url($dismiss_url); ?>" style="margin-left: 10px;">I already did / Not now</a>
            </p>
        </div>
        <?php
    }

    public function sicc_css_framework_evaluator() {
        $cssSettings = $this::sicc_css_all_settings();
        $frameworks = [
            'bootstrap'   => ['v' => SI_CSS_BOOTSTRAP_VERSION,   'file' => 'bootstrap.min.css', 'opt' => 'sicc_css_bootstrap_classes'],
            'materialize' => ['v' => SI_CSS_MATERIALIZE_VERSION, 'file' => 'materialize.min.css', 'opt' => 'sicc_css_materialize_classes'],
            'pure'        => ['v' => SI_CSS_PURE_VERSION,        'file' => 'pure-min.css',       'opt' => 'sicc_css_pure_classes'],
            'bulma'       => ['v' => SI_CSS_BULMA_VERSION,       'file' => 'bulma.min.css',      'opt' => 'sicc_css_bulma_classes'],
            'uikit'       => ['v' => SI_CSS_UIKIT_VERSION,       'file' => 'uikit.min.css',      'opt' => 'sicc_css_uikit_classes'],
            'spectre'     => ['v' => SI_CSS_SPECTRE_VERSION,     'file' => 'spectre.min.css',    'opt' => 'sicc_css_spectre_classes'],
            'semantic'    => ['v' => SI_CSS_SEMANTIC_VERSION,    'file' => 'semantic.min.css',   'opt' => 'sicc_css_semantic_classes'],
            'foundation'  => ['v' => SI_CSS_FOUNDATION_VERSION,  'file' => 'foundation.min.css', 'opt' => 'sicc_css_foundation_classes'],
        ];

        foreach ($frameworks as $key => $data) {
            if (isset($cssSettings['enable_' . $key]) && $cssSettings['enable_' . $key] == '1') {
                $saved_v = get_option('sicc_css_' . $key . '_classes_vers');
                $classes = get_option($data['opt']);

                if ($saved_v !== $data['v'] || empty($classes)) {
                    $this::sicc_css_framework_constructor(SI_CSS_CLASS_PATH . 'includes/' . $data['file'], $data['opt']);
                    update_option('sicc_css_' . $key . '_classes_vers', $data['v']);
                }
            }
        }
    }

    public function sicc_css_frontend() {
        $cssSettings = $this::sicc_css_all_settings();
        
        $css_file = SI_CSS_CLASS_UPLOAD_PATH . '/si-css.css';
        if (file_exists($css_file)) {
            wp_enqueue_style('sicc-css-studio-immens', SI_CSS_CLASS_UPLOAD_URL . 'si-css.css', array(), SI_CSS_CLASS_VERSION );
        }

        $frameworks = [
            'bootstrap'   => ['v' => SI_CSS_BOOTSTRAP_VERSION,   'file' => 'bootstrap.min.css', 'opt' => 'sicc_css_bootstrap_classes'],
            'materialize' => ['v' => SI_CSS_MATERIALIZE_VERSION, 'file' => 'materialize.min.css', 'opt' => 'sicc_css_materialize_classes'],
            'pure'        => ['v' => SI_CSS_PURE_VERSION,        'file' => 'pure-min.css',       'opt' => 'sicc_css_pure_classes'],
            'bulma'       => ['v' => SI_CSS_BULMA_VERSION,       'file' => 'bulma.min.css',      'opt' => 'sicc_css_bulma_classes'],
            'uikit'       => ['v' => SI_CSS_UIKIT_VERSION,       'file' => 'uikit.min.css',      'opt' => 'sicc_css_uikit_classes'],
            'spectre'     => ['v' => SI_CSS_SPECTRE_VERSION,     'file' => 'spectre.min.css',    'opt' => 'sicc_css_spectre_classes'],
            'semantic'    => ['v' => SI_CSS_SEMANTIC_VERSION,    'file' => 'semantic.min.css',   'opt' => 'sicc_css_semantic_classes'],
            'foundation'  => ['v' => SI_CSS_FOUNDATION_VERSION,  'file' => 'foundation.min.css', 'opt' => 'sicc_css_foundation_classes'],
        ];

        $content = '';
        if (!is_admin()) {
            global $post;
            $content = $post ? $post->post_content : '';
        }

        foreach ($frameworks as $key => $data) {
            $enabled = isset($cssSettings['enable_' . $key]) && $cssSettings['enable_' . $key] == '1';
            if (!$enabled) continue;

            $display_admin = isset($cssSettings['disp_admin_' . $key]) && $cssSettings['disp_admin_' . $key] == '1';
            
            $should_load = false;
            if (is_admin()) {
                $should_load = $display_admin;
            } else {
                // Check usage in content
                $framework_classes = get_option($data['opt'], []);
                if (!empty($framework_classes)) {
                    $pattern = '/\b(' . implode('|', array_map('preg_quote', $framework_classes)) . ')\b/';
                    if (preg_match($pattern, $content)) {
                        $should_load = true;
                    }
                }
            }

            if ($should_load) {
                wp_enqueue_style(
                    'sicc-' . $key . '-css',
                    SI_CSS_CLASS_URL . 'includes/' . $data['file'],
                    array(),
                    $data['v']
                );
            }
        }

        // Tailwind CDN
        if (isset($cssSettings['enable_tailwind']) && $cssSettings['enable_tailwind'] == '1') {
            if (is_admin() || (!is_admin() && isset($cssSettings['disp_frontend_tailwind']) && $cssSettings['disp_frontend_tailwind'] == '1')) {
                $tw_asset = SI_CSS_CLASS_URL . 'assets/tailwind-cdn.js';
                if (file_exists(SI_CSS_CLASS_PATH . 'assets/tailwind-cdn.js')) {
                    wp_enqueue_script(
                        'sicc-tailwind',
                        $tw_asset,
                        array(),
                        SI_CSS_CLASS_VERSION,
                        false
                    );
                    $tw_config = get_option('sicc_css_tailwind_config', '');
                    if ($tw_config) {
                        wp_add_inline_script('sicc-tailwind', 'tailwind.config = ' . $tw_config, 'before');
                    }
                }
            }
        }
    }

    public function sicc_css_register_settings() {
        register_setting('sicc_css_settings_group', 'sicc_css_settings', array('sanitize_callback' => array( $this,'sicc_sanitize_settings')) );
        register_setting('sicc_css_settings_group', 'sicc_css_tailwind_config', array('sanitize_callback' => array($this, 'sicc_sanitize_tailwind_config')) );
    }

    public function sicc_sanitize_tailwind_config($config) {
        $config = wp_strip_all_tags($config);
        $config = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', "", $config);
        $config = preg_replace('/javascript:/i', "", $config);
        $config = preg_replace('/onclick|onerror|onload|onmouseover/i', "", $config);

        if (!empty($config)) {
            $decoded = json_decode($config, true);
            if ($decoded !== null && is_array($decoded)) {
                $config = wp_json_encode($decoded);
            } else {
                $config = str_replace(['</script>', '<script'], '', $config);
            }
        }
        return trim($config);
    }

    public function sicc_register_blocks_server_side() {
        register_block_type('studioimmens/css-editor', [
            'editor_script' => 'studioimmens-css-block',
            'render_callback' => [$this, 'sicc_render_custom_css_block'],
            'attributes' => [
                'cssCode' => [
                    'type' => 'string',
                    'default' => '',
                ],
            ],
        ]);
    }

    public function sicc_render_custom_css_block($attributes) {
        if (!empty($attributes['cssCode'])) {
            self::$block_css .= $this->sicc_sanitize_css($attributes['cssCode']) . "\n";
        }
        return ''; // Non renderizzare nulla nel contenuto
    }

    public function sicc_output_block_css() {
        if (!empty(self::$block_css)) {
            $css = str_replace(['</style>', '<style', '\\'], '', self::$block_css);
            wp_enqueue_style('sicc-custom-css');
            wp_add_inline_style('sicc-custom-css', $css);
        }
    }

    public function sicc_sanitize_settings( $input ) {
        $old_settings = get_option('sicc_css_settings', []);
        
        $keys = array_keys($input);
        $keys = array_map('sanitize_key', $keys);
        $values = array_values($input);
        $values = array_map('sanitize_text_field', $values);
        $new_input = array_combine($keys, $values);

        // Se le impostazioni dei framework sono cambiate, forza la rigenerazione selettori
        // (Verrà gestito dal sicc_css_framework_evaluator al prossimo caricamento admin)
        
        // Se ci sono classi personalizzate salvate via settings (non AJAX), rigenera CSS
        $this->sicc_css_constructor();

        return $new_input;
    }

    public function sicc_sanitize_text_field( $input ){
        $keys = array_keys($input);
        $keys = array_map('sanitize_key', $keys);

        $values = array_values($input);
        $values = array_map('sanitize_text_field', $values);

        $input = array_combine($keys, $values);

        return $input;
    }

    public function sicc_css_all_settings() {
        return get_option('sicc_css_settings', []);
    }

    public function sicc_css_constructor() {
        $css_output = '';
        $classes = get_option('sicc_css_classes', []);
        foreach ($classes as $key => $value) {
            if (isset($value['name']) && isset($value['css'])) {
              $css_output .= '.'.$value['name'].'{'.$value['css'].'} ';
            }
            if (isset($value['name']) && isset($value['visited'])) {
              $css_output .= '.'.$value['name'].':visited {'.$value['visited'].'} ';
            }
            if (isset($value['name']) && isset($value['hover'])) {
              $css_output .= '.'.$value['name'].':hover {'.$value['hover'].'} ';
            }
            if (isset($value['name']) && isset($value['active'])) {
              $css_output .= '.'.$value['name'].':active {'.$value['active'].'} ';
            }
            if (isset($value['name']) && isset($value['focus'])) {
              $css_output .= '.'.$value['name'].':focus {'.$value['focus'].'} ';
            }
        }
        
        // Minificazione base
        $css_output = preg_replace('/\s+/', ' ', $css_output);
        $css_output = str_replace(['; ', ': ', ' {', '{ '], [';', ':', '{', '{'], $css_output);

        $output_file = SI_CSS_CLASS_UPLOAD_PATH . '/si-css.css';
        
        if (empty($css_output)) {
            if (file_exists($output_file)) {
                unlink($output_file);
            }
            return;
        }

        file_put_contents($output_file, $css_output);
    }

    public function sicc_css_framework_constructor($path, $tag) {
        if ( ! file_exists( $path ) ) return;
        $css = file_get_contents( $path );

        update_option( $tag, SICC_extract_css_selectors($css) );
    }

    public function sicc_compatibility_notice() {
        echo '<div class="error"><p>';
        printf(/* translators: CSS Classes requires WordPress 5.0 or higher */
            esc_html__('ClassyBlocks requires WordPress 5.0 or higher. Your version is %s.', 'studio-immens-css-classes'),
            esc_attr(get_bloginfo('version'))
        );
        echo '</p></div>';
    }

    // Menu admin
    public function sicc_admin_menu() {
        add_menu_page(
            esc_html__('ClassyBlocks', 'studio-immens-css-classes'),
            esc_html__('ClassyBlocks', 'studio-immens-css-classes'),
            'manage_options',
            'studioimmens-css',
            [$this, 'sicc_admin_page'],
            SI_CSS_CLASS_URL . 'assets/classyblocks-icon-20.png',
            80
        );
        add_submenu_page(
            'studioimmens-css',
            esc_html__('Resources', 'studio-immens-css-classes'),
            esc_html__('Resources', 'studio-immens-css-classes'),
            'manage_options',
            'studioimmens-assistenza',
            [$this, 'sicc_assistenza_page']
        );
         add_submenu_page(
            'studioimmens-css',
            esc_html__('Settings', 'studio-immens-css-classes'),
            esc_html__('Settings', 'studio-immens-css-classes'),
            'manage_options',
            'studioimmens-css-settings',
            [$this, 'sicc_studioimmens_settings']
        );
         add_submenu_page(
            'studioimmens-css',
            esc_html__('Pack', 'studio-immens-css-classes'),
            esc_html__('Pack', 'studio-immens-css-classes'),
            'manage_options',
            'studioimmens-css-packs',
            [$this, 'sicc_packs_page']
         );

    }

    // Pagina admin
    public function sicc_admin_page() {
        include SI_CSS_CLASS_PATH . 'admin/admin-ui.php';
    }

    public function sicc_assistenza_page() {
        include SI_CSS_CLASS_PATH . 'admin/assistenza.php';
    }

    public function sicc_studioimmens_settings() {
        include SI_CSS_CLASS_PATH . 'admin/settings.php';
    }

    public function sicc_packs_page() {
        include SI_CSS_CLASS_PATH . 'admin/packs-page.php';
    }

    // Menu icon hover effect
    public function sicc_admin_menu_icon_style() {
        $css = '
            li#toplevel_page_studioimmens-css .wp-menu-image {
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
                overflow: hidden !important;
            }
            li#toplevel_page_studioimmens-css .wp-menu-image img {
                max-width: 20px !important;
                max-height: 20px !important;
                width: 20px !important;
                height: auto !important;
                padding: 0 !important;
                margin: 0 !important;
                display: block !important;
                opacity: 0.8;
                transition: all 0.2s ease-in-out;
            }
            li#toplevel_page_studioimmens-css:hover .wp-menu-image img,
            li#toplevel_page_studioimmens-css.wp-has-current-submenu .wp-menu-image img {
                opacity: 1;
                scale: 1.1;
            }
        ';
        wp_add_inline_style('admin-menu', $css);
    }

    // Script admin
    public function sicc_admin_scripts($hook) {
        if ( $hook === 'toplevel_page_studioimmens-css'|| $hook === 'classyblocks_page_studioimmens-css-settings'|| $hook === 'classyblocks_page_studioimmens-assistenza' || $hook === 'classyblocks_page_studioimmens-css-packs') {

            $cssSettings = $this::sicc_css_all_settings();

            wp_enqueue_style('sicc-css-admin', SI_CSS_CLASS_URL . 'assets/admin.css', array(), SI_CSS_CLASS_VERSION );
            wp_enqueue_script('sicc-css-admin', SI_CSS_CLASS_URL . 'assets/admin.js', ['jquery'], SI_CSS_CLASS_VERSION, true);

            // CodeMirror per CSS
            $cm_settings = wp_enqueue_code_editor(array('type' => 'text/css'));
            wp_localize_script('sicc-css-admin', 'siCodeMirror', array(
                'settings' => $cm_settings,
            ));

            wp_localize_script('sicc-css-admin', 'siCssAdmin', [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('sicc_css_nonce'),
                'delete' => esc_html__('Delete', 'studio-immens-css-classes'),
                'preview' => esc_html__('Preview', 'studio-immens-css-classes'),
                'edit' => esc_html__('Edit', 'studio-immens-css-classes'),
                'emptyFields' => esc_html__('Please fill in all required fields.', 'studio-immens-css-classes'),
                'saveError' => esc_html__('Error saving class.', 'studio-immens-css-classes'),
                'noClasses' => esc_html__('No classes found.', 'studio-immens-css-classes'),
                'badgeBase' => esc_html__('base', 'studio-immens-css-classes'),
                'badgeHo' => esc_html__('ho', 'studio-immens-css-classes'),
                'badgeAc' => esc_html__('ac', 'studio-immens-css-classes'),
                'badgeFo' => esc_html__('fo', 'studio-immens-css-classes'),
                'badgeVi' => esc_html__('vi', 'studio-immens-css-classes'),
                'duplicate' => esc_html__('Duplicate', 'studio-immens-css-classes'),
                'loading' => esc_html__('Loading classes...', 'studio-immens-css-classes'),
                'classDeleted' => esc_html__('Class deleted', 'studio-immens-css-classes'),
                'classCreated' => esc_html__('Class created!', 'studio-immens-css-classes'),
                'classUpdated' => esc_html__('Class updated!', 'studio-immens-css-classes'),
                'duplicatedAs' => esc_html__('Class duplicated as', 'studio-immens-css-classes'),
                'deleteConfirm' => esc_html__('Delete this class?', 'studio-immens-css-classes'),
                'connectionError' => esc_html__('Connection error', 'studio-immens-css-classes'),
                'proNudge' => esc_html__('PRO animations bring your classes to life. Discover them!', 'studio-immens-css-classes'),
                'newClass' => esc_html__('New CSS Class', 'studio-immens-css-classes'),
                'editClass' => esc_html__('Edit CSS Class', 'studio-immens-css-classes'),
                'importError' => esc_html__('Import error', 'studio-immens-css-classes'),
                'exportError' => esc_html__('Export error', 'studio-immens-css-classes'),
                'deletePackConfirm' => esc_html__('Delete this pack? All classes belonging to this pack will be permanently deleted.', 'studio-immens-css-classes'),
                'deletePackError' => esc_html__('Delete error', 'studio-immens-css-classes'),
                'createPackError' => esc_html__('Create pack error', 'studio-immens-css-classes'),
                'noClassesAvailable' => esc_html__('No classes available.', 'studio-immens-css-classes'),
                'alreadyInPack' => esc_html__('already in a pack', 'studio-immens-css-classes'),
                'fillFields' => esc_html__('Fill in all fields.', 'studio-immens-css-classes'),
                'selectClasses' => esc_html__('Select at least one class.', 'studio-immens-css-classes'),
                'saveCount' => absint(get_option('sicc_css_save_count', 0)),
                'proUrl' => 'https://studioimmens.com/classyblocks-pro/',
            ]);

            wp_enqueue_style('sicc-css-admin-edit', SI_CSS_CLASS_UPLOAD_URL . 'si-css.css', array(), SI_CSS_CLASS_VERSION );

            $this::sicc_css_frontend();
        }
    }

    // Script editor
    public function sicc_editor_assets() {
        // Verifica che siamo nell'editor
        if (!function_exists('get_current_screen') || !get_current_screen()->is_block_editor()) {
            return;
        }
        $cssSettings = $this::sicc_css_all_settings();

        wp_enqueue_style('sicc-css-editor-edit', SI_CSS_CLASS_UPLOAD_URL . 'si-css.css', ['wp-blocks','wp-element','wp-block-editor','wp-components','wp-i18n','wp-hooks'], SI_CSS_CLASS_VERSION );
        wp_enqueue_style('sicc-css-editor', SI_CSS_CLASS_URL . 'assets/editor.css', array(), SI_CSS_CLASS_VERSION );

        wp_enqueue_script('sicc-css-editor', SI_CSS_CLASS_URL . 'assets/editor.js', ['wp-blocks','wp-element','wp-block-editor','wp-components','wp-i18n','wp-hooks'], SI_CSS_CLASS_VERSION, true );
        wp_localize_script('sicc-css-editor', 'siCssData', [
            'classes' => get_option('sicc_css_classes', []),
            'labels' => $this->sicc_get_editor_labels('CSS Classes')
        ]);

        // Custom CSS Block
        wp_enqueue_script( 'studioimmens-css-block', SI_CSS_CLASS_URL . 'assets/studioimmens-css-block.js', array( 'wp-blocks','wp-element','wp-block-editor','wp-components','wp-i18n','wp-hooks' ), SI_CSS_CLASS_VERSION, true );
        wp_localize_script('studioimmens-css-block', 'siCssDataBlock', [
            'labels' => [
                'title' => esc_html__('Custom CSS', 'studio-immens-css-classes'),
                'desc' => esc_html__('Enter CSS to apply to this post:', 'studio-immens-css-classes'),
            ]
        ]);

        $frameworks = [
            'bootstrap'   => ['js' => 'siCssDataBs', 'asset' => 'bs-editor.js',       'opt' => 'sicc_css_bootstrap_classes',   'label' => 'Bootstrap Classes',   'v' => SI_CSS_BOOTSTRAP_VERSION,   'file' => 'bootstrap.min.css'],
            'materialize' => ['js' => 'siCssDataMt', 'asset' => 'material-editor.js', 'opt' => 'sicc_css_materialize_classes', 'label' => 'Materialize Classes', 'v' => SI_CSS_MATERIALIZE_VERSION, 'file' => 'materialize.min.css'],
            'pure'        => ['js' => 'siCssDataPr', 'asset' => 'pure-editor.js',     'opt' => 'sicc_css_pure_classes',        'label' => 'Pure Classes',        'v' => SI_CSS_PURE_VERSION,        'file' => 'pure-min.css'],
            'bulma'       => ['js' => 'siCssDataBl', 'asset' => 'bulma-editor.js',    'opt' => 'sicc_css_bulma_classes',       'label' => 'Bulma Classes',       'v' => SI_CSS_BULMA_VERSION,       'file' => 'bulma.min.css'],
            'uikit'       => ['js' => 'siCssDataUi', 'asset' => 'uikit-editor.js',    'opt' => 'sicc_css_uikit_classes',       'label' => 'Uikit Classes',       'v' => SI_CSS_UIKIT_VERSION,       'file' => 'uikit.min.css'],
            'spectre'     => ['js' => 'siCssDataSp', 'asset' => 'spectre-editor.js',  'opt' => 'sicc_css_spectre_classes',     'label' => 'Spectre Classes',     'v' => SI_CSS_SPECTRE_VERSION,     'file' => 'spectre.min.css'],
            'semantic'    => ['js' => 'siCssDataSe', 'asset' => 'semantic-editor.js', 'opt' => 'sicc_css_semantic_classes',    'label' => 'Semantic Classes',    'v' => SI_CSS_SEMANTIC_VERSION,    'file' => 'semantic.min.css'],
            'foundation'  => ['js' => 'siCssDataFd', 'asset' => 'foundation-editor.js','opt' => 'sicc_css_foundation_classes',  'label' => 'Foundation Classes',  'v' => SI_CSS_FOUNDATION_VERSION,  'file' => 'foundation.min.css'],
        ];

        foreach ($frameworks as $key => $data) {
            if (isset($cssSettings['enable_' . $key]) && $cssSettings['enable_' . $key] == '1') {
                wp_enqueue_script('sicc-css-' . $key . '-editor', SI_CSS_CLASS_URL . 'assets/' . $data['asset'], ['wp-blocks','wp-element','wp-block-editor','wp-components','wp-i18n','wp-hooks'], SI_CSS_CLASS_VERSION, true );
                wp_localize_script('sicc-css-' . $key . '-editor', $data['js'], [
                    'classes' => get_option($data['opt'], []),
                    'labels' => $this->sicc_get_editor_labels($data['label'])
                ]);

                if (isset($cssSettings['disp_edit_' . $key]) && $cssSettings['disp_edit_' . $key] == '1') {
                    wp_enqueue_style('sicc-' . $key . '-css', SI_CSS_CLASS_URL . 'includes/' . $data['file'], array(), $data['v']);
                }
            }
        }
    }

    private function sicc_get_editor_labels($title) {
        return [
            'title' => esc_html__($title, 'studio-immens-css-classes'),
            'select' => esc_html__('Select Class', 'studio-immens-css-classes'),
            'preview' => esc_html__('Preview', 'studio-immens-css-classes'),
            'search' => esc_html__('Search Classes', 'studio-immens-css-classes'),
            'ttos' => esc_html__('Type to search...', 'studio-immens-css-classes'),
            'livep' => esc_html__('Live Preview', 'studio-immens-css-classes'),
            'nofound' => esc_html__('No classes found', 'studio-immens-css-classes'),
        ];
    }



    public function sicc_ajax_save_class() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized', 403);
        }
        
        // Valida i dati
        if (empty($_POST['name']) || empty($_POST['css'])) {
            wp_send_json_error('Invalid data', 400);
        }
        
        $classes = get_option('sicc_css_classes', []);
        if ($classes=='') {
            $classes = array();
        }
        
        $new_class = array(
            'id' => wp_generate_uuid4(),
            'name' => (!empty( $_POST['name'] )) ? sanitize_html_class(wp_unslash($_POST['name'])) : '',
            'css' =>  (!empty( $_POST['css'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['css'])) : '',
            'hover' =>  (!empty( $_POST['hover'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['hover'])) : '',
            'active' =>  (!empty( $_POST['active'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['active'])) : '',
            'focus' =>  (!empty( $_POST['focus'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['focus'])) : '',
            'visited' =>  (!empty( $_POST['visited'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['visited'])) : '',
            'description' =>  (!empty( $_POST['description'] )) ? sanitize_text_field(wp_unslash($_POST['description'])) : '',
        );
        
        $classes[] = $new_class;
        update_option('sicc_css_classes', $classes);
        $this->sicc_css_constructor(); // Rigenera il file CSS

        // Pro nudge counter
        $save_count = absint(get_option('sicc_css_save_count', 0)) + 1;
        update_option('sicc_css_save_count', $save_count);

        wp_send_json_success($new_class);
    }

    // Aggiunge le classi personalizzate al theme.json se supportato
    public function sicc_update_theme_json_support() {
        // I temi moderni basati su blocchi caricano automaticamente gli stili registrati con wp_enqueue_style.
        // Non è necessaria un'iniezione manuale in theme.json al momento,
        // ma manteniamo il metodo per future implementazioni di preset.
    }

    // Sanitizzazione CSS avanzata
    private function sicc_sanitize_css($css) {
        $css = wp_strip_all_tags($css);
        $css = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', "", $css);
        $css = preg_replace('/expression\s*\(|behavior\s*:|url\s*\(\s*["\']?\s*javascript:/i', '', $css);
        $css = preg_replace('/@import\s+/i', '', $css);
        $css = preg_replace('/<\/?style[^>]*>/i', '', $css);
        // Strip only non-http/data url() to prevent XSS while allowing background images
        $css = preg_replace('/url\s*\(\s*["\']?(?!https?:\/\/|data:)[^"\')]+["\']?\s*\)/i', '', $css);
        return trim($css);
    }

    // Handler AJAX per update
    public function sicc_ajax_edit_class() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized', 403);
        }

        // Valida i dati
        if (empty($_POST['name']) || empty($_POST['css'])) {
            wp_send_json_error('Invalid data', 400);
        }
        
        $classes = get_option('sicc_css_classes', []);
        $id = (!empty( $_POST['id'] )) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';

        foreach ($classes as $key => $value) {
            if (isset($value['id']) && $value['id'] == $id) {
                $pack_slug = isset($value['pack_slug']) ? $value['pack_slug'] : '';
                $classes[$key] = array(
                    'id' => $id,
                    'name' => (!empty( $_POST['name'] )) ? sanitize_html_class(wp_unslash($_POST['name'])) : '',
                    'css' =>  (!empty( $_POST['css'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['css'])) : '',
                    'hover' =>  (!empty( $_POST['hover'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['hover'])) : '',
                    'active' =>  (!empty( $_POST['active'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['active'])) : '',
                    'focus' =>  (!empty( $_POST['focus'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['focus'])) : '',
                    'visited' =>  (!empty( $_POST['visited'] )) ? $this->sicc_sanitize_css(wp_unslash($_POST['visited'])) : '',
                    'description' =>  (!empty( $_POST['description'] )) ? sanitize_text_field(wp_unslash($_POST['description'])) : '',
                );
                if ($pack_slug) {
                    $classes[$key]['pack_slug'] = $pack_slug;
                }
            }
        }
        
        update_option('sicc_css_classes', $classes);
        $this->sicc_css_constructor(); // Rigenera il file CSS

        $save_count = absint(get_option('sicc_css_save_count', 0)) + 1;
        update_option('sicc_css_save_count', $save_count);

        wp_send_json_success($classes);
    }
    
    // Handler AJAX per ottenere le classi
    public function sicc_ajax_get_classes() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        wp_send_json_success(get_option('sicc_css_classes', []));
    }
    
    // Handler AJAX per eliminare
    public function sicc_ajax_delete_class() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        
        if (!current_user_can('manage_options') || empty($_POST['id'])) {
            wp_send_json_error('Invalid request', 400);
        }
        
        $classes = get_option('sicc_css_classes', []);
        $id = sanitize_text_field(wp_unslash($_POST['id']));
        
        $updated = array_filter($classes, function($cls) use ($id) {
            return $cls['id'] !== $id;
        });
        
        update_option('sicc_css_classes', array_values($updated));
        $this->sicc_css_constructor(); // Rigenera il file CSS
        wp_send_json_success();
    }

    // ─── AJAX: Get all packs ───
    public function sicc_ajax_get_packs() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error('Unauthorized', 403);
        }
        $packs = $this->pack_manager->get_all();
        wp_send_json_success( $packs );
    }

    // ─── AJAX: Import pack ───
    public function sicc_ajax_import_pack() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        if ( empty( $_FILES['pack_file'] ) ) {
            wp_send_json_error( 'No file uploaded.' );
        }

        $file = $_FILES['pack_file'];
        if ( $file['error'] !== UPLOAD_ERR_OK ) {
            wp_send_json_error( 'Upload error.' );
        }

        $file_ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        if ( $file_ext !== 'json' ) {
            wp_send_json_error( 'Only JSON files are allowed.' );
        }

        $max_size = 2 * 1024 * 1024;
        if ( $file['size'] > $max_size ) {
            wp_send_json_error( 'File exceeds maximum size of 2MB.' );
        }

        if ( function_exists( 'finfo_open' ) ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            $mime  = finfo_file( $finfo, $file['tmp_name'] );
            finfo_close( $finfo );
            if ( ! in_array( $mime, array( 'application/json', 'text/plain', 'application/octet-stream' ) ) ) {
                wp_send_json_error( 'Invalid file type.' );
            }
        }

        $content = file_get_contents( $file['tmp_name'] );
        $data = json_decode( $content, true );

        if ( ! $data || ! isset( $data['classes'] ) ) {
            wp_send_json_error( 'Invalid pack file format.' );
        }

        if ( ! isset( $data['slug'] ) || ! isset( $data['name'] ) ) {
            $path_parts = pathinfo( $file['name'] );
            $data['slug'] = sanitize_title( $path_parts['filename'] );
            $data['name'] = $path_parts['filename'];
        }

        $result = $this->pack_manager->import_pack( $data );
        $this->sicc_css_constructor();
        wp_send_json_success( $result );
    }

    // ─── AJAX: Export pack ───
    public function sicc_ajax_export_pack() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $slug = isset( $_POST['slug'] ) ? sanitize_title( $_POST['slug'] ) : '';

        if ( $slug === 'all' ) {
            $all_packs = $this->pack_manager->export_all();
            wp_send_json_success( $all_packs );
            return;
        }

        $pack = $this->pack_manager->export_pack( $slug );
        if ( ! $pack ) {
            wp_send_json_error( 'Pack not found.' );
        }
        wp_send_json_success( $pack );
    }

    // ─── AJAX: Create pack ───
    public function sicc_ajax_create_pack() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $name = isset( $_POST['name'] ) ? sanitize_text_field( $_POST['name'] ) : '';
        $slug = isset( $_POST['slug'] ) ? sanitize_title( $_POST['slug'] ) : '';
        $class_ids = isset( $_POST['class_ids'] ) ? array_map( 'sanitize_text_field', (array) $_POST['class_ids'] ) : [];

        if ( empty( $name ) || empty( $slug ) || empty( $class_ids ) ) {
            wp_send_json_error( 'Missing required fields.' );
        }

        $result = $this->pack_manager->create_pack( $name, $slug, $class_ids );
        if ( ! $result ) {
            wp_send_json_error( 'Could not create pack. Slug may already exist.' );
        }
        $this->sicc_css_constructor();
        wp_send_json_success( [ 'slug' => $result ] );
    }

    // ─── AJAX: Delete pack ───
    public function sicc_ajax_delete_pack() {
        if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
            wp_send_json_error( 'Invalid request method.', 405 );
        }
        check_ajax_referer('sicc_css_nonce', 'security');
        if ( ! current_user_can('manage_options') ) {
            wp_send_json_error('Unauthorized', 403);
        }

        $slug = isset( $_POST['slug'] ) ? sanitize_title( $_POST['slug'] ) : '';
        if ( empty( $slug ) ) {
            wp_send_json_error( 'Missing slug.' );
        }

        $result = $this->pack_manager->delete_pack( $slug );
        if ( ! $result ) {
            wp_send_json_error( 'Pack not found.' );
        }
        wp_send_json_success();
    }

    // Gestione delle azioni dei tools (Export, Import, Reset)
    public function sicc_handle_tools_actions() {
        if (!current_user_can('manage_options')) return;

        // Export
        if (isset($_GET['action']) && $_GET['action'] === 'sicc_export') {
            check_admin_referer('sicc_export_nonce');

            $classes = get_option('sicc_css_classes', []);
            $settings = get_option('sicc_css_settings', []);
            $tailwind = get_option('sicc_css_tailwind_config', '');

            $data = [
                'classes' => $classes,
                'settings' => $settings,
                'tailwind_config' => $tailwind,
                'exported_at' => time(),
                'version' => SI_CSS_CLASS_VERSION
            ];

            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="sicc-export-' . date('Y-m-d') . '.json"');
            echo json_encode($data);
            exit;
        }

        // Import
        if (isset($_POST['sicc_import_submit'])) {
            check_admin_referer('sicc_import_nonce');

            if (!empty($_FILES['sicc_import_file']['tmp_name'])) {
                $file = $_FILES['sicc_import_file'];

                if ($file['error'] !== UPLOAD_ERR_OK) {
                    add_action('admin_notices', function() {
                        echo '<div class="error"><p>' . esc_html__('Error: Upload failed.', 'studio-immens-css-classes') . '</p></div>';
                    });
                    return;
                }

                $file_name = $file['name'];
                $file_ext  = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

                if ($file_ext !== 'json') {
                    add_action('admin_notices', function() {
                        echo '<div class="error"><p>' . esc_html__('Error: Only JSON files are allowed.', 'studio-immens-css-classes') . '</p></div>';
                    });
                    return;
                }

                $max_size = 2 * 1024 * 1024;
                if ($file['size'] > $max_size) {
                    add_action('admin_notices', function() {
                        echo '<div class="error"><p>' . esc_html__('Error: File exceeds maximum size of 2MB.', 'studio-immens-css-classes') . '</p></div>';
                    });
                    return;
                }

                if (function_exists('finfo_open')) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = finfo_file($finfo, $file['tmp_name']);
                    finfo_close($finfo);
                    if (!in_array($mime, array('application/json', 'text/plain', 'application/octet-stream'))) {
                        add_action('admin_notices', function() {
                            echo '<div class="error"><p>' . esc_html__('Error: Invalid file type.', 'studio-immens-css-classes') . '</p></div>';
                        });
                        return;
                    }
                }

                $file = $file['tmp_name'];
                $content = file_get_contents($file);
                $data = json_decode($content, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    add_action('admin_notices', function() {
                        echo '<div class="error"><p>' . esc_html__('Error: Invalid JSON file.', 'studio-immens-css-classes') . '</p></div>';
                    });
                    return;
                }

                if ($data && isset($data['classes']) && is_array($data['classes'])) {
                    $sanitized_classes = [];
                    foreach ($data['classes'] as $cls) {
                        $sanitized_classes[] = [
                            'id'          => isset($cls['id']) ? sanitize_text_field($cls['id']) : wp_generate_uuid4(),
                            'name'        => isset($cls['name']) ? sanitize_html_class($cls['name']) : '',
                            'css'         => isset($cls['css']) ? $this->sicc_sanitize_css($cls['css']) : '',
                            'hover'       => isset($cls['hover']) ? $this->sicc_sanitize_css($cls['hover']) : '',
                            'active'      => isset($cls['active']) ? $this->sicc_sanitize_css($cls['active']) : '',
                            'focus'       => isset($cls['focus']) ? $this->sicc_sanitize_css($cls['focus']) : '',
                            'visited'     => isset($cls['visited']) ? $this->sicc_sanitize_css($cls['visited']) : '',
                            'description' => isset($cls['description']) ? sanitize_text_field($cls['description']) : '',
                            'pack_slug'   => isset($cls['pack_slug']) ? sanitize_text_field($cls['pack_slug']) : '',
                        ];
                    }
                    update_option('sicc_css_classes', $sanitized_classes);
                    if (isset($data['settings']) && is_array($data['settings'])) update_option('sicc_css_settings', $data['settings']);
                    if (isset($data['tailwind_config'])) update_option('sicc_css_tailwind_config', sanitize_textarea_field($data['tailwind_config']));
                    
                    $this->sicc_css_constructor();
                    add_action('admin_notices', function() {
                        echo '<div class="updated"><p>' . esc_html__('Import completed successfully!', 'studio-immens-css-classes') . '</p></div>';
                    });
                } else {
                    add_action('admin_notices', function() {
                        echo '<div class="error"><p>' . esc_html__('Error: Data structure is invalid.', 'studio-immens-css-classes') . '</p></div>';
                    });
                }
            }
        }

        // Reset Settings
        if (isset($_POST['sicc_reset_submit'])) {
            check_admin_referer('sicc_reset_nonce');

            delete_option('sicc_css_classes');
            delete_option('sicc_css_settings');
            delete_option('sicc_css_tailwind_config');
            
            // Re-inizializza il file CSS vuoto
            $this->sicc_css_constructor();

            add_action('admin_notices', function() {
                echo '<div class="updated"><p>' . esc_html__('All settings have been reset to default.', 'studio-immens-css-classes') . '</p></div>';
            });
        }
    }
}

new StudioImmens_CSS_Classes();

// Registra opzioni
register_activation_hook(__FILE__, function() {
    add_option('sicc_css_classes', []);
});


function SICC_check( $var ){
    if ( isset($var) && !empty($var) ) {
        return true;
    }else{ 
        return false;
    }
}

// Funzione per estrarre classi e ID dal CSS
function SICC_extract_css_selectors($css) {
    $selectors = array();
    
    // Rimuovi commenti
    $css = preg_replace('/\/\*.*?\*\//s', '', $css);

    // 2. Rimuove tutti i blocchi @... { ... } inclusi @keyframes, @media, ecc.
    $css = preg_replace('/@[\w\-]+[^{]*\{(?:[^{}]++|(?R))*\}/s', '', $css);
    
    // Trova classi
    preg_match_all('/\.([a-zA-Z0-9_-]+)(?=[^{}]*\{)/', $css, $class_matches);
    if (!empty($class_matches[1])) {
        foreach ($class_matches[1] as $class) {
            $selectors[] = $class;
        }
    }
    
    // Trova ID
    // preg_match_all('/#([a-zA-Z0-9_-]+)(?=[^{}]*\{)/', $css, $id_matches);
    // if (!empty($id_matches[1])) {
    //     foreach ($id_matches[1] as $id) {
    //         $selectors[] = $id;
    //     }
    // }
    
    // Rimuovi duplicati e valori vuoti
    $selectors = array_unique($selectors);
    $selectors = array_filter($selectors);
    
    // Ordina alfabeticamente
    sort($selectors);
    
    return $selectors;
}

// === LINK RAPIDI NELLA PAGINA PLUGIN ===
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function( $links ) {
    $prepend = array(
        'dashboard' => '<a href="' . esc_url( admin_url( 'admin.php?page=studioimmens-css' ) ) . '">' . esc_html__( 'Dashboard', 'studio-immens-css-classes' ) . '</a>',
        'packs'     => '<a href="' . esc_url( admin_url( 'admin.php?page=studioimmens-css-packs' ) ) . '">' . esc_html__( 'Pack', 'studio-immens-css-classes' ) . '</a>',
    );
    $append = array(
        'settings' => '<a href="' . esc_url( admin_url( 'admin.php?page=studioimmens-css-settings' ) ) . '">' . esc_html__( 'Settings', 'studio-immens-css-classes' ) . '</a>',
    );
    return array_merge( $prepend, $links, $append );
} );

add_filter( 'plugin_row_meta', function( $meta, $file ) {
    if ( plugin_basename( __FILE__ ) === $file ) {
        $meta[] = '<a href="https://docs.studioimmens.com/classyblocks/" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'studio-immens-css-classes' ) . '</a>';
    }
    return $meta;
}, 10, 2 );
