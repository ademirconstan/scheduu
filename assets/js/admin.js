/**
 * Facebook Post Scheduler - Admin JavaScript
 * Handles general admin functionality (dashboard, scheduled posts, etc.)
 * COMPLETELY SEPARATE from scheduling functionality
 */

(function($) {
    'use strict';

    // Prevent multiple initializations
    if (window.FPSAdmin) {
        console.warn('[FPS] Admin: Already initialized, skipping');
        return;
    }

    // Main admin object - ONLY for general admin functionality
    window.FPSAdmin = {
        initialized: false,
        
        init: function() {
            if (this.initialized) {
                console.warn('[FPS] Admin: Already initialized');
                return;
            }
            
            console.log('[FPS] Admin: Initializing general admin');
            this.bindEvents();
            this.initialized = true;
        },

        bindEvents: function() {
            // CRITICAL: Remove ALL existing event handlers to prevent recursion
            $(document).off('.fps-admin');
            
            // Edit post
            $(document).on('click.fps-admin', '.fps-edit-post', this.handleEditPost.bind(this));
            
            // Delete post
            $(document).on('click.fps-admin', '.fps-delete-post', this.handleDeletePost.bind(this));
            
            // Test connection
            $(document).on('click.fps-admin', '#fps-test-connection', this.handleTestConnection.bind(this));
            
            // Disconnect Facebook
            $(document).on('click.fps-admin', '#fps-disconnect', this.handleDisconnectFacebook.bind(this));
            
            // Refresh pages
            $(document).on('click.fps-admin', '#fps-refresh-pages', this.handleRefreshPages.bind(this));
            
            console.log('[FPS] Admin: Event handlers bound');
        },

        handleEditPost: function(e) {
            e.preventDefault();
            
            var postId = $(this).data('post-id');
            console.log('[FPS] Admin: Edit post', postId);
            
            $.ajax({
                url: fpsAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'fps_edit_post',
                    post_id: postId,
                    nonce: fpsAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        FPSAdmin.showEditModal(response.data.post);
                    } else {
                        FPSAdmin.showNotice(response.data.message, 'error');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('[FPS] Admin: Edit post error', error);
                    FPSAdmin.showNotice(fpsAdmin.strings.error, 'error');
                }
            });
        },

        handleDeletePost: function(e) {
            e.preventDefault();
            
            if (!confirm(fpsAdmin.strings.confirmDelete)) {
                return;
            }
            
            var postId = $(this).data('post-id');
            console.log('[FPS] Admin: Delete post', postId);
            
            $.ajax({
                url: fpsAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'fps_delete_post',
                    post_id: postId,
                    nonce: fpsAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        FPSAdmin.showNotice(response.data.message, 'success');
                        location.reload();
                    } else {
                        FPSAdmin.showNotice(response.data.message, 'error');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('[FPS] Admin: Delete post error', error);
                    FPSAdmin.showNotice(fpsAdmin.strings.error, 'error');
                }
            });
        },

        handleTestConnection: function(e) {
            e.preventDefault();
            
            console.log('[FPS] Admin: Test connection');
            
            var $button = $(this);
            var originalText = $button.text();
            
            $button.text(fpsAdmin.strings.testing).prop('disabled', true);
            
            $.ajax({
                url: fpsAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'fps_test_connection',
                    nonce: fpsAdmin.nonce
                },
                success: function(response) {
                    $button.text(originalText).prop('disabled', false);
                    
                    if (response.success) {
                        FPSAdmin.showNotice(response.data.message, 'success');
                    } else {
                        FPSAdmin.showNotice(response.data.message, 'error');
                    }
                },
                error: function(xhr, status, error) {
                    $button.text(originalText).prop('disabled', false);
                    console.error('[FPS] Admin: Test connection error', error);
                    FPSAdmin.showNotice(fpsAdmin.strings.error, 'error');
                }
            });
        },

        handleDisconnectFacebook: function(e) {
            e.preventDefault();
            
            if (!confirm('Are you sure you want to disconnect your Facebook account?')) {
                return;
            }
            
            console.log('[FPS] Admin: Disconnect Facebook');
            
            $.ajax({
                url: fpsAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'fps_disconnect_facebook',
                    nonce: fpsAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        FPSAdmin.showNotice(response.data.message, 'success');
                        setTimeout(function() {
                            location.reload();
                        }, 1500);
                    } else {
                        FPSAdmin.showNotice(response.data.message, 'error');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('[FPS] Admin: Disconnect Facebook error', error);
                    FPSAdmin.showNotice(fpsAdmin.strings.error, 'error');
                }
            });
        },

        handleRefreshPages: function(e) {
            e.preventDefault();
            
            console.log('[FPS] Admin: Refresh pages');
            
            var $button = $(this);
            var originalText = $button.text();
            
            $button.text('Refreshing...').prop('disabled', true);
            
            $.ajax({
                url: fpsAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'fps_refresh_pages',
                    nonce: fpsAdmin.nonce
                },
                success: function(response) {
                    $button.text(originalText).prop('disabled', false);
                    
                    if (response.success) {
                        FPSAdmin.showNotice(response.data.message, 'success');
                        setTimeout(function() {
                            location.reload();
                        }, 1500);
                    } else {
                        FPSAdmin.showNotice(response.data.message, 'error');
                    }
                },
                error: function(xhr, status, error) {
                    $button.text(originalText).prop('disabled', false);
                    console.error('[FPS] Admin: Refresh pages error', error);
                    FPSAdmin.showNotice(fpsAdmin.strings.error, 'error');
                }
            });
        },

        showEditModal: function(post) {
            // Implementation for edit modal
            console.log('[FPS] Admin: Show edit modal', post);
            // TODO: Implement edit modal
        },

        showNotice: function(message, type) {
            // Remove existing notices
            $('.fps-notice').remove();
            
            var noticeClass = 'notice-' + type;
            var notice = $('<div class="notice fps-notice ' + noticeClass + ' is-dismissible"><p>' + message + '</p></div>');
            
            $('.wrap h1').after(notice);
            
            // Auto dismiss after 5 seconds
            setTimeout(function() {
                notice.fadeOut(function() {
                    notice.remove();
                });
            }, 5000);
        }
    };

    // Initialize ONLY when document is ready and ONLY on correct pages
    $(document).ready(function() {
        // Check if we're on the right page and have the right data
        if (typeof fpsAdmin !== 'undefined' && fpsAdmin.currentPage) {
            var currentPage = fpsAdmin.currentPage;
            
            // ONLY initialize on general admin pages (NOT scheduling pages)
            if (currentPage.indexOf('fps-scheduled-posts') !== -1 ||
                currentPage.indexOf('fps-analytics') !== -1 ||
                currentPage.indexOf('fps-logs') !== -1 ||
                currentPage.indexOf('facebook-post-scheduler') !== -1) {
                console.log('[FPS] Admin: Initializing on admin page');
                FPSAdmin.init();
            }
        }
    });

})(jQuery);