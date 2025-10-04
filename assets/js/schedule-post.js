/**
 * Facebook Post Scheduler - Schedule Post JavaScript
 * Handles NORMAL post scheduling functionality with improved UI
 */

(function ($) {
  "use strict";

  // Prevent multiple initializations
  if (window.FPS && window.FPS.SchedulePost) {
    console.warn("[FPS] SchedulePost: Already initialized, skipping");
    return;
  }

  // Initialize FPS namespace
  if (!window.FPS) {
    window.FPS = {};
  }

  // Schedule Post object
  window.FPS.SchedulePost = {
    initialized: false,
    mediaFrames: {},
    currentMediaType: "single",
    linkPreviewCache: {},

    init: function () {
      if (this.initialized) {
        console.warn("[FPS] SchedulePost: Already initialized");
        return;
      }

      console.log("[FPS] SchedulePost: Initializing");
      this.bindEvents();
      this.initMediaUploader();
      this.initDateTimePicker();
      this.updatePreview();
      this.initialized = true;
    },

    bindEvents: function () {
      // CRITICAL: Remove ALL existing event handlers to prevent recursion
      $(document).off(".fps-schedule");

      // Form submission
      $(document).on(
        "submit.fps-schedule",
        "#fps-schedule-form",
        this.handleFormSubmit.bind(this),
      );

      // Media type selection
      $(document).on(
        "change.fps-schedule",
        'input[name="media_type"]',
        this.handleMediaTypeChange.bind(this),
      );

      // Media upload buttons
      $(document).on(
        "click.fps-schedule",
        "#fps-upload-media",
        this.handleMediaUpload.bind(this),
      );
      $(document).on(
        "click.fps-schedule",
        ".fps-upload-area",
        this.handleUploadAreaClick.bind(this),
      );

      // Remove media
      $(document).on(
        "click.fps-schedule",
        ".fps-remove-media",
        this.handleRemoveMedia.bind(this),
      );
      $(document).on(
        "click.fps-schedule",
        ".fps-remove-carousel-item",
        this.handleRemoveCarouselItem.bind(this),
      );

      // Drag and drop reordering for carousel
      this.initCarouselSorting();

      // Link preview
      $(document).on(
        "click.fps-schedule",
        "#fps-refresh-link-preview",
        this.handleRefreshLinkPreview.bind(this),
      );
      $(document).on(
        "input.fps-schedule",
        "#fps-link",
        this.debounce(this.handleLinkChange.bind(this), 1000),
      );

      // Auto preview updates
      $(document).on(
        "input.fps-schedule",
        "#fps-message",
        this.debounce(this.updatePreview.bind(this), 500),
      );
      $(document).on(
        "change.fps-schedule",
        "#fps-page-id",
        this.updatePreview.bind(this),
      );

      // Character count
      $(document).on(
        "input.fps-schedule",
        "#fps-message",
        this.updateCharacterCount.bind(this),
      );

      // Save as draft
      $(document).on(
        "click.fps-schedule",
        "#fps-save-draft",
        this.handleSaveDraft.bind(this),
      );

      console.log("[FPS] SchedulePost: Event handlers bound");
    },

    initMediaUploader: function () {
      // Initialize WordPress media uploader
      if (typeof wp !== "undefined" && wp.media) {
        console.log("[FPS] SchedulePost: Media uploader available");
        this.updateMediaUI();
      } else {
        console.warn(
          "[FPS] SchedulePost: WordPress media uploader not available",
        );
      }
    },

    initDateTimePicker: function () {
      var $dateInput = $("#fps-scheduled-date");
      var $timeInput = $("#fps-scheduled-time");

      if ($dateInput.length && $timeInput.length) {
        // Set minimum date to today
        var today = new Date().toISOString().split("T")[0];
        $dateInput.attr("min", today);

        // Set default time if empty
        if (!$timeInput.val()) {
          var now = new Date();
          now.setHours(now.getHours() + 1);
          var timeString = now.getHours().toString().padStart(2, "0") + ":00";
          $timeInput.val(timeString);
        }

        console.log("[FPS] SchedulePost: Date/time picker initialized");
      }
    },

    initCarouselSorting: function () {
      // Initialize sortable for carousel items
      if (typeof $.fn.sortable !== "undefined") {
        $("#fps-carousel-items").sortable({
          items: ".fps-carousel-item",
          cursor: "move",
          opacity: 0.8,
          update: this.handleCarouselReorder.bind(this),
        });
      }
    },

    handleMediaTypeChange: function () {
      var mediaType = $('input[name="media_type"]:checked').val();
      console.log("[FPS] SchedulePost: Media type changed to:", mediaType);

      this.currentMediaType = mediaType;
      this.updateMediaUI();
      this.clearMediaSelection();
    },

    updateMediaUI: function () {
      console.log(
        "[FPS] SchedulePost: Updating media UI for type:",
        this.currentMediaType,
      );

      // Hide all media sections
      $(".fps-media-section").hide();

      // Show selected media section
      $("#fps-media-" + this.currentMediaType).show();

      // Update upload instructions
      this.updateUploadInstructions();
    },

    updateUploadInstructions: function () {
      console.log(
        "[FPS] SchedulePost: Updating upload instructions for:",
        this.currentMediaType,
      );

      var instructions = {
        single: {
          text:
            (typeof fpsSchedulePost !== "undefined" &&
              fpsSchedulePost.strings &&
              fpsSchedulePost.strings.uploadSingleImage) ||
            wp.i18n.__(
              "Click to upload a single image",
              "facebook-post-scheduler",
            ),
          description:
            (typeof fpsSchedulePost !== "undefined" &&
              fpsSchedulePost.strings &&
              fpsSchedulePost.strings.singleImageDesc) ||
            wp.i18n.__(
              "Supported formats: JPG, PNG, GIF, WebP (max 10MB)",
              "facebook-post-scheduler",
            ),
          accept: "image/*",
          multiple: false,
        },
        carousel: {
          text:
            (typeof fpsSchedulePost !== "undefined" &&
              fpsSchedulePost.strings &&
              fpsSchedulePost.strings.uploadCarousel) ||
            wp.i18n.__(
              "Click to upload multiple images for carousel",
              "facebook-post-scheduler",
            ),
          description:
            (typeof fpsSchedulePost.strings &&
              fpsSchedulePost.strings.carouselDesc) ||
            wp.i18n.__(
              "Supported formats: JPG, PNG, GIF, WebP (max 10 images, 10MB each)",
              "facebook-post-scheduler",
            ),
          accept: "image/*",
          multiple: true,
        },
        video: {
          text:
            (typeof fpsSchedulePost !== "undefined" &&
              fpsSchedulePost.strings &&
              fpsSchedulePost.strings.uploadVideo) ||
            wp.i18n.__("Click to upload a video", "facebook-post-scheduler"),
          description:
            (typeof fpsSchedulePost !== "undefined" &&
              fpsSchedulePost.strings &&
              fpsSchedulePost.strings.videoDesc) ||
            wp.i18n.__(
              "Supported formats: MP4, MOV, AVI (max 100MB)",
              "facebook-post-scheduler",
            ),
          accept: "video/*",
          multiple: false,
        },
      };

      var instruction = instructions[this.currentMediaType];
      if (instruction) {
        $(".fps-upload-text").text(instruction.text);
        $(".fps-upload-description").text(instruction.description);
      }
    },

    handleMediaUpload: function (e) {
      e.preventDefault();
      e.stopPropagation();

      console.log(
        "[FPS] SchedulePost: Media upload clicked, type:",
        this.currentMediaType,
      );

      if (!wp.media) {
        console.error("[FPS] SchedulePost: wp.media not available");
        this.showFallbackUpload();
        return;
      }

      // Create or reuse media frame
      this.createMediaFrame();
      this.mediaFrames[this.currentMediaType].open();
    },

    createMediaFrame: function () {
      console.log(
        "[FPS] SchedulePost: Creating media frame for:",
        this.currentMediaType,
      );

      var isMultiple = this.currentMediaType === "carousel";
      var libraryType = this.currentMediaType === "video" ? "video" : "image";

      this.mediaFrames[this.currentMediaType] = wp.media({
        title: isMultiple
          ? (typeof fpsSchedulePost !== "undefined" &&
              fpsSchedulePost.strings &&
              fpsSchedulePost.strings.selectImagesCarousel) ||
            wp.i18n.__("Select Images for Carousel", "facebook-post-scheduler")
          : (typeof fpsSchedulePost !== "undefined" &&
              fpsSchedulePost.strings &&
              fpsSchedulePost.strings.selectMedia) ||
            wp.i18n.__("Select Media", "facebook-post-scheduler"),
        button: {
          text:
            (typeof fpsSchedulePost !== "undefined" &&
              fpsSchedulePost.strings &&
              fpsSchedulePost.strings.useSelectedMedia) ||
            wp.i18n.__("Use Selected Media", "facebook-post-scheduler"),
        },
        multiple: isMultiple,
        library: {
          type: libraryType,
        },
      });

      this.mediaFrames[this.currentMediaType].on(
        "select",
        this.handleMediaSelected.bind(this),
      );
    },

    handleUploadAreaClick: function (e) {
      e.preventDefault();
      this.handleMediaUpload(e);
    },

    handleMediaSelected: function () {
      var selection = this.mediaFrames[this.currentMediaType]
        .state()
        .get("selection");
      var attachments = selection.toJSON();

      console.log(
        "[FPS] SchedulePost: Media selected:",
        attachments.length,
        "items",
      );

      if (this.currentMediaType === "carousel") {
        this.handleCarouselSelected(attachments);
      } else {
        this.handleSingleMediaSelected(attachments[0]);
      }

      this.updatePreview();
    },

    handleCarouselSelected: function (attachments) {
      var $container = $("#fps-carousel-items");
      $container.empty();

      var imageIds = [];

      attachments.forEach(function (attachment, index) {
        imageIds.push(attachment.id);

        var $item = $(
          '<div class="fps-carousel-item" data-attachment-id="' +
            attachment.id +
            '">',
        );
        $item.html(`
                    <div class="fps-carousel-image-wrapper">
                        <img src="${attachment.url}" alt="" class="fps-carousel-image">
                        <button type="button" class="fps-remove-carousel-item" data-index="${index}">
                            <span class="dashicons dashicons-no"></span>
                        </button>
                        <div class="fps-carousel-handle">
                            <span class="dashicons dashicons-menu"></span>
                        </div>
                    </div>
                    <div class="fps-carousel-filename">${attachment.filename}</div>
                `);

        $container.append($item);
      });

      $("#fps-carousel-ids").val(JSON.stringify(imageIds));
      $("#fps-media-carousel .fps-upload-area").hide();
      $(".fps-carousel-preview").show();

      // Reinitialize sorting
      this.initCarouselSorting();
    },

    handleSingleMediaSelected: function (attachment) {
      if (this.currentMediaType === "video") {
        $("#fps-video-preview").attr("src", attachment.url);
        $("#fps-video-id").val(attachment.id);
        $("#fps-media-video .fps-upload-area").hide();
        $(".fps-video-preview-container").show();
      } else {
        $("#fps-image-preview").attr("src", attachment.url);
        $("#fps-image-id").val(attachment.id);
        $("#fps-media-single .fps-upload-area").hide();
        $(".fps-image-preview-container").show();
      }
    },

    handleRemoveMedia: function (e) {
      e.preventDefault();
      e.stopPropagation();

      console.log("[FPS] SchedulePost: Remove media");

      if (this.currentMediaType === "video") {
        $("#fps-video-id").val("");
        $(".fps-video-preview-container").hide();
        $("#fps-media-video .fps-upload-area").show();
      } else {
        $("#fps-image-id").val("");
        $(".fps-image-preview-container").hide();
        $("#fps-media-single .fps-upload-area").show();
      }

      this.updatePreview();
    },

    handleRemoveCarouselItem: function (e) {
      e.preventDefault();
      e.stopPropagation();

      var $item = $(this).closest(".fps-carousel-item");
      var attachmentId = $item.data("attachment-id");

      console.log("[FPS] SchedulePost: Remove carousel item:", attachmentId);

      $item.remove();
      this.updateCarouselIds();
      this.updatePreview();

      // Show upload area if no items left
      if ($("#fps-carousel-items").children().length === 0) {
        $(".fps-carousel-preview").hide();
        $("#fps-media-carousel .fps-upload-area").show();
      }
    },

    handleCarouselReorder: function () {
      console.log("[FPS] SchedulePost: Carousel reordered");
      this.updateCarouselIds();
      this.updatePreview();
    },

    updateCarouselIds: function () {
      var imageIds = [];
      $("#fps-carousel-items .fps-carousel-item").each(function () {
        imageIds.push($(this).data("attachment-id"));
      });

      $("#fps-carousel-ids").val(JSON.stringify(imageIds));
      console.log("[FPS] SchedulePost: Updated carousel IDs:", imageIds);
    },

    clearMediaSelection: function () {
      // Clear all media inputs
      $("#fps-image-id, #fps-video-id, #fps-carousel-ids").val("");

      // Hide all previews
      $(
        ".fps-image-preview-container, .fps-video-preview-container, .fps-carousel-preview",
      ).hide();

      // Show upload areas
      $(".fps-upload-area").show();

      // Clear carousel container
      $("#fps-carousel-items").empty();
    },

    handleLinkChange: function () {
      var link = $("#fps-link").val().trim();

      if (link && this.isValidUrl(link)) {
        this.fetchLinkPreview(link);
      } else {
        this.clearLinkPreview();
      }
    },

    handleRefreshLinkPreview: function (e) {
      e.preventDefault();

      var link = $("#fps-link").val().trim();

      if (!link || !this.isValidUrl(link)) {
        this.showNotice(
          (typeof fpsSchedulePost !== "undefined" &&
            fpsSchedulePost.strings &&
            fpsSchedulePost.strings.invalidUrl) ||
            wp.i18n.__("Please enter a valid URL", "facebook-post-scheduler"),
          "error",
        );
        return;
      }

      console.log("[FPS] SchedulePost: Refresh link preview for:", link);

      // Clear cache for this URL
      delete this.linkPreviewCache[link];

      this.fetchLinkPreview(link, true);
    },

    fetchLinkPreview: function (url, forceRefresh = false) {
      // Check cache first
      if (!forceRefresh && this.linkPreviewCache[url]) {
        this.displayLinkPreview(this.linkPreviewCache[url]);
        return;
      }

      console.log("[FPS] SchedulePost: Fetching link preview for:", url);

      // Show loading state
      $("#fps-link-preview").html(
        '<div class="fps-link-loading"><div class="fps-spinner"></div><p>' +
          (fpsSchedulePost.strings.loadingPreview ||
            "Loading link preview...") +
          "</p></div>",
      );

      $.ajax({
        url: fpsSchedulePost.ajaxUrl,
        type: "POST",
        data: {
          action: "fps_get_link_preview",
          url: url,
          force_refresh: forceRefresh,
          nonce: fpsSchedulePost.nonce,
        },
        success: function (response) {
          if (response.success && response.data.preview) {
            FPS.SchedulePost.linkPreviewCache[url] = response.data.preview;
            FPS.SchedulePost.displayLinkPreview(response.data.preview);
          } else {
            FPS.SchedulePost.clearLinkPreview();
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] SchedulePost: Link preview error", error);
          FPS.SchedulePost.clearLinkPreview();
        },
      });
    },

    displayLinkPreview: function (preview) {
      if (!preview || !preview.title) {
        this.clearLinkPreview();
        return;
      }

      var previewHtml = '<div class="fps-link-preview-card">';

      if (preview.image) {
        previewHtml += '<div class="fps-link-image">';
        previewHtml += '<img src="' + preview.image + '" alt="">';
        previewHtml += "</div>";
      }

      previewHtml += '<div class="fps-link-content">';
      previewHtml += '<div class="fps-link-title">' + preview.title + "</div>";

      if (preview.description) {
        previewHtml +=
          '<div class="fps-link-description">' + preview.description + "</div>";
      }

      previewHtml +=
        '<div class="fps-link-url">' +
        (preview.site_name || preview.url) +
        "</div>";
      previewHtml += "</div>";
      previewHtml += "</div>";

      $("#fps-link-preview").html(previewHtml);
    },

    clearLinkPreview: function () {
      $("#fps-link-preview").empty();
    },

    updateCharacterCount: function () {
      var message = $(this).val();
      var count = message.length;

      $("#fps-char-count").text(count);

      if (count > 2000) {
        $("#fps-char-count").addClass("over-limit");
      } else {
        $("#fps-char-count").removeClass("over-limit");
      }
    },

    updatePreview: function () {
      console.log("[FPS] SchedulePost: Updating preview");

      var pageId = $("#fps-page-id").val();
      var message = $("#fps-message").val();
      var link = $("#fps-link").val();

      if (!pageId || (!message && !link && !this.hasMedia())) {
        this.showEmptyPreview();
        return;
      }

      var mediaData = this.getMediaData();

      $.ajax({
        url: fpsSchedulePost.ajaxUrl,
        type: "POST",
        data: {
          action: "fps_get_post_preview",
          page_id: pageId,
          message: message,
          link: link,
          media_data: JSON.stringify(mediaData),
          nonce: fpsSchedulePost.nonce,
        },
        success: function (response) {
          if (response.success) {
            $("#fps-post-preview").html(response.data.preview);
          } else {
            FPS.SchedulePost.showEmptyPreview();
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] SchedulePost: Preview error", error);
          FPS.SchedulePost.showEmptyPreview();
        },
      });
    },

    getMediaData: function () {
      var mediaData = {
        type: this.currentMediaType,
        items: [],
      };

      switch (this.currentMediaType) {
        case "single":
          var imageId = $("#fps-image-id").val();
          if (imageId) {
            mediaData.items.push({
              id: imageId,
              type: "image",
            });
          }
          break;

        case "carousel":
          var carouselIds = $("#fps-carousel-ids").val();
          if (carouselIds) {
            try {
              var ids = JSON.parse(carouselIds);
              ids.forEach(function (id) {
                mediaData.items.push({
                  id: id,
                  type: "image",
                });
              });
            } catch (e) {
              console.error(
                "[FPS] SchedulePost: Error parsing carousel IDs",
                e,
              );
            }
          }
          break;

        case "video":
          var videoId = $("#fps-video-id").val();
          if (videoId) {
            mediaData.items.push({
              id: videoId,
              type: "video",
            });
          }
          break;
      }

      return mediaData;
    },

    hasMedia: function () {
      switch (this.currentMediaType) {
        case "single":
          return !!$("#fps-image-id").val();
        case "carousel":
          return !!$("#fps-carousel-ids").val();
        case "video":
          return !!$("#fps-video-id").val();
        default:
          return false;
      }
    },

    showEmptyPreview: function () {
      var placeholderText =
        (typeof fpsSchedulePost !== "undefined" &&
          fpsSchedulePost.strings &&
          fpsSchedulePost.strings.previewPlaceholder) ||
        wp.i18n.__(
          "Preview will appear here as you create your post",
          "facebook-post-scheduler",
        );

      $("#fps-post-preview").html(`
                <div class="fps-preview-placeholder">
                    <span class="dashicons dashicons-facebook"></span>
                    <p>${placeholderText}</p>
                </div>
            `);
    },

    showFallbackUpload: function () {
      // Create fallback file input
      var accept = this.currentMediaType === "video" ? "video/*" : "image/*";
      var multiple = this.currentMediaType === "carousel" ? "multiple" : "";

      var $input = $(
        '<input type="file" accept="' +
          accept +
          '" ' +
          multiple +
          ' style="display: none;">',
      );

      $input.on("change", this.handleFallbackUpload.bind(this));
      $("body").append($input);
      $input.trigger("click");
    },

    handleFallbackUpload: function (e) {
      var files = e.target.files;

      if (files.length === 0) {
        return;
      }

      console.log(
        "[FPS] SchedulePost: Fallback upload:",
        files.length,
        "files",
      );

      // Handle file upload via AJAX
      var formData = new FormData();

      for (var i = 0; i < files.length; i++) {
        formData.append("files[]", files[i]);
      }

      formData.append("action", "fps_upload_media");
      formData.append("media_type", this.currentMediaType);
      formData.append("nonce", fpsSchedulePost.nonce);

      this.showLoading(
        fpsSchedulePost.strings.uploadingMedia || "Uploading media...",
      );

      $.ajax({
        url: fpsSchedulePost.ajaxUrl,
        type: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: function (response) {
          FPS.SchedulePost.hideLoading();

          if (response.success) {
            FPS.SchedulePost.handleUploadSuccess(response.data);
          } else {
            FPS.SchedulePost.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          FPS.SchedulePost.hideLoading();
          console.error("[FPS] SchedulePost: Upload error", error);
          FPS.SchedulePost.showNotice(
            fpsSchedulePost.strings.uploadFailed || "Upload failed",
            "error",
          );
        },
      });

      // Remove the temporary input
      $(e.target).remove();
    },

    handleUploadSuccess: function (data) {
      if (this.currentMediaType === "carousel" && data.attachments) {
        this.handleCarouselSelected(data.attachments);
      } else if (data.attachment) {
        this.handleSingleMediaSelected(data.attachment);
      }

      this.updatePreview();
    },

    handleFormSubmit: function (e) {
      e.preventDefault();

      console.log("[FPS] SchedulePost: Form submitted");

      // Validate form
      if (!this.validateForm()) {
        return;
      }

      var formData = new FormData(e.target);
      formData.append("action", "fps_schedule_post");
      formData.append("nonce", fpsSchedulePost.nonce);

      // Add media data
      var mediaData = this.getMediaData();
      formData.append("media_data", JSON.stringify(mediaData));

      this.showLoading(
        fpsSchedulePost.strings.schedulingPost || "Scheduling your post...",
      );

      $.ajax({
        url: fpsSchedulePost.ajaxUrl,
        type: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: function (response) {
          FPS.SchedulePost.hideLoading();

          if (response.success) {
            FPS.SchedulePost.showNotice(response.data.message, "success");

            if (response.data.redirect) {
              setTimeout(function () {
                window.location.href = response.data.redirect;
              }, 1500);
            }
          } else {
            FPS.SchedulePost.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          FPS.SchedulePost.hideLoading();
          console.error("[FPS] SchedulePost: Submit error", error);
          FPS.SchedulePost.showNotice(
            fpsSchedulePost.strings.scheduleFailed || "Failed to schedule post",
            "error",
          );
        },
      });
    },

    handleSaveDraft: function (e) {
      e.preventDefault();

      console.log("[FPS] SchedulePost: Save as draft");

      var formData = new FormData($("#fps-schedule-form")[0]);
      formData.append("action", "fps_save_draft");
      formData.append("nonce", fpsSchedulePost.nonce);

      var mediaData = this.getMediaData();
      formData.append("media_data", JSON.stringify(mediaData));

      $.ajax({
        url: fpsSchedulePost.ajaxUrl,
        type: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: function (response) {
          if (response.success) {
            FPS.SchedulePost.showNotice(response.data.message, "success");
          } else {
            FPS.SchedulePost.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] SchedulePost: Save draft error", error);
          FPS.SchedulePost.showNotice(
            fpsSchedulePost.strings.saveDraftFailed || "Failed to save draft",
            "error",
          );
        },
      });
    },

    validateForm: function () {
      var pageId = $("#fps-page-id").val();
      var message = $("#fps-message").val().trim();
      var scheduledDate = $("#fps-scheduled-date").val();
      var scheduledTime = $("#fps-scheduled-time").val();

      if (!pageId) {
        this.showNotice(
          (typeof fpsSchedulePost !== "undefined" &&
            fpsSchedulePost.strings &&
            fpsSchedulePost.strings.selectPage) ||
            wp.i18n.__(
              "Please select a Facebook page",
              "facebook-post-scheduler",
            ),
          "error",
        );
        return false;
      }

      if (!message) {
        this.showNotice(
          (typeof fpsSchedulePost !== "undefined" &&
            fpsSchedulePost.strings &&
            fpsSchedulePost.strings.enterMessage) ||
            wp.i18n.__("Please enter a message", "facebook-post-scheduler"),
          "error",
        );
        return false;
      }

      if (!scheduledDate || !scheduledTime) {
        this.showNotice(
          (typeof fpsSchedulePost !== "undefined" &&
            fpsSchedulePost.strings &&
            fpsSchedulePost.strings.selectDateTime) ||
            wp.i18n.__(
              "Please select a date and time",
              "facebook-post-scheduler",
            ),
          "error",
        );
        return false;
      }

      // Validate future time (São Paulo timezone)
      var scheduledDateTime = new Date(scheduledDate + "T" + scheduledTime);
      var now = new Date();
      var minFutureTime = new Date(now.getTime() + 10 * 60 * 1000); // 10 minutes

      if (scheduledDateTime <= minFutureTime) {
        this.showNotice(
          (typeof fpsSchedulePost !== "undefined" &&
            fpsSchedulePost.strings &&
            fpsSchedulePost.strings.futureDateTime) ||
            wp.i18n.__(
              "Scheduled time must be at least 10 minutes in the future",
              "facebook-post-scheduler",
            ),
          "error",
        );
        return false;
      }

      return true;
    },

    isValidUrl: function (string) {
      try {
        new URL(string);
        return true;
      } catch (_) {
        return false;
      }
    },

    showLoading: function (message) {
      if ($("#fps-loading-overlay").length === 0) {
        $("body").append(`
                    <div id="fps-loading-overlay" class="fps-loading-overlay">
                        <div class="fps-loading-content">
                            <div class="fps-spinner"></div>
                            <p class="fps-loading-message">${message || "Loading..."}</p>
                        </div>
                    </div>
                `);
      } else {
        $("#fps-loading-overlay .fps-loading-message").text(
          message || "Loading...",
        );
        $("#fps-loading-overlay").show();
      }
    },

    hideLoading: function () {
      $("#fps-loading-overlay").hide();
    },

    showNotice: function (message, type) {
      // Remove existing notices
      $(".fps-schedule-notice").remove();

      var noticeClass = "notice-" + type;
      var notice = $(
        '<div class="notice fps-schedule-notice ' +
          noticeClass +
          ' is-dismissible"><p>' +
          message +
          "</p></div>",
      );

      $(".wrap h1").after(notice);

      // Auto dismiss after 5 seconds
      setTimeout(function () {
        notice.fadeOut(function () {
          notice.remove();
        });
      }, 5000);
    },

    debounce: function (func, wait) {
      var timeout;
      return function executedFunction() {
        var context = this;
        var args = arguments;
        var later = function () {
          timeout = null;
          func.apply(context, args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
      };
    },
  };

  // Initialize when document is ready
  $(document).ready(function () {
    // Check if we're on the schedule post page
    if (
      typeof fpsSchedulePost !== "undefined" ||
      (typeof wp !== "undefined" && wp.i18n)
    ) {
      console.log("[FPS] SchedulePost: Initializing on schedule post page");
      FPS.SchedulePost.init();
    }
  });
})(jQuery);
