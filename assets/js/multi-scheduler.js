/**
 * Facebook Post Scheduler - Multi Scheduler JavaScript
 * Handles MULTI-POST scheduling functionality with timeline view
 * COMPLETELY SEPARATE from normal scheduling
 */

(function ($) {
  "use strict";

  // Prevent multiple initializations
  if (window.FPS && window.FPS.MultiScheduler) {
    console.warn("[FPS] MultiScheduler: Already initialized, skipping");
    return;
  }

  // Initialize FPS namespace
  if (!window.FPS) {
    window.FPS = {};
  }

  // Multi Scheduler object
  window.FPS.MultiScheduler = {
    initialized: false,
    uploadedImages: [],
    uploadedTexts: [],
    processedPosts: [],
    selectedTimeSlots: [],
    currentUploadMode: "filename",
    timelineData: null,
    allowEmptyContent: true, // Allow posts without text

    // Global function for removing images from carousel (called from HTML)
    removeFromCarousel: function(imageId, groupId) {
      // Remove image from carousel group
      const image = this.uploadedImages.find(img => img.id === imageId);
      if (image) {
        delete image.carousel_group;
        delete image.numeric_part;
      }

      // Refresh display
      this.updateCarouselVisualIndicators();
      this.updateCarouselControls();
    },

    // Make function globally accessible
    init: function () {
      if (this.initialized) return;

      console.log("[FPS] MultiScheduler: Initializing");

      // Make removeFromCarousel globally accessible
      window.FPS = window.FPS || {};
      window.FPS.MultiScheduler = this;

      this.bindEvents();
      this.updateUI();

      this.initialized = true;
      console.log("[FPS] MultiScheduler: Initialized");
    },

    bindEvents: function () {
      // CRITICAL: Remove ALL existing event handlers to prevent recursion
      $(document).off(".fps-multi");

      // Upload mode selection
      $(document).on(
        "change.fps-multi",
        'input[name="upload_mode"]',
        this.handleUploadModeChange.bind(this),
      );

      // File upload handlers
      $(document).on(
        "click.fps-multi",
        "#fps-image-dropzone",
        this.handleImageUploadClick.bind(this),
      );
      $(document).on(
        "click.fps-multi",
        "#fps-text-dropzone",
        this.handleTextUploadClick.bind(this),
      );

      // File input changes
      $(document).on(
        "change.fps-multi",
        "#fps-upload-images",
        this.handleImageFilesSelected.bind(this),
      );
      $(document).on(
        "change.fps-multi",
        "#fps-upload-texts",
        this.handleTextFilesSelected.bind(this),
      );

      // Action buttons
      $(document).on(
        "click.fps-multi",
        "#fps-upload-to-wordpress",
        this.handleUploadToWordPress.bind(this),
      );
      $(document).on(
        "click.fps-multi",
        "#fps-process-files",
        this.handleProcessFiles.bind(this),
      );
      $(document).on(
        "click.fps-multi",
        "#fps-clear-files",
        this.handleClearFiles.bind(this),
      );
      $(document).on(
        "click.fps-multi",
        "#fps-schedule-multi",
        this.handleScheduleMulti.bind(this),
      );

      // Timeline navigation
      $(document).on(
        "change.fps-multi",
        "#fps-schedule-start-date",
        this.handleDateChange.bind(this),
      );

      // Time slot selection
      $(document).on(
        "click.fps-multi",
        ".fps-time-slot",
        this.handleTimeSlotClick.bind(this),
      );

      // Auto distribute button
      $(document).on(
        "click.fps-multi",
        "#fps-auto-distribute",
        this.autoDistributeTimeSlots.bind(this),
      );

      // Drag and drop
      this.initDragAndDrop();

      console.log("[FPS] MultiScheduler: Event handlers bound");
    },

    handleUploadModeChange: function () {
      this.currentUploadMode = $('input[name="upload_mode"]:checked').val();
      console.log(
        "[FPS] MultiScheduler: Upload mode changed to:",
        this.currentUploadMode,
      );

      this.updateUploadMode();
      this.clearFiles();
    },

    updateUploadMode: function () {
      console.log(
        "[FPS] MultiScheduler: Updating UI for mode:",
        this.currentUploadMode,
      );

      if (this.currentUploadMode === "manual") {
        $("#fps-text-upload-section").hide();
        $("#fps-manual-text-section").show();
      } else {
        $("#fps-text-upload-section").show();
        $("#fps-manual-text-section").hide();
      }
    },

    handleImageUploadClick: function (e) {
      e.preventDefault();
      console.log("[FPS] MultiScheduler: Image upload clicked");
      $("#fps-upload-images").trigger("click");
    },

    handleTextUploadClick: function (e) {
      e.preventDefault();
      console.log("[FPS] MultiScheduler: Text upload clicked");
      $("#fps-upload-texts").trigger("click");
    },

    handleImageFilesSelected: function (e) {
      const files = e.target.files;
      console.log("[FPS] MultiScheduler: Images selected:", files.length);

      this.processImageFiles(files);
    },

    handleTextFilesSelected: function (e) {
      const files = e.target.files;
      console.log("[FPS] MultiScheduler: Texts selected:", files.length);

      this.processTextFiles(files);
    },

    processImageFiles: function (files) {
      console.log("[FPS] MultiScheduler: Processing", files.length, "image files");

      for (let i = 0; i < files.length; i++) {
        const file = files[i];

        // Validate file
        if (!this.validateImageFile(file)) {
          continue;
        }

        const fileData = {
          id: "img_" + Date.now() + "_" + i,
          file: file,
          name: file.name,
          size: file.size,
          type: "image",
          status: "pending",
          preview_url: URL.createObjectURL(file),
          numeric_part: this.extractNumericPart(file.name),
          carousel_group: null, // For carousel grouping
        };

        this.uploadedImages.push(fileData);
        this.displayImageFile(fileData);
      }

      this.updateUI();
      this.updateCarouselControls();
    },

    processTextFiles: function (files) {
      console.log("[FPS] MultiScheduler: Processing", files.length, "text files");

      for (let i = 0; i < files.length; i++) {
        const file = files[i];

        // Validate file
        if (!this.validateTextFile(file)) {
          continue;
        }

        const reader = new FileReader();
        reader.onload = (e) => {
          const fileData = {
            id: "txt_" + Date.now() + "_" + i,
            file: file,
            name: file.name,
            size: file.size,
            type: "text",
            status: "pending",
            content: e.target.result,
            numeric_part: this.extractNumericPart(file.name),
          };

          this.uploadedTexts.push(fileData);
          this.displayTextFile(fileData);
          this.updateUI();
        };

        reader.readAsText(file);
      }
    },

    validateImageFile: function (file) {
      const allowedTypes = [
        "image/jpeg",
        "image/png",
        "image/gif",
        "image/webp",
      ];
      const maxSize = 10 * 1024 * 1024; // 10MB

      if (!allowedTypes.includes(file.type)) {
        this.showNotice(
          fpsMulti.strings.invalidFileType + ": " + file.name,
          "error",
        );
        return false;
      }

      if (file.size > maxSize) {
        this.showNotice(
          fpsMulti.strings.fileTooLarge + ": " + file.name,
          "error",
        );
        return false;
      }

      return true;
    },

    validateTextFile: function (file) {
      const allowedTypes = ["text/plain"];
      const maxSize = 1 * 1024 * 1024; // 1MB

      if (!allowedTypes.includes(file.type)) {
        this.showNotice(
          fpsMulti.strings.invalidFileType + ": " + file.name,
          "error",
        );
        return false;
      }

      if (file.size > maxSize) {
        this.showNotice(
          fpsMulti.strings.fileTooLarge + ": " + file.name,
          "error",
        );
        return false;
      }

      return true;
    },

    extractNumericPart: function (filename) {
      const match = filename.match(/(\d+)/);
      return match ? match[1] : null;
    },

    displayImageFile: function (fileData) {
      const $container = $("#fps-images-list");
      
      // Create the image preview with new layout
      let textInputHtml = '';
      if (this.currentUploadMode === 'manual') {
        const imageIndex = this.uploadedImages.length; // Current index
        textInputHtml = `
          <div class="fps-manual-text-input">
            <textarea id="fps-manual-text-${imageIndex}" 
                      class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm" 
                      rows="3" 
                      placeholder="Enter text for this image..."></textarea>
          </div>
        `;
      }
      
      const $item = $(`
        <div class="fps-file-preview fps-single-image pending bg-white border border-gray-200 rounded-lg" data-file-id="${fileData.id}">
          <div class="fps-image-column">
            <div class="fps-file-icon image" style="width: 120px; height: 120px;">
              <img src="${fileData.preview_url}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 6px;" alt="" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
              <span class="dashicons dashicons-format-image" style="display: none; width: 100%; height: 100%; align-items: center; justify-content: center; background: #f3f4f6; border-radius: 6px;"></span>
            </div>
          </div>
          <div class="fps-content-column">
            <div class="flex items-center justify-between mb-2">
              <div class="fps-file-name font-medium text-sm text-gray-900 truncate">${fileData.name}</div>
              <div class="fps-file-actions flex items-center space-x-2">
                <input type="checkbox" class="fps-carousel-checkbox" data-file-id="${fileData.id}" title="Select for carousel">
                <button type="button" class="fps-file-action remove text-red-600 hover:text-red-800" data-file-id="${fileData.id}">
                  <span class="dashicons dashicons-no"></span>
                </button>
              </div>
            </div>
            <div class="fps-file-info-compact mb-3">
              <span class="fps-file-size">${this.formatFileSize(fileData.size)}</span> • 
              <span class="fps-file-status pending">pending</span>
            </div>
            ${textInputHtml}
          </div>
        </div>
      `);

      $container.append($item);

      // Bind remove handler
      $item.find(".remove").on("click", () => {
        this.removeImageFile(fileData.id);
      });

      // Bind checkbox handler
      $item.find(".fps-carousel-checkbox").on("change", () => {
        this.updateCarouselControls();
      });
    },

    displayTextFile: function (fileData) {
      const $container = $("#fps-texts-list");
      const $item = $(`
        <div class="fps-file-preview" data-file-id="${fileData.id}">
          <div class="fps-file-icon text">
            <span class="dashicons dashicons-media-text"></span>
          </div>
          <div class="fps-file-info">
            <div class="fps-file-name">${fileData.name}</div>
            <div class="fps-file-size">${this.formatFileSize(fileData.size)}</div>
            <div class="fps-file-status">${fileData.status}</div>
          </div>
          <div class="fps-file-actions">
            <button type="button" class="fps-file-action remove" data-file-id="${fileData.id}">
              <span class="dashicons dashicons-no"></span>
            </button>
          </div>
        </div>
      `);

      $container.append($item);

      // Bind remove handler
      $item.find(".remove").on("click", () => {
        this.removeTextFile(fileData.id);
      });
    },

    removeImageFile: function (fileId) {
      this.uploadedImages = this.uploadedImages.filter(
        (file) => file.id !== fileId,
      );
      $(`[data-file-id="${fileId}"]`).remove();
      this.updateUI();
      this.updateCarouselControls();
    },

    removeTextFile: function (fileId) {
      this.uploadedTexts = this.uploadedTexts.filter(
        (file) => file.id !== fileId,
      );
      $(`[data-file-id="${fileId}"]`).remove();
      this.updateUI();
    },

    handleUploadToWordPress: function (e) {
      e.preventDefault();

      if (this.uploadedImages.length === 0) {
        this.showNotice(fpsMulti.strings.noFilesSelected, "error");
        return;
      }

      console.log(
        "[FPS] MultiScheduler: Uploading",
        this.uploadedImages.length,
        "images to WordPress",
      );

      this.showLoading(
        fpsMulti.strings.processFiles || "Uploading to WordPress...",
      );

      // Create FormData for upload
      const formData = new FormData();

      this.uploadedImages.forEach((imageData, index) => {
        formData.append(`files[${index}]`, imageData.file);
      });

      formData.append("action", "fps_upload_media");
      formData.append("media_type", "images");
      formData.append("nonce", fpsMulti.nonce);

      $.ajax({
        url: fpsMulti.ajaxUrl,
        type: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: (response) => {
          this.hideLoading();

          console.log("[FPS] MultiScheduler: WordPress upload response:", response);
          
          // Enhanced validation: Check if response exists and has success property
          if (response && typeof response === 'object' && response.success === true) {
            console.log(
              "[FPS] MultiScheduler: WordPress upload successful",
              response,
            );

            // Update uploaded images with WordPress data
            if (response.data && Array.isArray(response.data.attachments) && response.data.attachments.length > 0) {
              response.data.attachments.forEach((attachment, index) => {
                if (this.uploadedImages[index] && attachment && attachment.id) {
                  this.uploadedImages[index].wordpress_id = attachment.id;
                  this.uploadedImages[index].wordpress_url = attachment.url;
                  this.uploadedImages[index].status = "uploaded";
                  
                  // Update the file preview to show uploaded status
                  const $filePreview = $(`[data-file-id="${this.uploadedImages[index].id}"]`);
                  $filePreview.removeClass('pending').addClass('success');
                  $filePreview.find('.fps-file-status')
                    .text('uploaded')
                    .removeClass('pending')
                    .addClass('success');
                  
                  // Update thumbnail with WordPress URL
                  if (attachment.url) {
                    const $fileIcon = $filePreview.find('.fps-file-icon img');
                    if ($fileIcon.length) {
                      $fileIcon.attr('src', attachment.url);
                    } else {
                      $filePreview.find('.fps-file-icon').html(
                        `<img src="${attachment.url}" style="width: 100%; height: 100%; object-fit: cover; border-radius: 4px;" alt="">`
                      );
                    }
                  }
                }
              });
              
              console.log("[FPS] MultiScheduler: Updated", response.data.attachments.length, "images with WordPress data");
            } else {
              console.warn("[FPS] MultiScheduler: No attachments data in response", response.data);
            }

            this.showNotice(
              (response.data && response.data.message) || 
                (typeof fpsMulti !== 'undefined' && fpsMulti.strings && fpsMulti.strings.filesProcessed) ||
                "Images uploaded to WordPress successfully!",
              "success",
            );
            this.updateUI();
          } else {
            console.error(
              "[FPS] MultiScheduler: WordPress upload failed - Invalid response format or success=false",
              response,
            );
            
            // Try to extract error message from various possible locations
            let errorMessage = "Upload failed";
            if (response && response.data) {
              if (typeof response.data === 'string') {
                errorMessage = response.data;
              } else if (response.data.message) {
                errorMessage = response.data.message;
              } else if (response.data.error) {
                errorMessage = response.data.error;
              }
            } else if (response && typeof response === 'string') {
              errorMessage = response;
            }
            
            this.showNotice(errorMessage, "error");
          }
        },
        error: (xhr, status, error) => {
          this.hideLoading();
          console.error("[FPS] MultiScheduler: WordPress upload error", error);
          this.showNotice(
            fpsMulti.strings.error || "An error occurred during upload",
            "error"
          );
        },
      });
    },

    handleProcessFiles: function (e) {
      e.preventDefault();

      const pageId = $("#fps-multi-page-id").val();

      if (!pageId) {
        this.showNotice(fpsMulti.strings.selectPage, "error");
        return;
      }

      // Allow processing if we have images OR texts (for text-only posts)
      if (this.uploadedImages.length === 0 && this.uploadedTexts.length === 0) {
        this.showNotice("Please upload images or text files", "error");
        return;
      }

      // Check if images are uploaded to WordPress (only if we have images)
      if (this.uploadedImages.length > 0) {
        const hasWordPressIds = this.uploadedImages.every(
          (img) => img.wordpress_id,
        );
        if (!hasWordPressIds) {
          this.showNotice(
            "Please upload images to WordPress first",
            "error",
          );
          return;
        }
      }

      console.log("[FPS] MultiScheduler: Processing files");

      this.showLoading(fpsMulti.strings.processFiles);

      // Process files based on upload mode
      this.processedPosts = this.createPostsFromFiles();

      this.hideLoading();

      if (this.processedPosts.length > 0) {
        this.displayPreview();
        this.showNotice(fpsMulti.strings.filesProcessed, "success");
        this.updateUI();
      } else {
        this.showNotice("No posts could be created from the files", "error");
      }
    },

    createPostsFromFiles: function () {
      const posts = [];

      console.log(
        "[FPS] MultiScheduler: Creating posts using mode:",
        this.currentUploadMode,
      );

      switch (this.currentUploadMode) {
        case "filename":
          posts.push(...this.createPostsByNumericPart());
          break;

        case "order":
          posts.push(...this.createPostsByOrder());
          break;

        case "manual":
          posts.push(...this.createPostsWithManualText());
          break;
      }

      // Add text-only posts if we have texts but no images
      if (this.uploadedImages.length === 0 && this.uploadedTexts.length > 0) {
        posts.push(...this.createTextOnlyPosts());
      }

      console.log("[FPS] MultiScheduler: Created", posts.length, "posts");
      return posts;
    },

    createPostsByNumericPart: function () {
      const posts = [];
      const imageGroups = {};
      const textGroups = {};

      // Group images by numeric part, considering carousel groups
      this.uploadedImages.forEach((image) => {
        const numericPart = image.numeric_part || "no_number";
        if (!imageGroups[numericPart]) {
          imageGroups[numericPart] = [];
        }
        imageGroups[numericPart].push(image);
      });

      // Group texts by numeric part
      this.uploadedTexts.forEach((text) => {
        const numericPart = text.numeric_part || "no_number";
        textGroups[numericPart] = text;
      });

      // Create posts, handling carousel groups
      Object.keys(imageGroups).forEach((numericPart) => {
        const images = imageGroups[numericPart];
        const text = textGroups[numericPart];

        if (text) {
          // Check if images have carousel groups
          const carouselGroups = {};
          const ungroupedImages = [];

          images.forEach(image => {
            if (image.carousel_group) {
              if (!carouselGroups[image.carousel_group]) {
                carouselGroups[image.carousel_group] = [];
              }
              carouselGroups[image.carousel_group].push(image);
            } else {
              ungroupedImages.push(image);
            }
          });

          // Create posts for carousel groups
          Object.keys(carouselGroups).forEach(groupId => {
            const groupImages = carouselGroups[groupId];
            posts.push({
              id: "post_carousel_" + groupId,
              type: "carousel",
              images: groupImages,
              content: text.content,
              status: "ready_for_scheduling",
              pair_method: "filename",
              numeric_part: numericPart,
              carousel_group: groupId,
            });
          });

          // Create posts for ungrouped images
          ungroupedImages.forEach((image, index) => {
            posts.push({
              id: "post_single_" + numericPart + "_" + index,
              type: "single",
              images: [image],
              content: text.content,
              status: "ready_for_scheduling",
              pair_method: "filename",
              numeric_part: numericPart,
            });
          });
        }
      });

      return posts;
    },

    createPostsByOrder: function () {
      const posts = [];
      
      // Check for carousel groups first
      const carouselGroups = {};
      const ungroupedImages = [];
      
      this.uploadedImages.forEach(image => {
        if (image.carousel_group) {
          if (!carouselGroups[image.carousel_group]) {
            carouselGroups[image.carousel_group] = [];
          }
          carouselGroups[image.carousel_group].push(image);
        } else {
          ungroupedImages.push(image);
        }
      });
      
      console.log("[FPS] MultiScheduler: Found", Object.keys(carouselGroups).length, "carousel groups and", ungroupedImages.length, "ungrouped images");
      
      // Create carousel posts
      Object.keys(carouselGroups).forEach(groupId => {
        const groupImages = carouselGroups[groupId];
        if (groupImages.length > 1) {
          // Get text content
          let content = "";
          if (this.currentUploadMode === "manual") {
            // For manual mode, get text from carousel textarea
            content = $(`#fps-carousel-text-${groupId}`).val() || "";
          } else if (this.uploadedTexts.length > 0) {
            content = this.uploadedTexts[0].content;
          }
          
          posts.push({
            id: "post_carousel_" + groupId,
            type: "carousel",
            images: groupImages,
            content: content,
            status: "ready_for_scheduling",
            pair_method: "order",
            carousel_group: groupId,
          });
          
          console.log("[FPS] MultiScheduler: Created carousel post with", groupImages.length, "images");
        }
      });
      
      // Create single posts for ungrouped images
      const maxSinglePosts = Math.min(
        ungroupedImages.length,
        this.currentUploadMode === "manual" ? ungroupedImages.length : Math.max(this.uploadedTexts.length, ungroupedImages.length)
      );

      for (let i = 0; i < maxSinglePosts; i++) {
        let content = "";
        
        if (this.currentUploadMode === "manual") {
          const imageIndex = this.uploadedImages.findIndex(img => img.id === ungroupedImages[i].id);
          if (imageIndex >= 0) {
            const textareaId = `fps-manual-text-${imageIndex}`;
            content = $(`#${textareaId}`).val() || "";
          }
        } else if (this.uploadedTexts[i]) {
          content = this.uploadedTexts[i].content;
        }
        
        posts.push({
          id: "post_order_" + i,
          type: "single",
          images: [ungroupedImages[i]],
          content: content,
          status: "ready_for_scheduling",
          pair_method: "order",
        });
      }

      console.log("[FPS] MultiScheduler: Created", posts.length, "posts total");
      return posts;
    },

    createPostsWithManualText: function () {
      const posts = [];
      
      // Group images by carousel group
      const carouselGroups = {};
      const ungroupedImages = [];
      
      this.uploadedImages.forEach((image, index) => {
        if (image.carousel_group) {
          if (!carouselGroups[image.carousel_group]) {
            carouselGroups[image.carousel_group] = [];
          }
          carouselGroups[image.carousel_group].push({...image, originalIndex: index});
        } else {
          ungroupedImages.push({...image, originalIndex: index});
        }
      });
      
      // Create carousel posts
      Object.keys(carouselGroups).forEach(groupId => {
        const groupImages = carouselGroups[groupId];
        if (groupImages.length > 1) {
          // Get text from carousel textarea
          const content = $(`#fps-carousel-text-${groupId}`).val() || "";
          
          posts.push({
            id: "post_carousel_" + groupId,
            type: "carousel",
            images: groupImages,
            content: content.trim(),
            status: "ready_for_scheduling",
            pair_method: "manual",
            carousel_group: groupId,
          });
        }
      });
      
      // Create single posts for ungrouped images
      ungroupedImages.forEach((image) => {
        const textareaId = `fps-manual-text-${image.originalIndex}`;
        const content = $(`#${textareaId}`).val() || "";

        posts.push({
          id: "post_manual_" + image.originalIndex,
          type: "single",
          images: [image],
          content: content.trim(),
          status: "ready_for_scheduling",
          pair_method: "manual",
        });
      });

      console.log('[FPS] MultiScheduler: Created posts with manual text:', posts);
      return posts;
    },

    createTextOnlyPosts: function () {
      const posts = [];
      
      this.uploadedTexts.forEach((text, index) => {
        if (text.content && text.content.trim()) {
          posts.push({
            id: "post_text_only_" + index,
            type: "text_only",
            images: [], // No images
            content: text.content.trim(),
            status: "ready_for_scheduling",
            pair_method: "text_only",
          });
        }
      });

      console.log("[FPS] MultiScheduler: Created", posts.length, "text-only posts");
      return posts;
    },

    displayPreview: function () {
      const $container = $("#fps-preview-list");
      $container.empty();

      this.processedPosts.forEach((post, index) => {
        const $preview = this.createPostPreview(post, index);
        $container.append($preview);
      });
    },

    createPostPreview: function (post, index) {
      let imagePreview = "";
      
      if (post.type === "carousel" && post.images.length > 1) {
        // For carousel, show only first image with +N indicator
        const firstImage = post.images[0];
        const remainingCount = post.images.length - 1;
        
        imagePreview = `
          <div class="relative">
            <img src="${firstImage.preview_url || firstImage.wordpress_url}" 
                 alt="" 
                 style="width: 60px; height: 60px; object-fit: cover; border-radius: 4px;">
            <div class="absolute -top-1 -right-1 bg-blue-600 text-white text-xs font-bold rounded-full w-6 h-6 flex items-center justify-center">
              +${remainingCount}
            </div>
          </div>
        `;
      } else if (post.images && post.images.length > 0) {
        // For single posts, show the image normally
        const image = post.images[0];
        imagePreview = `
          <img src="${image.preview_url || image.wordpress_url}" 
               alt="" 
               style="width: 60px; height: 60px; object-fit: cover; border-radius: 4px;">
        `;
      } else {
        // Text-only post
        imagePreview = `
          <div class="w-15 h-15 bg-gray-100 rounded flex items-center justify-center" style="width: 60px; height: 60px;">
            <span class="dashicons dashicons-media-text text-gray-400"></span>
          </div>
        `;
      }

      // Determine post type display
      let postTypeDisplay = post.type;
      if (post.type === "carousel") {
        postTypeDisplay = `carousel (${post.images.length} images)`;
      } else if (!post.images || post.images.length === 0) {
        postTypeDisplay = "text only";
      }

      return $(`
        <div class="fps-post-preview-item border border-gray-200 rounded-lg p-4 bg-white">
          <div class="flex items-start space-x-3">
            <div class="flex-shrink-0">
              ${imagePreview}
            </div>
            <div class="flex-1 min-w-0">
              <div class="text-sm font-medium text-gray-900 mb-2">
                Post ${index + 1} (${postTypeDisplay})
              </div>
              <div class="text-sm text-gray-600 mb-2">
                ${post.content ? (post.content.substring(0, 100) + (post.content.length > 100 ? "..." : "")) : "<em>No text content</em>"}
              </div>
              <div class="text-xs text-gray-500">
                ${post.images ? post.images.length : 0} image(s) • ${post.content ? post.content.length : 0} characters
              </div>
            </div>
          </div>
        </div>
      `);
    },

    loadTimeSlots: function () {
      const startDate = $("#fps-schedule-start-date").val() || new Date().toISOString().split("T")[0];

      console.log("[FPS] MultiScheduler: Loading time slots for", startDate);

      $.ajax({
        url: fpsMulti.ajaxUrl,
        type: "POST",
        data: {
          action: "fps_load_time_slots",
          start_date: startDate,
          range_days: 14,
          timezone: "America/Sao_Paulo",
          nonce: fpsMulti.nonce,
        },
        success: (response) => {
          console.log(
            "[FPS] MultiScheduler: Time slots loaded successfully",
            response,
          );

          if (response.success) {
            this.timelineData = response.data;
            this.displayTimeline();
          } else {
            console.error(
              "[FPS] MultiScheduler: Failed to load time slots",
              response,
            );
            this.showTimelineError(response.data?.message || "Failed to load time slots");
          }
        },
        error: (xhr, status, error) => {
          console.error("[FPS] MultiScheduler: Time slots AJAX error", error);
          this.showTimelineError("Error loading time slots");
        },
      });
    },

    displayTimeline: function () {
      if (!this.timelineData || !this.timelineData.days) {
        this.showTimelineError("No timeline data available");
        return;
      }

      const $container = $("#fps-timeline-container");
      $container.empty();

      if (this.timelineData.days.length === 0) {
        $container.html(`
          <div class="text-center py-8">
            <div class="text-gray-500 mb-4">
              <svg class="w-12 h-12 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
              </svg>
              <p>No recurring times found</p>
            </div>
            <a href="${fpsMulti.calendarUrl}" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
              <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
              </svg>
              Create Recurring Times
            </a>
          </div>
        `);
        return;
      }

      // Create timeline header
      const $header = $(`
        <div class="flex items-center justify-between mb-4">
          <h4 class="font-medium text-gray-900">Select Time Slots</h4>
          <div class="flex items-center space-x-4">
            <div class="text-xs text-gray-500">
              <span class="inline-block w-3 h-3 bg-green-100 border border-green-300 rounded mr-1"></span> Available
              <span class="inline-block w-3 h-3 bg-red-100 border border-red-300 rounded mr-1 ml-3"></span> Occupied
              <span class="inline-block w-3 h-3 bg-blue-500 rounded mr-1 ml-3"></span> Selected
            </div>
            <button id="fps-auto-distribute" class="px-3 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700 transition-colors">
              Auto Distribute
            </button>
          </div>
        </div>
      `);

      $container.append($header);

      // Create timeline grid
      const $timeline = $('<div class="space-y-4 max-h-64 overflow-y-auto">');

      this.timelineData.days.forEach((day) => {
        if (day.slots && day.slots.length > 0) {
          // Get day name in Portuguese
          const dayNames = {
            'Sunday': 'Domingo',
            'Monday': 'Segunda',
            'Tuesday': 'Terça',
            'Wednesday': 'Quarta',
            'Thursday': 'Quinta',
            'Friday': 'Sexta',
            'Saturday': 'Sábado'
          };
          
          const dayNamePt = dayNames[day.day_name] || day.day_name;

          const $dayContainer = $(`
            <div class="border border-gray-200 rounded-lg p-3">
              <div class="font-medium text-sm text-gray-900 mb-2">
                ${dayNamePt} - ${this.formatDate(day.date)}
              </div>
              <div class="grid grid-cols-4 gap-2">
              </div>
            </div>
          `);

          const $slotsGrid = $dayContainer.find(".grid");

          day.slots.forEach((slot) => {
            const isSelected = this.selectedTimeSlots.some(
              (selected) =>
                selected.date === day.date && selected.time === slot.time,
            );

            let slotClass = "fps-time-slot px-3 py-2 text-sm border rounded-lg text-center cursor-pointer transition-all duration-200 ";

            if (slot.status === "occupied") {
              slotClass += "bg-red-50 border-red-300 text-red-700 cursor-not-allowed";
            } else if (isSelected) {
              slotClass += "bg-blue-500 border-blue-500 text-white";
            } else {
              slotClass += "bg-green-50 border-green-300 text-green-700 hover:bg-green-100";
            }

            const $slot = $(`
              <div class="${slotClass}" 
                   data-date="${day.date}" 
                   data-time="${slot.time}"
                   data-status="${slot.status}"
                   data-slot-id="${slot.slot_id || 'slot_' + day.date + '_' + slot.time}">
                ${slot.time}
              </div>
            `);

            $slotsGrid.append($slot);
          });

          $timeline.append($dayContainer);
        }
      });

      $container.append($timeline);
    },

    showTimelineError: function (message) {
      const $container = $("#fps-timeline-container");
      $container.html(`
        <div class="text-center py-8 text-red-600">
          <svg class="w-12 h-12 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.732-.833-2.5 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
          </svg>
          <p class="mb-4">${message}</p>
          <a href="${fpsMulti.calendarUrl}" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
            </svg>
            Create Recurring Times
          </a>
        </div>
      `);
    },

    handleDateChange: function () {
      const newDate = $("#fps-schedule-start-date").val();
      console.log("[FPS] MultiScheduler: Date changed to:", newDate);

      this.selectedTimeSlots = [];
      this.loadTimeSlots();
      this.updateUI();
    },

    handleTimeSlotClick: function (e) {
      const $slot = $(e.currentTarget);
      const status = $slot.data("status");

      if (status === "occupied") {
        return; // Can't select occupied slots
      }

      const date = $slot.data("date");
      const time = $slot.data("time");
      const slotId = $slot.data("slot-id");

      console.log(
        "[FPS] MultiScheduler: Time slot clicked:",
        date,
        time,
        status,
      );

      // Toggle selection
      const existingIndex = this.selectedTimeSlots.findIndex(
        (slot) => slot.date === date && slot.time === time,
      );

      if (existingIndex >= 0) {
        // Remove from selection
        this.selectedTimeSlots.splice(existingIndex, 1);
        $slot.removeClass("bg-blue-500 border-blue-500 text-white");
        $slot.addClass("bg-green-50 border-green-300 text-green-700");
      } else {
        // Add to selection
        this.selectedTimeSlots.push({
          slot_id: slotId,
          date: date,
          time: time,
          datetime: date + " " + time + ":00",
        });
        $slot.removeClass("bg-green-50 border-green-300 text-green-700");
        $slot.addClass("bg-blue-500 border-blue-500 text-white");
      }

      console.log(
        "[FPS] MultiScheduler: Selected slots:",
        this.selectedTimeSlots.length,
      );
      this.updateUI();
    },

    handleScheduleMulti: function (e) {
      e.preventDefault();

      const pageId = $("#fps-multi-page-id").val();

      if (!pageId) {
        this.showNotice(fpsMulti.strings.selectPage, "error");
        return;
      }

      if (this.processedPosts.length === 0) {
        this.showNotice("No posts to schedule", "error");
        return;
      }

      if (this.selectedTimeSlots.length === 0) {
        this.showNotice("Please select at least one time slot", "error");
        return;
      }

      if (this.selectedTimeSlots.length < this.processedPosts.length) {
        this.showNotice(
          `You need to select at least ${this.processedPosts.length} time slots for ${this.processedPosts.length} posts`,
          "error",
        );
        return;
      }

      console.log("[FPS] MultiScheduler: Scheduling posts");
      console.log("[FPS] MultiScheduler: Selected time slots:", this.selectedTimeSlots);
      console.log("[FPS] MultiScheduler: Processed posts:", this.processedPosts);

      this.showLoading(fpsMulti.strings.schedulingPosts);

      // Prepare posts data with scheduling information
      const postsData = this.processedPosts.map((post, index) => {
        const timeSlot = this.selectedTimeSlots[index];
        const shareToStory = $("#fps-share-to-story").is(":checked");

        console.log(`[FPS] MultiScheduler: Post ${index} - Time slot:`, timeSlot);
        console.log(`[FPS] MultiScheduler: Post ${index} - Post data:`, post);

        return {
          ...post,
          scheduled_datetime: timeSlot.datetime,
          share_to_story: shareToStory,
        };
      });

      console.log(
        "[FPS] MultiScheduler: Prepared posts data:",
        postsData.length,
        "posts",
      );
      console.log("[FPS] MultiScheduler: Posts data with schedules:", postsData);

      $.ajax({
        url: fpsMulti.ajaxUrl,
        type: "POST",
        data: {
          action: "fps_schedule_multi_posts",
          page_id: pageId,
          posts_data: JSON.stringify(postsData),
          nonce: fpsMulti.nonce,
        },
        success: (response) => {
          this.hideLoading();

          console.log(
            "[FPS] MultiScheduler: Schedule response:",
            response,
          );

          if (response.success) {
            this.showNotice(
              response.data.message ||
                fpsMulti.strings.postsScheduled ||
                "Posts scheduled successfully!",
              "success",
            );

            // Redirect to scheduled posts page
            setTimeout(() => {
              window.location.href =
                "admin.php?page=fps-scheduled-posts";
            }, 2000);
          } else {
            this.showNotice(
              response.data.message || fpsMulti.strings.error,
              "error",
            );
          }
        },
        error: (xhr, status, error) => {
          this.hideLoading();
          console.error("[FPS] MultiScheduler: Schedule error", error);
          console.error("[FPS] MultiScheduler: XHR response:", xhr.responseText);
          this.showNotice(fpsMulti.strings.error, "error");
        },
      });
    },

    handleClearFiles: function (e) {
      e.preventDefault();

      if (
        !confirm(
          fpsMulti.strings.confirmClear ||
            "Are you sure you want to clear all files?",
        )
      ) {
        return;
      }

      this.clearFiles();
    },

    clearFiles: function () {
      console.log("[FPS] MultiScheduler: Clearing all files");

      this.uploadedImages = [];
      this.uploadedTexts = [];
      this.processedPosts = [];
      this.selectedTimeSlots = [];

      $("#fps-images-list").empty();
      $("#fps-texts-list").empty();
      $(".fps-carousel-controls-fixed").remove(); // Remove fixed controls
      $("#fps-preview-list").html(`
        <div class="text-center py-8 text-gray-500">
          <svg class="w-12 h-12 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
          </svg>
          <p>Preview will appear here after processing files</p>
        </div>
      `);

      // Reset file inputs
      $("#fps-upload-images, #fps-upload-texts").val("");

      this.updateUI();
    },

    updateUI: function () {
      const hasImages = this.uploadedImages.length > 0;
      const hasTexts = this.uploadedTexts.length > 0 || this.currentUploadMode === "manual";
      const hasProcessedPosts = this.processedPosts.length > 0;
      const hasSelectedSlots = this.selectedTimeSlots.length > 0;
      const hasWordPressUploads = this.uploadedImages.length === 0 || this.uploadedImages.every(
        (img) => img.wordpress_id,
      );
      const hasContent = hasImages || hasTexts;
      
      console.log('[FPS] MultiScheduler: UI Update - hasImages:', hasImages, 'hasTexts:', hasTexts, 'hasWordPressUploads:', hasWordPressUploads, 'hasProcessedPosts:', hasProcessedPosts);

      // Update button states
      $("#fps-upload-to-wordpress").prop("disabled", !hasImages);
      $("#fps-process-files").prop(
        "disabled",
        !hasContent || !hasWordPressUploads,
      );
      $("#fps-schedule-multi").prop(
        "disabled",
        !hasProcessedPosts || !hasSelectedSlots,
      );

      // Update info text
      let infoText = "";
      if (!hasContent) {
        infoText = "Upload images or text files to begin";
      } else if (!hasWordPressUploads) {
        infoText = "Upload images to WordPress first";
      } else if (!hasProcessedPosts) {
        infoText = "Process files to create posts";
      } else if (!hasSelectedSlots) {
        infoText = `Select ${this.processedPosts.length} time slots`;
      } else {
        infoText = `Ready to schedule ${this.processedPosts.length} posts`;
      }

      $("#fps-schedule-info").text(infoText);

      // Manual text inputs are now integrated with image previews
    },

    updateManualTextInputs: function () {
      const $container = $("#fps-manual-texts");
      $container.empty();

      this.uploadedImages.forEach((image, index) => {
        const $input = $(`
          <div class="fps-manual-text-group">
            <label for="fps-manual-text-${index}" class="block text-sm font-medium text-gray-700 mb-2">
              Text for ${image.name}
            </label>
            <textarea id="fps-manual-text-${index}" 
                      class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                      rows="3" 
                      placeholder="Enter text for this image..."></textarea>
          </div>
        `);

        $container.append($input);
      });
    },

    updateCarouselControls: function () {
      const selectedImages = this.uploadedImages.filter((img) =>
        $(`.fps-carousel-checkbox[data-file-id="${img.id}"]`).is(":checked"),
      );

      // Create or update fixed carousel controls
      let $controls = $('.fps-carousel-controls-fixed');
      if ($controls.length === 0) {
        $controls = $(`
          <div class="fps-carousel-controls-fixed">
            <div class="fps-carousel-info"></div>
            <div class="fps-carousel-buttons">
              <button type="button" id="fps-group-carousel" class="button button-secondary" disabled>
                <span class="dashicons dashicons-images-alt2"></span> Group as Carousel
              </button>
              <button type="button" id="fps-ungroup-all" class="button button-secondary">
                <span class="dashicons dashicons-dismiss"></span> Ungroup All
              </button>
            </div>
          </div>
        `);
        $('#fps-images-list').before($controls);

        // Bind events
        $controls.find('#fps-group-carousel').on('click', () => {
          this.groupSelectedAsCarousel();
        });

        $controls.find('#fps-ungroup-all').on('click', () => {
          this.ungroupAllCarousels();
        });
      }

      // Update controls state
      const $groupBtn = $controls.find('#fps-group-carousel');
      const $info = $controls.find('.fps-carousel-info');

      if (selectedImages.length >= 2) {
        $groupBtn.prop('disabled', false);
        $info.text(`${selectedImages.length} images selected - ready to group as carousel`);
      } else if (selectedImages.length === 1) {
        $groupBtn.prop('disabled', true);
        $info.text('Select at least 2 images to create a carousel');
      } else {
        $groupBtn.prop('disabled', true);
        $info.text('Select 2+ images to create carousel');
      }

      // Count existing carousels
      const carouselGroups = {};
      this.uploadedImages.forEach(image => {
        if (image.carousel_group) {
          carouselGroups[image.carousel_group] = (carouselGroups[image.carousel_group] || 0) + 1;
        }
      });

      const carouselCount = Object.keys(carouselGroups).length;
      if (carouselCount > 0) {
        $info.text($info.text() + ` • ${carouselCount} carousel(s) created`);
      }
    },

    updateCarouselControlsPosition: function() {
      // This function can be used to adjust position if needed
      const $controls = $('.fps-carousel-controls-fixed');
      if ($controls.length > 0 && this.uploadedImages.length === 0) {
        $controls.hide();
      } else if ($controls.length > 0) {
        $controls.show();
      }
    },

    groupSelectedAsCarousel: function() {
      const selectedImages = this.getSelectedImages();
      
      if (selectedImages.length < 2) {
        this.showNotice("Select at least 2 images to create a carousel", "error");
        return;
      }

      // Create a new carousel group ID
      const carouselGroupId = "carousel_" + Date.now();
      
      // Assign carousel group to selected images
      selectedImages.forEach(image => {
        image.carousel_group = carouselGroupId;
      });

      // Clear checkboxes
      $(".fps-carousel-checkbox").prop("checked", false);
      
      this.updateCarouselControls();
      this.updateCarouselVisualIndicators();
      
      this.showNotice(`Grouped ${selectedImages.length} images as carousel`, "success");
      
      console.log("[FPS] MultiScheduler: Grouped carousel:", carouselGroupId, selectedImages.map(img => img.name));
    },

    ungroupAllCarousels: function() {
      // Remove all carousel groups
      this.uploadedImages.forEach(image => {
        image.carousel_group = null;
      });

      // Clear checkboxes
      $(".fps-carousel-checkbox").prop("checked", false);
      
      this.updateCarouselControls();
      this.updateCarouselVisualIndicators();
      
      this.showNotice("All carousel groups removed", "success");
      
      console.log("[FPS] MultiScheduler: Ungrouped all carousels");
    },

    updateCarouselVisualIndicators: function() {
      // Group images by carousel group
      const carouselGroups = {};
      this.uploadedImages.forEach(image => {
        if (image.carousel_group) {
          if (!carouselGroups[image.carousel_group]) {
            carouselGroups[image.carousel_group] = [];
          }
          carouselGroups[image.carousel_group].push(image);
        }
      });

      // First, reset all items to single layout
      this.uploadedImages.forEach((image) => {
        const $filePreview = $(`[data-file-id="${image.id}"]`);
        $filePreview.removeClass("fps-carousel-group fps-single-image");
        $filePreview.addClass("fps-single-image");
      });

      // Process carousel groups
      Object.keys(carouselGroups).forEach(groupId => {
        const groupImages = carouselGroups[groupId];
        if (groupImages.length > 1) {
          // Hide individual items and create group display
          groupImages.forEach((image, index) => {
            const $filePreview = $(`[data-file-id="${image.id}"]`);
            if (index === 0) {
              // First item becomes the group container
              this.convertToCarouselGroup($filePreview, groupImages, groupId);
            } else {
              // Hide other items
              $filePreview.hide();
            }
          });
        }
      });

      // Update carousel controls
      this.updateCarouselControlsPosition();
    },

    convertToCarouselGroup: function($container, groupImages, groupId) {
      $container.removeClass("fps-single-image").addClass("fps-carousel-group");
      
      // Get text content if in manual mode
      let textContent = '';
      if (this.currentUploadMode === 'manual') {
        const firstImageIndex = this.uploadedImages.findIndex(img => img.id === groupImages[0].id);
        if (firstImageIndex >= 0) {
          const textareaId = `fps-manual-text-${firstImageIndex}`;
          textContent = $(`#${textareaId}`).val() || '';
        }
      }

      // Create carousel layout
      let imagesHtml = '';
      groupImages.forEach((image, index) => {
        imagesHtml += `
          <div class="fps-carousel-image-item" data-image-id="${image.id}" data-group="${groupId}">
            <img src="${image.preview_url}" alt="${image.name}">
            <div class="fps-image-remove" onclick="FPS.MultiScheduler.removeFromCarousel('${image.id}', '${groupId}')">×</div>
          </div>
        `;
      });

      let textInputHtml = '';
      if (this.currentUploadMode === 'manual') {
        textInputHtml = `
          <div class="fps-carousel-text-row">
            <textarea id="fps-carousel-text-${groupId}" 
                      class="fps-carousel-textarea" 
                      placeholder="Enter text for this carousel (${groupImages.length} images)...">${textContent}</textarea>
          </div>
        `;
      }

      $container.html(`
        <div class="fps-carousel-header mb-3">
          <div class="text-sm font-medium text-blue-600 flex items-center">
            <span class="dashicons dashicons-images-alt2 mr-1"></span>
            Carousel (${groupImages.length} images)
          </div>
        </div>
        <div class="fps-carousel-images-row" data-group="${groupId}">
          ${imagesHtml}
        </div>
        ${textInputHtml}
      `);

      // Make images sortable
      $container.find('.fps-carousel-images-row').sortable({
        items: '.fps-carousel-image-item',
        cursor: 'move',
        tolerance: 'pointer',
        update: (event, ui) => {
          this.updateCarouselOrder(groupId);
        }
      });
    },

    updateCarouselOrder: function(groupId) {
      const $group = $(`.fps-carousel-images-row[data-group="${groupId}"]`);
      const newOrder = [];
      
      $group.find('.fps-carousel-image-item').each(function() {
        const imageId = $(this).data('image-id');
        const image = FPS.MultiScheduler.uploadedImages.find(img => img.id === imageId);
        if (image) {
          newOrder.push(image);
        }
      });

      // Update the order in uploadedImages array
      const otherImages = this.uploadedImages.filter(img => img.carousel_group !== groupId);
      this.uploadedImages = [...otherImages, ...newOrder];
      
      console.log('[FPS] MultiScheduler: Updated carousel order for group', groupId);
    },

    autoDistributeTimeSlots: function() {
      console.log("[FPS] MultiScheduler: Auto distributing time slots");
      
      if (this.processedPosts.length === 0) {
        this.showNotice("Process files first to enable auto distribution", "error");
        return;
      }
      
      // Clear current selection
      this.selectedTimeSlots = [];
      
      // Get all available slots
      const availableSlots = [];
      
      if (this.timelineData && this.timelineData.days) {
        this.timelineData.days.forEach((day) => {
          if (day.slots) {
            day.slots.forEach((slot) => {
              if (slot.status === 'available') {
                availableSlots.push({
                  slot_id: slot.slot_id || 'slot_' + day.date + '_' + slot.time,
                  date: day.date,
                  time: slot.time,
                  datetime: day.date + " " + slot.time + ":00"
                });
              }
            });
          }
        });
      }
      
      console.log("[FPS] MultiScheduler: Found", availableSlots.length, "available slots");
      
      if (availableSlots.length < this.processedPosts.length) {
        this.showNotice(
          `Not enough available slots. Need ${this.processedPosts.length}, found ${availableSlots.length}`,
          "error"
        );
        return;
      }
      
      // Select first N slots for N posts
      for (let i = 0; i < this.processedPosts.length && i < availableSlots.length; i++) {
        this.selectedTimeSlots.push(availableSlots[i]);
      }
      
      // Update UI to show selected slots
      this.displayTimeline();
      this.updateUI();
      
      this.showNotice(
        `Auto distributed ${this.selectedTimeSlots.length} time slots`,
        "success"
      );
    },

    initDragAndDrop: function () {
      // Image dropzone
      const $imageDropzone = $("#fps-image-dropzone");
      
      $imageDropzone.on("dragover", (e) => {
        e.preventDefault();
        $imageDropzone.addClass("dragover");
      });

      $imageDropzone.on("dragleave", (e) => {
        e.preventDefault();
        $imageDropzone.removeClass("dragover");
      });

      $imageDropzone.on("drop", (e) => {
        e.preventDefault();
        $imageDropzone.removeClass("dragover");

        const files = e.originalEvent.dataTransfer.files;
        this.processImageFiles(files);
      });

      // Text dropzone
      const $textDropzone = $("#fps-text-dropzone");
      
      $textDropzone.on("dragover", (e) => {
        e.preventDefault();
        $textDropzone.addClass("dragover");
      });

      $textDropzone.on("dragleave", (e) => {
        e.preventDefault();
        $textDropzone.removeClass("dragover");
      });

      $textDropzone.on("drop", (e) => {
        e.preventDefault();
        $textDropzone.removeClass("dragover");

        const files = e.originalEvent.dataTransfer.files;
        this.processTextFiles(files);
      });
    },

    formatFileSize: function (bytes) {
      if (bytes === 0) return "0 Bytes";
      const k = 1024;
      const sizes = ["Bytes", "KB", "MB", "GB"];
      const i = Math.floor(Math.log(bytes) / Math.log(k));
      return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + " " + sizes[i];
    },

    formatDate: function (dateStr) {
      const date = new Date(dateStr);
      return date.toLocaleDateString("pt-BR", {
        day: "2-digit",
        month: "2-digit",
      });
    },

    showLoading: function (message) {
      if ($("#fps-multi-loading-overlay").length === 0) {
        $("body").append(`
          <div id="fps-multi-loading-overlay" class="fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
            <div class="bg-white rounded-lg p-8 text-center shadow-xl">
              <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
              <p class="text-gray-700 font-medium">${message || "Loading..."}</p>
            </div>
          </div>
        `);
      } else {
        $("#fps-multi-loading-overlay p").text(message || "Loading...");
        $("#fps-multi-loading-overlay").show();
      }
    },

    hideLoading: function () {
      $("#fps-multi-loading-overlay").hide();
    },

    showNotice: function (message, type) {
      // Remove existing notices
      $(".fps-multi-notice").remove();

      const noticeClass = "notice-" + type;
      const notice = $(
        '<div class="notice fps-multi-notice ' +
          noticeClass +
          ' is-dismissible"><p>' +
          message +
          "</p></div>",
      );

      $(".wrap h1").after(notice);

      // Auto dismiss after 5 seconds
      setTimeout(() => {
        notice.fadeOut(() => {
          notice.remove();
        });
      }, 5000);
    },
  };

  // Alias for backward compatibility
  window.FPSMultiScheduler = window.FPS.MultiScheduler;

  // Initialize when document is ready
  $(document).ready(function () {
    // Check if we're on the multi scheduler page
    if (
      typeof fpsMulti !== "undefined" ||
      window.location.href.indexOf("fps-schedule-multi") !== -1
    ) {
      console.log("[FPS] MultiScheduler: Initializing on multi scheduler page");
      window.FPS.MultiScheduler.init();
    }
  });
})(jQuery);