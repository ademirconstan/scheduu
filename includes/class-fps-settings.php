<?php
/**
 * Settings Manager Class
 * 
 * Handles WordPress Settings API implementation with proper tabs
 */

if (!defined('ABSPATH')) {
    exit;
}

class FPS_Settings {
    
    /**
     * Settings page hook
     * @var string
     */
    private $page_hook;
    
    /**
     * Current tab
     * @var string
     */
    private $current_tab;
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_settings_scripts'));
    }
    
    /**
     * Register all settings using WordPress Settings API
     */
    public function register_settings() {
        // Facebook App Settings
        register_setting('fps_facebook_app', 'fps_facebook_app_id', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ));
        
        register_setting('fps_facebook_app', 'fps_facebook_app_secret', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => ''
        ));
        
        add_settings_section(
            'fps_facebook_app_section',
            __('Facebook App Configuration', 'facebook-post-scheduler'),
            array($this, 'facebook_app_section_callback'),
            'fps_facebook_app'
        );
        
        add_settings_field(
            'fps_facebook_app_id',
            __('App ID', 'facebook-post-scheduler'),
            array($this, 'app_id_field_callback'),
            'fps_facebook_app',
            'fps_facebook_app_section'
        );
        
        add_settings_field(
            'fps_facebook_app_secret',
            __('App Secret', 'facebook-post-scheduler'),
            array($this, 'app_secret_field_callback'),
            'fps_facebook_app',
            'fps_facebook_app_section'
        );
        
        // Account Settings
        register_setting('fps_account', 'fps_selected_pages', array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitize_selected_pages'),
            'default' => array()
        ));
        
        add_settings_section(
            'fps_account_section',
            __('Facebook Account Connection', 'facebook-post-scheduler'),
            array($this, 'account_section_callback'),
            'fps_account'
        );
        
        // Posting Settings
        register_setting('fps_posting', 'fps_post_settings', array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitize_post_settings'),
            'default' => array(
                'default_status' => 'published',
                'auto_link_preview' => true,
                'use_facebook_scheduling' => true,
                'image_quality' => 'high'
            )
        ));
        
        add_settings_section(
            'fps_posting_section',
            __('Posting Options', 'facebook-post-scheduler'),
            array($this, 'posting_section_callback'),
            'fps_posting'
        );
        
        add_settings_field(
            'fps_default_status',
            __('Default Post Status', 'facebook-post-scheduler'),
            array($this, 'default_status_field_callback'),
            'fps_posting',
            'fps_posting_section'
        );
        
        add_settings_field(
            'fps_auto_link_preview',
            __('Link Preview', 'facebook-post-scheduler'),
            array($this, 'auto_link_preview_field_callback'),
            'fps_posting',
            'fps_posting_section'
        );
        
        add_settings_field(
            'fps_image_quality',
            __('Image Quality', 'facebook-post-scheduler'),
            array($this, 'image_quality_field_callback'),
            'fps_posting',
            'fps_posting_section'
        );
        
        add_settings_field(
            'fps_use_facebook_scheduling',
            __('Scheduling Method', 'facebook-post-scheduler'),
            array($this, 'facebook_scheduling_field_callback'),
            'fps_posting',
            'fps_posting_section'
        );
        
        // Advanced Settings
        register_setting('fps_advanced', 'fps_advanced_settings', array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitize_advanced_settings'),
            'default' => array(
                'enable_logging' => true,
                'log_retention_days' => 30,
                'remove_data_on_uninstall' => false
            )
        ));
        
        add_settings_section(
            'fps_advanced_section',
            __('Advanced Options', 'facebook-post-scheduler'),
            array($this, 'advanced_section_callback'),
            'fps_advanced'
        );
        
        add_settings_field(
            'fps_enable_logging',
            __('Logging', 'facebook-post-scheduler'),
            array($this, 'enable_logging_field_callback'),
            'fps_advanced',
            'fps_advanced_section'
        );
        
        add_settings_field(
            'fps_remove_data_on_uninstall',
            __('Data Cleanup', 'facebook-post-scheduler'),
            array($this, 'remove_data_field_callback'),
            'fps_advanced',
            'fps_advanced_section'
        );
    }
    
    /**
     * Enqueue settings scripts
     */
    public function enqueue_settings_scripts($hook) {
        if ($hook !== 'facebook-scheduler_page_fps-settings') {
            return;
        }
        
        wp_enqueue_script(
            'fps-settings-script',
            FPS_PLUGIN_URL . 'assets/js/settings.js',
            array('jquery', 'wp-util', 'wp-i18n'),
            FPS_VERSION,
            true
        );
        
        // Set up translations
        wp_set_script_translations('fps-settings-script', 'facebook-post-scheduler');
        
        wp_localize_script('fps-settings-script', 'fpsSettings', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('fps_settings_nonce'),
            'strings' => array(
                'confirmDisconnect' => __('Are you sure you want to disconnect your Facebook account?', 'facebook-post-scheduler'),
                'testing' => __('Testing...', 'facebook-post-scheduler'),
                'refreshing' => __('Refreshing...', 'facebook-post-scheduler'),
                'error' => __('An error occurred', 'facebook-post-scheduler')
            )
        ));
    }
    
    /**
     * Get current tab
     */
    public function get_current_tab() {
        return isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'app';
    }
    
    /**
     * Handle settings save
     */
    public function handle_settings_save() {
        // Check for nonce in different possible locations
        $nonce_value = '';
        $nonce_verified = false;
        
        if (isset($_POST['_wpnonce'])) {
            $nonce_value = $_POST['_wpnonce'];
        } elseif (isset($_POST['fps_settings_nonce'])) {
            $nonce_value = $_POST['fps_settings_nonce'];
        } elseif (isset($_POST['nonce'])) {
            $nonce_value = $_POST['nonce'];
        }
        
        if (!empty($nonce_value)) {
            // Try multiple nonce actions
            $nonce_actions = array(
                'fps_save_settings',
                'fps_admin_nonce',
                'fps_settings_nonce',
                'fps-facebook-app-options',
                'fps-account-options',
                'fps-posting-options',
                'fps-advanced-options'
            );
            
            foreach ($nonce_actions as $action) {
                if (wp_verify_nonce($nonce_value, $action)) {
                    $nonce_verified = true;
                    FPS_Logger::info("Settings nonce verified with action: {$action}");
                    break;
                }
            }
        }
        
        if (!$nonce_verified) {
            FPS_Logger::error('Settings save - nonce verification failed. Value: ' . substr($nonce_value, 0, 10) . '...');
            wp_die(__('Security check failed', 'facebook-post-scheduler'));
        }
    }
    
    /**
     * Section callbacks
     */
    public function facebook_app_section_callback() {
        echo '<p>' . __('Configure your Facebook App credentials. You need to create a Facebook App first.', 'facebook-post-scheduler') . '</p>';
    }
    
    public function account_section_callback() {
        echo '<p>' . __('Connect your Facebook account to access your pages.', 'facebook-post-scheduler') . '</p>';
    }
    
    public function posting_section_callback() {
        echo '<p>' . __('Configure default posting behavior and preferences.', 'facebook-post-scheduler') . '</p>';
    }
    
    public function advanced_section_callback() {
        echo '<p>' . __('Advanced configuration options for power users.', 'facebook-post-scheduler') . '</p>';
    }
    
    /**
     * Field callbacks
     */
    public function app_id_field_callback() {
        $value = get_option('fps_facebook_app_id', '');
        echo '<input type="text" id="fps_facebook_app_id" name="fps_facebook_app_id" value="' . esc_attr($value) . '" class="regular-text" />';
        echo '<p class="description">' . __('Your Facebook App ID from the Facebook Developer Console', 'facebook-post-scheduler') . '</p>';
    }
    
    public function app_secret_field_callback() {
        $value = get_option('fps_facebook_app_secret', '');
        echo '<input type="password" id="fps_facebook_app_secret" name="fps_facebook_app_secret" value="' . esc_attr($value) . '" class="regular-text" />';
        echo '<p class="description">' . __('Your Facebook App Secret (keep this secure!)', 'facebook-post-scheduler') . '</p>';
    }
    
    public function default_status_field_callback() {
        $settings = get_option('fps_post_settings', array());
        $value = isset($settings['default_status']) ? $settings['default_status'] : 'published';
        
        echo '<select name="fps_post_settings[default_status]">';
        echo '<option value="published"' . selected($value, 'published', false) . '>' . __('Published', 'facebook-post-scheduler') . '</option>';
        echo '<option value="draft"' . selected($value, 'draft', false) . '>' . __('Draft', 'facebook-post-scheduler') . '</option>';
        echo '</select>';
        echo '<p class="description">' . __('Default status for new posts', 'facebook-post-scheduler') . '</p>';
    }
    
    public function auto_link_preview_field_callback() {
        $settings = get_option('fps_post_settings', array());
        $value = isset($settings['auto_link_preview']) ? $settings['auto_link_preview'] : true;
        
        echo '<label>';
        echo '<input type="checkbox" name="fps_post_settings[auto_link_preview]" value="1"' . checked($value, true, false) . ' />';
        echo ' ' . __('Automatically generate link previews', 'facebook-post-scheduler');
        echo '</label>';
        echo '<p class="description">' . __('When enabled, Facebook will automatically generate previews for links in your posts', 'facebook-post-scheduler') . '</p>';
    }
    
    public function image_quality_field_callback() {
        $settings = get_option('fps_post_settings', array());
        $value = isset($settings['image_quality']) ? $settings['image_quality'] : 'high';
        
        echo '<select name="fps_post_settings[image_quality]">';
        echo '<option value="high"' . selected($value, 'high', false) . '>' . __('High Quality', 'facebook-post-scheduler') . '</option>';
        echo '<option value="medium"' . selected($value, 'medium', false) . '>' . __('Medium Quality', 'facebook-post-scheduler') . '</option>';
        echo '<option value="low"' . selected($value, 'low', false) . '>' . __('Low Quality (Faster Upload)', 'facebook-post-scheduler') . '</option>';
        echo '</select>';
        echo '<p class="description">' . __('Image quality for uploaded photos', 'facebook-post-scheduler') . '</p>';
    }
    
    public function facebook_scheduling_field_callback() {
        $settings = get_option('fps_post_settings', array());
        $value = isset($settings['use_facebook_scheduling']) ? $settings['use_facebook_scheduling'] : true;
        
        echo '<label>';
        echo '<input type="checkbox" name="fps_post_settings[use_facebook_scheduling]" value="1"' . checked($value, true, false) . ' />';
        echo ' ' . __('Use Facebook\'s native scheduling (recommended)', 'facebook-post-scheduler');
        echo '</label>';
        echo '<p class="description">' . __('When enabled, posts will be scheduled directly with Facebook. Otherwise, WordPress cron will be used as backup.', 'facebook-post-scheduler') . '</p>';
    }
    
    public function enable_logging_field_callback() {
        $settings = get_option('fps_advanced_settings', array());
        $value = isset($settings['enable_logging']) ? $settings['enable_logging'] : true;
        
        echo '<label>';
        echo '<input type="checkbox" name="fps_advanced_settings[enable_logging]" value="1"' . checked($value, true, false) . ' />';
        echo ' ' . __('Enable activity logging', 'facebook-post-scheduler');
        echo '</label>';
        echo '<p class="description">' . __('Log plugin activities for debugging and monitoring', 'facebook-post-scheduler') . '</p>';
    }
    
    public function remove_data_field_callback() {
        $value = get_option('fps_remove_data_on_uninstall', false);
        
        echo '<label>';
        echo '<input type="checkbox" name="fps_remove_data_on_uninstall" value="1"' . checked($value, true, false) . ' />';
        echo ' ' . __('Remove all data when plugin is uninstalled', 'facebook-post-scheduler');
        echo '</label>';
        echo '<p class="description">' . __('Warning: This will permanently delete all scheduled posts, logs, and settings when you uninstall the plugin', 'facebook-post-scheduler') . '</p>';
    }
    
    /**
     * Sanitize callbacks
     */
    public function sanitize_selected_pages($input) {
        if (!is_array($input)) {
            return array();
        }
        
        return array_map('sanitize_text_field', $input);
    }
    
    public function sanitize_post_settings($input) {
        if (!is_array($input)) {
            return array();
        }
        
        $sanitized = array();
        
        if (isset($input['default_status'])) {
            $sanitized['default_status'] = in_array($input['default_status'], array('published', 'draft')) 
                ? $input['default_status'] : 'published';
        }
        
        $sanitized['auto_link_preview'] = !empty($input['auto_link_preview']);
        $sanitized['use_facebook_scheduling'] = !empty($input['use_facebook_scheduling']);
        
        if (isset($input['image_quality'])) {
            $sanitized['image_quality'] = in_array($input['image_quality'], array('high', 'medium', 'low')) 
                ? $input['image_quality'] : 'high';
        }
        
        return $sanitized;
    }
    
    public function sanitize_advanced_settings($input) {
        if (!is_array($input)) {
            return array();
        }
        
        $sanitized = array();
        
        $sanitized['enable_logging'] = !empty($input['enable_logging']);
        
        if (isset($input['log_retention_days'])) {
            $sanitized['log_retention_days'] = max(1, intval($input['log_retention_days']));
        }
        
        $sanitized['remove_data_on_uninstall'] = !empty($input['remove_data_on_uninstall']);
        
        return $sanitized;
    }
}