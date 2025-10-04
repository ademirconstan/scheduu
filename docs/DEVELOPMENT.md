# Facebook Post Scheduler - Development Guide

## Architecture Overview

### Core Components

1. **FPS_Settings** - WordPress Settings API implementation with tabbed interface
2. **FPS_Admin** - Main admin interface controller
3. **FPS_Ajax_Handler** - AJAX request handler with proper nonce validation
4. **FPS_Scheduler** - Post scheduling logic with timezone handling
5. **FPS_Facebook_API** - Facebook Graph API v23.0 integration
6. **FPS_Token_Manager** - Secure token storage and management
7. **FPS_Timezone_Manager** - São Paulo timezone operations
8. **FPS_Logger** - Comprehensive logging system

### JavaScript Architecture

Each page has its own JavaScript namespace under `window.FPS`:

- `FPS.Settings` - Settings page functionality
- `FPS.SchedulePost` - Normal post scheduling
- `FPS.MultiScheduler` - Multi-post scheduling
- `FPS.Calendar` - Calendar post management

### Security Implementation

#### PHP Security
- All user inputs sanitized with `sanitize_*()` functions
- All outputs escaped with `esc_*()` functions
- Capability checks with `current_user_can('manage_options')`
- Nonce verification on all AJAX requests
- Prepared SQL statements for database queries

#### JavaScript Security
- Unique namespaces prevent global conflicts
- Event handlers use `.off().on()` pattern to prevent multiple bindings
- All AJAX requests include nonce validation
- Input validation before sending to server

### Timezone Handling

All scheduling operations use São Paulo timezone (America/Sao_Paulo):

1. **UI Display**: Times shown in São Paulo timezone
2. **Validation**: Future time validation in São Paulo timezone
3. **Storage**: Times stored in database as São Paulo timezone
4. **Facebook API**: Times converted to UTC epoch before sending

### Error Handling

#### PHP Errors
- All errors logged with `FPS_Logger::error()`
- Facebook API errors include trace IDs when available
- Database errors logged with context
- User-friendly error messages returned to frontend

#### JavaScript Errors
- Console logging for debugging
- User notifications for errors
- Graceful fallbacks for missing features
- Validation before AJAX requests

## Development Workflow

### Setting Up Development Environment

1. **Requirements**
   - PHP 8.3+
   - WordPress 6.8+
   - Node.js for asset building
   - Facebook Developer Account

2. **Installation**
   ```bash
   # Clone repository
   git clone [repository-url]
   cd facebook-post-scheduler
   
   # Install dependencies
   composer install
   npm install
   
   # Build assets
   npm run build
   ```

3. **Configuration**
   - Create Facebook App in Facebook Developer Console
   - Configure OAuth redirect URI: `https://yoursite.com/wp-admin/admin.php?page=fps-settings&tab=account`
   - Add App ID and Secret in plugin settings

### Code Standards

#### PHP Standards
- Follow WordPress Coding Standards
- Use PHP 8.3+ features (typed properties, match expressions)
- All classes must have proper DocBlocks
- Use strict typing where possible

#### JavaScript Standards
- ES6+ syntax with jQuery compatibility
- Consistent error handling
- Proper event delegation
- Namespace all functionality under `window.FPS`

#### CSS Standards
- All classes prefixed with `.fps-`
- Use CSS Grid and Flexbox for layouts
- Responsive design with mobile-first approach
- Consistent spacing using 8px grid system

### Testing

#### PHP Unit Tests
```bash
# Run all tests
vendor/bin/phpunit

# Run specific test
vendor/bin/phpunit tests/test-fps-settings.php

# Run with coverage
vendor/bin/phpunit --coverage-html coverage/
```

#### JavaScript Testing
```bash
# Run JavaScript tests
npm test

# Run with watch mode
npm run test:watch
```

#### Manual Testing Checklist

**Settings Page**
- [ ] All tabs load and display correctly
- [ ] Facebook App credentials save properly
- [ ] OAuth flow works end-to-end
- [ ] Page selection saves correctly
- [ ] All form validations work

**Schedule Post**
- [ ] Media upload works (single, carousel, video)
- [ ] Link preview loads and refreshes
- [ ] Live preview updates automatically
- [ ] Form validation prevents invalid submissions
- [ ] Timezone validation works correctly

**Multi Scheduler**
- [ ] File upload works without console errors
- [ ] File pairing works for all modes
- [ ] Time slot selection works
- [ ] Bulk scheduling completes successfully

### Debugging

#### Enable Debug Mode
```php
// Add to wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('FPS_DEBUG', true);
```

#### Check Logs
- WordPress logs: `/wp-content/debug.log`
- Plugin logs: Admin → Facebook Scheduler → Logs

#### Common Issues

1. **"Too much recursion" JavaScript Error**
   - Cause: Event handlers bound multiple times
   - Solution: Always use `.off().on()` pattern
   - Check: Each page should have only one initialization

2. **Facebook API Errors**
   - Check: App permissions and review status
   - Verify: Token validity using debug_token endpoint
   - Ensure: Graph API v23.0 compatibility

3. **Timezone Issues**
   - Verify: Server timezone configuration
   - Check: São Paulo timezone is properly set
   - Validate: UTC conversion for Facebook API

### Performance Optimization

#### Database Optimization
- Proper indexing on frequently queried columns
- Regular cleanup of old logs and published posts
- Use of prepared statements for security and performance

#### Caching Strategy
- Link previews cached for 24 hours
- Page tokens cached until expiration
- Transients used for temporary data

#### Asset Optimization
- Minified CSS and JavaScript in production
- Scripts loaded only on relevant pages
- Lazy loading for non-critical components

### Deployment

#### Pre-deployment Checklist
- [ ] All tests pass
- [ ] PHP syntax check passes
- [ ] JavaScript console is clean
- [ ] Facebook App is approved for production
- [ ] SSL certificate is installed
- [ ] Timezone is properly configured

#### Production Configuration
```php
// Recommended wp-config.php settings
define('WP_DEBUG', false);
define('WP_DEBUG_LOG', false);
define('FPS_DEBUG', false);

// Optional: Disable WordPress cron for server cron
define('DISABLE_WP_CRON', true);
```

#### Server Cron Setup
```bash
# Add to crontab for better reliability
*/5 * * * * wget -q -O - https://yoursite.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1
```

### API Documentation

#### Facebook Graph API v23.0 Endpoints Used

1. **OAuth Flow**
   - `/oauth/access_token` - Token exchange
   - `/debug_token` - Token validation

2. **Pages Management**
   - `/me/accounts` - Get user pages
   - `/me/permissions` - Check permissions

3. **Post Publishing**
   - `/{page-id}/feed` - Create text/link posts
   - `/{page-id}/photos` - Create image posts
   - `/{page-id}/videos` - Create video posts

4. **Analytics**
   - `/{page-id}/insights` - Get page insights
   - `/{post-id}` - Get post details

### Contributing

1. **Fork and Clone**
   ```bash
   git fork [repository-url]
   git clone [your-fork-url]
   cd facebook-post-scheduler
   ```

2. **Create Feature Branch**
   ```bash
   git checkout -b feature/your-feature-name
   ```

3. **Development**
   - Follow coding standards
   - Add tests for new functionality
   - Update documentation
   - Test thoroughly

4. **Submit Pull Request**
   - Ensure all tests pass
   - Include detailed description
   - Reference any related issues

### Support

For development questions or issues:

1. Check existing documentation
2. Review test files for examples
3. Enable debug logging
4. Check Facebook Developer Console for API issues
5. Create issue with detailed reproduction steps

## Version 2.0 Features

### New in Version 2.0
- PHP 8.3+ compatibility
- WordPress 6.8+ support
- Facebook Graph API v23.0
- Improved timezone handling
- Enhanced security measures
- Better error handling
- Comprehensive test suite
- Modern JavaScript architecture

### Breaking Changes
- Minimum PHP version increased to 8.3
- Minimum WordPress version increased to 6.8
- Facebook Graph API updated to v23.0
- JavaScript architecture completely refactored
- Settings API implementation changed

### Migration Guide
- Database schema updates automatically
- Settings migrate to new format
- JavaScript files are completely new
- CSS classes updated with fps- prefix