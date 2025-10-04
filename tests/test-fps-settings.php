<?php
/**
 * Test Settings Functionality
 */

class FPS_Settings_Test extends WP_UnitTestCase {
    
    private $settings;
    
    public function setUp(): void {
        parent::setUp();
        $this->settings = new FPS_Settings();
    }
    
    public function test_sanitize_selected_pages() {
        $input = array('123456789', '987654321', '<script>alert("xss")</script>');
        $result = $this->settings->sanitize_selected_pages($input);
        
        $this->assertIsArray($result);
        $this->assertEquals('123456789', $result[0]);
        $this->assertEquals('987654321', $result[1]);
        $this->assertStringNotContainsString('<script>', $result[2]);
    }
    
    public function test_sanitize_post_settings() {
        $input = array(
            'default_status' => 'published',
            'auto_link_preview' => '1',
            'use_facebook_scheduling' => '1',
            'image_quality' => 'high'
        );
        
        $result = $this->settings->sanitize_post_settings($input);
        
        $this->assertEquals('published', $result['default_status']);
        $this->assertTrue($result['auto_link_preview']);
        $this->assertTrue($result['use_facebook_scheduling']);
        $this->assertEquals('high', $result['image_quality']);
    }
    
    public function test_sanitize_post_settings_invalid_values() {
        $input = array(
            'default_status' => 'invalid_status',
            'image_quality' => 'invalid_quality'
        );
        
        $result = $this->settings->sanitize_post_settings($input);
        
        $this->assertEquals('published', $result['default_status']); // Should default
        $this->assertEquals('high', $result['image_quality']); // Should default
    }
    
    public function test_get_current_tab() {
        $_GET['tab'] = 'account';
        $tab = $this->settings->get_current_tab();
        $this->assertEquals('account', $tab);
        
        unset($_GET['tab']);
        $tab = $this->settings->get_current_tab();
        $this->assertEquals('facebook-app', $tab); // Default
    }
}