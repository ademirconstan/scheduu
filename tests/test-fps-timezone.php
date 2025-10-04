<?php
/**
 * Test Timezone Functionality
 */

class FPS_Timezone_Test extends WP_UnitTestCase {
    
    public function test_get_timezone() {
        $timezone = FPS_Timezone_Manager::get_timezone();
        $this->assertInstanceOf('DateTimeZone', $timezone);
        $this->assertEquals('America/Sao_Paulo', $timezone->getName());
    }
    
    public function test_get_current_time() {
        $current_time = FPS_Timezone_Manager::get_current_time();
        $this->assertIsString($current_time);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $current_time);
    }
    
    public function test_convert_to_plugin_timezone() {
        $utc_datetime = '2024-01-01 12:00:00';
        $converted = FPS_Timezone_Manager::convert_to_plugin_timezone($utc_datetime, 'UTC');
        
        $this->assertInstanceOf('DateTime', $converted);
        $this->assertEquals('America/Sao_Paulo', $converted->getTimezone()->getName());
    }
    
    public function test_format_for_facebook() {
        $sp_datetime = '2024-01-01 15:00:00'; // 3 PM São Paulo
        $timestamp = FPS_Timezone_Manager::format_for_facebook($sp_datetime);
        
        $this->assertIsInt($timestamp);
        $this->assertGreaterThan(0, $timestamp);
    }
    
    public function test_is_future() {
        $timezone = new DateTimeZone('America/Sao_Paulo');
        $future = new DateTime('+1 hour', $timezone);
        $past = new DateTime('-1 hour', $timezone);
        
        $this->assertTrue(FPS_Timezone_Manager::is_future($future->format('Y-m-d H:i:s')));
        $this->assertFalse(FPS_Timezone_Manager::is_future($past->format('Y-m-d H:i:s')));
    }
    
    public function test_timezone_info() {
        $info = FPS_Timezone_Manager::get_timezone_info();
        
        $this->assertIsArray($info);
        $this->assertEquals('America/Sao_Paulo', $info['name']);
        $this->assertEquals('São Paulo (GMT-3)', $info['display_name']);
        $this->assertArrayHasKey('current_time', $info);
        $this->assertArrayHasKey('offset', $info);
    }
}