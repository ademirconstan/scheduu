<?php
/**
 * Multi Scheduler Class
 * 
 * Handles bulk post scheduling with file pairing and carousel support
 * COMPLETELY SEPARATE from normal post scheduling
 */

if (!defined('ABSPATH')) {
    exit;
}

class FPS_Multi_Scheduler {
    
    /**
     * Facebook API instance
     * @var FPS_Facebook_API
     */
    private $facebook_api;
    
    /**
     * Calendar manager instance
     * @var FPS_Calendar_Manager
     */
    private $calendar_manager;
    
    /**
     * Constructor
     * 
     * @param FPS_Facebook_API $facebook_api Facebook API instance
     * @param FPS_Calendar_Manager $calendar_manager Calendar manager instance
     */
    public function __construct($facebook_api, $calendar_manager) {
        $this->facebook_api = $facebook_api;
        $this->calendar_manager = $calendar_manager;
    }
    
    /**
     * Process uploaded files
     * 
     * @param array $files Files from $_FILES
     * @param string $file_type File type (images/texts)
     * @return array Processed files
     */
    public function process_uploaded_files($files, $file_type) {
        if (!function_exists('wp_handle_upload')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }
        
        $processed_files = array();
        $file_count = count($files['name']);
        
        FPS_Logger::info("[FPS] Multi Scheduler: Processing {$file_count} {$file_type} files");
        
        for ($i = 0; $i < $file_count; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                $file = array(
                    'name' => $files['name'][$i],
                    'type' => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error' => $files['error'][$i],
                    'size' => $files['size'][$i]
                );
                
                // Validate file
                if (!$this->validate_file($file, $file_type)) {
                    FPS_Logger::warning("[FPS] Multi Scheduler: File validation failed: {$file['name']}");
                    continue;
                }
                
                $upload_overrides = array(
                    'test_form' => false,
                    'unique_filename_callback' => array($this, 'unique_filename_callback')
                );
                
                // Set allowed file types
                if ($file_type === 'images') {
                    $upload_overrides['mimes'] = array(
                        'jpg|jpeg|jpe' => 'image/jpeg',
                        'gif' => 'image/gif',
                        'png' => 'image/png',
                        'webp' => 'image/webp'
                    );
                } elseif ($file_type === 'texts') {
                    $upload_overrides['mimes'] = array(
                        'txt' => 'text/plain'
                    );
                }
                
                $upload_result = wp_handle_upload($file, $upload_overrides);
                
                if (!isset($upload_result['error'])) {
                    $processed_file = array(
                        'name' => $file['name'],
                        'original_name' => pathinfo($file['name'], PATHINFO_FILENAME),
                        'numeric_part' => $this->extract_numeric_part($file['name']),
                        'url' => $upload_result['url'],
                        'file' => $upload_result['file'],
                        'type' => $file_type,
                        'size' => $file['size'],
                        'mime_type' => $file['type'],
                        'id' => uniqid($file_type . '_')
                    );
                    
                    // For text files, read content
                    if ($file_type === 'texts') {
                        $content = file_get_contents($upload_result['file']);
                        $processed_file['content'] = wp_kses_post($content);
                    }
                    
                    $processed_files[] = $processed_file;
                    FPS_Logger::debug("[FPS] Multi Scheduler: File processed successfully: {$file['name']}");
                } else {
                    FPS_Logger::error("[FPS] Multi Scheduler: File upload failed: {$upload_result['error']}");
                }
            }
        }
        
        FPS_Logger::info("[FPS] Multi Scheduler: Successfully processed " . count($processed_files) . " {$file_type} files");
        return $processed_files;
    }
    
    /**
     * Extract numeric part from filename for pairing
     * 
     * @param string $filename Filename
     * @return string|null Numeric part
     */
    private function extract_numeric_part($filename) {
        // Extract numeric part (e.g., "image1a.jpg" -> "1", "text2.txt" -> "2")
        if (preg_match('/(\d+)/', $filename, $matches)) {
            return $matches[1];
        }
        return null;
    }
    
    /**
     * Validate uploaded file
     * 
     * @param array $file File data
     * @param string $file_type File type
     * @return bool Valid
     */
    private function validate_file($file, $file_type) {
        // Check file size limits
        $max_sizes = array(
            'images' => 10 * 1024 * 1024, // 10MB
            'texts' => 1 * 1024 * 1024    // 1MB
        );
        
        if (isset($max_sizes[$file_type]) && $file['size'] > $max_sizes[$file_type]) {
            return false;
        }
        
        // Check file types
        $allowed_types = array(
            'images' => array('image/jpeg', 'image/png', 'image/gif', 'image/webp'),
            'texts' => array('text/plain')
        );
        
        if (isset($allowed_types[$file_type]) && !in_array($file['type'], $allowed_types[$file_type])) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Pair files based on method with carousel support
     * 
     * @param array $images Image files
     * @param array $texts Text files
     * @param string $pairing_method Pairing method
     * @param array $manual_texts Manual texts (for images-only mode)
     * @param array $carousel_groups Carousel groupings
     * @return array Paired posts
     */
    public function pair_files($images, $texts, $pairing_method, $manual_texts = array(), $carousel_groups = array()) {
        $pairs = array();
        
        FPS_Logger::info("[FPS] Multi Scheduler: Pairing files using method: {$pairing_method}");
        
        switch ($pairing_method) {
            case 'filename':
                $pairs = $this->pair_by_numeric_part($images, $texts);
                break;
                
            case 'order':
                $pairs = $this->pair_by_order($images, $texts, $carousel_groups);
                break;
                
            case 'manual':
                $pairs = $this->pair_with_manual_texts($images, $manual_texts, $carousel_groups);
                break;
                
            default:
                FPS_Logger::error("[FPS] Multi Scheduler: Invalid pairing method: {$pairing_method}");
                return array();
        }
        
        FPS_Logger::info("[FPS] Multi Scheduler: Created " . count($pairs) . " paired posts");
        return $pairs;
    }
    
    /**
     * Pair files by numeric part with automatic carousel grouping
     * 
     * @param array $images Image files
     * @param array $texts Text files
     * @return array Paired posts
     */
    private function pair_by_numeric_part($images, $texts) {
        $pairs = array();
        
        // Group images by numeric part
        $image_groups = array();
        foreach ($images as $image) {
            $numeric_part = $image['numeric_part'] ?: 'no_number';
            if (!isset($image_groups[$numeric_part])) {
                $image_groups[$numeric_part] = array();
            }
            $image_groups[$numeric_part][] = $image;
        }
        
        // Group texts by numeric part
        $text_groups = array();
        foreach ($texts as $text) {
            $numeric_part = $text['numeric_part'] ?: 'no_number';
            $text_groups[$numeric_part] = $text;
        }
        
        // Create pairs
        foreach ($image_groups as $numeric_part => $grouped_images) {
            if (isset($text_groups[$numeric_part])) {
                $post_type = count($grouped_images) > 1 ? 'carousel' : 'single';
                
                $pairs[] = array(
                    'type' => $post_type,
                    'images' => $grouped_images,
                    'text' => $text_groups[$numeric_part],
                    'content' => $text_groups[$numeric_part]['content'],
                    'pair_method' => 'filename',
                    'numeric_part' => $numeric_part
                );
            }
        }
        
        return $pairs;
    }
    
    /**
     * Pair files by upload order
     * 
     * @param array $images Image files
     * @param array $texts Text files
     * @param array $carousel_groups Carousel groupings
     * @return array Paired posts
     */
    private function pair_by_order($images, $texts, $carousel_groups = array()) {
        $pairs = array();
        $max_pairs = min(count($images), count($texts));
        
        for ($i = 0; $i < $max_pairs; $i++) {
            // Check if this image is part of a carousel group
            $post_images = array($images[$i]);
            $post_type = 'single';
            
            // Apply carousel groupings if provided
            if (!empty($carousel_groups)) {
                foreach ($carousel_groups as $group) {
                    if (in_array($images[$i]['id'], $group)) {
                        $post_images = array();
                        foreach ($group as $image_id) {
                            foreach ($images as $img) {
                                if ($img['id'] === $image_id) {
                                    $post_images[] = $img;
                                    break;
                                }
                            }
                        }
                        $post_type = 'carousel';
                        break;
                    }
                }
            }
            
            $pairs[] = array(
                'type' => $post_type,
                'images' => $post_images,
                'text' => $texts[$i],
                'content' => $texts[$i]['content'],
                'pair_method' => 'order'
            );
        }
        
        return $pairs;
    }
    
    /**
     * Pair images with manual texts
     * 
     * @param array $images Image files
     * @param array $manual_texts Manual texts
     * @param array $carousel_groups Carousel groupings
     * @return array Paired posts
     */
    private function pair_with_manual_texts($images, $manual_texts, $carousel_groups = array()) {
        $pairs = array();
        
        foreach ($images as $index => $image) {
            $text_content = isset($manual_texts[$index]) ? wp_kses_post($manual_texts[$index]) : '';
            
            if (!empty($text_content)) {
                // Check if this image is part of a carousel group
                $post_images = array($image);
                $post_type = 'single';
                
                if (!empty($carousel_groups)) {
                    foreach ($carousel_groups as $group) {
                        if (in_array($image['id'], $group)) {
                            $post_images = array();
                            foreach ($group as $image_id) {
                                foreach ($images as $img) {
                                    if ($img['id'] === $image_id) {
                                        $post_images[] = $img;
                                        break;
                                    }
                                }
                            }
                            $post_type = 'carousel';
                            break;
                        }
                    }
                }
                
                $pairs[] = array(
                    'type' => $post_type,
                    'images' => $post_images,
                    'text' => null,
                    'content' => $text_content,
                    'pair_method' => 'manual'
                );
            }
        }
        
        return $pairs;
    }
    
    /**
     * Schedule multiple posts from processed data with queue system
     * 
     * @param string $page_id Facebook page ID
     * @param array $posts_data Array of processed post data
     * @return array Results
     */
    public function schedule_multiple_posts($page_id, $posts_data) {
        if (empty($posts_data)) {
            FPS_Logger::error('[FPS] Multi Scheduler: No posts data provided');
            return array(
                'success' => false,
                'message' => __('No posts data provided', 'facebook-post-scheduler'),
                'scheduled_count' => 0,
                'errors' => array('No posts data provided')
            );
        }
        
        FPS_Logger::info('[FPS] Multi Scheduler: Starting to schedule ' . count($posts_data) . ' posts');
        FPS_Logger::debug('[FPS] Multi Scheduler: Posts data: ' . json_encode($posts_data));
        
        // Get queue settings
        $batch_size = get_option('fps_queue_batch_size', 15); // Default 15 posts per batch
        $batch_interval = get_option('fps_queue_batch_interval', 20); // Default 20 minutes between batches
        $enable_queue = get_option('fps_enable_queue_system', 'yes'); // Default enabled
        
        $total_posts = count($posts_data);
        
        // If queue is disabled or posts are less than batch size, process normally
        if ($enable_queue !== 'yes' || $total_posts <= $batch_size) {
            FPS_Logger::info('[FPS] Multi Scheduler: Processing all posts immediately (queue disabled or small batch)');
            return $this->process_posts_batch($page_id, $posts_data, false);
        }
        
        // Process with queue system
        FPS_Logger::info("[FPS] Multi Scheduler: Using queue system - {$total_posts} posts, batch size: {$batch_size}, interval: {$batch_interval} minutes");
        
        // Split posts into batches
        $batches = array_chunk($posts_data, $batch_size);
        $immediate_batch = array_shift($batches); // First batch goes immediately
        
        // Process first batch immediately
        $immediate_result = $this->process_posts_batch($page_id, $immediate_batch, false);
        
        // Queue remaining batches
        $queued_count = 0;
        foreach ($batches as $batch_index => $batch) {
            $delay_minutes = ($batch_index + 1) * $batch_interval;
            $this->queue_posts_batch($page_id, $batch, $delay_minutes);
            $queued_count += count($batch);
        }
        
        // Update result message
        $immediate_count = $immediate_result['scheduled_count'];
        $total_scheduled = $immediate_count + $queued_count;
        
        $message = sprintf(
            __('%d posts processed immediately, %d posts queued for later processing', 'facebook-post-scheduler'),
            $immediate_count,
            $queued_count
        );
        
        FPS_Logger::info("[FPS] Multi Scheduler: Queue processing completed - Immediate: {$immediate_count}, Queued: {$queued_count}");
        
        return array(
            'success' => true,
            'message' => $message,
            'scheduled_count' => $total_scheduled,
            'immediate_count' => $immediate_count,
            'queued_count' => $queued_count,
            'total_posts' => $total_posts,
            'errors' => $immediate_result['errors']
        );
    }
    
    /**
     * Process a batch of posts
     * 
     * @param string $page_id Facebook page ID
     * @param array $posts_batch Batch of posts to process
     * @param bool $is_queued Whether this is a queued batch
     * @return array Results
     */
    private function process_posts_batch($page_id, $posts_batch, $is_queued = false) {
        $batch_type = $is_queued ? 'queued' : 'immediate';
        FPS_Logger::info("[FPS] Multi Scheduler: Processing {$batch_type} batch of " . count($posts_batch) . " posts");
        
        $timezone = new DateTimeZone('America/Sao_Paulo');
        $now = new DateTime('now', $timezone);
        $min_future_time = clone $now;
        $min_future_time->modify('+10 minutes');
        
        $scheduled_count = 0;
        $errors = array();
        
        // Initialize scheduler
        $token_manager = new FPS_Token_Manager();
        $facebook_api = new FPS_Facebook_API($token_manager);
        $scheduler = new FPS_Scheduler($facebook_api);
        
        foreach ($posts_batch as $index => $post_data) {
            FPS_Logger::info("[FPS] Multi Scheduler: Processing {$batch_type} post " . ($index + 1) . " of " . count($posts_batch));
            
            // Validate post data structure
            if (!$this->validate_post_data($post_data)) {
                $error_msg = sprintf(__('Invalid post data for post %d', 'facebook-post-scheduler'), $index + 1);
                $errors[] = $error_msg;
                FPS_Logger::error("[FPS] Multi Scheduler: {$error_msg}");
                continue;
            }
            
            // Validate scheduled datetime
            if (empty($post_data['scheduled_datetime'])) {
                $error_msg = sprintf(__('No scheduled datetime for post %d', 'facebook-post-scheduler'), $index + 1);
                $errors[] = $error_msg;
                FPS_Logger::error("[FPS] Multi Scheduler: {$error_msg}");
                continue;
            }
            
            try {
                $scheduled_datetime = new DateTime($post_data['scheduled_datetime'], $timezone);
            } catch (Exception $e) {
                $error_msg = sprintf(__('Invalid scheduled datetime for post %d: %s', 'facebook-post-scheduler'), $index + 1, $e->getMessage());
                $errors[] = $error_msg;
                FPS_Logger::error("[FPS] Multi Scheduler: {$error_msg}");
                continue;
            }
            
            // Check if scheduled time is in the future
            if ($scheduled_datetime < $min_future_time) {
                $error_msg = sprintf(__('Scheduled time for post %d must be at least 10 minutes in the future', 'facebook-post-scheduler'), $index + 1);
                $errors[] = $error_msg;
                FPS_Logger::warning("[FPS] Multi Scheduler: {$error_msg}");
                continue;
            }
            
            // Prepare scheduler data
            $scheduler_data = array(
                'page_id' => $page_id,
                'message' => wp_kses_post($post_data['content']),
                'scheduled_time' => $scheduled_datetime->format('Y-m-d H:i:s'),
                'post_type' => $post_data['type'], // single or carousel
                'share_to_story' => isset($post_data['share_to_story']) ? (bool) $post_data['share_to_story'] : false
            );
            
            FPS_Logger::debug("[FPS] Multi Scheduler: Post {$index} type: {$post_data['type']}");
            FPS_Logger::debug("[FPS] Multi Scheduler: Post {$index} images count: " . count($post_data['images']));
            
            FPS_Logger::debug("[FPS] Multi Scheduler: Post {$index} scheduler_data: " . wp_json_encode($scheduler_data));
            
            // Add scheduling information
            if (!empty($post_data['scheduled_datetime'])) {
                $scheduler_data['scheduled_time'] = $post_data['scheduled_datetime'];
                FPS_Logger::debug("[FPS] Multi Scheduler: Post {$index} scheduled for: {$post_data['scheduled_datetime']}");
            } else {
                FPS_Logger::warning("[FPS] Multi Scheduler: Post {$index} has no scheduled_datetime");
            }
            
            // Add images based on post type
            if ($post_data['type'] === 'carousel' && count($post_data['images']) > 1) {
                $images = array();
                foreach ($post_data['images'] as $img_index => $image) {
                    if (empty($image['wordpress_id'])) {
                        FPS_Logger::warning("[FPS] Multi Scheduler: Post {$index}, image {$img_index} has no WordPress ID");
                        continue;
                    }
                    
                    // Get the actual file path from WordPress attachment
                    $file_path = get_attached_file($image['wordpress_id']);
                    if (!$file_path || !file_exists($file_path)) {
                        FPS_Logger::warning("[FPS] Multi Scheduler: Post {$index}, image {$img_index} file not found: {$file_path}");
                        continue;
                    }
                    
                    $images[] = array(
                        'id' => $image['wordpress_id'],
                        'url' => $image['wordpress_url'] ?? wp_get_attachment_url($image['wordpress_id']),
                        'file' => $file_path
                    );
                    
                    FPS_Logger::debug("[FPS] Multi Scheduler: Added carousel image {$img_index} with WordPress ID: {$image['wordpress_id']}, file: {$file_path}");
                }
                
                if (count($images) < 2) {
                    $error_msg = sprintf(__('Carousel post %d needs at least 2 valid images, found %d', 'facebook-post-scheduler'), $index + 1, count($images));
                    $errors[] = $error_msg;
                    FPS_Logger::error("[FPS] Multi Scheduler: {$error_msg}");
                    continue;
                }
                
                $scheduler_data['images'] = $images;
                $scheduler_data['post_type'] = 'carousel';
                
                FPS_Logger::debug("[FPS] Multi Scheduler: Prepared carousel post with " . count($images) . " images");
            } else {
                // Single image post
                $image = $post_data['images'][0];
                
                if (empty($image['wordpress_id'])) {
                    $error_msg = sprintf(__('No WordPress ID for image in post %d', 'facebook-post-scheduler'), $index + 1);
                    $errors[] = $error_msg;
                    FPS_Logger::error("[FPS] Multi Scheduler: {$error_msg}");
                    continue;
                }
                
                // Get the actual file path from WordPress attachment
                $file_path = get_attached_file($image['wordpress_id']);
                if (!$file_path || !file_exists($file_path)) {
                    $error_msg = sprintf(__('Image file not found for post %d', 'facebook-post-scheduler'), $index + 1);
                    $errors[] = $error_msg;
                    FPS_Logger::error("[FPS] Multi Scheduler: {$error_msg} - File path: {$file_path}");
                    continue;
                }
                
                $scheduler_data['image_id'] = $image['wordpress_id'];
                $scheduler_data['image_url'] = $image['wordpress_url'] ?? wp_get_attachment_url($image['wordpress_id']);
                $scheduler_data['image_path'] = $file_path;
                
                FPS_Logger::debug("[FPS] Multi Scheduler: Added single image with WordPress ID: {$image['wordpress_id']}, file: {$file_path}");
            }
            
            FPS_Logger::info("[FPS] Multi Scheduler: Attempting to schedule {$batch_type} post " . ($index + 1) . " for " . $scheduled_datetime->format('Y-m-d H:i:s'));
            FPS_Logger::debug("[FPS] Multi Scheduler: Scheduler data: " . json_encode($scheduler_data));
            
            // Schedule the post
            $post_id = $scheduler->schedule_post($scheduler_data);
            
            if ($post_id) {
                $scheduled_count++;
                FPS_Logger::info("[FPS] Multi Scheduler: Successfully scheduled {$batch_type} post " . ($index + 1) . " with ID: {$post_id}");
            } else {
                $error_msg = sprintf(__('Failed to schedule post %d', 'facebook-post-scheduler'), $index + 1);
                $errors[] = $error_msg;
                FPS_Logger::error("[FPS] Multi Scheduler: {$error_msg}");
            }
        }
        
        $success = $scheduled_count > 0;
        $message = $success 
            ? sprintf(__('%d of %d posts scheduled successfully', 'facebook-post-scheduler'), $scheduled_count, count($posts_batch))
            : __('No posts were scheduled', 'facebook-post-scheduler');
        
        FPS_Logger::info("[FPS] Multi Scheduler: {$batch_type} batch completed. Success: {$success}, Scheduled: {$scheduled_count}, Total: " . count($posts_batch));
        
        if (!empty($errors)) {
            FPS_Logger::warning("[FPS] Multi Scheduler: Errors occurred in {$batch_type} batch: " . json_encode($errors));
        }
        
        return array(
            'success' => $success,
            'message' => $message,
            'scheduled_count' => $scheduled_count,
            'total_posts' => count($posts_batch),
            'errors' => $errors
        );
    }
    
    /**
     * Queue a batch of posts for later processing
     * 
     * @param string $page_id Facebook page ID
     * @param array $posts_batch Batch of posts to queue
     * @param int $delay_minutes Delay in minutes
     */
    private function queue_posts_batch($page_id, $posts_batch, $delay_minutes) {
        FPS_Logger::info("[FPS] Multi Scheduler: Queuing batch of " . count($posts_batch) . " posts for {$delay_minutes} minutes delay");
        
        // Schedule WordPress cron event
        $hook = 'fps_process_queued_batch';
        $timestamp = time() + ($delay_minutes * 60);
        
        $args = array(
            'page_id' => $page_id,
            'posts_batch' => $posts_batch,
            'batch_id' => uniqid('batch_')
        );
        
        wp_schedule_single_event($timestamp, $hook, array($args));
        
        FPS_Logger::info("[FPS] Multi Scheduler: Batch queued for " . date('Y-m-d H:i:s', $timestamp));
    }
    
    /**
     * Process queued batch (called by WordPress cron)
     * 
     * @param array $args Batch arguments
     */
    public function process_queued_batch($args) {
        FPS_Logger::info("[FPS] Multi Scheduler: Processing queued batch {$args['batch_id']}");
        
        $result = $this->process_posts_batch($args['page_id'], $args['posts_batch'], true);
        
        FPS_Logger::info("[FPS] Multi Scheduler: Queued batch {$args['batch_id']} completed - Scheduled: {$result['scheduled_count']}");
    }
    
    /**
     * Validate post data structure
     * 
     * @param array $post_data Post data to validate
     * @return bool Valid
     */
    private function validate_post_data($post_data) {
        $required_fields = array('type', 'content', 'images', 'status');
        
        foreach ($required_fields as $field) {
            if (!isset($post_data[$field])) {
                FPS_Logger::error("[FPS] Multi Scheduler: Missing required field: {$field}");
                return false;
            }
        }
        
        // Validate post type
        if (!in_array($post_data['type'], array('single', 'carousel'))) {
            FPS_Logger::error("[FPS] Multi Scheduler: Invalid post type: {$post_data['type']}");
            return false;
        }
        
        // Validate images array
        if (!is_array($post_data['images']) || empty($post_data['images'])) {
            FPS_Logger::error('[FPS] Multi Scheduler: Images must be a non-empty array');
            return false;
        }
        
        // Validate content
        if (empty(trim($post_data['content']))) {
            FPS_Logger::error('[FPS] Multi Scheduler: Content cannot be empty');
            return false;
        }
        
        // Validate status
        if ($post_data['status'] !== 'ready_for_scheduling') {
            FPS_Logger::warning("[FPS] Multi Scheduler: Post status is not ready_for_scheduling: {$post_data['status']}");
        }
        
        return true;
    }
    
    /**
     * Generate preview for paired posts
     * 
     * @param array $pairs Paired posts
     * @param string $page_id Facebook page ID
     * @param string $selected_date Selected date
     * @param array $time_slots Time slots
     * @return array Preview data
     */
    public function generate_preview($pairs, $page_id, $selected_date, $time_slots) {
        $previews = array();
        
        // Get page info
        $user_id = get_current_user_id();
        $pages = get_user_meta($user_id, 'fps_facebook_pages', true);
        $page_name = 'Facebook Page';
        
        if ($pages) {
            foreach ($pages as $page) {
                if ($page['id'] === $page_id) {
                    $page_name = $page['name'];
                    break;
                }
            }
        }
        
        foreach ($pairs as $index => $pair) {
            $scheduled_time = isset($time_slots[$index]) 
                ? $selected_date . ' ' . $time_slots[$index]
                : null;
            
            $preview = array(
                'index' => $index,
                'type' => $pair['type'],
                'images' => $pair['images'],
                'content' => $pair['content'],
                'page_name' => $page_name,
                'scheduled_time' => $scheduled_time,
                'formatted_time' => $scheduled_time ? $this->format_datetime($scheduled_time) : null,
                'pair_method' => $pair['pair_method'],
                'can_schedule' => !empty($scheduled_time)
            );
            
            $previews[] = $preview;
        }
        
        return $previews;
    }
    
    /**
     * Get timeline data for multi scheduler
     * 
     * @param string $start_date Start date in Y-m-d format
     * @param int $range_days Number of days to include
     * @param string $timezone Timezone string
     * @return array Timeline data
     */
    public function get_timeline_data($start_date, $range_days = 14, $timezone = 'America/Sao_Paulo') {
        FPS_Logger::info('[FPS] Multi Scheduler: Getting timeline data for ' . $start_date . ' (' . $range_days . ' days)');
        
        try {
            $tz = new DateTimeZone($timezone);
            $start_dt = new DateTime($start_date, $tz);
        } catch (Exception $e) {
            FPS_Logger::error('[FPS] Multi Scheduler: Invalid date or timezone: ' . $e->getMessage());
            return array(
                'success' => false,
                'message' => __('Invalid date or timezone', 'facebook-post-scheduler'),
                'data' => array('days' => array())
            );
        }
        
        $timeline_data = array(
            'success' => true,
            'data' => array(
                'start_date' => $start_date,
                'days' => array()
            )
        );
        
        // Get all active recurring times from database
        global $wpdb;
        $recurring_table = $wpdb->prefix . 'fps_recurring_times';
        
        $recurring_times = $wpdb->get_results(
            "SELECT * FROM {$recurring_table} WHERE status = 'active' ORDER BY time ASC",
            ARRAY_A
        );
        
        FPS_Logger::info('[FPS] Multi Scheduler: Found ' . count($recurring_times) . ' active recurring times');
        
        // If no recurring times found, return empty timeline
        if (empty($recurring_times)) {
            FPS_Logger::warning('[FPS] Multi Scheduler: No active recurring times found');
            return array(
                'success' => true,
                'data' => array(
                    'start_date' => $start_date,
                    'days' => array()
                )
            );
        }
        
        // Process each day in the range
        for ($i = 0; $i < $range_days; $i++) {
            $current_date = clone $start_dt;
            $current_date->modify("+{$i} days");
            $date_str = $current_date->format('Y-m-d');
            $day_of_week = intval($current_date->format('w')); // 0=Sunday, 6=Saturday
            
            FPS_Logger::debug('[FPS] Multi Scheduler: Processing date ' . $date_str . ' (day of week: ' . $day_of_week . ')');
            
            // Get available time slots for this day of week
            $available_slots = array();
            foreach ($recurring_times as $recurring_time) {
                // Parse the days field (JSON array or comma-separated)
                $time_days = array();
                if (!empty($recurring_time['days'])) {
                    $days_data = $recurring_time['days'];
                    
                    // Try to decode as JSON first
                    $decoded_days = json_decode($days_data, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded_days)) {
                        $time_days = array_map('intval', $decoded_days);
                    } else {
                        // Fallback to comma-separated values
                        $time_days = array_map('intval', explode(',', $days_data));
                    }
                }
                
                // Check if this recurring time applies to current day of week
                if (in_array($day_of_week, $time_days)) {
                    $available_slots[] = $recurring_time['time'];
                }
            }
            
            // Remove duplicates and sort
            $available_slots = array_unique($available_slots);
            sort($available_slots);
            
            // Get scheduled posts for this date to check occupancy
            $scheduled_table = $wpdb->prefix . 'fps_scheduled_posts';
            $occupied_slots = $wpdb->get_col($wpdb->prepare(
                "SELECT TIME(scheduled_time) as time_slot 
                 FROM {$scheduled_table} 
                 WHERE DATE(scheduled_time) = %s 
                 AND status IN ('scheduled', 'scheduled_facebook')
                 ORDER BY scheduled_time",
                $date_str
            ));
            
            // Create day data structure
            $day_data = array(
                'date' => $date_str,
                'day_name' => $current_date->format('l'),
                'slots' => array()
            );
            
            // Create slots for each available time
            foreach ($available_slots as $time) {
                // Check if this time slot is occupied
                $status = in_array($time, $occupied_slots) ? 'occupied' : 'available';
                
                $day_data['slots'][] = array(
                    'slot_id' => uniqid('slot_'),
                    'time' => $time,
                    'status' => $status
                );
            }
            
            FPS_Logger::debug('[FPS] Multi Scheduler: Date ' . $date_str . ' has ' . count($day_data['slots']) . ' time slots');
            $timeline_data['data']['days'][] = $day_data;
        }
        
        FPS_Logger::info('[FPS] Multi Scheduler: Timeline data generated with ' . count($timeline_data['data']['days']) . ' days');
        return $timeline_data;
    }
    
    /**
     * Format datetime for display
     * 
     * @param string $datetime Datetime string
     * @return string Formatted datetime
     */
    private function format_datetime($datetime) {
        $timezone = new DateTimeZone('America/Sao_Paulo');
        $dt = new DateTime($datetime, $timezone);
        
        return $dt->format('d/m/Y \à\s H:i');
    }
    
    /**
     * Generate unique filename for uploads
     * 
     * @param string $dir Directory
     * @param string $name Filename
     * @param string $ext Extension
     * @return string Unique filename
     */
    public function unique_filename_callback($dir, $name, $ext) {
        return 'fps_multi_' . time() . '_' . wp_generate_password(8, false) . $ext;
    }
    
    /**
     * Clean and validate time slot to ensure proper format
     * 
     * @param string $time_slot Raw time slot string
     * @return string|false Cleaned time in H:i format or false if invalid
     */
    private function clean_time_slot($time_slot) {
        if (empty($time_slot)) {
            return false;
        }
        
        // Remove any extra whitespace
        $time_slot = trim($time_slot);
        
        // If it contains a date (YYYY-MM-DD format), extract only the time part
        if (preg_match('/\d{4}-\d{2}-\d{2}\s+(.+)/', $time_slot, $matches)) {
            $time_slot = trim($matches[1]);
            FPS_Logger::debug("[FPS] Multi Scheduler: Extracted time from datetime string: {$time_slot}");
        }
        
        // Validate time format (H:i or HH:MM)
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time_slot)) {
            return $time_slot;
        }
        
        // Try to parse as time and reformat
        try {
            $temp_datetime = new DateTime($time_slot);
            return $temp_datetime->format('H:i');
        } catch (Exception $e) {
            FPS_Logger::warning("[FPS] Multi Scheduler: Invalid time slot format: {$time_slot}");
            return false;
        }
    }
    
    /**
     * Clean up uploaded files
     * 
     * @param array $files Files to clean up
     */
    public function cleanup_files($files) {
        foreach ($files as $file) {
            if (isset($file['file']) && file_exists($file['file'])) {
                wp_delete_file($file['file']);
                FPS_Logger::debug("[FPS] Multi Scheduler: Cleaned up file: {$file['file']}");
            }
        }
    }
}