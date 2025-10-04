<?php
/**
 * AJAX Handler Class
 * 
 * Handles all AJAX requests with proper security and Facebook API integration
 */

if (!defined('ABSPATH')) {
    exit;
}

class FPS_Ajax_Handler {
    
    /**
     * Facebook API instance
     * @var FPS_Facebook_API
     */
    private $facebook_api;
    
    /**
     * Scheduler instance
     * @var FPS_Scheduler
     */
    private $scheduler;
    
    /**
     * Token manager instance
     * @var FPS_Token_Manager
     */
    private $token_manager;
    
    /**
     * Constructor
     * 
     * @param FPS_Facebook_API $facebook_api Facebook API instance
     * @param FPS_Scheduler $scheduler Scheduler instance
     * @param FPS_Token_Manager $token_manager Token manager instance
     */
    public function __construct($facebook_api, $scheduler, $token_manager) {
        $this->facebook_api = $facebook_api;
        $this->scheduler = $scheduler;
        $this->token_manager = $token_manager;
        
        // Register AJAX handlers
        add_action('wp_ajax_fps_schedule_post', array($this, 'handle_schedule_post'));
        add_action('wp_ajax_fps_get_post_preview', array($this, 'handle_get_post_preview'));
        add_action('wp_ajax_fps_get_link_preview', array($this, 'handle_get_link_preview'));
        add_action('wp_ajax_fps_upload_media', array($this, 'handle_upload_media'));
        add_action('wp_ajax_fps_save_draft', array($this, 'handle_save_draft'));
        add_action('wp_ajax_fps_edit_post', array($this, 'handle_edit_post'));
        add_action('wp_ajax_fps_delete_post', array($this, 'handle_delete_post'));
        add_action('wp_ajax_fps_test_connection', array($this, 'handle_test_connection'));
        add_action('wp_ajax_fps_disconnect_facebook', array($this, 'handle_disconnect_facebook'));
        add_action('wp_ajax_fps_refresh_pages', array($this, 'handle_refresh_pages'));
        add_action('wp_ajax_fps_diagnose_pages', array($this, 'handle_diagnose_pages'));
        
        // Calendar AJAX handlers
        add_action('wp_ajax_fps_create_recurring_time', array($this, 'handle_create_recurring_time'));
        add_action('wp_ajax_fps_update_recurring_time', array($this, 'handle_update_recurring_time'));
        add_action('wp_ajax_fps_delete_recurring_time', array($this, 'handle_delete_recurring_time'));
        add_action('wp_ajax_fps_pause_recurring_time', array($this, 'handle_pause_recurring_time'));
        add_action('wp_ajax_fps_resume_recurring_time', array($this, 'handle_resume_recurring_time'));
        add_action('wp_ajax_fps_toggle_recurring_time', array($this, 'handle_toggle_recurring_time'));
        add_action('wp_ajax_fps_get_calendar_data', array($this, 'handle_get_calendar_data'));
    }
    
    /**
     * Verify nonce with multiple fallbacks
     * 
     * @param string $action Nonce action
     * @return bool Valid nonce
     */
    private function verify_nonce($action) {
        $nonce_value = '';
        
        // Check multiple possible nonce locations
        if (isset($_POST['nonce'])) {
            $nonce_value = $_POST['nonce'];
        } elseif (isset($_POST['_wpnonce'])) {
            $nonce_value = $_POST['_wpnonce'];
        } elseif (isset($_POST['fps_nonce'])) {
            $nonce_value = $_POST['fps_nonce'];
        } elseif (isset($_REQUEST['nonce'])) {
            $nonce_value = $_REQUEST['nonce'];
        }
        
        if (empty($nonce_value)) {
            FPS_Logger::error("No nonce found for action: {$action}");
            return false;
        }
        
        // Try multiple nonce actions for compatibility
        $nonce_actions = array(
            $action,
            'fps_admin_nonce',
            'fps_schedule_post_nonce',
            'fps_settings_nonce',
            'fps_multi_nonce'
        );
        
        foreach ($nonce_actions as $nonce_action) {
            if (wp_verify_nonce($nonce_value, $nonce_action)) {
                FPS_Logger::debug("Nonce verified successfully with action: {$nonce_action}");
                return true;
            }
        }
        
        FPS_Logger::error("Nonce verification failed for action: {$action}, value: " . substr($nonce_value, 0, 10) . '...');
        return false;
    }
    
    /**
     * Handle schedule post AJAX request
     */
    public function handle_schedule_post() {
        FPS_Logger::info('[FPS] AJAX: Schedule post handler called');
        
        // Verify nonce
        if (!$this->verify_nonce('fps_schedule_post_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        // Get and validate form data
        $page_id = sanitize_text_field($_POST['page_id']);
        $message = wp_kses_post($_POST['message']);
        $link = !empty($_POST['link']) ? esc_url_raw($_POST['link']) : '';
        $scheduled_date = sanitize_text_field($_POST['scheduled_date']);
        $scheduled_time = sanitize_text_field($_POST['scheduled_time']);
        $share_to_story = !empty($_POST['share_to_story']);
        
        // Validate required fields
        if (empty($page_id) || empty($message) || empty($scheduled_date) || empty($scheduled_time)) {
            wp_send_json_error(array('message' => __('Please fill in all required fields', 'facebook-post-scheduler')));
        }
        
        // Combine date and time
        $scheduled_datetime = $scheduled_date . ' ' . $scheduled_time . ':00';
        
        // Validate future time in São Paulo timezone
        $timezone = new DateTimeZone('America/Sao_Paulo');
        $scheduled_dt = new DateTime($scheduled_datetime, $timezone);
        $now = new DateTime('now', $timezone);
        $min_future = clone $now;
        $min_future->modify('+10 minutes');
        
        if ($scheduled_dt < $min_future) {
            wp_send_json_error(array('message' => __('Scheduled time must be at least 10 minutes in the future', 'facebook-post-scheduler')));
        }
        
        // Prepare post data
        $post_data = array(
            'page_id' => $page_id,
            'message' => $message,
            'link' => $link,
            'scheduled_time' => $scheduled_datetime,
            'share_to_story' => $share_to_story
        );
        
        // Handle media data
        if (!empty($_POST['media_data'])) {
            $media_data = json_decode(stripslashes($_POST['media_data']), true);
            
            if ($media_data && !empty($media_data['items'])) {
                $post_data['post_type'] = $media_data['type'];
                
                if ($media_data['type'] === 'carousel') {
                    $carousel_ids = array();
                    foreach ($media_data['items'] as $item) {
                        if ($item['type'] === 'image') {
                            $carousel_ids[] = $item['id'];
                        }
                    }
                    $post_data['carousel_ids'] = json_encode($carousel_ids);
                } else {
                    $item = $media_data['items'][0];
                    if ($item['type'] === 'image') {
                        $post_data['image_id'] = $item['id'];
                    } elseif ($item['type'] === 'video') {
                        $post_data['video_id'] = $item['id'];
                    }
                }
            }
        }
        
        // Schedule the post
        $post_id = $this->scheduler->schedule_post($post_data);
        
        if ($post_id) {
            wp_send_json_success(array(
                'message' => __('Post scheduled successfully!', 'facebook-post-scheduler'),
                'post_id' => $post_id,
                'redirect' => admin_url('admin.php?page=fps-scheduled-posts')
            ));
        } else {
            wp_send_json_error(array('message' => __('Failed to schedule post', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle get post preview AJAX request
     */
    public function handle_get_post_preview() {
        // Verify nonce
        if (!$this->verify_nonce('fps_schedule_post_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        $page_id = sanitize_text_field($_POST['page_id']);
        $message = wp_kses_post($_POST['message']);
        $link = !empty($_POST['link']) ? esc_url_raw($_POST['link']) : '';
        
        // Get page info
        $user_id = get_current_user_id();
        $pages = get_user_meta($user_id, 'fps_facebook_pages', true);
        $page_name = 'Facebook Page';
        $page_avatar = '';
        
        if ($pages) {
            foreach ($pages as $page) {
                if ($page['id'] === $page_id) {
                    $page_name = $page['name'];
                    $page_avatar = isset($page['picture']['data']['url']) ? $page['picture']['data']['url'] : '';
                    break;
                }
            }
        }
        
        // Handle media data
        $media_html = '';
        if (!empty($_POST['media_data'])) {
            $media_data = json_decode(stripslashes($_POST['media_data']), true);
            
            if ($media_data && !empty($media_data['items'])) {
                if ($media_data['type'] === 'carousel' && count($media_data['items']) > 1) {
                    $media_html = '<div class="fps-post-carousel">';
                    $count = 0;
                    foreach ($media_data['items'] as $item) {
                        if ($count < 3) { // Show max 3 images in preview
                            $image_url = wp_get_attachment_url($item['id']);
                            if ($image_url) {
                                $media_html .= '<img src="' . esc_url($image_url) . '" class="fps-carousel-image" alt="">';
                                $count++;
                            }
                        }
                    }
                    if (count($media_data['items']) > 3) {
                        $media_html .= '<div class="fps-carousel-more">+' . (count($media_data['items']) - 3) . '</div>';
                    }
                    $media_html .= '</div>';
                } else {
                    $item = $media_data['items'][0];
                    $attachment_url = wp_get_attachment_url($item['id']);
                    
                    if ($attachment_url) {
                        if ($item['type'] === 'image') {
                            $media_html = '<img src="' . esc_url($attachment_url) . '" class="fps-post-image" alt="">';
                        } elseif ($item['type'] === 'video') {
                            $media_html = '<video src="' . esc_url($attachment_url) . '" class="fps-post-video" controls></video>';
                        }
                    }
                }
            }
        }
        
        // Generate link preview
        $link_html = '';
        if (!empty($link)) {
            $link_preview = $this->get_link_preview_data($link);
            if ($link_preview) {
                $link_html = '<div class="fps-post-link">';
                $link_html .= '<div class="fps-link-preview-card">';
                
                if (!empty($link_preview['image'])) {
                    $link_html .= '<div class="fps-link-image">';
                    $link_html .= '<img src="' . esc_url($link_preview['image']) . '" alt="">';
                    $link_html .= '</div>';
                }
                
                $link_html .= '<div class="fps-link-content">';
                $link_html .= '<div class="fps-link-title">' . esc_html($link_preview['title']) . '</div>';
                if (!empty($link_preview['description'])) {
                    $link_html .= '<div class="fps-link-description">' . esc_html($link_preview['description']) . '</div>';
                }
                $link_html .= '<div class="fps-link-url">' . esc_html(parse_url($link, PHP_URL_HOST)) . '</div>';
                $link_html .= '</div>';
                $link_html .= '</div>';
                $link_html .= '</div>';
            }
        }
        
        // Generate preview HTML
        $preview_html = '<div class="fps-post-preview">';
        $preview_html .= '<div class="fps-post-header">';
        $preview_html .= '<div class="fps-post-avatar">';
        
        if ($page_avatar) {
            $preview_html .= '<img src="' . esc_url($page_avatar) . '" alt="">';
        } else {
            $preview_html .= '<div class="fps-avatar-placeholder">' . esc_html(substr($page_name, 0, 1)) . '</div>';
        }
        
        $preview_html .= '</div>';
        $preview_html .= '<div class="fps-post-info">';
        $preview_html .= '<div class="fps-page-name">' . esc_html($page_name) . '</div>';
        $preview_html .= '<div class="fps-post-time">' . __('Scheduled post', 'facebook-post-scheduler') . '</div>';
        $preview_html .= '</div>';
        $preview_html .= '</div>';
        
        if (!empty($message)) {
            $preview_html .= '<div class="fps-post-content">' . nl2br(esc_html($message)) . '</div>';
        }
        
        if (!empty($media_html)) {
            $preview_html .= '<div class="fps-post-media">' . $media_html . '</div>';
        }
        
        if (!empty($link_html)) {
            $preview_html .= $link_html;
        }
        
        $preview_html .= '<div class="fps-post-actions">';
        $preview_html .= '<span class="fps-action"><span class="dashicons dashicons-thumbs-up"></span> ' . __('Like', 'facebook-post-scheduler') . '</span>';
        $preview_html .= '<span class="fps-action"><span class="dashicons dashicons-admin-comments"></span> ' . __('Comment', 'facebook-post-scheduler') . '</span>';
        $preview_html .= '<span class="fps-action"><span class="dashicons dashicons-share"></span> ' . __('Share', 'facebook-post-scheduler') . '</span>';
        $preview_html .= '</div>';
        $preview_html .= '</div>';
        
        wp_send_json_success(array('preview' => $preview_html));
    }
    
    /**
     * Handle get link preview AJAX request
     */
    public function handle_get_link_preview() {
        // Verify nonce
        if (!$this->verify_nonce('fps_schedule_post_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        $url = esc_url_raw($_POST['url']);
        $force_refresh = !empty($_POST['force_refresh']);
        
        if (empty($url)) {
            wp_send_json_error(array('message' => __('URL is required', 'facebook-post-scheduler')));
        }
        
        $preview_data = $this->get_link_preview_data($url, $force_refresh);
        
        if ($preview_data) {
            wp_send_json_success(array('preview' => $preview_data));
        } else {
            wp_send_json_error(array('message' => __('Failed to load link preview', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle upload media AJAX request
     */
    public function handle_upload_media() {
        // Verify nonce
        if (!$this->verify_nonce('fps_schedule_post_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('upload_files')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        if (empty($_FILES['files'])) {
            wp_send_json_error(array('message' => __('No files uploaded', 'facebook-post-scheduler')));
        }
        
        $media_type = sanitize_text_field($_POST['media_type']);
        $files = $_FILES['files'];
        
        if (!function_exists('wp_handle_upload')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }
        
        $uploaded_attachments = array();
        $file_count = count($files['name']);
        
        for ($i = 0; $i < $file_count; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                $file = array(
                    'name' => $files['name'][$i],
                    'type' => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error' => $files['error'][$i],
                    'size' => $files['size'][$i]
                );
                
                $upload_overrides = array('test_form' => false);
                
                if ($media_type === 'images') {
                    $upload_overrides['mimes'] = array(
                        'jpg|jpeg|jpe' => 'image/jpeg',
                        'gif' => 'image/gif',
                        'png' => 'image/png',
                        'webp' => 'image/webp'
                    );
                }
                
                $upload_result = wp_handle_upload($file, $upload_overrides);
                
                if (!isset($upload_result['error'])) {
                    // Create attachment
                    $attachment_data = array(
                        'post_title' => sanitize_file_name(pathinfo($file['name'], PATHINFO_FILENAME)),
                        'post_content' => '',
                        'post_status' => 'inherit',
                        'post_mime_type' => $file['type']
                    );
                    
                    $attachment_id = wp_insert_attachment($attachment_data, $upload_result['file']);
                    
                    if ($attachment_id) {
                        require_once(ABSPATH . 'wp-admin/includes/image.php');
                        $attachment_metadata = wp_generate_attachment_metadata($attachment_id, $upload_result['file']);
                        wp_update_attachment_metadata($attachment_id, $attachment_metadata);
                        
                        $uploaded_attachments[] = array(
                            'id' => $attachment_id,
                            'url' => $upload_result['url'],
                            'filename' => $file['name'],
                            'type' => $file['type']
                        );
                    }
                }
            }
        }
        
        if (!empty($uploaded_attachments)) {
            wp_send_json_success(array(
                'message' => __('Media uploaded successfully', 'facebook-post-scheduler'),
                'attachments' => $uploaded_attachments,
                'attachment' => $uploaded_attachments[0] // For single file compatibility
            ));
        } else {
            wp_send_json_error(array('message' => __('Failed to upload media', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle save draft AJAX request
     */
    public function handle_save_draft() {
        // Verify nonce
        if (!$this->verify_nonce('fps_schedule_post_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        // Save as draft logic here
        wp_send_json_success(array('message' => __('Draft saved successfully', 'facebook-post-scheduler')));
    }
    
    /**
     * Handle edit post AJAX request
     */
    public function handle_edit_post() {
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $post_id = intval($_POST['post_id']);
        
        // Get post data
        global $wpdb;
        $table_name = $wpdb->prefix . 'fps_scheduled_posts';
        $post = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table_name} WHERE id = %d",
            $post_id
        ));
        
        if ($post) {
            wp_send_json_success(array('post' => $post));
        } else {
            wp_send_json_error(array('message' => __('Post not found', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle delete post AJAX request
     */
    public function handle_delete_post() {
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $post_id = intval($_POST['post_id']);
        
        if ($this->scheduler->delete_scheduled_post($post_id)) {
            wp_send_json_success(array('message' => __('Post deleted successfully', 'facebook-post-scheduler')));
        } else {
            wp_send_json_error(array('message' => __('Failed to delete post', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle test connection AJAX request
     */
    public function handle_test_connection() {
        FPS_Logger::info('[FPS] AJAX: Test connection handler called');
        
        // Verify nonce with multiple fallbacks
        if (!$this->verify_nonce('fps_test_connection')) {
            FPS_Logger::error('[FPS] AJAX: Test connection - nonce verification failed');
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            FPS_Logger::error('[FPS] AJAX: Test connection - insufficient permissions');
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $user_id = get_current_user_id();
        $user_token = $this->token_manager->get_user_token($user_id);
        
        if (!$user_token) {
            FPS_Logger::warning('[FPS] AJAX: Test connection - no user token found');
            wp_send_json_error(array('message' => __('No Facebook account connected', 'facebook-post-scheduler')));
        }
        
        // Test the connection
        $test_result = $this->facebook_api->test_connection($user_token['access_token']);
        
        if ($test_result) {
            FPS_Logger::info('[FPS] AJAX: Test connection - success');
            wp_send_json_success(array('message' => __('Connection test successful!', 'facebook-post-scheduler')));
        } else {
            FPS_Logger::error('[FPS] AJAX: Test connection - failed');
            wp_send_json_error(array('message' => __('Connection test failed. Please reconnect your Facebook account.', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle disconnect Facebook AJAX request
     */
    public function handle_disconnect_facebook() {
        FPS_Logger::info('[FPS] AJAX: Disconnect Facebook handler called');
        
        // Verify nonce with multiple fallbacks
        if (!$this->verify_nonce('fps_disconnect_facebook')) {
            FPS_Logger::error('[FPS] AJAX: Disconnect Facebook - nonce verification failed');
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            FPS_Logger::error('[FPS] AJAX: Disconnect Facebook - insufficient permissions');
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $user_id = get_current_user_id();
        
        // Remove user token
        $this->token_manager->remove_user_token($user_id);
        
        // Remove user pages
        delete_user_meta($user_id, 'fps_facebook_pages');
        
        // Clear selected pages
        delete_option('fps_selected_pages');
        
        FPS_Logger::info('[FPS] AJAX: Facebook account disconnected successfully');
        wp_send_json_success(array('message' => __('Facebook account disconnected successfully', 'facebook-post-scheduler')));
    }
    
    /**
     * Handle refresh pages AJAX request
     */
    public function handle_refresh_pages() {
        FPS_Logger::info('[FPS] AJAX: Refresh pages handler called');
        
        // Verify nonce with multiple fallbacks
        if (!$this->verify_nonce('fps_refresh_pages')) {
            FPS_Logger::error('[FPS] AJAX: Refresh pages - nonce verification failed');
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            FPS_Logger::error('[FPS] AJAX: Refresh pages - insufficient permissions');
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $user_id = get_current_user_id();
        $pages = $this->facebook_api->get_user_pages($user_id);
        
        if ($pages) {
            update_user_meta($user_id, 'fps_facebook_pages', $pages);
            FPS_Logger::info('[FPS] AJAX: Pages refreshed successfully - found ' . count($pages) . ' pages');
            wp_send_json_success(array('message' => sprintf(__('Found %d Facebook pages', 'facebook-post-scheduler'), count($pages))));
        } else {
            FPS_Logger::error('[FPS] AJAX: Refresh pages - no pages found');
            wp_send_json_error(array('message' => __('No pages found. Make sure you have admin access to at least one Facebook page.', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle diagnose pages AJAX request
     */
    public function handle_diagnose_pages() {
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $user_id = get_current_user_id();
        $diagnostic_data = $this->facebook_api->diagnose_pages_issue($user_id);
        
        wp_send_json_success($diagnostic_data);
    }
    
    /**
     * Handle create recurring time AJAX request
     */
    public function handle_create_recurring_time() {
        FPS_Logger::info('[FPS] AJAX: Create recurring time handler called');
        
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            FPS_Logger::error('[FPS] AJAX: Create recurring time - nonce verification failed');
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $time = sanitize_text_field($_POST['time']);
        $days = isset($_POST['days']) ? array_map('intval', $_POST['days']) : array();
        
        if (empty($time) || empty($days)) {
            wp_send_json_error(array('message' => __('Time and days are required', 'facebook-post-scheduler')));
        }
        
        $calendar_manager = new FPS_Calendar_Manager();
        $time_id = $calendar_manager->create_recurring_time(array(
            'time' => $time,
            'days' => $days
        ));
        
        if ($time_id) {
            FPS_Logger::info("[FPS] AJAX: Recurring time created successfully with ID: {$time_id}");
            wp_send_json_success(array('message' => __('Recurring time created successfully!', 'facebook-post-scheduler')));
        } else {
            FPS_Logger::error('[FPS] AJAX: Failed to create recurring time');
            wp_send_json_error(array('message' => __('Failed to create recurring time', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle update recurring time AJAX request
     */
    public function handle_update_recurring_time() {
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $time_id = intval($_POST['time_id']);
        $time = sanitize_text_field($_POST['time']);
        $days = isset($_POST['days']) ? array_map('intval', $_POST['days']) : array();
        
        $calendar_manager = new FPS_Calendar_Manager();
        $result = $calendar_manager->update_recurring_time($time_id, array(
            'time' => $time,
            'days' => $days
        ));
        
        if ($result) {
            wp_send_json_success(array('message' => __('Recurring time updated successfully!', 'facebook-post-scheduler')));
        } else {
            wp_send_json_error(array('message' => __('Failed to update recurring time', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle delete recurring time AJAX request
     */
    public function handle_delete_recurring_time() {
        FPS_Logger::info('[FPS] AJAX: Delete recurring time handler called');
        
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            FPS_Logger::error('[FPS] AJAX: Delete recurring time - nonce verification failed');
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $time_id = intval($_POST['time_id']);
        
        if (!$time_id) {
            FPS_Logger::error('[FPS] AJAX: Delete recurring time - invalid time_id');
            wp_send_json_error(array('message' => __('Invalid time ID', 'facebook-post-scheduler')));
        }
        
        $calendar_manager = new FPS_Calendar_Manager();
        $result = $calendar_manager->delete_recurring_time($time_id);
        
        if ($result) {
            FPS_Logger::info("[FPS] AJAX: Recurring time deleted successfully: {$time_id}");
            wp_send_json_success(array('message' => __('Recurring time deleted successfully!', 'facebook-post-scheduler')));
        } else {
            FPS_Logger::error("[FPS] AJAX: Failed to delete recurring time: {$time_id}");
            wp_send_json_error(array('message' => __('Failed to delete recurring time', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle pause recurring time AJAX request
     */
    public function handle_pause_recurring_time() {
        FPS_Logger::info('[FPS] AJAX: Pause recurring time handler called');
        
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            FPS_Logger::error('[FPS] AJAX: Pause recurring time - nonce verification failed');
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $time_id = intval($_POST['time_id']);
        
        if (!$time_id) {
            wp_send_json_error(array('message' => __('Invalid time ID', 'facebook-post-scheduler')));
        }
        
        $calendar_manager = new FPS_Calendar_Manager();
        $result = $calendar_manager->update_recurring_time($time_id, array('status' => 'paused'));
        
        if ($result) {
            FPS_Logger::info("[FPS] AJAX: Recurring time paused successfully: {$time_id}");
            wp_send_json_success(array('message' => __('Recurring time paused successfully!', 'facebook-post-scheduler')));
        } else {
            FPS_Logger::error("[FPS] AJAX: Failed to pause recurring time: {$time_id}");
            wp_send_json_error(array('message' => __('Failed to pause recurring time', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle resume recurring time AJAX request
     */
    public function handle_resume_recurring_time() {
        FPS_Logger::info('[FPS] AJAX: Resume recurring time handler called');
        
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            FPS_Logger::error('[FPS] AJAX: Resume recurring time - nonce verification failed');
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $time_id = intval($_POST['time_id']);
        
        if (!$time_id) {
            wp_send_json_error(array('message' => __('Invalid time ID', 'facebook-post-scheduler')));
        }
        
        $calendar_manager = new FPS_Calendar_Manager();
        $result = $calendar_manager->update_recurring_time($time_id, array('status' => 'active'));
        
        if ($result) {
            FPS_Logger::info("[FPS] AJAX: Recurring time resumed successfully: {$time_id}");
            wp_send_json_success(array('message' => __('Recurring time resumed successfully!', 'facebook-post-scheduler')));
        } else {
            FPS_Logger::error("[FPS] AJAX: Failed to resume recurring time: {$time_id}");
            wp_send_json_error(array('message' => __('Failed to resume recurring time', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle toggle recurring time AJAX request (legacy support)
     */
    public function handle_toggle_recurring_time() {
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $time_id = intval($_POST['time_id']);
        $active = !empty($_POST['active']);
        
        $calendar_manager = new FPS_Calendar_Manager();
        $result = $calendar_manager->update_recurring_time($time_id, array('status' => $active ? 'active' : 'paused'));
        
        if ($result) {
            $message = $active ? __('Recurring time activated successfully!', 'facebook-post-scheduler') : __('Recurring time paused successfully!', 'facebook-post-scheduler');
            wp_send_json_success(array('message' => $message));
        } else {
            wp_send_json_error(array('message' => __('Failed to update recurring time', 'facebook-post-scheduler')));
        }
    }
    
    /**
     * Handle get calendar data AJAX request
     */
    public function handle_get_calendar_data() {
        // Verify nonce
        if (!$this->verify_nonce('fps_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        $month = sanitize_text_field($_POST['month']);
        
        $calendar_manager = new FPS_Calendar_Manager();
        $calendar_data = $calendar_manager->get_calendar_data($month);
        
        wp_send_json_success(array('calendar_data' => $calendar_data));
    }
    
    /**
     * Get link preview data
     * 
     * @param string $url URL to preview
     * @param bool $force_refresh Force refresh cache
     * @return array|false Preview data or false
     */
    private function get_link_preview_data($url, $force_refresh = false) {
        // Check cache first
        $cache_key = 'fps_link_preview_' . md5($url);
        
        if (!$force_refresh) {
            $cached_data = get_transient($cache_key);
            if ($cached_data !== false) {
                return $cached_data;
            }
        }
        
        // Fetch URL content
        $response = wp_remote_get($url, array(
            'timeout' => 15,
            'user-agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
        ));
        
        if (is_wp_error($response)) {
            return false;
        }
        
        $html = wp_remote_retrieve_body($response);
        
        if (empty($html)) {
            return false;
        }
        
        // Parse HTML for meta tags
        $preview_data = array(
            'url' => $url,
            'title' => '',
            'description' => '',
            'image' => '',
            'site_name' => ''
        );
        
        // Extract title
        if (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $html, $matches)) {
            $preview_data['title'] = html_entity_decode(trim($matches[1]), ENT_QUOTES, 'UTF-8');
        }
        
        // Extract Open Graph tags
        $og_tags = array(
            'og:title' => 'title',
            'og:description' => 'description',
            'og:image' => 'image',
            'og:site_name' => 'site_name'
        );
        
        foreach ($og_tags as $og_tag => $key) {
            if (preg_match('/<meta[^>]+property=["\']' . preg_quote($og_tag) . '["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i', $html, $matches)) {
                $preview_data[$key] = html_entity_decode(trim($matches[1]), ENT_QUOTES, 'UTF-8');
            }
        }
        
        // Fallback to meta description
        if (empty($preview_data['description'])) {
            if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i', $html, $matches)) {
                $preview_data['description'] = html_entity_decode(trim($matches[1]), ENT_QUOTES, 'UTF-8');
            }
        }
        
        // Set site name from URL if not found
        if (empty($preview_data['site_name'])) {
            $preview_data['site_name'] = parse_url($url, PHP_URL_HOST);
        }
        
        // Cache for 24 hours
        set_transient($cache_key, $preview_data, DAY_IN_SECONDS);
        
        return $preview_data;
    }
}