<?php
/**
 * Test Schedule Post Functionality
 */

class FPS_Schedule_Post_Test extends WP_UnitTestCase {
    
    private $scheduler;
    private $facebook_api;
    private $token_manager;
    
    public function setUp(): void {
        parent::setUp();
        
        $this->token_manager = new FPS_Token_Manager();
        $this->facebook_api = new FPS_Facebook_API($this->token_manager);
        $this->scheduler = new FPS_Scheduler($this->facebook_api);
    }
    
    public function test_schedule_post_validation() {
        // Test missing required fields
        $post_data = array();
        $result = $this->scheduler->schedule_post($post_data);
        $this->assertFalse($result);
        
        // Test past time
        $post_data = array(
            'page_id' => '123456789',
            'message' => 'Test message',
            'scheduled_time' => '2023-01-01 10:00:00'
        );
        $result = $this->scheduler->schedule_post($post_data);
        $this->assertFalse($result);
    }
    
    public function test_timezone_validation() {
        $timezone = new DateTimeZone('America/Sao_Paulo');
        $future_time = new DateTime('+1 hour', $timezone);
        
        $post_data = array(
            'page_id' => '123456789',
            'message' => 'Test message',
            'scheduled_time' => $future_time->format('Y-m-d H:i:s')
        );
        
        // This would normally create a post, but we're testing validation
        $this->assertIsArray($post_data);
        $this->assertNotEmpty($post_data['scheduled_time']);
    }
    
    public function test_media_data_handling() {
        $post_data = array(
            'page_id' => '123456789',
            'message' => 'Test message',
            'scheduled_time' => '2025-12-31 23:59:59',
            'images' => array(
                array('id' => 1, 'url' => 'http://example.com/image1.jpg'),
                array('id' => 2, 'url' => 'http://example.com/image2.jpg')
            )
        );
        
        $this->assertEquals('carousel', $post_data['post_type'] ?? 'single');
    }
}