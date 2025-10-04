<?php
/**
 * Queue System Hooks
 * 
 * Handles WordPress cron hooks for the queue system
 */

if (!defined('ABSPATH')) {
    exit;
}

// Register the cron hook for processing queued batches
add_action('fps_process_queued_batch', 'fps_handle_queued_batch');

/**
 * Handle queued batch processing
 * 
 * @param array $args Batch arguments
 */
function fps_handle_queued_batch($args) {
    FPS_Logger::info('[FPS] Queue System: Cron triggered for batch processing');
    
    // Initialize required classes
    $token_manager = new FPS_Token_Manager();
    $facebook_api = new FPS_Facebook_API($token_manager);
    $calendar_manager = new FPS_Calendar_Manager();
    $multi_scheduler = new FPS_Multi_Scheduler($facebook_api, $calendar_manager);
    
    // Process the queued batch
    $multi_scheduler->process_queued_batch($args);
}

// Add settings for queue system
add_action('admin_init', 'fps_register_queue_settings');

/**
 * Register queue system settings
 */
function fps_register_queue_settings() {
    // Register settings
    register_setting('fps_settings_group', 'fps_enable_queue_system');
    register_setting('fps_settings_group', 'fps_queue_batch_size');
    register_setting('fps_settings_group', 'fps_queue_batch_interval');
    
    // Set default values if not set
    if (get_option('fps_enable_queue_system') === false) {
        update_option('fps_enable_queue_system', 'yes');
    }
    
    if (get_option('fps_queue_batch_size') === false) {
        update_option('fps_queue_batch_size', 15);
    }
    
    if (get_option('fps_queue_batch_interval') === false) {
        update_option('fps_queue_batch_interval', 20);
    }
}