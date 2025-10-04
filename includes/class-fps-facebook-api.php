<?php
/**
 * Facebook API Class
 * 
 * Handles Facebook Graph API v23.0 integration with proper scheduling
 */

if (!defined('ABSPATH')) {
    exit;
}

class FPS_Facebook_API {
    
    /**
     * Facebook Graph API version
     */
    const API_VERSION = 'v23.0';
    
    /**
     * Token manager instance
     * @var FPS_Token_Manager
     */
    private $token_manager;
    
    /**
     * Constructor
     * 
     * @param FPS_Token_Manager $token_manager Token manager instance
     */
    public function __construct($token_manager) {
        $this->token_manager = $token_manager;
    }
    
    /**
     * Get Facebook login URL for OAuth
     * 
     * @param string $redirect_uri Redirect URI after login
     * @return string|false Login URL or false
     */
    public function get_login_url($redirect_uri) {
        $app_id = get_option('fps_facebook_app_id');
        
        if (!$app_id) {
            FPS_Logger::error('Facebook App ID not configured');
            return false;
        }
        
        $state = wp_create_nonce('fps_facebook_oauth');
        
        $params = array(
            'client_id' => $app_id,
            'redirect_uri' => $redirect_uri,
            'scope' => 'pages_manage_posts,pages_read_engagement,pages_show_list,pages_manage_metadata',
            'response_type' => 'code',
            'state' => $state
        );
        
        $login_url = 'https://www.facebook.com/' . self::API_VERSION . '/dialog/oauth?' . http_build_query($params);
        
        FPS_Logger::info('Generated Facebook login URL');
        return $login_url;
    }
    
    /**
     * Exchange authorization code for access token
     * 
     * @param string $code Authorization code
     * @param string $redirect_uri Redirect URI
     * @return array|false Token data or false
     */
    public function exchange_code_for_token($code, $redirect_uri) {
        $app_id = get_option('fps_facebook_app_id');
        $app_secret = get_option('fps_facebook_app_secret');
        
        if (!$app_id || !$app_secret) {
            FPS_Logger::error('Facebook app credentials not configured');
            return false;
        }
        
        $url = 'https://graph.facebook.com/' . self::API_VERSION . '/oauth/access_token';
        $params = array(
            'client_id' => $app_id,
            'client_secret' => $app_secret,
            'redirect_uri' => $redirect_uri,
            'code' => $code
        );
        
        $response = wp_remote_post($url, array(
            'body' => $params,
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        if (is_wp_error($response)) {
            FPS_Logger::error('Token exchange HTTP error: ' . $response->get_error_message());
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (isset($data['error'])) {
            FPS_Logger::error('Token exchange API error: ' . $data['error']['message']);
            return false;
        }
        
        if (!isset($data['access_token'])) {
            FPS_Logger::error('Invalid token exchange response');
            return false;
        }
        
        // Exchange for long-lived token
        $long_lived_token = $this->token_manager->exchange_for_long_lived_token($data['access_token']);
        
        if ($long_lived_token) {
            FPS_Logger::info('Successfully exchanged code for long-lived token');
            return $long_lived_token;
        }
        
        // Fallback to short-lived token
        $expires_in = isset($data['expires_in']) ? intval($data['expires_in']) : 3600;
        $token_data = array(
            'access_token' => $data['access_token'],
            'token_type' => isset($data['token_type']) ? $data['token_type'] : 'bearer',
            'expires_in' => $expires_in,
            'expires_at' => time() + $expires_in,
            'created_at' => time()
        );
        
        FPS_Logger::info('Using short-lived token as fallback');
        return $token_data;
    }
    
    /**
     * Get user's Facebook pages
     * 
     * @param int $user_id WordPress user ID
     * @return array|false Pages data or false
     */
    public function get_user_pages($user_id) {
        $user_token = $this->token_manager->get_user_token($user_id);
        
        if (!$user_token) {
            FPS_Logger::error("No user token found for user {$user_id}");
            return false;
        }
        
        $url = 'https://graph.facebook.com/' . self::API_VERSION . '/me/accounts';
        $params = array(
            'access_token' => $user_token['access_token'],
            'fields' => 'id,name,access_token,category,fan_count,picture{url}'
        );
        
        $response = wp_remote_get(add_query_arg($params, $url), array(
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        if (is_wp_error($response)) {
            FPS_Logger::error('Get pages HTTP error: ' . $response->get_error_message());
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (isset($data['error'])) {
            FPS_Logger::error('Get pages API error: ' . $data['error']['message']);
            return false;
        }
        
        if (!isset($data['data'])) {
            FPS_Logger::error('Invalid pages response - no data field');
            return false;
        }
        
        $pages = $data['data'];
        
        // Store page tokens
        foreach ($pages as $page) {
            if (isset($page['access_token'])) {
                $page_token_data = array(
                    'access_token' => $page['access_token'],
                    'page_id' => $page['id'],
                    'page_name' => $page['name'],
                    'created_at' => time(),
                    'expires_at' => 0 // Page tokens don't expire
                );
                
                $this->token_manager->store_page_token($page['id'], $page_token_data);
            }
        }
        
        FPS_Logger::info("Retrieved " . count($pages) . " pages for user {$user_id}");
        return $pages;
    }
    
    /**
     * Create a Facebook post with native scheduling
     * 
     * @param string $page_id Facebook page ID
     * @param array $post_data Post data
     * @return array|false Facebook response or false
     */
    public function create_post($page_id, $post_data) {
        $page_token = $this->token_manager->get_page_token($page_id);
        
        if (!$page_token) {
            FPS_Logger::error("No page token found for page {$page_id}");
            return false;
        }
        
        FPS_Logger::info("[FPS] Facebook API: Creating post for page {$page_id}");
        FPS_Logger::debug("[FPS] Facebook API: Post data: " . wp_json_encode($post_data));
        
        // Determine endpoint based on media type
        $endpoint = "/{$page_id}/feed";
        $is_scheduled = isset($post_data['scheduled_publish_time']);
        
        // Prepare API parameters
        $params = array(
            'access_token' => $page_token['access_token'],
            'message' => $post_data['message']
        );
        
        // Add scheduling if provided
        if ($is_scheduled) {
            $scheduled_timestamp = $post_data['scheduled_publish_time'];
            FPS_Logger::info("[FPS] Facebook API: Scheduling post for timestamp: {$scheduled_timestamp}");
            
            // Check if it's a carousel post
            if (!empty($post_data['images']) && count($post_data['images']) > 1) {
                FPS_Logger::info("[FPS] Facebook API: Creating carousel post");
                FPS_Logger::debug("[FPS] Facebook API: Carousel post data: " . json_encode($post_data));
                
                // Add scheduled_publish_time to params for carousel
                $params['scheduled_publish_time'] = $scheduled_timestamp;
                
                return $this->create_scheduled_carousel_post($page_id, $post_data, $params);
            } else {
                FPS_Logger::info("[FPS] Facebook API: Creating image post");
                FPS_Logger::debug("[FPS] Facebook API: Image post data: " . json_encode($post_data));
                
                // Add scheduled_publish_time to params for single image
                $params['scheduled_publish_time'] = $scheduled_timestamp;
                
                return $this->create_scheduled_image_post($page_id, $post_data, $params);
            }
        } else {
            // Add link if provided
            if (!empty($post_data['link'])) {
                $params['link'] = $post_data['link'];
            }
            
            // Handle media uploads
            if (!empty($post_data['images']) && is_array($post_data['images'])) {
                // Multiple images - use batch upload for carousel
                return $this->create_carousel_post($page_id, $post_data, $params);
            } elseif (!empty($post_data['image_path']) || !empty($post_data['image_url'])) {
                // Single image
                return $this->create_image_post($page_id, $post_data, $params);
            } elseif (!empty($post_data['video_path']) || !empty($post_data['video_url'])) {
                // Video post
                return $this->create_video_post($page_id, $post_data, $params);
            } else {
                // Text/link only post
                return $this->create_text_post($page_id, $params);
            }
        }
    }
    
    /**
     * Create text/link post
     * 
     * @param string $page_id Page ID
     * @param array $params API parameters
     * @return array|false Response or false
     */
    private function create_text_post($page_id, $params) {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/feed";
        
        FPS_Logger::info("[FPS] Facebook API: Creating text post");
        
        $response = wp_remote_post($url, array(
            'body' => $params,
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        return $this->process_api_response($response, 'create text post');
    }
    
    /**
     * Create image post
     * 
     * @param string $page_id Page ID
     * @param array $post_data Post data
     * @param array $params Base parameters
     * @return array|false Response or false
     */
    private function create_image_post($page_id, $post_data, $params) {
        FPS_Logger::info("[FPS] Facebook API: Creating image post");
        FPS_Logger::debug("[FPS] Facebook API: Image post data: " . wp_json_encode($post_data));
        
        // For scheduled posts with images, we need to use a different approach
        $is_scheduled = isset($params['scheduled_publish_time']);
        
        if ($is_scheduled) {
            // For scheduled posts, upload image first and then create post with media_fbid
            return $this->create_scheduled_image_post($page_id, $post_data, $params);
        } else {
            // For immediate posts, use direct upload
            return $this->create_immediate_image_post($page_id, $post_data, $params);
        }
    }
    
    /**
     * Create scheduled image post
     * 
     * @param string $page_id Page ID
     * @param array $post_data Post data
     * @param array $params Base parameters
     * @return array|false Response or false
     */
    private function create_scheduled_image_post($page_id, $post_data, $params) {
        FPS_Logger::info("[FPS] Facebook API: Creating scheduled image post");
        
        // For scheduled posts with images, we need to:
        // 1. Upload the image as unpublished to get media_fbid
        // 2. Create the scheduled post using the media_fbid
        
        $image_path = null;
        
        // Get the image file path
        if (!empty($post_data['image_path']) && file_exists($post_data['image_path'])) {
            $image_path = $post_data['image_path'];
        } elseif (!empty($post_data['image_url'])) {
            // Try to convert WordPress URL back to file path
            $upload_dir = wp_upload_dir();
            $base_url = $upload_dir['baseurl'];
            $base_path = $upload_dir['basedir'];
            
            if (strpos($post_data['image_url'], $base_url) === 0) {
                $image_path = str_replace($base_url, $base_path, $post_data['image_url']);
                if (!file_exists($image_path)) {
                    $image_path = null;
                }
            }
        }
        
        if (!$image_path) {
            FPS_Logger::error("[FPS] Facebook API: Could not find image file for scheduled post");
            return false;
        }
        
        FPS_Logger::debug("[FPS] Facebook API: Using image file for scheduled post: {$image_path}");
        
        // Step 1: Upload image as unpublished to get media_fbid
        $photo_params = array(
            'access_token' => $params['access_token'],
            'published' => 'false' // Important: don't publish the photo yet
        );
        
        $photo_id = $this->upload_temp_image_with_curl($page_id, array('image_path' => $image_path), $photo_params);
        
        if (!$photo_id) {
            FPS_Logger::error("[FPS] Facebook API: Failed to upload image for scheduled post");
            return false;
        }
        
        FPS_Logger::info("[FPS] Facebook API: Image uploaded with ID: {$photo_id}");
        
        // Step 2: Create scheduled post using media_fbid
        $post_params = array(
            'access_token' => $params['access_token'],
            'message' => $params['message'],
            'attached_media' => json_encode(array(array('media_fbid' => $photo_id))), // Correct format for scheduled posts
            'published' => 'false',
            'scheduled_publish_time' => $params['scheduled_publish_time']
        );
        
        $post_url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/feed";
        
        $response = wp_remote_post($post_url, array(
            'body' => $post_params,
            'timeout' => 60,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        $result = $this->process_api_response($response, 'create scheduled image post');
        
        if ($result) {
            FPS_Logger::info("[FPS] Facebook API: Scheduled image post created with ID: {$result['id']}");
        } else {
            // If post creation failed, try to delete the uploaded photo to avoid clutter
            $this->delete_unpublished_photo($photo_id, $params['access_token']);
        }
        
        return $result;
    }
    
    /**
     * Create immediate image post
     * 
     * @param string $page_id Page ID
     * @param array $post_data Post data
     * @param array $params Base parameters
     * @return array|false Response or false
     */
    private function create_immediate_image_post($page_id, $post_data, $params) {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/photos";
        
        FPS_Logger::info("[FPS] Facebook API: Creating immediate image post");
        
        // Use cURL for file upload to handle images properly
        if (!empty($post_data['image_path']) && file_exists($post_data['image_path'])) {
            return $this->upload_image_with_curl($page_id, $post_data, $params);
        } elseif (!empty($post_data['image_url'])) {
            $params['url'] = $post_data['image_url'];
            
            $response = wp_remote_post($url, array(
                'body' => $params,
                'timeout' => 60,
                'headers' => array(
                    'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
                )
            ));
            
            return $this->process_api_response($response, 'create immediate image post');
        } else {
            FPS_Logger::error("[FPS] Facebook API: No valid image source found");
            return false;
        }
    }
    
    /**
     * Upload temporary image using cURL for scheduled posts
     * 
     * @param string $page_id Page ID
     * @param array $post_data Post data
     * @param array $params Base parameters
     * @return string|false Photo ID or false
     */
    private function upload_temp_image_with_curl($page_id, $post_data, $params) {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/photos";
        
        FPS_Logger::debug("[FPS] Facebook API: Uploading temporary image with cURL");
        
        // Prepare cURL data
        $curl_data = array();
        foreach ($params as $key => $value) {
            if ($key !== 'source') {
                $curl_data[$key] = $value;
            }
        }
        
        // Add image file
        if (class_exists('CURLFile')) {
            $curl_data['source'] = new CURLFile($post_data['image_path']);
        } else {
            $curl_data['source'] = '@' . $post_data['image_path'];
        }
        
        // Initialize cURL
        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $curl_data,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'WordPress Facebook Post Scheduler v' . FPS_VERSION,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ));
        
        $response_body = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        if ($curl_error) {
            FPS_Logger::error("[FPS] Facebook API: Temporary image upload cURL error: {$curl_error}");
            return false;
        }
        
        // Create response array compatible with process_api_response
        $response = array(
            'response' => array('code' => $http_code),
            'body' => $response_body
        );
        
        $result = $this->process_api_response($response, 'upload temporary image with cURL');
        
        return $result ? $result['id'] : false;
    }
    
    /**
     * Upload image using cURL
     * 
     * @param string $page_id Page ID
     * @param array $post_data Post data
     * @param array $params Base parameters
     * @return array|false Response or false
     */
    private function upload_image_with_curl($page_id, $post_data, $params) {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/photos";
        
        FPS_Logger::debug("[FPS] Facebook API: Uploading image with cURL");
        
        // Prepare cURL data
        $curl_data = array();
        foreach ($params as $key => $value) {
            if ($key !== 'source') {
                $curl_data[$key] = $value;
            }
        }
        
        // Add image file
        if (class_exists('CURLFile')) {
            $curl_data['source'] = new CURLFile($post_data['image_path']);
        } else {
            $curl_data['source'] = '@' . $post_data['image_path'];
        }
        
        // Initialize cURL
        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $curl_data,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'WordPress Facebook Post Scheduler v' . FPS_VERSION,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ));
        
        $response_body = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        if ($curl_error) {
            FPS_Logger::error("[FPS] Facebook API: Image upload cURL error: {$curl_error}");
            return false;
        }
        
        // Create response array compatible with process_api_response
        $response = array(
            'response' => array('code' => $http_code),
            'body' => $response_body
        );
        
        return $this->process_api_response($response, 'upload image with cURL');
    }
    
    /**
     * Upload carousel image using cURL
     * 
     * @param string $page_id Page ID
     * @param array $image Image data
     * @param array $params Base parameters
     * @param int $index Image index
     * @return array|false Response or false
     */
    private function upload_carousel_image_with_curl($page_id, $image, $params, $index) {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/photos";
        
        FPS_Logger::debug("[FPS] Facebook API: Uploading carousel image {$index} with cURL");
        
        // Prepare cURL data
        $curl_data = array();
        foreach ($params as $key => $value) {
            if ($key !== 'source') {
                $curl_data[$key] = $value;
            }
        }
        
        // Add image file
        if (class_exists('CURLFile')) {
            $curl_data['source'] = new CURLFile($image['file']);
        } else {
            $curl_data['source'] = '@' . $image['file'];
        }
        
        // Initialize cURL
        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $curl_data,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'WordPress Facebook Post Scheduler v' . FPS_VERSION,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ));
        
        $response_body = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        if ($curl_error) {
            FPS_Logger::error("[FPS] Facebook API: Carousel image {$index} cURL error: {$curl_error}");
            return false;
        }
        
        // Create response array compatible with process_api_response
        $response = array(
            'response' => array('code' => $http_code),
            'body' => $response_body
        );
        
        return $this->process_api_response($response, "upload carousel image {$index} with cURL");
    }
    
    /**
     * Create video post
     * 
     * @param string $page_id Page ID
     * @param array $post_data Post data
     * @param array $params Base parameters
     * @return array|false Response or false
     */
    private function create_video_post($page_id, $post_data, $params) {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/videos";
        
        FPS_Logger::info("[FPS] Facebook API: Creating video post");
        
        // Add video source
        if (!empty($post_data['video_path']) && file_exists($post_data['video_path'])) {
            $params['source'] = new CURLFile($post_data['video_path']);
        } elseif (!empty($post_data['video_url'])) {
            $params['file_url'] = $post_data['video_url'];
        } else {
            FPS_Logger::error("[FPS] Facebook API: No valid video source found");
            return false;
        }
        
        // Rename message to description for videos
        $params['description'] = $params['message'];
        unset($params['message']);
        
        $response = wp_remote_post($url, array(
            'body' => $params,
            'timeout' => 120,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        return $this->process_api_response($response, 'create video post');
    }
    
    /**
     * Create carousel post with multiple images
     * 
     * @param string $page_id Page ID
     * @param array $post_data Post data
     * @param array $params Base parameters
     * @return array|false Response or false
     */
    private function create_carousel_post($page_id, $post_data, $params) {
        FPS_Logger::info("[FPS] Facebook API: Creating carousel post with " . count($post_data['images']) . " images");
        
        // First, upload all images and get their IDs
        $uploaded_photos = array();
        
        foreach ($post_data['images'] as $index => $image) {
            $photo_params = array(
                'access_token' => $params['access_token'],
                'published' => 'false' // Don't publish individual photos
            );
            
            // Add image source
            if (!empty($image['file']) && file_exists($image['file'])) {
                $photo_params['source'] = new CURLFile($image['file']);
            } elseif (!empty($image['url'])) {
                $photo_params['url'] = $image['url'];
            } else {
                FPS_Logger::warning("[FPS] Facebook API: Skipping image {$index} - no valid source");
                continue;
            }
            
            $photo_url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/photos";
            
            $photo_response = wp_remote_post($photo_url, array(
                'body' => $photo_params,
                'timeout' => 60,
                'headers' => array(
                    'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
                )
            ));
            
            $photo_result = $this->process_api_response($photo_response, "upload carousel image {$index}");
            
            if ($photo_result && isset($photo_result['id'])) {
                $uploaded_photos[] = array('media_fbid' => $photo_result['id']);
                FPS_Logger::info("[FPS] Facebook API: Uploaded carousel image {$index} with ID: {$photo_result['id']}");
            } else {
                FPS_Logger::error("[FPS] Facebook API: Failed to upload carousel image {$index}");
            }
        }
        
        if (empty($uploaded_photos)) {
            FPS_Logger::error("[FPS] Facebook API: No images uploaded for carousel");
            return false;
        }
        
        // Create the carousel post
        $carousel_params = array(
            'access_token' => $params['access_token'],
            'message' => $params['message'],
            'attached_media' => json_encode($uploaded_photos)
        );
        
        // Add scheduling if provided
        if (isset($params['published']) && isset($params['scheduled_publish_time'])) {
            $carousel_params['published'] = $params['published'];
            $carousel_params['scheduled_publish_time'] = $params['scheduled_publish_time'];
        }
        
        $carousel_url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/feed";
        
        $carousel_response = wp_remote_post($carousel_url, array(
            'body' => $carousel_params,
            'timeout' => 60,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        $result = $this->process_api_response($carousel_response, 'create carousel post');
        
        if ($result) {
            FPS_Logger::info("[FPS] Facebook API: Carousel post created successfully with ID: {$result['id']}");
        }
        
        return $result;
    }
    
    /**
     * Create scheduled carousel post
     * 
     * @param string $page_id Page ID
     * @param array $post_data Post data
     * @param array $params Base parameters
     * @return array|false Response or false
     */
    private function create_scheduled_carousel_post($page_id, $post_data, $params) {
        FPS_Logger::info("[FPS] Facebook API: Creating scheduled carousel post");
        
        $uploaded_photos = array();
        
        // Upload each image as unpublished
        foreach ($post_data['images'] as $index => $image) {
            $image_path = $image['file'];
            
            if (!file_exists($image_path)) {
                FPS_Logger::error("[FPS] Facebook API: Carousel image file not found: {$image_path}");
                continue;
            }
            
            FPS_Logger::debug("[FPS] Facebook API: Uploading carousel image {$index}: {$image_path}");
            
            $photo_params = array(
                'access_token' => $params['access_token'],
                'published' => 'false'
            );
            
            $photo_id = $this->upload_temp_image_with_curl($page_id, array('image_path' => $image_path), $photo_params);
            
            if ($photo_id) {
                $uploaded_photos[] = array('media_fbid' => $photo_id);
                FPS_Logger::info("[FPS] Facebook API: Carousel image {$index} uploaded with ID: {$photo_id}");
            } else {
                FPS_Logger::error("[FPS] Facebook API: Failed to upload carousel image {$index}");
                // Clean up any uploaded photos
                foreach ($uploaded_photos as $uploaded_photo) {
                    $this->delete_unpublished_photo($uploaded_photo['media_fbid'], $params['access_token']);
                }
                return false;
            }
        }
        
        if (empty($uploaded_photos)) {
            FPS_Logger::error("[FPS] Facebook API: No carousel images uploaded successfully");
            return false;
        }
        
        // Step 2: Create scheduled carousel post
        $post_params = array(
            'access_token' => $params['access_token'],
            'message' => $params['message'],
            'attached_media' => json_encode($uploaded_photos),
            'published' => 'false'
        );
        
        // CRITICAL FIX: Add scheduled_publish_time from params
        if (isset($params['scheduled_publish_time']) && !empty($params['scheduled_publish_time'])) {
            $post_params['scheduled_publish_time'] = $params['scheduled_publish_time'];
            FPS_Logger::debug("[FPS] Facebook API: Added scheduled_publish_time: " . $params['scheduled_publish_time']);
        } else {
            FPS_Logger::warning("[FPS] Facebook API: No scheduled_publish_time provided for carousel post");
        }
        
        FPS_Logger::debug("[FPS] Facebook API: Carousel post params: " . json_encode($post_params));
        
        $post_url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/feed";
        
        $response = wp_remote_post($post_url, array(
            'body' => $post_params,
            'timeout' => 60,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        $result = $this->process_api_response($response, 'create scheduled carousel post');
        
        if ($result) {
            FPS_Logger::info("[FPS] Facebook API: Scheduled carousel post created with ID: {$result['id']}");
        } else {
            // Clean up uploaded photos if post creation failed
            foreach ($uploaded_photos as $uploaded_photo) {
                $this->delete_unpublished_photo($uploaded_photo['media_fbid'], $params['access_token']);
            }
        }
        
        return $result;
    }
    
    /**
     * Test Facebook connection
     * 
     * @param string $access_token Access token to test
     * @return array|false User data or false
     */
    public function test_connection($access_token) {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . '/me';
        $params = array(
            'access_token' => $access_token,
            'fields' => 'id,name,email'
        );
        
        FPS_Logger::info('[FPS] Facebook API: Testing connection');
        
        $response = wp_remote_get(add_query_arg($params, $url), array(
            'timeout' => 15,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        $result = $this->process_api_response($response, 'test connection');
        
        if ($result) {
            FPS_Logger::info('[FPS] Facebook API: Connection test successful');
        }
        
        return $result;
    }
    
    /**
     * Get page insights
     * 
     * @param string $page_id Page ID
     * @param array $metrics Metrics to retrieve
     * @param string $period Time period
     * @return array|false Insights data or false
     */
    public function get_page_insights($page_id, $metrics = array(), $period = 'day') {
        $page_token = $this->token_manager->get_page_token($page_id);
        
        if (!$page_token) {
            FPS_Logger::error("No page token found for insights: {$page_id}");
            return false;
        }
        
        if (empty($metrics)) {
            $metrics = array(
                'page_impressions',
                'page_reach',
                'page_engaged_users',
                'page_fan_adds',
                'page_fan_removes'
            );
        }
        
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$page_id}/insights";
        $params = array(
            'access_token' => $page_token['access_token'],
            'metric' => implode(',', $metrics),
            'period' => $period
        );
        
        $response = wp_remote_get(add_query_arg($params, $url), array(
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        $result = $this->process_api_response($response, 'get page insights');
        
        if ($result && isset($result['data'])) {
            return $result['data'];
        }
        
        return false;
    }
    
    /**
     * Update a scheduled post
     * 
     * @param string $post_id Facebook post ID
     * @param array $update_data Update data
     * @return array|false Response or false
     */
    public function update_post($post_id, $update_data) {
        // For scheduled posts, we need to use the page token
        // This is a simplified implementation - Facebook's API has limitations on updating scheduled posts
        
        FPS_Logger::info("[FPS] Facebook API: Updating post {$post_id}");
        
        // Note: Facebook Graph API has limited support for updating scheduled posts
        // Most changes require deleting and recreating the post
        
        return false; // Placeholder - implement based on specific needs
    }
    
    /**
     * Delete a Facebook post
     * 
     * @param string $post_id Facebook post ID
     * @return bool Success
     */
    public function delete_post($post_id) {
        // Extract page ID from post ID if needed
        $page_id = explode('_', $post_id)[0];
        $page_token = $this->token_manager->get_page_token($page_id);
        
        if (!$page_token) {
            FPS_Logger::error("No page token found for deleting post: {$post_id}");
            return false;
        }
        
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$post_id}";
        $params = array(
            'access_token' => $page_token['access_token']
        );
        
        $response = wp_remote_request($url, array(
            'method' => 'DELETE',
            'body' => $params,
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        $result = $this->process_api_response($response, 'delete post');
        
        if ($result) {
            FPS_Logger::info("[FPS] Facebook API: Post deleted successfully: {$post_id}");
            return true;
        }
        
        return false;
    }
    
    /**
     * Diagnose pages issue
     * 
     * @param int $user_id WordPress user ID
     * @return array Diagnostic data
     */
    public function diagnose_pages_issue($user_id) {
        $user_token = $this->token_manager->get_user_token($user_id);
        $diagnostic_data = array();
        
        if (!$user_token) {
            $diagnostic_data['error'] = 'No user token found';
            return $diagnostic_data;
        }
        
        // Get user info
        $user_info = $this->test_connection($user_token['access_token']);
        $diagnostic_data['user_info'] = $user_info;
        
        // Get permissions
        $permissions_url = 'https://graph.facebook.com/' . self::API_VERSION . '/me/permissions';
        $permissions_params = array('access_token' => $user_token['access_token']);
        
        $permissions_response = wp_remote_get(add_query_arg($permissions_params, $permissions_url));
        
        if (!is_wp_error($permissions_response)) {
            $permissions_body = wp_remote_retrieve_body($permissions_response);
            $permissions_data = json_decode($permissions_body, true);
            
            if (isset($permissions_data['data'])) {
                $diagnostic_data['permissions'] = $permissions_data['data'];
            }
        }
        
        // Get raw pages count
        $pages_url = 'https://graph.facebook.com/' . self::API_VERSION . '/me/accounts';
        $pages_params = array('access_token' => $user_token['access_token']);
        
        $pages_response = wp_remote_get(add_query_arg($pages_params, $pages_url));
        
        if (!is_wp_error($pages_response)) {
            $pages_body = wp_remote_retrieve_body($pages_response);
            $pages_data = json_decode($pages_body, true);
            
            $diagnostic_data['raw_pages_count'] = isset($pages_data['data']) ? count($pages_data['data']) : 0;
        }
        
        return $diagnostic_data;
    }
    
    /**
     * Process API response
     * 
     * @param array|WP_Error $response HTTP response
     * @param string $operation Operation description for logging
     * @return array|false Parsed response or false
     */
    private function process_api_response($response, $operation) {
        if (is_wp_error($response)) {
            FPS_Logger::error("[FPS] Facebook API: {$operation} HTTP error: " . $response->get_error_message());
            return false;
        }
        
        // Handle both wp_remote_* responses and custom cURL responses
        if (isset($response['response']['code'])) {
            $http_code = $response['response']['code'];
            $body = $response['body'];
        } else {
            $http_code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
        }
        
        FPS_Logger::debug("[FPS] Facebook API: {$operation} HTTP code: {$http_code}");
        FPS_Logger::debug("[FPS] Facebook API: {$operation} response body: " . $body);
        
        if ($http_code < 200 || $http_code >= 300) {
            FPS_Logger::error("[FPS] Facebook API: {$operation} HTTP error code: {$http_code}");
            return false;
        }
        
        $data = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            FPS_Logger::error("[FPS] Facebook API: {$operation} JSON decode error: " . json_last_error_msg());
            return false;
        }
        
        if (isset($data['error'])) {
            $error_message = $data['error']['message'];
            $error_code = isset($data['error']['code']) ? $data['error']['code'] : 'unknown';
            $error_type = isset($data['error']['type']) ? $data['error']['type'] : 'unknown';
            
            FPS_Logger::error("[FPS] Facebook API: {$operation} API error: {$error_message} (Code: {$error_code}, Type: {$error_type})");
            
            // Log additional error details if available
            if (isset($data['error']['error_subcode'])) {
                FPS_Logger::error("[FPS] Facebook API: {$operation} error subcode: " . $data['error']['error_subcode']);
            }
            
            if (isset($data['error']['fbtrace_id'])) {
                FPS_Logger::error("[FPS] Facebook API: {$operation} trace ID: " . $data['error']['fbtrace_id']);
            }
            
            return false;
        }
        
        FPS_Logger::info("[FPS] Facebook API: {$operation} successful");
        return $data;
    }
    
    /**
     * Delete unpublished photo
     * 
     * @param string $photo_id Photo ID to delete
     * @param string $access_token Access token
     * @return bool Success
     */
    private function delete_unpublished_photo($photo_id, $access_token) {
        $url = 'https://graph.facebook.com/' . self::API_VERSION . "/{$photo_id}";
        $params = array(
            'access_token' => $access_token
        );
        
        $response = wp_remote_request($url, array(
            'method' => 'DELETE',
            'body' => $params,
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'WordPress Facebook Post Scheduler v' . FPS_VERSION
            )
        ));
        
        $result = $this->process_api_response($response, 'delete unpublished photo');
        
        if ($result) {
            FPS_Logger::info("[FPS] Facebook API: Unpublished photo deleted: {$photo_id}");
            return true;
        }
        
        return false;
    }
}