=== Facebook Post Scheduler ====
Contributors: yourname
Tags: facebook, social media, scheduling, automation, posts
Requires at least: 6.8
Tested up to: 6.8
Requires PHP: 8.3
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Professional WordPress plugin for scheduling and automating Facebook page posts using Meta's Graph API v23.0 with OAuth 2.0 authentication.

== Description ==

Facebook Post Scheduler is a comprehensive, production-ready WordPress plugin that allows you to schedule and automate Facebook page posts using Meta's Graph API v23.0. The plugin features secure OAuth 2.0 authentication, encrypted token management, and professional scheduling capabilities.

= 🚀 Key Features =

**Core Functionality**
* OAuth 2.0 Authentication with automatic token refresh
* Multi-page management for multiple Facebook pages
* Advanced scheduling with text, images, videos, and links
* Multi-post scheduling with bulk upload and pairing
* Calendar post management with recurring schedules
* Real-time preview of posts before publishing
* Comprehensive analytics and insights
* Secure encrypted token storage

**Scheduling Options**
* Single post scheduling with media support
* Multi-post scheduling with three pairing modes:
  - Pair by filename (image1.jpg + image1.txt)
  - Pair by upload order (first image + first text)
  - Images only with manual text input
* Calendar-based recurring schedules
* Timezone management (São Paulo GMT-3)
* Share to Story automation

**Media Support**
* Single images (JPG, PNG, GIF, WebP)
* Carousel posts (up to 10 images)
* Video uploads (MP4, MOV, AVI)
* Drag-and-drop file uploads
* Automatic image optimization

**Security & Performance**
* Encrypted token storage with AES-256-CBC
* Automatic token validation and refresh
* WordPress 6.8+ and PHP 8.3+ compatibility
* Facebook Graph API v23.0 integration
* Comprehensive error handling and logging

= 🔧 Requirements =

**System Requirements**
* WordPress 6.8 or higher
* PHP 8.3 or higher
* MySQL 5.7 or higher
* SSL Certificate (HTTPS required for Facebook API)
* PHP Extensions: cURL, JSON, OpenSSL

**Facebook Requirements**
* Facebook Developer Account
* Facebook App with Business verification (for production)
* Admin access to Facebook pages you want to manage
* Valid SSL certificate on your WordPress site

= 📖 Installation =

1. **Download and Install**
   - Upload the plugin files to `/wp-content/plugins/facebook-post-scheduler/`
   - Activate the plugin through WordPress admin
   - You'll be redirected to the dashboard automatically

2. **Facebook App Setup**
   - Create a Facebook App at [Facebook Developers](https://developers.facebook.com/apps/)
   - Add Facebook Login product
   - Configure OAuth redirect URI: `https://yourdomain.com/wp-admin/admin.php?page=fps-settings&tab=account`
   - Get your App ID and App Secret

3. **Plugin Configuration**
   - Go to **Facebook Scheduler** → **Settings** → **Facebook App**
   - Enter your App ID and App Secret
   - Go to **Account** tab and click **Connect Facebook Account**
   - Select your Facebook pages in the **Pages** tab

= 🎯 Usage =

**Schedule Single Posts**
1. Go to **Facebook Scheduler** → **Schedule Post**
2. Select Facebook page and enter your message
3. Optionally add links, images, or videos
4. Set date and time for publishing
5. Preview your post and click **Schedule Post**

**Schedule Multiple Posts**
1. Go to **Facebook Scheduler** → **Schedule Post Multi**
2. Choose upload mode (filename pairing, order pairing, or manual text)
3. Upload images and text files
4. Process files to create post pairs
5. Select date and available time slots
6. Schedule all posts at once

**Manage Recurring Schedules**
1. Go to **Facebook Scheduler** → **Calendar Post**
2. Create recurring times for specific days and hours
3. View calendar with scheduled posts and recurring times
4. Edit, pause, or delete schedules as needed

= 📊 Analytics =

View detailed analytics for your Facebook pages:
* Page reach and impressions
* Post engagement metrics
* Follower growth
* Performance tracking

= 🔒 Security =

* All Facebook tokens are encrypted using AES-256-CBC
* Automatic token validation and refresh
* Secure OAuth 2.0 implementation
* WordPress security best practices
* Comprehensive activity logging

= 🌐 Timezone Support =

The plugin uses São Paulo timezone (America/Sao_Paulo GMT-3) for all scheduling operations to ensure consistency for Brazilian users. All times are automatically converted for Facebook API compatibility.

= 🛠️ Advanced Features =

**For Developers**
* Comprehensive hook system for customization
* WordPress coding standards compliance
* Extensive documentation and examples
* Unit tests included
* Translation ready (i18n)

**Performance Optimization**
* Efficient database queries with proper indexing
* Caching for link previews and page data
* Optimized for high-traffic sites
* Background processing for bulk operations

= 📞 Support =

For support and documentation:
1. Check the plugin documentation
2. Enable debug logging for troubleshooting
3. Test with Facebook's Graph API Explorer
4. Verify app permissions and review status

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/facebook-post-scheduler/` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to Facebook Scheduler → Settings to configure your Facebook app.
4. Connect your Facebook account and select your pages.
5. Start scheduling posts!

== Frequently Asked Questions ==

= Do I need a Facebook Developer account? =

Yes, you need to create a Facebook App in the Facebook Developer Console to get the App ID and App Secret required for the plugin to work.

= What Facebook permissions do I need? =

The plugin requires the following permissions:
* pages_manage_posts - To publish posts to pages
* pages_read_engagement - To read engagement metrics
* pages_show_list - To list user's pages
* pages_manage_metadata - To manage page metadata

= Can I schedule posts to multiple pages? =

Yes, you can connect multiple Facebook pages and schedule posts to any of them. The plugin supports managing multiple pages from a single WordPress installation.

= What timezone does the plugin use? =

The plugin uses São Paulo timezone (America/Sao_Paulo GMT-3) for all scheduling operations. This ensures consistency for Brazilian users while automatically converting times for Facebook API compatibility.

= Can I schedule recurring posts? =

Yes, use the Calendar Post feature to create recurring schedules for specific days and times. These schedules work with the Multi Post Scheduler to automatically distribute posts.

= What media formats are supported? =

* Images: JPG, PNG, GIF, WebP (max 10MB each)
* Videos: MP4, MOV, AVI (max 100MB)
* Carousel: Up to 10 images per post

= Is my data secure? =

Yes, all Facebook tokens are encrypted using AES-256-CBC encryption and stored securely in your WordPress database. The plugin follows WordPress security best practices.

== Screenshots ==

1. Dashboard with statistics and quick actions
2. Schedule Post interface with live preview
3. Multi Post Scheduler with file pairing options
4. Calendar Post with recurring schedules
5. Settings with Facebook app configuration
6. Analytics dashboard with insights

== Changelog ==

= 2.0.0 =
* **Major Update - Complete Refactor**
* PHP 8.3+ compatibility with enhanced security
* WordPress 6.8+ support with latest features
* Facebook Graph API v23.0 integration
* Complete JavaScript refactor to prevent recursion errors
* Fixed translation issues with wp.i18n integration
* Enhanced timezone management (São Paulo GMT-3)
* New Calendar Post system for recurring schedules
* Improved Multi Post Scheduler with three pairing modes
* Fixed drag-and-drop conflicts with WooCommerce/MercadoPago
* Fixed Blob interface errors in multi-post scheduling
* Corrected day mapping in calendar recurring times
* Fixed settings tab URLs and navigation
* Modern UI with Tailwind CSS-inspired design
* Better error handling and user notifications
* Comprehensive test suite
* Translation support improvements
* Fixed media upload and preview functionality
* Reorganized Schedule Post layout for better UX

= 1.0.0 =
* Initial release
* Basic post scheduling functionality
* Facebook OAuth integration
* Media upload support

== Upgrade Notice ==

= 2.0.0 =
Major update with breaking changes. Requires PHP 8.3+ and WordPress 6.8+. Please backup your site before updating. All existing scheduled posts and settings will be preserved during the update.

== Technical Details ==

**Database Tables Created:**
* `wp_fps_scheduled_posts` - Scheduled post data
* `wp_fps_page_tokens` - Encrypted page tokens
* `wp_fps_logs` - Activity logs
* `wp_fps_page_insights` - Analytics data
* `wp_fps_recurring_times` - Calendar recurring schedules

**Cron Jobs:**
* `fps_publish_scheduled_post` - Publishes individual scheduled posts
* `fps_process_recurring_posts` - Processes recurring schedules
* `fps_refresh_tokens` - Refreshes Facebook tokens
* `fps_cleanup_logs` - Cleans up old log entries

**Hooks Available:**
* `fps_before_schedule_post` - Before scheduling a post
* `fps_after_publish_post` - After publishing a post
* `fps_token_refreshed` - When a token is refreshed
* `fps_before_recurring_post` - Before publishing recurring post
* `fps_after_recurring_post` - After publishing recurring post

== Privacy Policy ==

This plugin connects to Facebook's Graph API to schedule and publish posts. The following data is transmitted to Facebook:
* Post content (text, images, videos, links)
* Scheduling information
* Page access tokens (encrypted locally)

No personal data is shared with third parties other than Facebook. All tokens are encrypted and stored securely in your WordPress database.

== Credits ==

* Facebook Graph API v23.0 by Meta Platforms, Inc.
* WordPress by WordPress Foundation
* Icons by WordPress Dashicons

== License ==

This plugin is licensed under the GPL v2 or later.

This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.