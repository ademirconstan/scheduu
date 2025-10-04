<?php
/**
 * Schedule Post Template - Refactored with improved UI and proper layout
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap fps-admin">
    <h1><?php _e('Schedule New Post', 'facebook-post-scheduler'); ?></h1>
    
    <?php if (empty($pages)): ?>
    <div class="notice notice-warning">
        <p>
            <?php _e('No Facebook pages found. Please', 'facebook-post-scheduler'); ?>
            <a href="<?php echo admin_url('admin.php?page=fps-settings&tab=account'); ?>"><?php _e('connect your Facebook account', 'facebook-post-scheduler'); ?></a>
            <?php _e('first.', 'facebook-post-scheduler'); ?>
        </p>
    </div>
    <?php else: ?>
    
    <form id="fps-schedule-form" class="fps-schedule-form">
        <?php wp_nonce_field('fps_schedule_post_nonce', 'fps_nonce'); ?>
        
        <div class="fps-form-layout">
            <!-- 1. Post Content Block -->
            <div class="fps-content-block">
                <div class="postbox">
                    <div class="postbox-header">
                        <h2>
                            <span class="dashicons dashicons-edit"></span>
                            <?php _e('Post Content', 'facebook-post-scheduler'); ?>
                        </h2>
                    </div>
                    <div class="inside">
                        <!-- Facebook Page Selection -->
                        <div class="fps-form-group">
                            <label for="fps-page-id" class="fps-label">
                                <?php _e('Facebook Page', 'facebook-post-scheduler'); ?> 
                                <span class="fps-required">*</span>
                            </label>
                            <select id="fps-page-id" name="page_id" required class="fps-select">
                                <option value=""><?php _e('Select a page...', 'facebook-post-scheduler'); ?></option>
                                <?php foreach ($pages as $page): ?>
                                <option value="<?php echo esc_attr($page['id']); ?>">
                                    <?php echo esc_html($page['name']); ?>
                                    <?php if (isset($page['category'])): ?>
                                    (<?php echo esc_html($page['category']); ?>)
                                    <?php endif; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <!-- Post Message -->
                        <div class="fps-form-group">
                            <label for="fps-message" class="fps-label">
                                <?php _e('Message', 'facebook-post-scheduler'); ?> 
                                <span class="fps-required">*</span>
                            </label>
                            <textarea id="fps-message" 
                                      name="message" 
                                      rows="6" 
                                      required 
                                      class="fps-textarea"
                                      placeholder="<?php _e('What do you want to share?', 'facebook-post-scheduler'); ?>"></textarea>
                            <div class="fps-character-count">
                                <span id="fps-char-count">0</span> <?php _e('characters', 'facebook-post-scheduler'); ?>
                            </div>
                        </div>
                        
                        <!-- Link with Preview -->
                        <div class="fps-form-group">
                            <label for="fps-link" class="fps-label">
                                <?php _e('Link (Optional)', 'facebook-post-scheduler'); ?>
                            </label>
                            <div class="fps-link-input-wrapper">
                                <input type="url" 
                                       id="fps-link" 
                                       name="link" 
                                       class="fps-input"
                                       placeholder="https://example.com">
                                <button type="button" 
                                        id="fps-refresh-link-preview" 
                                        class="fps-refresh-link-btn"
                                        title="<?php _e('Refresh Link Preview', 'facebook-post-scheduler'); ?>">
                                    <span class="dashicons dashicons-update"></span>
                                </button>
                            </div>
                            <div id="fps-link-preview" class="fps-link-preview-container"></div>
                        </div>
                        
                        <!-- Media Upload -->
                        <div class="fps-form-group">
                            <label class="fps-label"><?php _e('Media (Optional)', 'facebook-post-scheduler'); ?></label>
                            
                            <!-- Media Type Selection -->
                            <div class="fps-media-type-selector">
                                <label class="fps-radio-label">
                                    <input type="radio" name="media_type" value="single" checked>
                                    <span class="fps-radio-text">
                                        <span class="dashicons dashicons-format-image"></span>
                                        <?php _e('Single Image', 'facebook-post-scheduler'); ?>
                                    </span>
                                </label>
                                
                                <label class="fps-radio-label">
                                    <input type="radio" name="media_type" value="carousel">
                                    <span class="fps-radio-text">
                                        <span class="dashicons dashicons-images-alt2"></span>
                                        <?php _e('Carousel (Multiple Images)', 'facebook-post-scheduler'); ?>
                                    </span>
                                </label>
                                
                                <label class="fps-radio-label">
                                    <input type="radio" name="media_type" value="video">
                                    <span class="fps-radio-text">
                                        <span class="dashicons dashicons-format-video"></span>
                                        <?php _e('Video', 'facebook-post-scheduler'); ?>
                                    </span>
                                </label>
                            </div>
                            
                            <!-- Single Image Section -->
                            <div id="fps-media-single" class="fps-media-section fps-single-section">
                                <div class="fps-upload-area">
                                    <div class="fps-upload-content">
                                        <span class="dashicons dashicons-cloud-upload fps-upload-icon"></span>
                                        <p class="fps-upload-text"><?php _e('Click to upload a single image', 'facebook-post-scheduler'); ?></p>
                                        <p class="fps-upload-description"><?php _e('Supported formats: JPG, PNG, GIF, WebP (max 10MB)', 'facebook-post-scheduler'); ?></p>
                                    </div>
                                </div>
                                
                                <div class="fps-image-preview-container" style="display: none;">
                                    <div class="fps-image-preview-wrapper">
                                        <img id="fps-image-preview" src="" alt="" class="fps-image-preview">
                                        <button type="button" class="fps-remove-media">
                                            <span class="dashicons dashicons-no"></span>
                                        </button>
                                    </div>
                                </div>
                                
                                <input type="hidden" id="fps-image-id" name="image_id" value="">
                            </div>
                            
                            <!-- Carousel Section -->
                            <div id="fps-media-carousel" class="fps-media-section fps-carousel-section" style="display: none;">
                                <div class="fps-upload-area">
                                    <div class="fps-upload-content">
                                        <span class="dashicons dashicons-cloud-upload fps-upload-icon"></span>
                                        <p class="fps-upload-text"><?php _e('Click to upload multiple images for carousel', 'facebook-post-scheduler'); ?></p>
                                        <p class="fps-upload-description"><?php _e('Supported formats: JPG, PNG, GIF, WebP (max 10 images, 10MB each)', 'facebook-post-scheduler'); ?></p>
                                    </div>
                                </div>
                                
                                <div class="fps-carousel-preview" style="display: none;">
                                    <div id="fps-carousel-items" class="fps-carousel-items"></div>
                                    <p class="fps-carousel-help">
                                        <span class="dashicons dashicons-info"></span>
                                        <?php _e('Drag to reorder images', 'facebook-post-scheduler'); ?>
                                    </p>
                                </div>
                                
                                <input type="hidden" id="fps-carousel-ids" name="carousel_ids" value="">
                            </div>
                            
                            <!-- Video Section -->
                            <div id="fps-media-video" class="fps-media-section fps-video-section" style="display: none;">
                                <div class="fps-upload-area">
                                    <div class="fps-upload-content">
                                        <span class="dashicons dashicons-cloud-upload fps-upload-icon"></span>
                                        <p class="fps-upload-text"><?php _e('Click to upload a video', 'facebook-post-scheduler'); ?></p>
                                        <p class="fps-upload-description"><?php _e('Supported formats: MP4, MOV, AVI (max 100MB)', 'facebook-post-scheduler'); ?></p>
                                    </div>
                                </div>
                                
                                <div class="fps-video-preview-container" style="display: none;">
                                    <div class="fps-video-preview-wrapper">
                                        <video id="fps-video-preview" controls class="fps-video-preview"></video>
                                        <button type="button" class="fps-remove-media">
                                            <span class="dashicons dashicons-no"></span>
                                        </button>
                                    </div>
                                </div>
                                
                                <input type="hidden" id="fps-video-id" name="video_id" value="">
                            </div>
                            
                            <!-- Hidden upload button -->
                            <button type="button" id="fps-upload-media" style="display: none;"></button>
                        </div>
                        
                        <!-- Share to Story Option -->
                        <div class="fps-form-group">
                            <label class="fps-checkbox-label">
                                <input type="checkbox" 
                                       id="fps-share-to-story" 
                                       name="share_to_story" 
                                       value="1" 
                                       class="fps-checkbox">
                                <span class="fps-checkbox-text">
                                    <?php _e('Share to Story automatically', 'facebook-post-scheduler'); ?>
                                </span>
                            </label>
                            <p class="fps-description">
                                <?php _e('Automatically share this post to your Facebook page story', 'facebook-post-scheduler'); ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- 2. Scheduling Block -->
            <div class="fps-scheduling-block">
                <div class="postbox">
                    <div class="postbox-header">
                        <h2>
                            <span class="dashicons dashicons-calendar-alt"></span>
                            <?php _e('Scheduling', 'facebook-post-scheduler'); ?>
                        </h2>
                    </div>
                    <div class="inside">
                        <div class="fps-datetime-wrapper">
                            <div class="fps-form-group">
                                <label for="fps-scheduled-date" class="fps-label">
                                    <?php _e('Date', 'facebook-post-scheduler'); ?> 
                                    <span class="fps-required">*</span>
                                </label>
                                <input type="date" 
                                       id="fps-scheduled-date" 
                                       name="scheduled_date" 
                                       required 
                                       min="<?php echo date('Y-m-d'); ?>"
                                       class="fps-input">
                            </div>
                            
                            <div class="fps-form-group">
                                <label for="fps-scheduled-time" class="fps-label">
                                    <?php _e('Time', 'facebook-post-scheduler'); ?> 
                                    <span class="fps-required">*</span>
                                </label>
                                <input type="time" 
                                       id="fps-scheduled-time" 
                                       name="scheduled_time" 
                                       required 
                                       class="fps-input">
                            </div>
                        </div>
                        
                        <div class="fps-timezone-info">
                            <span class="dashicons dashicons-clock"></span>
                            <span><?php _e('Timezone: São Paulo (GMT-3)', 'facebook-post-scheduler'); ?></span>
                        </div>
                        
                        <div class="fps-submit-actions">
                            <button type="submit" class="button button-primary button-large fps-schedule-btn">
                                <span class="dashicons dashicons-calendar-alt"></span>
                                <?php _e('Schedule Post', 'facebook-post-scheduler'); ?>
                            </button>
                            
                            <button type="button" id="fps-save-draft" class="button fps-draft-btn">
                                <span class="dashicons dashicons-saved"></span>
                                <?php _e('Save as Draft', 'facebook-post-scheduler'); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- 3. Live Preview Block -->
            <div class="fps-preview-block">
                <div class="postbox">
                    <div class="postbox-header">
                        <h2>
                            <span class="dashicons dashicons-visibility"></span>
                            <?php _e('Live Preview', 'facebook-post-scheduler'); ?>
                        </h2>
                    </div>
                    <div class="inside">
                        <div id="fps-post-preview" class="fps-post-preview">
                            <div class="fps-preview-placeholder">
                                <span class="dashicons dashicons-facebook"></span>
                                <p><?php _e('Preview will appear here as you create your post', 'facebook-post-scheduler'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
    
    <?php endif; ?>
</div>