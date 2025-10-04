/**
 * Facebook Post Scheduler - Settings JavaScript
 * Handles SETTINGS functionality with proper tabs
 */

(function ($) {
  "use strict";

  // Prevent multiple initializations
  if (window.FPS && window.FPS.Settings) {
    console.warn("[FPS] Settings: Already initialized, skipping");
    return;
  }

  // Initialize FPS namespace
  if (!window.FPS) {
    window.FPS = {};
  }

  // Settings object
  window.FPS.Settings = {
    initialized: false,
    currentTab: "app",

    init: function () {
      if (this.initialized) {
        console.warn("[FPS] Settings: Already initialized");
        return;
      }

      console.log("[FPS] Settings: Initializing");
      this.bindEvents();
      this.initTabs();
      this.initialized = true;
    },

    bindEvents: function () {
      // CRITICAL: Remove ALL existing event handlers to prevent recursion
      $(document).off(".fps-settings");

      // Tab navigation
      $(document).on(
        "click.fps-settings",
        ".fps-nav-tab",
        this.handleTabClick.bind(this),
      );

      // Test connection
      $(document).on(
        "click.fps-settings",
        "#fps-test-connection",
        this.handleTestConnection.bind(this),
      );

      // Disconnect Facebook
      $(document).on(
        "click.fps-settings",
        "#fps-disconnect-facebook",
        this.handleDisconnectFacebook.bind(this),
      );

      // Refresh pages
      $(document).on(
        "click.fps-settings",
        "#fps-refresh-pages",
        this.handleRefreshPages.bind(this),
      );

      // Diagnose pages
      $(document).on(
        "click.fps-settings",
        "#fps-diagnose-pages",
        this.handleDiagnosePages.bind(this),
      );

      // Form submissions
      $(document).on(
        "submit.fps-settings",
        ".fps-settings-form",
        this.handleFormSubmit.bind(this),
      );

      console.log("[FPS] Settings: Event handlers bound");
    },

    initTabs: function () {
      // Get current tab from URL parameter or default
      var urlParams = new URLSearchParams(window.location.search);
      var tabParam = urlParams.get("tab");

      if (tabParam && tabParam !== "undefined" && tabParam !== "null") {
        this.currentTab = tabParam;
      } else {
        this.currentTab = "app";
      }

      console.log("[FPS] Settings: Initial tab:", this.currentTab);
      this.showTab(this.currentTab);

      // Handle browser back/forward
      $(window).on("popstate.fps-settings", this.handlePopState.bind(this));
    },

    handleTabClick: function (e) {
      e.preventDefault();

      var $tab = $(e.currentTarget);
      var tab = $tab.data("tab");

      if (!tab || tab === "undefined") {
        console.warn("[FPS] Settings: Invalid tab data:", tab);
        return;
      }

      console.log("[FPS] Settings: Tab clicked:", tab);

      this.showTab(tab);

      // Update URL parameter instead of hash
      var url = new URL(window.location);
      url.searchParams.set("tab", tab);
      window.history.replaceState(null, null, url.toString());
    },

    showTab: function (tab) {
      console.log("[FPS] Settings: Showing tab:", tab);

      // Update current tab
      this.currentTab = tab;

      // Update nav tabs
      $(".fps-nav-tab").removeClass("nav-tab-active");
      $('.fps-nav-tab[data-tab="' + tab + '"]').addClass("nav-tab-active");

      // Update tab content
      $(".fps-tab-content").removeClass("active").hide();
      $("#fps-tab-" + tab)
        .addClass("active")
        .show();

      // Update form action for current tab
      $(".fps-settings-form").attr("action", "options.php");
    },

    handlePopState: function () {
      var urlParams = new URLSearchParams(window.location.search);
      var tabParam = urlParams.get("tab");

      if (tabParam && tabParam !== "undefined") {
        this.showTab(tabParam);
      } else {
        this.showTab("app");
      }
    },

    handleTestConnection: function (e) {
      e.preventDefault();

      console.log("[FPS] Settings: Test connection");

      var $button = $(this);
      var originalText = $button.text();
      var testingText =
        (typeof fpsSettings !== "undefined" &&
          fpsSettings.strings &&
          fpsSettings.strings.testing) ||
        wp.i18n.__("Testing...", "facebook-post-scheduler");

      $button.text(testingText).prop("disabled", true);

      $.ajax({
        url:
          (typeof fpsSettings !== "undefined" && fpsSettings.ajaxUrl) ||
          ajaxurl,
        type: "POST",
        data: {
          action: "fps_test_connection",
          nonce: (typeof fpsSettings !== "undefined" && fpsSettings.nonce) || "",
        },
        success: function (response) {
          $button.text(originalText).prop("disabled", false);

          if (response.success) {
            FPS.Settings.showNotice(response.data.message, "success");
          } else {
            FPS.Settings.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          $button.text(originalText).prop("disabled", false);
          console.error("[FPS] Settings: Test connection error", error);
          var errorText =
            (typeof fpsSettings !== "undefined" &&
              fpsSettings.strings &&
              fpsSettings.strings.error) ||
            wp.i18n.__("An error occurred", "facebook-post-scheduler");
          FPS.Settings.showNotice(errorText, "error");
        },
      });
    },

    handleDisconnectFacebook: function (e) {
      e.preventDefault();

      var confirmText =
        (typeof fpsSettings !== "undefined" &&
          fpsSettings.strings &&
          fpsSettings.strings.confirmDisconnect) ||
        wp.i18n.__(
          "Are you sure you want to disconnect your Facebook account?",
          "facebook-post-scheduler",
        );
      if (!confirm(confirmText)) {
        return;
      }

      console.log("[FPS] Settings: Disconnect Facebook");

      $.ajax({
        url: (typeof fpsSettings !== "undefined" && fpsSettings.ajaxUrl) || ajaxurl,
        type: "POST",
        data: {
          action: "fps_disconnect_facebook",
          nonce: (typeof fpsSettings !== "undefined" && fpsSettings.nonce) || "",
        },
        success: function (response) {
          if (response.success) {
            FPS.Settings.showNotice(response.data.message, "success");
            setTimeout(function () {
              location.reload();
            }, 1500);
          } else {
            FPS.Settings.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] Settings: Disconnect error", error);
          FPS.Settings.showNotice(fpsSettings.strings.error, "error");
        },
      });
    },

    handleRefreshPages: function (e) {
      e.preventDefault();

      console.log("[FPS] Settings: Refresh pages");

      var $button = $(this);
      var originalText = $button.text();
      var refreshingText =
        (typeof fpsSettings !== "undefined" &&
          fpsSettings.strings &&
          fpsSettings.strings.refreshing) ||
        wp.i18n.__("Refreshing...", "facebook-post-scheduler");

      $button.text(refreshingText).prop("disabled", true);

      $.ajax({
        url: (typeof fpsSettings !== "undefined" && fpsSettings.ajaxUrl) || ajaxurl,
        type: "POST",
        data: {
          action: "fps_refresh_pages",
          nonce: (typeof fpsSettings !== "undefined" && fpsSettings.nonce) || "",
        },
        success: function (response) {
          $button.text(originalText).prop("disabled", false);

          if (response.success) {
            FPS.Settings.showNotice(response.data.message, "success");
            setTimeout(function () {
              location.reload();
            }, 1500);
          } else {
            FPS.Settings.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          $button.text(originalText).prop("disabled", false);
          console.error("[FPS] Settings: Refresh pages error", error);
          FPS.Settings.showNotice(fpsSettings.strings.error, "error");
        },
      });
    },

    handleDiagnosePages: function (e) {
      e.preventDefault();

      console.log("[FPS] Settings: Diagnose pages");

      var $button = $(this);
      var originalText = $button.text();

      $button.text("Diagnosing...").prop("disabled", true);

      $.ajax({
        url: (typeof fpsSettings !== "undefined" && fpsSettings.ajaxUrl) || ajaxurl,
        type: "POST",
        data: {
          action: "fps_diagnose_pages",
          nonce: (typeof fpsSettings !== "undefined" && fpsSettings.nonce) || "",
        },
        success: function (response) {
          $button.text(originalText).prop("disabled", false);

          if (response.success) {
            FPS.Settings.showDiagnosticModal(response.data);
          } else {
            FPS.Settings.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          $button.text(originalText).prop("disabled", false);
          console.error("[FPS] Settings: Diagnose error", error);
          FPS.Settings.showNotice(fpsSettings.strings.error, "error");
        },
      });
    },

    handleFormSubmit: function (e) {
      var $form = $(this);
      var tab = this.currentTab;

      console.log("[FPS] Settings: Form submitted for tab:", tab);

      // Let WordPress handle the form submission normally
      // Just show a loading state
      this.showFormLoading($form);
    },

    showFormLoading: function ($form) {
      var $submitButton = $form.find('input[type="submit"]');
      $submitButton.prop("disabled", true).val("Saving...");
    },

    showDiagnosticModal: function (data) {
      var modalHtml = '<div id="fps-diagnostic-modal" class="fps-modal">';
      modalHtml += '<div class="fps-modal-content">';
      modalHtml += '<div class="fps-modal-header">';
      modalHtml += "<h2>Facebook Pages Diagnostic</h2>";
      modalHtml += '<button class="fps-modal-close">&times;</button>';
      modalHtml += "</div>";
      modalHtml += '<div class="fps-modal-body">';

      if (data.user_info) {
        modalHtml += "<h3>User Information</h3>";
        modalHtml +=
          "<p><strong>Name:</strong> " + data.user_info.name + "</p>";
        modalHtml += "<p><strong>ID:</strong> " + data.user_info.id + "</p>";
      }

      if (data.permissions) {
        modalHtml += "<h3>Permissions</h3>";
        modalHtml += "<ul>";
        data.permissions.forEach(function (perm) {
          modalHtml += "<li>" + perm.permission + ": " + perm.status + "</li>";
        });
        modalHtml += "</ul>";
      }

      modalHtml +=
        "<p><strong>Raw Pages Found:</strong> " + data.raw_pages_count + "</p>";

      modalHtml += "</div>";
      modalHtml += "</div>";
      modalHtml += "</div>";

      $("body").append(modalHtml);

      // Close modal handlers
      $(document).on(
        "click.fps-modal",
        "#fps-diagnostic-modal .fps-modal-close, #fps-diagnostic-modal",
        function (e) {
          if (e.target === this) {
            $("#fps-diagnostic-modal").remove();
            $(document).off(".fps-modal");
          }
        },
      );
    },

    showNotice: function (message, type) {
      // Remove existing notices
      $(".fps-settings-notice").remove();

      var noticeClass = "notice-" + type;
      var notice = $(
        '<div class="notice fps-settings-notice ' +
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
  };

  // Initialize when document is ready
  $(document).ready(function () {
    // Check if we're on the settings page
    if (
      typeof fpsSettings !== "undefined" ||
      window.location.href.indexOf("fps-settings") !== -1
    ) {
      console.log("[FPS] Settings: Initializing on settings page");
      FPS.Settings.init();
    }
  });
})(jQuery);
