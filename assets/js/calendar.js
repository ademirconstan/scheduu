/**
 * Facebook Post Scheduler - Calendar JavaScript
 * Handles CALENDAR POST functionality ONLY
 * COMPLETELY SEPARATE from other functionalities
 */

(function ($) {
  "use strict";

  // Prevent multiple initializations
  if (window.FPSCalendar) {
    console.warn("[FPS] Calendar: Already initialized, skipping");
    return;
  }

  // Calendar object - ONLY for calendar functionality
  window.FPSCalendar = {
    initialized: false,
    currentMonth: null,

    init: function () {
      if (this.initialized) {
        console.warn("[FPS] Calendar: Already initialized");
        return;
      }

      console.log("[FPS] Calendar: Initializing calendar");
      this.bindEvents();
      this.loadCalendarData();
      this.initialized = true;
    },

    bindEvents: function () {
      // CRITICAL: Remove ALL existing event handlers to prevent recursion
      $(document).off(".fps-calendar");

      // Create recurring times (changed from "Add Recurring Schedule")
      $(document).on(
        "click.fps-calendar",
        "#fps-create-recurring-times, #fps-add-first-time",
        this.showTimeModal.bind(this),
      );

      // Close modal
      $(document).on(
        "click.fps-calendar",
        "#fps-close-modal, #fps-cancel-time",
        this.hideTimeModal.bind(this),
      );

      // Time form submit
      $(document).on(
        "submit.fps-calendar",
        "#fps-time-form",
        this.handleTimeSubmit.bind(this),
      );

      // Delete time - FIXED: Proper binding for dynamically loaded elements
      $(document).on(
        "click.fps-calendar",
        ".fps-delete-time",
        this.handleDeleteTime.bind(this),
      );

      // Pause time - FIXED: Proper binding for dynamically loaded elements
      $(document).on(
        "click.fps-calendar",
        ".fps-pause-time",
        this.handlePauseTime.bind(this),
      );

      // Resume time - FIXED: Proper binding for dynamically loaded elements
      $(document).on(
        "click.fps-calendar",
        ".fps-resume-time",
        this.handleResumeTime.bind(this),
      );

      // Toggle time (legacy support) - FIXED: Proper binding for dynamically loaded elements
      $(document).on(
        "click.fps-calendar",
        ".fps-toggle-time",
        this.handleToggleTime.bind(this),
      );

      // Calendar navigation
      $(document).on(
        "click.fps-calendar",
        "#fps-prev-month",
        this.handlePrevMonth.bind(this),
      );
      $(document).on(
        "click.fps-calendar",
        "#fps-next-month",
        this.handleNextMonth.bind(this),
      );

      // Calendar day click
      $(document).on(
        "click.fps-calendar",
        ".fps-calendar-day",
        this.handleDayClick.bind(this),
      );

      // Modal backdrop click
      $(document).on("click.fps-calendar", "#fps-time-modal", function (e) {
        if (e.target === this) {
          FPSCalendar.hideTimeModal();
        }
      });

      // Day checkboxes - FIXED: Use correct day mapping
      $(document).on(
        "change.fps-calendar",
        ".fps-day-checkbox",
        this.handleDayCheckboxChange.bind(this),
      );

      console.log("[FPS] Calendar: Event handlers bound successfully");
    },

    showTimeModal: function (e) {
      if (e) {
        e.preventDefault();
      }

      console.log("[FPS] Calendar: Show time modal");

      // Reset form
      $("#fps-time-form")[0].reset();
      $("#fps-time-id").val("");
      var addTimeText =
        (typeof fpsCalendar !== "undefined" &&
          fpsCalendar.strings &&
          fpsCalendar.strings.addTime) ||
        wp.i18n.__("Create Recurring Times", "facebook-post-scheduler");
      $("#fps-modal-title").text(addTimeText);

      // Uncheck all day checkboxes
      $(".fps-day-checkbox").prop("checked", false);

      $("#fps-time-modal").removeClass("hidden");
    },

    hideTimeModal: function (e) {
      if (e) {
        e.preventDefault();
      }

      console.log("[FPS] Calendar: Hide time modal");

      $("#fps-time-modal").addClass("hidden");
    },

    handleTimeSubmit: function (e) {
      e.preventDefault();

      console.log("[FPS] Calendar: Time form submitted");
      console.log(
        "[FPS] Calendar: Using fps_vars for AJAX:",
        typeof fps_vars !== "undefined" ? "Available" : "Not available",
      );
      console.log(
        "[FPS] Calendar: Using fpsCalendar for texts:",
        typeof fpsCalendar !== "undefined" ? "Available" : "Not available",
      );

      var time = $("#fps-time-input").val();
      var selectedDays = [];

      $(".fps-day-checkbox:checked").each(function () {
        selectedDays.push(parseInt($(this).val()));
      });

      // Validation using fpsCalendar for text labels
      if (!time) {
        this.showNotice(
          (typeof fpsCalendar !== "undefined" &&
            fpsCalendar.strings &&
            fpsCalendar.strings.invalidTime) ||
            wp.i18n.__("Please enter a valid time", "facebook-post-scheduler"),
          "error",
        );
        return;
      }

      if (selectedDays.length === 0) {
        this.showNotice(
          (typeof fpsCalendar !== "undefined" &&
            fpsCalendar.strings &&
            fpsCalendar.strings.selectDays) ||
            wp.i18n.__(
              "Please select at least one day",
              "facebook-post-scheduler",
            ),
          "error",
        );
        return;
      }

      var timeId = $("#fps-time-id").val();
      var action = timeId
        ? "fps_update_recurring_time"
        : "fps_create_recurring_time";

      var self = this;

      // Use fps_vars for technical AJAX data
      $.ajax({
        url: (typeof fps_vars !== "undefined" && fps_vars.ajax_url) || ajaxurl,
        type: "POST",
        data: {
          action: action,
          time_id: timeId,
          time: time,
          days: selectedDays,
          nonce: (typeof fps_vars !== "undefined" && fps_vars.nonce) || "",
        },
        success: function (response) {
          console.log(
            "[FPS] Calendar: Time submit success response:",
            response,
          );
          if (response.success) {
            self.showNotice(response.data.message, "success");
            self.hideTimeModal();
            self.loadCalendarData();
            self.loadRecurringTimes();
          } else {
            self.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] Calendar: Time submit error", error);
          // Use fpsCalendar for error text
          var errorText =
            (typeof fpsCalendar !== "undefined" &&
              fpsCalendar.strings &&
              fpsCalendar.strings.error) ||
            "An error occurred";
          self.showNotice(errorText, "error");
        },
      });
    },

    handleDeleteTime: function (e) {
      e.preventDefault();
      e.stopPropagation();

      console.log("[FPS] Calendar: Delete time button clicked");
      console.log("[FPS] Calendar: Event target:", e.target);
      console.log("[FPS] Calendar: Event currentTarget:", e.currentTarget);

      // Get the button element directly from the event
      var $button = $(e.currentTarget);

      // Fallback to closest if currentTarget doesn't work
      if (!$button.hasClass("fps-delete-time")) {
        $button = $(e.target).closest(".fps-delete-time");
      }

      console.log("[FPS] Calendar: Delete - Button element:", $button[0]);
      console.log("[FPS] Calendar: Delete - Button found:", $button.length > 0);
      console.log(
        "[FPS] Calendar: Delete - Button classes:",
        $button.attr("class"),
      );

      // Get time_id directly from the button's data attribute
      var timeId = $button.attr("data-time-id") || $button.data("time-id");

      console.log(
        "[FPS] Calendar: Delete - Raw time_id from attr:",
        $button.attr("data-time-id"),
      );
      console.log(
        "[FPS] Calendar: Delete - Raw time_id from data:",
        $button.data("time-id"),
      );
      console.log("[FPS] Calendar: Delete - Final time_id extracted:", timeId);
      console.log(
        "[FPS] Calendar: Delete - All button data attributes:",
        $button.data(),
      );
      console.log(
        "[FPS] Calendar: Delete - Button HTML:",
        $button[0].outerHTML,
      );

      if (!timeId || timeId === "" || timeId === undefined || timeId === null) {
        console.error("[FPS] Calendar: Delete - Invalid time_id:", timeId);
        console.error("[FPS] Calendar: Delete - Button element inspection:", {
          element: $button[0],
          attributes: $button[0] ? $button[0].attributes : "No element",
          dataset: $button[0] ? $button[0].dataset : "No element",
        });
        return;
      }

      // Convert to integer to ensure consistency
      timeId = parseInt(timeId, 10);
      if (isNaN(timeId) || timeId <= 0) {
        console.error(
          "[FPS] Calendar: Delete - Invalid time_id after parsing:",
          timeId,
        );
        return;
      }

      console.log("[FPS] Calendar: Delete - Final time_id to send:", timeId);

      // Use fpsCalendar for confirmation text
      var confirmText =
        (typeof fpsCalendar !== "undefined" &&
          fpsCalendar.strings &&
          fpsCalendar.strings.confirmDelete) ||
        "Tem certeza que deseja excluir este horário recorrente?";

      if (!confirm(confirmText)) {
        console.log("[FPS] Calendar: Delete cancelled by user");
        return;
      }

      console.log(
        "[FPS] Calendar: Initiating AJAX delete request for time_id:",
        timeId,
      );

      var self = this;

      // Use fps_vars for AJAX technical data
      $.ajax({
        url: (typeof fps_vars !== "undefined" && fps_vars.ajax_url) || ajaxurl,
        type: "POST",
        data: {
          action: "fps_delete_recurring_time",
          time_id: timeId,
          nonce: (typeof fps_vars !== "undefined" && fps_vars.nonce) || "",
        },
        beforeSend: function () {
          console.log(
            "[FPS] Calendar: Delete AJAX request started with data:",
            {
              action: "fps_delete_recurring_time",
              time_id: timeId,
              nonce: (typeof fps_vars !== "undefined" && fps_vars.nonce) || "",
            },
          );
          $button.prop("disabled", true).addClass("fps-loading");
        },
        success: function (response) {
          console.log(
            "[FPS] Calendar: Delete time AJAX success response:",
            response,
          );
          if (response.success) {
            console.log(
              "[FPS] Calendar: Delete successful, showing success message",
            );
            self.showNotice(response.data.message, "success");
            self.loadCalendarData();
            self.loadRecurringTimes();
          } else {
            console.error(
              "[FPS] Calendar: Delete failed:",
              response.data.message,
            );
            self.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] Calendar: Delete time AJAX error:", error);
          console.error("[FPS] Calendar: XHR status:", status);
          console.error("[FPS] Calendar: XHR response:", xhr.responseText);
          // Use fpsCalendar for error text
          var errorText =
            (typeof fpsCalendar !== "undefined" &&
              fpsCalendar.strings &&
              fpsCalendar.strings.error) ||
            "Ocorreu um erro";
          self.showNotice(errorText, "error");
        },
        complete: function () {
          console.log("[FPS] Calendar: Delete AJAX request completed");
          $button.prop("disabled", false).removeClass("fps-loading");
        },
      });
    },

    handleToggleTime: function (e) {
      e.preventDefault();

      console.log("[FPS] Calendar: Toggle time button clicked");
      console.log("[FPS] Calendar: Event target:", e.target);

      var $button = $(e.target).closest(".fps-toggle-time");
      var timeId = $button.data("time-id");
      var isActive =
        $button.data("active") === "1" || $button.data("active") === 1;
      var newStatus = !isActive;

      console.log("[FPS] Calendar: Toggle time ID extracted:", timeId);
      console.log("[FPS] Calendar: Current active status:", isActive);
      console.log("[FPS] Calendar: New status will be:", newStatus);
      console.log("[FPS] Calendar: Button element:", $button[0]);
      console.log(
        "[FPS] Calendar: fps_vars available for toggle:",
        typeof fps_vars !== "undefined",
      );

      if (!timeId) {
        console.error("[FPS] Calendar: No time ID found on toggle button");
        return;
      }

      console.log(
        "[FPS] Calendar: Initiating AJAX toggle request for time ID:",
        timeId,
        "to status:",
        newStatus,
      );

      var self = this;

      // Use fps_vars for AJAX technical data
      $.ajax({
        url: (typeof fps_vars !== "undefined" && fps_vars.ajax_url) || ajaxurl,
        type: "POST",
        data: {
          action: "fps_toggle_recurring_time",
          time_id: timeId,
          active: newStatus,
          nonce: (typeof fps_vars !== "undefined" && fps_vars.nonce) || "",
        },
        beforeSend: function () {
          console.log("[FPS] Calendar: Toggle AJAX request started");
          $button.prop("disabled", true).addClass("fps-loading");
        },
        success: function (response) {
          console.log(
            "[FPS] Calendar: Toggle time AJAX success response:",
            response,
          );
          if (response.success) {
            console.log(
              "[FPS] Calendar: Toggle successful, showing success message",
            );
            self.showNotice(response.data.message, "success");
            self.loadCalendarData();
            self.loadRecurringTimes();
          } else {
            console.error(
              "[FPS] Calendar: Toggle failed:",
              response.data.message,
            );
            self.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] Calendar: Toggle time AJAX error:", error);
          console.error("[FPS] Calendar: XHR status:", status);
          console.error("[FPS] Calendar: XHR response:", xhr.responseText);
          // Use fpsCalendar for error text
          var errorText =
            (typeof fpsCalendar !== "undefined" &&
              fpsCalendar.strings &&
              fpsCalendar.strings.error) ||
            "An error occurred";
          self.showNotice(errorText, "error");
        },
        complete: function () {
          console.log("[FPS] Calendar: Toggle AJAX request completed");
          $button.prop("disabled", false).removeClass("fps-loading");
        },
      });
    },

    handlePauseTime: function (e) {
      e.preventDefault();
      e.stopPropagation();

      console.log("[FPS] Calendar: Pause time button clicked");
      console.log("[FPS] Calendar: Event target:", e.target);
      console.log("[FPS] Calendar: Event currentTarget:", e.currentTarget);

      // Get the button element directly from the event
      var $button = $(e.currentTarget);

      // Fallback to closest if currentTarget doesn't work
      if (!$button.hasClass("fps-pause-time")) {
        $button = $(e.target).closest(".fps-pause-time");
      }

      console.log("[FPS] Calendar: Pause - Button element:", $button[0]);
      console.log("[FPS] Calendar: Pause - Button found:", $button.length > 0);
      console.log(
        "[FPS] Calendar: Pause - Button classes:",
        $button.attr("class"),
      );

      // Get time_id directly from the button's data attribute
      var timeId = $button.attr("data-time-id") || $button.data("time-id");

      console.log(
        "[FPS] Calendar: Pause - Raw time_id from attr:",
        $button.attr("data-time-id"),
      );
      console.log(
        "[FPS] Calendar: Pause - Raw time_id from data:",
        $button.data("time-id"),
      );
      console.log("[FPS] Calendar: Pause - Final time_id extracted:", timeId);
      console.log(
        "[FPS] Calendar: Pause - All button data attributes:",
        $button.data(),
      );
      console.log("[FPS] Calendar: Pause - Button HTML:", $button[0].outerHTML);

      if (!timeId || timeId === "" || timeId === undefined || timeId === null) {
        console.error("[FPS] Calendar: Pause - Invalid time_id:", timeId);
        console.error("[FPS] Calendar: Pause - Button element inspection:", {
          element: $button[0],
          attributes: $button[0] ? $button[0].attributes : "No element",
          dataset: $button[0] ? $button[0].dataset : "No element",
        });
        return;
      }

      // Convert to integer to ensure consistency
      timeId = parseInt(timeId, 10);
      if (isNaN(timeId) || timeId <= 0) {
        console.error(
          "[FPS] Calendar: Pause - Invalid time_id after parsing:",
          timeId,
        );
        return;
      }

      console.log("[FPS] Calendar: Pause - Final time_id to send:", timeId);

      console.log(
        "[FPS] Calendar: Initiating AJAX pause request for time_id:",
        timeId,
      );

      var self = this;

      // Use fps_vars for AJAX technical data
      $.ajax({
        url: (typeof fps_vars !== "undefined" && fps_vars.ajax_url) || ajaxurl,
        type: "POST",
        data: {
          action: "fps_pause_recurring_time",
          time_id: timeId,
          nonce: (typeof fps_vars !== "undefined" && fps_vars.nonce) || "",
        },
        beforeSend: function () {
          console.log("[FPS] Calendar: Pause AJAX request started with data:", {
            action: "fps_pause_recurring_time",
            time_id: timeId,
            nonce: (typeof fps_vars !== "undefined" && fps_vars.nonce) || "",
          });
          $button.prop("disabled", true).addClass("fps-loading");
        },
        success: function (response) {
          console.log(
            "[FPS] Calendar: Pause time AJAX success response:",
            response,
          );
          if (response.success) {
            console.log(
              "[FPS] Calendar: Pause successful, showing success message",
            );
            self.showNotice(response.data.message, "success");
            self.loadCalendarData();
            self.loadRecurringTimes();
          } else {
            console.error(
              "[FPS] Calendar: Pause failed:",
              response.data.message,
            );
            self.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] Calendar: Pause time AJAX error:", error);
          console.error("[FPS] Calendar: XHR status:", status);
          console.error("[FPS] Calendar: XHR response:", xhr.responseText);
          // Use fpsCalendar for error text
          var errorText =
            (typeof fpsCalendar !== "undefined" &&
              fpsCalendar.strings &&
              fpsCalendar.strings.error) ||
            "Ocorreu um erro";
          self.showNotice(errorText, "error");
        },
        complete: function () {
          console.log("[FPS] Calendar: Pause AJAX request completed");
          $button.prop("disabled", false).removeClass("fps-loading");
        },
      });
    },

    // Resume time
    handleResumeTime: function (e) {
      e.preventDefault();
      e.stopPropagation();

      console.log("[FPS] Calendar: Resume time button clicked");
      console.log("[FPS] Calendar: Event target:", e.target);
      console.log("[FPS] Calendar: Event currentTarget:", e.currentTarget);

      // Get the button element directly from the event
      var $button = $(e.currentTarget);

      // Fallback to closest if currentTarget doesn't work
      if (!$button.hasClass("fps-resume-time")) {
        $button = $(e.target).closest(".fps-resume-time");
      }

      console.log("[FPS] Calendar: Resume - Button element:", $button[0]);
      console.log("[FPS] Calendar: Resume - Button found:", $button.length > 0);
      console.log(
        "[FPS] Calendar: Resume - Button classes:",
        $button.attr("class"),
      );

      // Get time_id directly from the button's data attribute
      var timeId = $button.attr("data-time-id") || $button.data("time-id");

      console.log(
        "[FPS] Calendar: Resume - Raw time_id from attr:",
        $button.attr("data-time-id"),
      );
      console.log(
        "[FPS] Calendar: Resume - Raw time_id from data:",
        $button.data("time-id"),
      );
      console.log("[FPS] Calendar: Resume - Final time_id extracted:", timeId);
      console.log(
        "[FPS] Calendar: Resume - All button data attributes:",
        $button.data(),
      );
      console.log(
        "[FPS] Calendar: Resume - Button HTML:",
        $button[0].outerHTML,
      );

      if (!timeId || timeId === "" || timeId === undefined || timeId === null) {
        console.error("[FPS] Calendar: Resume - Invalid time_id:", timeId);
        console.error("[FPS] Calendar: Resume - Button element inspection:", {
          element: $button[0],
          attributes: $button[0] ? $button[0].attributes : "No element",
          dataset: $button[0] ? $button[0].dataset : "No element",
        });
        return;
      }

      // Convert to integer to ensure consistency
      timeId = parseInt(timeId, 10);
      if (isNaN(timeId) || timeId <= 0) {
        console.error(
          "[FPS] Calendar: Resume - Invalid time_id after parsing:",
          timeId,
        );
        return;
      }

      console.log("[FPS] Calendar: Resume - Final time_id to send:", timeId);

      console.log(
        "[FPS] Calendar: Initiating AJAX resume request for time_id:",
        timeId,
      );

      var self = this;

      // Use fps_vars for AJAX technical data
      $.ajax({
        url: (typeof fps_vars !== "undefined" && fps_vars.ajax_url) || ajaxurl,
        type: "POST",
        data: {
          action: "fps_resume_recurring_time",
          time_id: timeId,
          nonce: (typeof fps_vars !== "undefined" && fps_vars.nonce) || "",
        },
        beforeSend: function () {
          console.log(
            "[FPS] Calendar: Resume AJAX request started with data:",
            {
              action: "fps_resume_recurring_time",
              time_id: timeId,
              nonce: (typeof fps_vars !== "undefined" && fps_vars.nonce) || "",
            },
          );
          $button.prop("disabled", true).addClass("fps-loading");
        },
        success: function (response) {
          console.log(
            "[FPS] Calendar: Resume time AJAX success response:",
            response,
          );
          if (response.success) {
            console.log(
              "[FPS] Calendar: Resume successful, showing success message",
            );
            self.showNotice(response.data.message, "success");
            self.loadCalendarData();
            self.loadRecurringTimes();
          } else {
            console.error(
              "[FPS] Calendar: Resume failed:",
              response.data.message,
            );
            self.showNotice(response.data.message, "error");
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] Calendar: Resume time AJAX error:", error);
          console.error("[FPS] Calendar: XHR status:", status);
          console.error("[FPS] Calendar: XHR response:", xhr.responseText);
          // Use fpsCalendar for error text
          var errorText =
            (typeof fpsCalendar !== "undefined" &&
              fpsCalendar.strings &&
              fpsCalendar.strings.error) ||
            "Ocorreu um erro";
          self.showNotice(errorText, "error");
        },
        complete: function () {
          console.log("[FPS] Calendar: Resume AJAX request completed");
          $button.prop("disabled", false).removeClass("fps-loading");
        },
      });
    },

    handlePrevMonth: function (e) {
      e.preventDefault();

      console.log("[FPS] Calendar: Previous month");

      var currentDate = new Date(this.currentMonth + "-01");
      currentDate.setMonth(currentDate.getMonth() - 1);

      var newMonth =
        currentDate.getFullYear() +
        "-" +
        String(currentDate.getMonth() + 1).padStart(2, "0");
      this.loadCalendarData(newMonth);
    },

    handleNextMonth: function (e) {
      e.preventDefault();

      console.log("[FPS] Calendar: Next month");

      var currentDate = new Date(this.currentMonth + "-01");
      currentDate.setMonth(currentDate.getMonth() + 1);

      var newMonth =
        currentDate.getFullYear() +
        "-" +
        String(currentDate.getMonth() + 1).padStart(2, "0");
      this.loadCalendarData(newMonth);
    },

    handleDayClick: function (e) {
      var date = $(this).data("date");
      console.log("[FPS] Calendar: Day clicked", date);

      // Show day details or allow quick time creation
    },

    handleDayCheckboxChange: function () {
      var checkedCount = $(".fps-day-checkbox:checked").length;
      var daysText =
        checkedCount === 1
          ? wp.i18n.__("day selected", "facebook-post-scheduler")
          : wp.i18n.__("days selected", "facebook-post-scheduler");
      $("#fps-selected-days-count").text(checkedCount + " " + daysText);
    },

    loadCalendarData: function (month) {
      // Use fpsCalendar for current month data, fps_vars for AJAX
      if (!month) {
        month =
          (typeof fpsCalendar !== "undefined" && fpsCalendar.currentMonth) ||
          (typeof fps_vars !== "undefined" && fps_vars.currentMonth);
      }

      console.log("[FPS] Calendar: Loading calendar data for", month);
      console.log(
        "[FPS] Calendar: fps_vars available for loadCalendarData:",
        typeof fps_vars !== "undefined",
      );
      console.log(
        "[FPS] Calendar: fpsCalendar available for loadCalendarData:",
        typeof fpsCalendar !== "undefined",
      );

      var self = this;

      // Use fps_vars for AJAX technical data
      $.ajax({
        url:
          (typeof fps_vars !== "undefined" && fps_vars.ajax_url) ||
          (typeof fpsCalendar !== "undefined" && fpsCalendar.ajaxUrl) ||
          ajaxurl,
        type: "POST",
        data: {
          action: "fps_get_calendar_data",
          month: month,
          nonce:
            (typeof fps_vars !== "undefined" && fps_vars.nonce) ||
            (typeof fpsCalendar !== "undefined" && fpsCalendar.nonce) ||
            "",
        },
        success: function (response) {
          console.log(
            "[FPS] Calendar: Load calendar data success response:",
            response,
          );
          if (response.success) {
            self.renderCalendar(response.data.calendar_data);
            self.currentMonth = month;
          }
        },
        error: function (xhr, status, error) {
          console.error("[FPS] Calendar: Load calendar data error", error);
        },
      });
    },

    loadRecurringTimes: function () {
      console.log("[FPS] Calendar: Loading recurring times");

      // Reload the page to refresh the times list
      setTimeout(function () {
        location.reload();
      }, 1000);
    },

    renderCalendar: function (calendarData) {
      console.log("[FPS] Calendar: Rendering calendar", calendarData);

      // Update month name
      $("#fps-current-month").text(calendarData.month_name);

      // Update calendar grid
      var $grid = $("#fps-calendar-grid");
      $grid.empty();

      calendarData.days.forEach(function (day) {
        var dayClasses =
          "fps-calendar-day min-h-[100px] p-2 border border-gray-100 rounded-lg cursor-pointer transition-colors duration-200";

        if (day.is_today) {
          dayClasses += " bg-blue-50 border-blue-200";
        } else if (day.is_past) {
          dayClasses += " bg-gray-50 text-gray-400 cursor-not-allowed";
        } else {
          dayClasses += " bg-white hover:bg-gray-50";
        }

        var $day = $(
          '<div class="' + dayClasses + '" data-date="' + day.date + '">',
        );

        // Add day number
        var dayNumberClass = day.is_today
          ? "text-blue-600"
          : day.is_past
            ? "text-gray-400"
            : "text-gray-900";
        $day.append(
          '<div class="text-sm font-medium ' +
            dayNumberClass +
            '">' +
            day.day +
            "</div>",
        );

        // Add recurring times
        if (day.recurring_times && day.recurring_times.length > 0) {
          var $recurringContainer = $('<div class="mt-1 space-y-1">');
          day.recurring_times.forEach(function (recurring) {
            var tooltipText =
              wp.i18n.__("Recurring time", "facebook-post-scheduler") +
              ": " +
              recurring.time;
            var $recurring = $(
              '<div class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded truncate" title="' +
                tooltipText +
                '">' +
                recurring.time +
                "</div>",
            );
            $recurringContainer.append($recurring);
          });
          $day.append($recurringContainer);
        }

        // Add scheduled posts
        if (day.scheduled_posts && day.scheduled_posts.length > 0) {
          var $postsContainer = $('<div class="mt-1 space-y-1">');
          day.scheduled_posts.forEach(function (post) {
            var $post = $(
              '<div class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded">' +
                post.time +
                "</div>",
            );
            $postsContainer.append($post);
          });
          $day.append($postsContainer);
        }

        $grid.append($day);
      });
    },

    showNotice: function (message, type) {
      // Remove existing notices
      $(".fps-calendar-notice").remove();

      var noticeClass = "notice-" + type;
      var notice = $(
        '<div class="notice fps-calendar-notice ' +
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

  // Initialize ONLY when document is ready and ONLY on calendar page
  $(document).ready(function () {
    console.log(
      "[FPS] Calendar: Document ready - checking initialization conditions",
    );
    console.log(
      "[FPS] Calendar: fps_vars available:",
      typeof fps_vars !== "undefined",
    );
    console.log(
      "[FPS] Calendar: fpsCalendar available:",
      typeof fpsCalendar !== "undefined",
    );

    // Check if we're on the calendar page specifically
    if (
      (typeof fpsCalendar !== "undefined" && fpsCalendar.currentMonth) ||
      (typeof fps_vars !== "undefined" && fps_vars.currentMonth) ||
      window.location.href.indexOf("fps-calendar-post") !== -1
    ) {
      console.log(
        "[FPS] Calendar: Initializing on calendar page with separated localization objects",
      );
      console.log(
        "[FPS] Calendar: fps_vars data:",
        typeof fps_vars !== "undefined" ? fps_vars : "Not available",
      );
      console.log(
        "[FPS] Calendar: fpsCalendar strings:",
        typeof fpsCalendar !== "undefined" && fpsCalendar.strings
          ? Object.keys(fpsCalendar.strings)
          : "Not available",
      );
      FPSCalendar.init();
    }
  });
})(jQuery);
