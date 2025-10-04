<?php
/**
 * Settings Template - Fixed with proper tabs and URLs
 */

if (!defined('ABSPATH')) {
    exit;
}

// Initialize settings manager
$settings_manager = new FPS_Settings();
$current_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'app';

// Get data for display
$app_id = get_option('fps_facebook_app_id', '');
$app_secret = get_option('fps_facebook_app_secret', '');
$user_id = get_current_user_id();
$token_manager = new FPS_Token_Manager();
$user_token = $token_manager->get_user_token($user_id);
$pages = get_user_meta($user_id, 'fps_facebook_pages', true);
$selected_pages = get_option('fps_selected_pages', array());
$post_settings = get_option('fps_post_settings', array());
$advanced_settings = get_option('fps_advanced_settings', array());

if (!$pages) {
    $pages = array();
}
?>

<div class="wrap fps-admin">
    <h1><?php _e('Facebook Post Scheduler Settings', 'facebook-post-scheduler'); ?></h1>
    
    <!-- Settings Navigation -->
    <nav class="nav-tab-wrapper fps-nav-tabs" role="tablist">
        <a href="#tab=app" 
           class="nav-tab fps-nav-tab <?php echo $current_tab === 'app' ? 'nav-tab-active' : ''; ?>" 
           data-tab="app" 
           role="tab" 
           aria-selected="<?php echo $current_tab === 'app' ? 'true' : 'false'; ?>"
           aria-controls="fps-tab-app">
            <span class="dashicons dashicons-admin-settings"></span>
            <?php _e('Facebook App', 'facebook-post-scheduler'); ?>
        </a>
        
        <a href="#tab=account" 
           class="nav-tab fps-nav-tab <?php echo $current_tab === 'account' ? 'nav-tab-active' : ''; ?>" 
           data-tab="account" 
           role="tab" 
           aria-selected="<?php echo $current_tab === 'account' ? 'true' : 'false'; ?>"
           aria-controls="fps-tab-account">
            <span class="dashicons dashicons-admin-users"></span>
            <?php _e('Account', 'facebook-post-scheduler'); ?>
        </a>
        
        <a href="#tab=pages" 
           class="nav-tab fps-nav-tab <?php echo $current_tab === 'pages' ? 'nav-tab-active' : ''; ?>" 
           data-tab="pages" 
           role="tab" 
           aria-selected="<?php echo $current_tab === 'pages' ? 'true' : 'false'; ?>"
           aria-controls="fps-tab-pages">
            <span class="dashicons dashicons-facebook"></span>
            <?php _e('Pages', 'facebook-post-scheduler'); ?>
        </a>
        
        <a href="#tab=posting" 
           class="nav-tab fps-nav-tab <?php echo $current_tab === 'posting' ? 'nav-tab-active' : ''; ?>" 
           data-tab="posting" 
           role="tab" 
           aria-selected="<?php echo $current_tab === 'posting' ? 'true' : 'false'; ?>"
           aria-controls="fps-tab-posting">
            <span class="dashicons dashicons-edit"></span>
            <?php _e('Posting', 'facebook-post-scheduler'); ?>
        </a>
        
        <a href="#tab=advanced" 
           class="nav-tab fps-nav-tab <?php echo $current_tab === 'advanced' ? 'nav-tab-active' : ''; ?>" 
           data-tab="advanced" 
           role="tab" 
           aria-selected="<?php echo $current_tab === 'advanced' ? 'true' : 'false'; ?>"
           aria-controls="fps-tab-advanced">
            <span class="dashicons dashicons-admin-tools"></span>
            <?php _e('Advanced', 'facebook-post-scheduler'); ?>
        </a>
    </nav>
    
    <!-- Facebook App Tab -->
    <div id="fps-tab-app" 
         class="fps-tab-content <?php echo $current_tab === 'app' ? 'active' : ''; ?>" 
         role="tabpanel" 
         aria-labelledby="tab-app"
         <?php echo $current_tab !== 'app' ? 'style="display: none;"' : ''; ?>>
        
        <form method="post" action="options.php" class="fps-settings-form">
            <?php settings_fields('fps_facebook_app'); ?>
            <?php wp_nonce_field('fps_save_settings', 'fps_settings_nonce'); ?>
            <input type="hidden" name="tab" value="app">
            
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="fps_facebook_app_id"><?php _e('Facebook App ID', 'facebook-post-scheduler'); ?></label>
                        </th>
                        <td>
                            <input type="text" 
                                   id="fps_facebook_app_id" 
                                   name="fps_facebook_app_id" 
                                   value="<?php echo esc_attr($app_id); ?>" 
                                   class="regular-text" 
                                   required />
                            <p class="description"><?php _e('Your Facebook App ID from the Facebook Developer Console', 'facebook-post-scheduler'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="fps_facebook_app_secret"><?php _e('Facebook App Secret', 'facebook-post-scheduler'); ?></label>
                        </th>
                        <td>
                            <input type="password" 
                                   id="fps_facebook_app_secret" 
                                   name="fps_facebook_app_secret" 
                                   value="<?php echo esc_attr($app_secret); ?>" 
                                   class="regular-text" 
                                   required />
                            <p class="description"><?php _e('Your Facebook App Secret (keep this secure!)', 'facebook-post-scheduler'); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>
            
            <?php if ($app_id && $app_secret): ?>
            <div class="fps-app-status notice notice-success inline">
                <p>
                    <span class="dashicons dashicons-yes-alt"></span>
                    <?php _e('Facebook App configured successfully', 'facebook-post-scheduler'); ?>
                </p>
            </div>
            <?php endif; ?>
            
            <?php submit_button(__('Save Facebook App Settings', 'facebook-post-scheduler')); ?>
        </form>
    </div>
    
    <!-- Account Tab -->
    <div id="fps-tab-account" 
         class="fps-tab-content <?php echo $current_tab === 'account' ? 'active' : ''; ?>" 
         role="tabpanel" 
         aria-labelledby="tab-account"
         <?php echo $current_tab !== 'account' ? 'style="display: none;"' : ''; ?>>
        
        <div class="postbox">
            <div class="postbox-header">
                <h2><?php _e('Facebook Account Connection', 'facebook-post-scheduler'); ?></h2>
            </div>
            <div class="inside">
                <?php if ($user_token): ?>
                <div class="fps-account-connected">
                    <div class="fps-connection-status notice notice-success inline">
                        <p>
                            <span class="dashicons dashicons-yes-alt"></span>
                            <?php _e('Facebook account connected successfully', 'facebook-post-scheduler'); ?>
                        </p>
                    </div>
                    
                    <div class="fps-account-actions">
                        <button type="button" id="fps-test-connection" class="button">
                            <span class="dashicons dashicons-admin-network"></span>
                            <?php _e('Test Connection', 'facebook-post-scheduler'); ?>
                        </button>
                        
                        <button type="button" id="fps-refresh-pages" class="button">
                            <span class="dashicons dashicons-update"></span>
                            <?php _e('Refresh Pages', 'facebook-post-scheduler'); ?>
                        </button>
                        
                        <button type="button" id="fps-diagnose-pages" class="button">
                            <span class="dashicons dashicons-search"></span>
                            <?php _e('Diagnose Pages Issue', 'facebook-post-scheduler'); ?>
                        </button>
                        
                        <button type="button" id="fps-disconnect-facebook" class="button button-secondary">
                            <span class="dashicons dashicons-dismiss"></span>
                            <?php _e('Disconnect', 'facebook-post-scheduler'); ?>
                        </button>
                    </div>
                </div>
                <?php else: ?>
                <div class="fps-account-disconnected">
                    <?php if ($app_id && $app_secret): ?>
                    <p><?php _e('Connect your Facebook account to start scheduling posts.', 'facebook-post-scheduler'); ?></p>
                    
                    <?php
                    $facebook_api = new FPS_Facebook_API(new FPS_Token_Manager());
                    $redirect_uri = admin_url('admin.php?page=fps-settings');
                    $login_url = $facebook_api->get_login_url($redirect_uri);
                    ?>
                    
                    <?php if ($login_url): ?>
                    <a href="<?php echo esc_url($login_url); ?>" class="button button-primary button-large">
                        <span class="dashicons dashicons-facebook"></span>
                        <?php _e('Connect Facebook Account', 'facebook-post-scheduler'); ?>
                    </a>
                    <?php else: ?>
                    <div class="notice notice-error inline">
                        <p><?php _e('Unable to generate Facebook login URL. Please check your App ID and App Secret.', 'facebook-post-scheduler'); ?></p>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                    <div class="notice notice-warning inline">
                        <p><?php _e('Please configure your Facebook App ID and App Secret in the Facebook App tab first.', 'facebook-post-scheduler'); ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Queue System Settings -->
        <div class="fps-settings-section">
            <h3><?php _e('Queue System', 'facebook-post-scheduler'); ?></h3>
            <div class="fps-settings-grid">
                <div class="fps-setting-item">
                    <label for="fps_enable_queue_system">
                        <input type="checkbox" 
                               id="fps_enable_queue_system" 
                               name="fps_enable_queue_system" 
                               value="yes" 
                               <?php checked(get_option('fps_enable_queue_system', 'yes'), 'yes'); ?>>
                        <?php _e('Enable Queue System', 'facebook-post-scheduler'); ?>
                    </label>
                    <p class="description">
                        <?php _e('Enable queue system to process large batches of posts gradually to avoid Facebook API limits.', 'facebook-post-scheduler'); ?>
                    </p>
                </div>

                <div class="fps-setting-item">
                    <label for="fps_queue_batch_size"><?php _e('Batch Size', 'facebook-post-scheduler'); ?></label>
                    <input type="number" 
                           id="fps_queue_batch_size" 
                           name="fps_queue_batch_size" 
                           value="<?php echo esc_attr(get_option('fps_queue_batch_size', 15)); ?>" 
                           min="1" 
                           max="50" 
                           class="small-text">
                    <p class="description">
                        <?php _e('Number of posts to process immediately. Remaining posts will be queued. (Default: 15)', 'facebook-post-scheduler'); ?>
                    </p>
                </div>

                <div class="fps-setting-item">
                    <label for="fps_queue_batch_interval"><?php _e('Batch Interval (minutes)', 'facebook-post-scheduler'); ?></label>
                    <input type="number" 
                           id="fps_queue_batch_interval" 
                           name="fps_queue_batch_interval" 
                           value="<?php echo esc_attr(get_option('fps_queue_batch_interval', 20)); ?>" 
                           min="5" 
                           max="120" 
                           class="small-text">
                    <p class="description">
                        <?php _e('Time interval between processing queued batches in minutes. (Default: 20)', 'facebook-post-scheduler'); ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Pages Tab -->
    <div id="fps-tab-pages" 
         class="fps-tab-content <?php echo $current_tab === 'pages' ? 'active' : ''; ?>" 
         role="tabpanel" 
         aria-labelledby="tab-pages"
         <?php echo $current_tab !== 'pages' ? 'style="display: none;"' : ''; ?>>
        
        <form method="post" action="options.php" class="fps-settings-form">
            <?php settings_fields('fps_account'); ?>
            <?php wp_nonce_field('fps_save_settings', 'fps_settings_nonce'); ?>
            <input type="hidden" name="tab" value="account">
            
            <div class="postbox">
                <div class="postbox-header">
                    <h2><?php _e('Facebook Pages Management', 'facebook-post-scheduler'); ?></h2>
                </div>
                <div class="inside">
                    <?php if (!empty($pages)): ?>
                    <p><?php _e('Select the Facebook pages you want to manage with this plugin:', 'facebook-post-scheduler'); ?></p>
                    
                    <div class="fps-pages-list">
                        <?php foreach ($pages as $page): ?>
                        <div class="fps-page-item">
                            <label>
                                <input type="checkbox" 
                                       name="fps_selected_pages[]" 
                                       value="<?php echo esc_attr($page['id']); ?>" 
                                       <?php checked(in_array($page['id'], $selected_pages)); ?> />
                                
                                <div class="fps-page-info">
                                    <?php if (isset($page['picture']['data']['url'])): ?>
                                    <img src="<?php echo esc_url($page['picture']['data']['url']); ?>" 
                                         alt="" 
                                         class="fps-page-avatar" />
                                    <?php endif; ?>
                                    
                                    <div class="fps-page-details">
                                        <div class="fps-page-name"><?php echo esc_html($page['name']); ?></div>
                                        <div class="fps-page-meta">
                                            <?php if (isset($page['category'])): ?>
                                            <span class="fps-page-category"><?php echo esc_html($page['category']); ?></span>
                                            <?php endif; ?>
                                            
                                            <?php if (isset($page['fan_count'])): ?>
                                            <span class="fps-page-fans">
                                                <?php printf(__('%s followers', 'facebook-post-scheduler'), number_format($page['fan_count'])); ?>
                                            </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <?php submit_button(__('Save Selected Pages', 'facebook-post-scheduler')); ?>
                    
                    <?php else: ?>
                    <div class="fps-empty-state">
                        <span class="dashicons dashicons-facebook"></span>
                        <p><?php _e('No Facebook pages found. Make sure you have admin access to at least one Facebook page.', 'facebook-post-scheduler'); ?></p>
                        
                        <?php if ($user_token): ?>
                        <button type="button" id="fps-refresh-pages" class="button">
                            <span class="dashicons dashicons-update"></span>
                            <?php _e('Refresh Pages', 'facebook-post-scheduler'); ?>
                        </button>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
    
    <!-- Posting Tab -->
    <div id="fps-tab-posting" 
         class="fps-tab-content <?php echo $current_tab === 'posting' ? 'active' : ''; ?>" 
         role="tabpanel" 
         aria-labelledby="tab-posting"
         <?php echo $current_tab !== 'posting' ? 'style="display: none;"' : ''; ?>>
        
        <form method="post" action="options.php" class="fps-settings-form">
            <?php settings_fields('fps_posting'); ?>
            <?php wp_nonce_field('fps_save_settings', 'fps_settings_nonce'); ?>
            <input type="hidden" name="tab" value="posting">
            
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><?php _e('Default Post Status', 'facebook-post-scheduler'); ?></th>
                        <td>
                            <select name="fps_post_settings[default_status]">
                                <option value="published" <?php selected(isset($post_settings['default_status']) ? $post_settings['default_status'] : 'published', 'published'); ?>>
                                    <?php _e('Published', 'facebook-post-scheduler'); ?>
                                </option>
                                <option value="draft" <?php selected(isset($post_settings['default_status']) ? $post_settings['default_status'] : 'published', 'draft'); ?>>
                                    <?php _e('Draft', 'facebook-post-scheduler'); ?>
                                </option>
                            </select>
                            <p class="description"><?php _e('Default status for new posts', 'facebook-post-scheduler'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Link Preview', 'facebook-post-scheduler'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="fps_post_settings[auto_link_preview]" 
                                       value="1" 
                                       <?php checked(isset($post_settings['auto_link_preview']) ? $post_settings['auto_link_preview'] : true, true); ?> />
                                <?php _e('Automatically generate link previews', 'facebook-post-scheduler'); ?>
                            </label>
                            <p class="description"><?php _e('When enabled, Facebook will automatically generate previews for links in your posts', 'facebook-post-scheduler'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Scheduling Method', 'facebook-post-scheduler'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="fps_post_settings[use_facebook_scheduling]" 
                                       value="1" 
                                       <?php checked(isset($post_settings['use_facebook_scheduling']) ? $post_settings['use_facebook_scheduling'] : true, true); ?> />
                                <?php _e('Use Facebook\'s native scheduling (recommended)', 'facebook-post-scheduler'); ?>
                            </label>
                            <p class="description"><?php _e('When enabled, posts will be scheduled directly with Facebook. Otherwise, WordPress cron will be used as backup.', 'facebook-post-scheduler'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Image Quality', 'facebook-post-scheduler'); ?></th>
                        <td>
                            <select name="fps_post_settings[image_quality]">
                                <option value="high" <?php selected(isset($post_settings['image_quality']) ? $post_settings['image_quality'] : 'high', 'high'); ?>>
                                    <?php _e('High Quality', 'facebook-post-scheduler'); ?>
                                </option>
                                <option value="medium" <?php selected(isset($post_settings['image_quality']) ? $post_settings['image_quality'] : 'high', 'medium'); ?>>
                                    <?php _e('Medium Quality', 'facebook-post-scheduler'); ?>
                                </option>
                                <option value="low" <?php selected(isset($post_settings['image_quality']) ? $post_settings['image_quality'] : 'high', 'low'); ?>>
                                    <?php _e('Low Quality (Faster Upload)', 'facebook-post-scheduler'); ?>
                                </option>
                            </select>
                            <p class="description"><?php _e('Image quality for uploaded photos', 'facebook-post-scheduler'); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>
            
            <?php submit_button(__('Save Posting Settings', 'facebook-post-scheduler')); ?>
        </form>
    </div>
    
    <!-- Advanced Tab -->
    <div id="fps-tab-advanced" 
         class="fps-tab-content <?php echo $current_tab === 'advanced' ? 'active' : ''; ?>" 
         role="tabpanel" 
         aria-labelledby="tab-advanced"
         <?php echo $current_tab !== 'advanced' ? 'style="display: none;"' : ''; ?>>
        
        <form method="post" action="options.php" class="fps-settings-form">
            <?php settings_fields('fps_advanced'); ?>
            <?php wp_nonce_field('fps_save_settings', 'fps_settings_nonce'); ?>
            <input type="hidden" name="tab" value="advanced">
            
            <table class="form-table" role="presentation">
                <tbody>
                    <tr>
                        <th scope="row"><?php _e('Logging', 'facebook-post-scheduler'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="fps_advanced_settings[enable_logging]" 
                                       value="1" 
                                       <?php checked(isset($advanced_settings['enable_logging']) ? $advanced_settings['enable_logging'] : true, true); ?> />
                                <?php _e('Enable activity logging', 'facebook-post-scheduler'); ?>
                            </label>
                            <p class="description"><?php _e('Log plugin activities for debugging and monitoring', 'facebook-post-scheduler'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php _e('Data Cleanup', 'facebook-post-scheduler'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="fps_remove_data_on_uninstall" 
                                       value="1" 
                                       <?php checked(get_option('fps_remove_data_on_uninstall', false), true); ?> />
                                <?php _e('Remove all data when plugin is uninstalled', 'facebook-post-scheduler'); ?>
                            </label>
                            <p class="description"><?php _e('Warning: This will permanently delete all scheduled posts, logs, and settings when you uninstall the plugin', 'facebook-post-scheduler'); ?></p>
                        </td>
                    </tr>
                </tbody>
            </table>
            
            <!-- System Information -->
            <div class="postbox">
                <div class="postbox-header">
                    <h2><?php _e('System Information', 'facebook-post-scheduler'); ?></h2>
                </div>
                <div class="inside">
                    <table class="widefat fps-system-info">
                        <tbody>
                            <tr>
                                <td><strong><?php _e('Plugin Version', 'facebook-post-scheduler'); ?></strong></td>
                                <td><?php echo FPS_VERSION; ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('WordPress Version', 'facebook-post-scheduler'); ?></strong></td>
                                <td><?php echo get_bloginfo('version'); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('PHP Version', 'facebook-post-scheduler'); ?></strong></td>
                                <td><?php echo PHP_VERSION; ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('Database Version', 'facebook-post-scheduler'); ?></strong></td>
                                <td><?php echo get_option('fps_db_version', '0.0.0'); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('WordPress Cron', 'facebook-post-scheduler'); ?></strong></td>
                                <td>
                                    <?php if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON): ?>
                                    <span class="fps-status-warning"><?php _e('Disabled', 'facebook-post-scheduler'); ?></span>
                                    <?php else: ?>
                                    <span class="fps-status-ok"><?php _e('Enabled', 'facebook-post-scheduler'); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('Plugin Timezone', 'facebook-post-scheduler'); ?></strong></td>
                                <td>
                                    <?php 
                                    $timezone_info = FPS_Timezone_Manager::get_timezone_info();
                                    echo esc_html($timezone_info['display_name'] . ' - ' . $timezone_info['current_time']);
                                    ?>
                                </td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('Facebook Graph API', 'facebook-post-scheduler'); ?></strong></td>
                                <td>v23.0</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <?php submit_button(__('Save Advanced Settings', 'facebook-post-scheduler')); ?>
        </form>
    </div>
</div>