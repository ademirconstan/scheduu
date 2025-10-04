<?php
/**
 * Multi Scheduler AJAX Handler Class
 * 
 * Handles AJAX requests ONLY for multi-post scheduling - COMPLETELY SEPARATE
 */

if (!defined('ABSPATH')) {
    exit;
}

class FPS_Multi_Ajax {
    
    /**
     * Multi admin instance
     * @var FPS_Multi_Admin
     */
    private $multi_admin;
    
    /**
     * Constructor
     * 
     * @param FPS_Multi_Admin $multi_admin Multi admin instance
     */
    public function __construct($multi_admin) {
        $this->multi_admin = $multi_admin;
        
        // Register AJAX handlers ONLY for multi scheduler
        add_action('wp_ajax_fps_schedule_multi_posts', array($this, 'handle_schedule_multi_posts'));
        add_action('wp_ajax_fps_get_available_time_slots', array($this, 'handle_get_available_time_slots'));
        add_action('wp_ajax_fps_preview_multi_posts', array($this, 'handle_preview_multi_posts'));
        add_action('wp_ajax_fps_clear_multi_files', array($this, 'handle_clear_multi_files'));
        add_action('wp_ajax_fps_group_carousel', array($this, 'handle_group_carousel'));
        add_action('wp_ajax_fps_ungroup_carousel', array($this, 'handle_ungroup_carousel'));
        // Override the main upload handler for multi scheduler with higher priority
        add_action('wp_ajax_fps_upload_media', array($this, 'handle_upload_media'), 5);
        add_action('wp_ajax_fps_load_time_slots', array($this, 'handle_load_time_slots'));
    }
    
    /**
     * Handle multi post scheduling AJAX request
     */
    public function handle_schedule_multi_posts() {
        FPS_Logger::info('[FPS] Multi AJAX: Schedule posts handler called');
        FPS_Logger::info('[FPS] Multi AJAX: POST data keys: ' . implode(', ', array_keys($_POST)));
        
        // Verify nonce with multiple fallbacks
        $nonce_verified = false;
        $nonce_value = '';
        
        if (isset($_POST['nonce'])) {
            $nonce_value = $_POST['nonce'];
        } elseif (isset($_POST['_wpnonce'])) {
            $nonce_value = $_POST['_wpnonce'];
        }
        
        if (!empty($nonce_value)) {
            $nonce_actions = array('fps_multi_nonce', 'fps_admin_nonce', 'fps_schedule_post_nonce');
            foreach ($nonce_actions as $action) {
                if (wp_verify_nonce($nonce_value, $action)) {
                    $nonce_verified = true;
                    FPS_Logger::info("[FPS] Multi AJAX: Nonce verified with action: {$action}");
                    break;
                }
            }
        }
        
        if (!$nonce_verified) {
            FPS_Logger::error('[FPS] Multi AJAX: Schedule posts - invalid_nonce');
            FPS_Logger::error('[FPS] Multi AJAX: Nonce value: ' . substr($nonce_value, 0, 10) . '...');
            wp_send_json_error(array('code' => 'invalid_nonce', 'message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            FPS_Logger::error('[FPS] Multi AJAX: Schedule posts - insufficient permissions');
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $page_id = sanitize_text_field($_POST['page_id']);
        
        // Handle new data structure with posts_data
        if (isset($_POST['posts_data'])) {
            FPS_Logger::info('[FPS] Multi AJAX: Using new posts_data structure');
            $posts_data = json_decode(stripslashes($_POST['posts_data']), true);
            
            if (!is_array($posts_data)) {
                FPS_Logger::error('[FPS] Multi AJAX: Invalid posts_data format');
                wp_send_json_error(array('message' => __('Invalid posts data format', 'facebook-post-scheduler')));
            }
            
            FPS_Logger::info('[FPS] Multi AJAX: Decoded ' . count($posts_data) . ' posts from posts_data');
            FPS_Logger::debug('[FPS] Multi AJAX: Posts data: ' . wp_json_encode($posts_data));
            
            // Initialize multi scheduler
            $token_manager = new FPS_Token_Manager();
            $facebook_api = new FPS_Facebook_API($token_manager);
            $calendar_manager = new FPS_Calendar_Manager();
            $multi_scheduler = new FPS_Multi_Scheduler($facebook_api, $calendar_manager);
            
            // Schedule posts using new method
            $result = $multi_scheduler->schedule_multiple_posts($page_id, $posts_data);
            
        } else {
            // Fallback to old structure for backward compatibility
            FPS_Logger::info('[FPS] Multi AJAX: Using legacy pairs/time_slots structure');
            $pairs = json_decode(stripslashes($_POST['pairs']), true);
            $time_slots = json_decode(stripslashes($_POST['time_slots']), true);
            $share_to_story_settings = isset($_POST['share_to_story_settings']) ? json_decode(stripslashes($_POST['share_to_story_settings']), true) : array();
            
            // Validate decoded data
            if (!is_array($pairs) || !is_array($time_slots)) {
                FPS_Logger::error('[FPS] Multi AJAX: Invalid legacy data format');
                wp_send_json_error(array('message' => __('Invalid data format', 'facebook-post-scheduler')));
            }
            
            // Extract start date from first time slot
            $selected_date = !empty($time_slots) && isset($time_slots[0]['date']) ? $time_slots[0]['date'] : date('Y-m-d');
            
            FPS_Logger::info('[FPS] Multi AJAX: Legacy - Scheduling ' . count($pairs) . ' posts starting from ' . $selected_date);
            
            $result = $this->multi_admin->handle_multi_scheduling($page_id, $pairs, $selected_date, $time_slots, $share_to_story_settings);
        }
        
        FPS_Logger::info('[FPS] Multi AJAX: Scheduling result: ' . wp_json_encode($result));
        
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }
    
    /**
     * Handle get available time slots AJAX request
     */
    public function handle_get_available_time_slots() {
        // Verify nonce with multiple fallbacks
        $nonce_verified = false;
        $nonce_value = isset($_POST['nonce']) ? $_POST['nonce'] : '';
        
        if (!empty($nonce_value)) {
            $nonce_actions = array('fps_multi_nonce', 'fps_admin_nonce');
            foreach ($nonce_actions as $action) {
                if (wp_verify_nonce($nonce_value, $action)) {
                    $nonce_verified = true;
                    break;
                }
            }
        }
        
        if (!$nonce_verified) {
            FPS_Logger::error('[FPS] [ERROR] Multi - Get time slots: invalid_nonce');
            wp_send_json_error(array('code' => 'invalid_nonce', 'message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            FPS_Logger::error('[FPS] [ERROR] Multi - Get time slots: no_permission');
            wp_send_json_error(array('code' => 'no_permission', 'message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $date = sanitize_text_field($_POST['date']);
        
        FPS_Logger::info("[FPS] [INFO] Multi - Getting available time slots for {$date}");
        
        $calendar_manager = new FPS_Calendar_Manager();
        $available_slots = $calendar_manager->get_available_time_slots($date);
        
        wp_send_json_success(array('available_slots' => $available_slots));
    }
    
    /**
     * Handle preview multi posts AJAX request
     */
    public function handle_preview_multi_posts() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'fps_multi_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $pairs = $_POST['pairs'];
        $page_id = sanitize_text_field($_POST['page_id']);
        $selected_date = sanitize_text_field($_POST['selected_date']);
        $time_slots = $_POST['time_slots'];
        
        FPS_Logger::info("Multi AJAX: Generating preview for " . count($pairs) . " posts");
        
        $previews = $this->multi_admin->generate_preview($pairs, $page_id, $selected_date, $time_slots);
        
        wp_send_json_success(array('previews' => $previews));
    }
    
    /**
     * Handle clear files AJAX request
     */
    public function handle_clear_multi_files() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'fps_multi_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        FPS_Logger::info("Multi AJAX: Clearing uploaded files");
        
        // Clear any temporary files if needed
        wp_send_json_success(array('message' => __('Files cleared successfully', 'facebook-post-scheduler')));
    }
    
    /**
     * Handle group carousel AJAX request
     */
    public function handle_group_carousel() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'fps_multi_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $image_ids = $_POST['image_ids'];
        
        FPS_Logger::info("Multi AJAX: Grouping images as carousel: " . implode(', ', $image_ids));
        
        // Process carousel grouping logic here
        wp_send_json_success(array('message' => __('Images grouped as carousel', 'facebook-post-scheduler')));
    }
    
    /**
     * Handle ungroup carousel AJAX request
     */
    public function handle_ungroup_carousel() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'fps_multi_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'facebook-post-scheduler')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'facebook-post-scheduler')));
        }
        
        $carousel_id = sanitize_text_field($_POST['carousel_id']);
        
        FPS_Logger::info("Multi AJAX: Ungrouping carousel: {$carousel_id}");
        
        // Process carousel ungrouping logic here
        wp_send_json_success(array('message' => __('Carousel ungrouped', 'facebook-post-scheduler')));
    }
    
    /**
     * Handle media upload
     */
    public function handle_upload_media() {
        FPS_Logger::info('[FPS] Multi Ajax: Media upload handler called');
        
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'fps_multi_nonce')) {
            FPS_Logger::error('[FPS] Multi Ajax: Upload media - invalid nonce');
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }

        // Check user capabilities
        if (!current_user_can('manage_options')) {
            FPS_Logger::error('[FPS] Multi Ajax: Upload media - insufficient permissions');
            wp_send_json_error(array('message' => 'Insufficient permissions'));
            return;
        }

        $media_type = isset($_POST['media_type']) ? sanitize_text_field($_POST['media_type']) : '';
        FPS_Logger::info("[FPS] Multi Ajax: Media type: {$media_type}");
        
        if ($media_type === 'images') {
            $this->handle_image_upload();
        } elseif ($media_type === 'texts') {
            $this->handle_text_upload();
        } else {
            FPS_Logger::error("[FPS] Multi Ajax: Invalid media type: {$media_type}");
            wp_send_json_error(array('message' => 'Invalid media type'));
        }
    }
    
    /**
     * Handle load time slots AJAX request for timeline view
     */
    public function handle_load_time_slots() {
        FPS_Logger::info('[FPS] Multi: Load time slots AJAX handler called');
        FPS_Logger::info('[FPS] Multi: POST data: ' . wp_json_encode($_POST));
        
        // Verify nonce with multiple fallbacks
        $nonce_verified = false;
        $nonce_value = isset($_POST['nonce']) ? $_POST['nonce'] : '';
        
        if (!empty($nonce_value)) {
            $nonce_actions = array('fps_multi_nonce', 'fps_admin_nonce');
            foreach ($nonce_actions as $action) {
                if (wp_verify_nonce($nonce_value, $action)) {
                    $nonce_verified = true;
                    FPS_Logger::info("[FPS] Multi: Nonce verified with action: {$action}");
                    break;
                }
            }
        }
        
        if (!$nonce_verified) {
            FPS_Logger::error('[FPS] Multi: Load time slots - invalid nonce. Expected fps_multi_nonce.');
            FPS_Logger::error('[FPS] Multi: Received nonce: ' . substr($nonce_value, 0, 10) . '...');
            wp_send_json_error(array(
                'code' => 'invalid_nonce',
                'message' => __('Security check failed', 'facebook-post-scheduler')
            ));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            FPS_Logger::error('[FPS] Multi: Load time slots - insufficient permissions');
            wp_send_json_error(array(
                'code' => 'no_permission',
                'message' => __('Insufficient permissions', 'facebook-post-scheduler')
            ));
        }
        
        $start_date = sanitize_text_field($_POST['start_date']);
        $range_days = isset($_POST['range_days']) ? intval($_POST['range_days']) : 14;
        $timezone = isset($_POST['timezone']) ? sanitize_text_field($_POST['timezone']) : 'America/Sao_Paulo';
        
        FPS_Logger::info('[FPS] Multi: Parameters - start_date: ' . $start_date . ', range_days: ' . $range_days . ', timezone: ' . $timezone);
        
        if (empty($start_date)) {
            FPS_Logger::error('[FPS] Multi: Load time slots - missing start date');
            wp_send_json_error(array(
                'code' => 'missing_date',
                'message' => __('Start date is required', 'facebook-post-scheduler')
            ));
        }
        
        try {
            // Get calendar manager instance
            $calendar_manager = new FPS_Calendar_Manager();
            
            // Get recurring times from calendar
            $recurring_times = $calendar_manager->get_recurring_times(array('active_only' => true));
            FPS_Logger::info('[FPS] Multi: Found ' . count($recurring_times) . ' recurring times');
            
            if (empty($recurring_times)) {
                FPS_Logger::warning('[FPS] Multi: No recurring times found in Calendar Post');
                wp_send_json_success(array(
                    'days' => array(),
                    'message' => __('No recurring times found. Please create recurring times in Calendar Post first.', 'facebook-post-scheduler')
                ));
                return;
            }
            
            // Generate timeline data
            $timeline_data = $this->generate_timeline_data($start_date, $range_days, $timezone, $recurring_times);
            
            FPS_Logger::info('[FPS] Multi: Timeline data generated successfully');
            FPS_Logger::info('[FPS] Multi: Timeline data: ' . wp_json_encode($timeline_data));
            
            wp_send_json_success($timeline_data);
            
        } catch (Exception $e) {
            FPS_Logger::error('[FPS] Multi: Error loading time slots: ' . $e->getMessage());
            wp_send_json_error(array(
                'code' => 'timeline_error',
                'message' => __('Error loading time slots', 'facebook-post-scheduler'),
                'error' => $e->getMessage()
            ));
        }
    }
    
    /**
     * Generate timeline data for multi scheduler
     * 
     * @param string $start_date Start date
     * @param int $range_days Number of days
     * @param string $timezone Timezone
     * @param array $recurring_times Recurring times
     * @return array Timeline data
     */
    private function generate_timeline_data($start_date, $range_days, $timezone, $recurring_times) {
        FPS_Logger::info('[FPS] Multi: Generating timeline data');
        
        $timeline_data = array(
            'days' => array()
        );
        
        // Validate inputs
        if (empty($start_date) || !is_string($start_date)) {
            FPS_Logger::error('[FPS] Multi: Invalid start_date provided');
            return $timeline_data;
        }
        
        if (!is_array($recurring_times)) {
            FPS_Logger::error('[FPS] Multi: Invalid recurring_times provided');
            $recurring_times = array();
        }
        
        // Create timezone object
        try {
            $tz = new DateTimeZone($timezone);
        } catch (Exception $e) {
            FPS_Logger::error('[FPS] Multi: Invalid timezone: ' . $timezone . ', using default');
            $tz = new DateTimeZone('America/Sao_Paulo');
        }
        
        // Generate days
        try {
            $current_date = new DateTime($start_date, $tz);
        } catch (Exception $e) {
            FPS_Logger::error('[FPS] Multi: Invalid start_date format: ' . $start_date);
            return $timeline_data;
        }
        
        for ($i = 0; $i < $range_days; $i++) {
            $date_str = $current_date->format('Y-m-d');
            $day_of_week = intval($current_date->format('w')); // 0=Sunday, 1=Monday, etc.
            $day_name = $current_date->format('l'); // Full day name in English
            
            FPS_Logger::info('[FPS] Multi: Processing date: ' . $date_str . ' (day of week: ' . $day_of_week . ')');
            
            $day_data = array(
                'date' => $date_str,
                'day_of_week' => $day_of_week,
                'day_name' => $day_name,
                'slots' => array()
            );
            
            // Add time slots for this day
            foreach ($recurring_times as $time) {
                // Validate time data
                if (!is_array($time) || !isset($time['days']) || !isset($time['time']) || !isset($time['id'])) {
                    FPS_Logger::warning('[FPS] Multi: Invalid time data: ' . wp_json_encode($time));
                    continue;
                }
                
                // Ensure days is an array and convert to integers
                $time_days = is_array($time['days']) ? array_map('intval', $time['days']) : array_map('intval', explode(',', $time['days']));
                
                FPS_Logger::info('[FPS] Multi: Checking if day ' . $day_of_week . ' is in time days: ' . implode(',', $time_days));
                
                if (in_array($day_of_week, $time_days)) {
                    // Check if this time slot is already occupied
                    $is_occupied = $this->is_time_slot_occupied($date_str, $time['time']);
                    
                    $day_data['slots'][] = array(
                        'time' => $time['time'],
                        'status' => $is_occupied ? 'occupied' : 'available',
                        'time_id' => $time['id']
                    );
                    
                    FPS_Logger::info('[FPS] Multi: Added slot - time: ' . $time['time'] . ', status: ' . ($is_occupied ? 'occupied' : 'available'));
                }
            }
            
            // Sort slots by time
            usort($day_data['slots'], function($a, $b) {
                return strcmp($a['time'], $b['time']);
            });
            
            FPS_Logger::info('[FPS] Multi: Day ' . $date_str . ' has ' . count($day_data['slots']) . ' slots');
            $timeline_data['days'][] = $day_data;
            $current_date->modify('+1 day');
        }
        
        FPS_Logger::info('[FPS] Multi: Timeline data generation complete - ' . count($timeline_data['days']) . ' days processed');
        
        return $timeline_data;
    }
    
    /**
     * Check if a time slot is occupied
     * 
     * @param string $date Date in Y-m-d format
     * @param string $time Time in H:i format
     * @return bool True if occupied
     */
    private function is_time_slot_occupied($date, $time) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'fps_scheduled_posts';
        $datetime = $date . ' ' . $time . ':00';
        
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_name} 
             WHERE scheduled_time = %s 
             AND status IN ('scheduled', 'scheduled_facebook')",
            $datetime
        ));
        
        return $count > 0;
    }
    
    /**
     * Handle image upload to WordPress media library
     */
    private function handle_image_upload() {
        if (empty($_FILES['files'])) {
            wp_send_json_error(array('message' => 'No files uploaded'));
            return;
        }

        require_once(ABSPATH . 'wp-admin/includes/image.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');

        $attachments = array();
        $errors = array();

        // Handle multiple files
        $files = $_FILES['files'];
        $file_count = count($files['name']);

        FPS_Logger::info("[FPS] Multi Ajax: Processing {$file_count} files for upload");

        for ($i = 0; $i < $file_count; $i++) {
            // Skip if file has error
            if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                $errors[] = "File {$files['name'][$i]}: Upload error {$files['error'][$i]}";
                FPS_Logger::error("[FPS] Multi Ajax: Upload error for {$files['name'][$i]}: {$files['error'][$i]}");
                continue;
            }

            // Validate file type
            $file_type = wp_check_filetype($files['name'][$i]);
            if (!in_array($file_type['type'], array('image/jpeg', 'image/png', 'image/gif', 'image/webp'))) {
                $errors[] = "File {$files['name'][$i]}: Invalid file type";
                FPS_Logger::error("[FPS] Multi Ajax: Invalid file type for {$files['name'][$i]}: {$file_type['type']}");
                continue;
            }

            // Validate file size (10MB max)
            if ($files['size'][$i] > 10 * 1024 * 1024) {
                $errors[] = "File {$files['name'][$i]}: File too large";
                FPS_Logger::error("[FPS] Multi Ajax: File too large: {$files['name'][$i]} ({$files['size'][$i]} bytes)");
                continue;
            }

            // Prepare file array for wp_handle_upload
            $file = array(
                'name' => $files['name'][$i],
                'type' => $files['type'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'error' => $files['error'][$i],
                'size' => $files['size'][$i]
            );

            // Upload file
            $upload_overrides = array('test_form' => false);
            $movefile = wp_handle_upload($file, $upload_overrides);

            if ($movefile && !isset($movefile['error'])) {
                // Create attachment
                $attachment = array(
                    'guid' => $movefile['url'],
                    'post_mime_type' => $movefile['type'],
                    'post_title' => preg_replace('/\\.[^.]+$/', '', basename($movefile['file'])),
                    'post_content' => '',
                    'post_status' => 'inherit'
                );

                $attach_id = wp_insert_attachment($attachment, $movefile['file']);

                if (!is_wp_error($attach_id)) {
                    // Generate metadata
                    $attach_data = wp_generate_attachment_metadata($attach_id, $movefile['file']);
                    wp_update_attachment_metadata($attach_id, $attach_data);

                    $attachments[] = array(
                        'id' => $attach_id,
                        'url' => wp_get_attachment_url($attach_id),
                        'filename' => basename($movefile['file']),
                        'file_path' => $movefile['file']
                    );

                    FPS_Logger::info("[FPS] Multi Ajax: Successfully uploaded image to WordPress: {$files['name'][$i]} (ID: {$attach_id})");
                } else {
                    $errors[] = "File {$files['name'][$i]}: Failed to create attachment";
                    FPS_Logger::error("[FPS] Multi Ajax: Failed to create attachment for {$files['name'][$i]}: " . $attach_id->get_error_message());
                }
            } else {
                $error_msg = isset($movefile['error']) ? $movefile['error'] : 'Unknown upload error';
                $errors[] = "File {$files['name'][$i]}: " . $error_msg;
                FPS_Logger::error("[FPS] Multi Ajax: Failed to upload {$files['name'][$i]}: " . $error_msg);
            }
        }

        // Return response using proper WordPress AJAX functions
        if (!empty($attachments)) {
            FPS_Logger::info("[FPS] Multi Ajax: Upload successful - " . count($attachments) . " files uploaded");
            wp_send_json_success(array(
                'message' => count($attachments) . ' images uploaded successfully',
                'attachments' => $attachments,
                'errors' => $errors
            ));
        } else {
            FPS_Logger::error("[FPS] Multi Ajax: Upload failed - no files uploaded successfully");
            wp_send_json_error(array(
                'message' => 'No images were uploaded successfully',
                'errors' => $errors
            ));
        }
    }
    
    /**
     * Handle text file upload
     */
    private function handle_text_upload() {
        if (empty($_FILES['files'])) {
            wp_send_json_error(array('message' => 'No text files uploaded'));
            return;
        }

        $texts = array();
        $errors = array();

        // Handle multiple files
        $files = $_FILES['files'];
        $file_count = count($files['name']);

        FPS_Logger::info("[FPS] Multi Ajax: Processing {$file_count} text files for upload");

        for ($i = 0; $i < $file_count; $i++) {
            // Skip if file has error
            if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                $errors[] = "File {$files['name'][$i]}: Upload error {$files['error'][$i]}";
                continue;
            }

            // Validate file type
            $file_type = wp_check_filetype($files['name'][$i]);
            if ($file_type['type'] !== 'text/plain') {
                $errors[] = "File {$files['name'][$i]}: Invalid file type (must be .txt)";
                continue;
            }

            // Validate file size (1MB max)
            if ($files['size'][$i] > 1024 * 1024) {
                $errors[] = "File {$files['name'][$i]}: File too large (max 1MB)";
                continue;
            }

            // Read file content
            $content = file_get_contents($files['tmp_name'][$i]);
            if ($content === false) {
                $errors[] = "File {$files['name'][$i]}: Could not read file content";
                continue;
            }

            $texts[] = array(
                'filename' => $files['name'][$i],
                'content' => $content,
                'size' => $files['size'][$i]
            );

            FPS_Logger::info("[FPS] Multi Ajax: Successfully processed text file: {$files['name'][$i]}");
        }

        // Return response
        if (!empty($texts)) {
            FPS_Logger::info("[FPS] Multi Ajax: Text upload successful - " . count($texts) . " files processed");
            wp_send_json_success(array(
                'message' => count($texts) . ' text files processed successfully',
                'texts' => $texts,
                'errors' => $errors
            ));
        } else {
            FPS_Logger::error("[FPS] Multi Ajax: Text upload failed - no files processed successfully");
            wp_send_json_error(array(
                'message' => 'No text files were processed successfully',
                'errors' => $errors
            ));
        }
    }
}
?>