// Mobile expand functionality for book items
function toggleMobileExpand(button) {
  const expandableContent = button
    .closest(".d-md-none")
    .querySelector(".mobile-expandable");
  const icon = button.querySelector("i");

  if (expandableContent.classList.contains("show")) {
    // Collapse
    expandableContent.classList.remove("show");
    icon.classList.remove("bi-chevron-up");
    icon.classList.add("bi-chevron-down");
    button.innerHTML = '<i class="bi bi-chevron-down me-1"></i>More info';
  } else {
    // Expand
    expandableContent.classList.add("show");
    icon.classList.remove("bi-chevron-down");
    icon.classList.add("bi-chevron-up");
    button.innerHTML = '<i class="bi bi-chevron-up me-1"></i>Less info';
  }
}

// Function to load profile menu partial
async function loadProfileMenu() {
  try {
    const response = await fetch("/partials/profile-menu.html");
    const html = await response.text();
    return html;
  } catch (error) {
    log.error("Error loading profile menu:", error);
    return null;
  }
}

// Function to initialize profile menu in container
async function initializeProfileMenu(containerId) {
  const container = document.getElementById(containerId);
  if (!container) return;

  const menuHtml = await loadProfileMenu();
  if (menuHtml) {
    container.innerHTML = menuHtml;
    // Load user profile data after menu is inserted
    loadUserProfile();
  }
}

// Global function to load user profile data
async function loadUserProfile() {
  try {
    const userApi = new PyriAPIClient.UserApi(PyriAPIClient.ApiClient.instance);
    const apiResponse = await userApi.getUserProfile();
    
    // Check if the response has data (API response might be direct data or wrapped)
    if (apiResponse) {
      const data = apiResponse.data || apiResponse; // Handle both wrapped and direct responses
      if (data && (data.name || data.email || data.profileCompletion !== undefined)) {
        updateProfileUI(data);
        return data;
      } else {
        log.warn("User profile response missing expected fields:", apiResponse);
        return null;
      }
    } else {
      log.warn("User profile response is null:", apiResponse);
      return null;
    }
  } catch (error) {
    log.error("Error loading user profile:", {
      message: error.message,
      status: error.status,
      statusText: error.statusText,
      body: error.body,
      error: error
    });
    return null;
  }
}

// Extract profile UI update logic to separate function
function updateProfileUI(data) {

    // Update profile name
    const profileNameElement = document.getElementById("profileName");
    if (profileNameElement && data.name) {
      profileNameElement.textContent = data.name;
    }

    // Update profile email
    const profileEmailElement = document.getElementById("profileEmail");
    if (profileEmailElement && data.email) {
      profileEmailElement.textContent = data.email;
    }

    // Update profile completion
    const profileCompletionElement =
      document.getElementById("profileCompletion");
    if (profileCompletionElement && data.profileCompletion !== undefined) {
      profileCompletionElement.textContent = `${data.profileCompletion}%`;
    }

    // Update profile completion span (alternative element)
    const profileCompletionSpan = document.querySelector(".profileCompletion");
    if (profileCompletionSpan && data.profileCompletion !== undefined) {
      profileCompletionSpan.textContent = `${data.profileCompletion}%`;
    }

    // Update progress bar if exists (only in profile menu context)
    const progressBar = document.querySelector("#profile-menu-container .progress-bar");
    if (progressBar && data.profileCompletion !== undefined) {
      progressBar.style.width = `${data.profileCompletion}%`;
    }

    // Update progress wrapper class
    const progressWrapper = document.querySelector(".profile-image-wrapper");
    if (progressWrapper && data.profileCompletion !== undefined) {
      // Remove existing progress classes
      progressWrapper.classList.remove(
        "progress-0",
        "progress-25",
        "progress-50",
        "progress-75",
        "progress-100"
      );

      // Add new progress class
      if (data.profileCompletion === 0) {
        progressWrapper.classList.add("progress-0");
      } else if (data.profileCompletion <= 25) {
        progressWrapper.classList.add("progress-25");
      } else if (data.profileCompletion <= 50) {
        progressWrapper.classList.add("progress-50");
      } else if (data.profileCompletion <= 75) {
        progressWrapper.classList.add("progress-75");
      } else {
        progressWrapper.classList.add("progress-100");
      }
    }

    // Update user avatar (multiple possible IDs for different pages)
    const avatarSelectors = ["#userAvatar", "#profileImage"];
    const dropdownAvatarSelectors = [
      "#dropdownAvatar",
      "#profileDropdownImage",
    ];

    // Update main avatar
    avatarSelectors.forEach((selector) => {
      const avatarElement = document.querySelector(selector);
      if (avatarElement) {
        if (data.avatar && data.avatar !== null) {
          avatarElement.src = data.avatar;
        } else {
          avatarElement.src = "/assets/images/profile/user.png";
        }
      }
    });

    // Update dropdown avatar
    dropdownAvatarSelectors.forEach((selector) => {
      const avatarElement = document.querySelector(selector);
      if (avatarElement) {
        if (data.avatar && data.avatar !== null) {
          avatarElement.src = data.avatar;
        } else {
          avatarElement.src = "/assets/images/profile/user-gray-bg.png";
        }
      }
    });

    // Update profile names (multiple possible IDs)
    const nameSelectors = ["#userFullName", "#profileName"];
    nameSelectors.forEach((selector) => {
      const nameElement = document.querySelector(selector);
      if (nameElement && data.name) {
        nameElement.textContent = data.name;
      }
    });

    // Update profile emails (multiple possible IDs)
    const emailSelectors = ["#userEmail", "#profileEmail"];
    emailSelectors.forEach((selector) => {
      const emailElement = document.querySelector(selector);
      if (emailElement && data.email) {
        emailElement.textContent = data.email;
      }
    });
}
// Load sidebar navigation
async function loadSidebarNavigation() {
  try {
    const response = await fetch("/partials/sidebar-navigation.html");
    const html = await response.text();
    document.getElementById("sidebar-navigation-container").innerHTML = html;

    // Execute any scripts in the loaded content
    const scripts = document
      .getElementById("sidebar-navigation-container")
      .querySelectorAll("script");
    scripts.forEach((script) => {
      const newScript = document.createElement("script");
      newScript.textContent = script.textContent;
      document.head.appendChild(newScript);
    });
  } catch (error) {
    log.error("Error loading sidebar navigation:", error);
  }
}

document.addEventListener("DOMContentLoaded", function () {
  // Load user profile data on page load
  loadUserProfile();

  // Add CSS for chevron rotation
  const style = document.createElement("style");
  style.textContent = `
        .ti-chevron-down {
            transition: transform 0.3s ease;
        }
        .ti-chevron-down.rotated {
            transform: rotate(180deg);
        }
    `;
  document.head.appendChild(style);

  // ===== POPOVER INITIALIZATION =====
  // Initialize all popovers on the page
  function initializePopovers() {
    // Check if Bootstrap is loaded
    if (typeof bootstrap !== "undefined") {
      // Find all elements with popover
      const popoverTriggerList = document.querySelectorAll(
        '[data-bs-toggle="popover"]'
      );

      // Initialize each popover
      const popoverList = [...popoverTriggerList].map((popoverTriggerEl) => {
        return new bootstrap.Popover(popoverTriggerEl, {
          // Default options - mogu se override-ovati kroz data atribute
          trigger: "click", // default trigger
          placement: "top",
          html: true, // omogućava HTML sadržaj
          sanitize: false, // ako trebaš HTML sadržaj
        });
      });

      log.info(`Initialized ${popoverList.length} popovers`);
      return popoverList;
    } else {
      log.warn("Bootstrap not loaded - popovers cannot be initialized");
      return [];
    }
  }

  // Function to destroy all popovers (korisno za cleanup)
  function destroyPopovers() {
    const popoverTriggerList = document.querySelectorAll(
      '[data-bs-toggle="popover"]'
    );
    popoverTriggerList.forEach((triggerEl) => {
      const popoverInstance = bootstrap.Popover.getInstance(triggerEl);
      if (popoverInstance) {
        popoverInstance.dispose();
      }
    });
  }

  // Function to add popover programatically
  function addPopover(element, options = {}) {
    if (typeof bootstrap !== "undefined") {
      const defaultOptions = {
        trigger: "click",
        placement: "top",
        html: true,
      };

      const finalOptions = { ...defaultOptions, ...options };
      return new bootstrap.Popover(element, finalOptions);
    }
    return null;
  }

  // Initialize popovers immediately
  const initializedPopovers = initializePopovers();

  // Make functions globally available if needed
  window.initializePopovers = initializePopovers;
  window.destroyPopovers = destroyPopovers;
  window.addPopover = addPopover;

  // ===== TOOLTIP INITIALIZATION (bonus) =====
  // Initialize tooltips as well since they're similar
  function initializeTooltips() {
    if (typeof bootstrap !== "undefined") {
      const tooltipTriggerList = document.querySelectorAll(
        '[data-bs-toggle="tooltip"]'
      );
      const tooltipList = [...tooltipTriggerList].map((tooltipTriggerEl) => {
        return new bootstrap.Tooltip(tooltipTriggerEl);
      });
      log.info(`Initialized ${tooltipList.length} tooltips`);
      return tooltipList;
    }
    return [];
  }

  // Initialize tooltips
  initializeTooltips();
  window.initializeTooltips = initializeTooltips;

  // Initialize active sidebar navigation based on current page
  initializeActiveNavigation();

  // Domain chip selection
  const domainChips = document.querySelectorAll(".tag-with-icon");
  domainChips.forEach((chip) => {
    chip.addEventListener("click", function () {
      this.classList.toggle("selected");
    });
  });

  // Dynamic unit updates for goal targets
  const readingGoalType = document.getElementById("readingGoalType");
  const readingGoalPeriod = document.getElementById("readingGoalPeriod");
  const readingTargetUnit = document.querySelector(
    "#readingGoalTarget + .input-group-text"
  );

  function updateReadingUnit() {
    const type = readingGoalType.value;
    const period = readingGoalPeriod.value;
    readingTargetUnit.textContent = `${type} per ${period}`;
  }

  if (readingGoalType && readingGoalPeriod) {
    readingGoalType.addEventListener("change", updateReadingUnit);
    readingGoalPeriod.addEventListener("change", updateReadingUnit);
  }

  const writingGoalType = document.getElementById("writingGoalType");
  const writingGoalPeriod = document.getElementById("writingGoalPeriod");
  const writingTargetUnit = document.querySelector(
    "#writingGoalTarget + .input-group-text"
  );

  function updateWritingUnit() {
    const type = writingGoalType.value;
    const period = writingGoalPeriod.value;
    writingTargetUnit.textContent = `${type} per ${period}`;
  }

  if (writingGoalType && writingGoalPeriod) {
    writingGoalType.addEventListener("change", updateWritingUnit);
    writingGoalPeriod.addEventListener("change", updateWritingUnit);
  }

  // Initialize noUiSlider elements if they exist
  const reflectionFrequencySlider = document.getElementById(
    "reflectionFrequencySlider"
  );
  if (reflectionFrequencySlider) {
    noUiSlider.create(reflectionFrequencySlider, {
      start: 3,
      behaviour: "snap",
      connect: "lower",
      range: {
        min: 1,
        max: 5,
      },
      step: 1,
    });
  }

  const readingPaceSlider = document.getElementById("readingPaceSlider");
  if (readingPaceSlider) {
    noUiSlider.create(readingPaceSlider, {
      start: 3,
      behaviour: "snap",
      connect: "lower",
      range: {
        min: 1,
        max: 5,
      },
      step: 1,
    });
  }

  const complexitySlider = document.getElementById("complexitySlider");
  if (complexitySlider) {
    noUiSlider.create(complexitySlider, {
      start: 3,
      behaviour: "snap",
      connect: "lower",
      range: {
        min: 1,
        max: 5,
      },
      step: 1,
    });
  }

  const interactionSlider = document.getElementById("interactionSlider");
  if (interactionSlider) {
    noUiSlider.create(interactionSlider, {
      start: 3,
      behaviour: "snap",
      connect: "lower",
      range: {
        min: 1,
        max: 5,
      },
      step: 1,
    });
  }

  const feedbackSlider = document.getElementById("feedbackSlider");
  if (feedbackSlider) {
    noUiSlider.create(feedbackSlider, {
      start: 3,
      behaviour: "snap",
      connect: "lower",
      range: {
        min: 1,
        max: 5,
      },
      step: 1,
    });
  }

  // Skip AI companion sliders - they are handled by ai-companion-setup.js
  const formalitySlider = document.getElementById("formalitySlider");
  if (
    formalitySlider &&
    !window.location.pathname.includes("ai-companion-setup")
  ) {
    noUiSlider.create(formalitySlider, {
      start: 3,
      behaviour: "snap",
      connect: "lower",
      range: {
        min: 1,
        max: 5,
      },
      step: 1,
    });
  }

  const proactivitySlider = document.getElementById("proactivitySlider");
  if (
    proactivitySlider &&
    !window.location.pathname.includes("ai-companion-setup")
  ) {
    noUiSlider.create(proactivitySlider, {
      start: 3,
      behaviour: "snap",
      connect: "lower",
      range: {
        min: 1,
        max: 5,
      },
      step: 1,
    });
  }

  const detailSlider = document.getElementById("detailSlider");
  if (
    detailSlider &&
    !window.location.pathname.includes("ai-companion-setup")
  ) {
    noUiSlider.create(detailSlider, {
      start: 3,
      behaviour: "snap",
      connect: "lower",
      range: {
        min: 1,
        max: 5,
      },
      step: 1,
    });
  }

  // Recommendation Tuner sliders for admin-content-management.html
  const newReleaseSlider = document.getElementById("newReleaseSlider");
  if (newReleaseSlider) {
    noUiSlider.create(newReleaseSlider, {
      start: [75],
      connect: true,
      range: {
        min: 0,
        max: 100,
      },
      step: 1,
      format: {
        to: function (value) {
          return Math.round(value);
        },
        from: function (value) {
          return Number(value);
        },
      },
    });
  }
  const topicDiversitySlider = document.getElementById("topicDiversitySlider");
  if (topicDiversitySlider) {
    noUiSlider.create(topicDiversitySlider, {
      start: [50],
      connect: true,
      range: {
        min: 0,
        max: 100,
      },
      step: 1,
      format: {
        to: function (value) {
          return Math.round(value);
        },
        from: function (value) {
          return Number(value);
        },
      },
    });
  }
  const userHistorySlider = document.getElementById("userHistorySlider");
  if (userHistorySlider) {
    noUiSlider.create(userHistorySlider, {
      start: [65],
      connect: true,
      range: {
        min: 0,
        max: 100,
      },
      step: 1,
      format: {
        to: function (value) {
          return Math.round(value);
        },
        from: function (value) {
          return Number(value);
        },
      },
    });
  }

  // LIBRARY PAGE FUNCTIONALITY
  // Sidebar elements
  const sidebar = document.getElementById("left-sidebar");
  const mainContent = document.querySelector(".main-content-with-sidebar");
  const headerSidebarToggle = document.getElementById("headerSidebarToggle");
  const sidebarCloseBtn = document.getElementById("sidebarCloseBtn");
  const sidebarOverlay = document.getElementById("sidebarOverlay");

  // Sidebar toggle functionality
  function toggleSidebar() {
    const isCollapsed = sidebar.classList.contains("collapsed");

    if (isCollapsed) {
      sidebar.classList.remove("collapsed");
      if (window.innerWidth <= 991.98) {
        sidebar.classList.add("show");
        if (sidebarOverlay) sidebarOverlay.classList.add("show");
        document.body.classList.add("sidebar-open");
      } else {
        mainContent.classList.remove("expanded");
      }
    } else {
      sidebar.classList.add("collapsed");
      sidebar.classList.remove("show");
      if (sidebarOverlay) sidebarOverlay.classList.remove("show");
      if (window.innerWidth <= 991.98) {
        document.body.classList.remove("sidebar-open");
      } else {
        mainContent.classList.add("expanded");
      }
    }
  }

  // Close sidebar function
  function closeSidebar() {
    if (sidebar) {
      sidebar.classList.add("collapsed");
      sidebar.classList.remove("show");
    }
    if (sidebarOverlay) sidebarOverlay.classList.remove("show");
    document.body.classList.remove("sidebar-open");
    if (window.innerWidth > 991.98 && mainContent) {
      mainContent.classList.add("expanded");
    }
  }

  // Add event listeners for sidebar
  if (headerSidebarToggle) {
    headerSidebarToggle.addEventListener("click", toggleSidebar);
  }

  if (sidebarCloseBtn) {
    sidebarCloseBtn.addEventListener("click", closeSidebar);
  }

  // Close sidebar when clicking on overlay
  if (sidebarOverlay) {
    sidebarOverlay.addEventListener("click", closeSidebar);
  }

  // Enhanced dropdown functionality with parent activation
  function setupDropdown(parentLink) {
    if (!parentLink) return;

    const submenu = parentLink.nextElementSibling;
    const toggle = parentLink.querySelector(".ti-chevron-down");

    if (submenu && toggle) {
      parentLink.addEventListener("click", function (e) {
        e.preventDefault();
        const isOpen = submenu.classList.contains("show");

        // Toggle submenu
        submenu.classList.toggle("show");

        // Toggle chevron rotation
        if (isOpen) {
          toggle.classList.remove("rotated");
        } else {
          toggle.classList.add("rotated");
        }
      });
    }
  }

  // Setup all parent dropdown links
  const dropdownLinks = document.querySelectorAll("[data-submenu]");
  dropdownLinks.forEach(setupDropdown);

  // Handle responsive behavior
  function handleResponsiveView() {
    if (sidebar && mainContent) {
      if (window.innerWidth <= 991.98) {
        // Mobile/Tablet view
        sidebar.classList.add("collapsed");
        sidebar.classList.remove("show");
        if (sidebarOverlay) sidebarOverlay.classList.remove("show");
        mainContent.classList.add("expanded");
        document.body.classList.remove("sidebar-open");
      } else {
        // Desktop view
        const wasCollapsed = sidebar.classList.contains("collapsed");
        if (sidebarOverlay) sidebarOverlay.classList.remove("show");

        if (wasCollapsed) {
          sidebar.classList.remove("collapsed");
          mainContent.classList.remove("expanded");
        } else {
          sidebar.classList.remove("show");
          mainContent.classList.remove("expanded");
        }

        document.body.classList.remove("sidebar-open");
      }
    }
  }

  // Close sidebar when clicking outside on mobile
  document.addEventListener("click", function (e) {
    if (
      sidebar &&
      headerSidebarToggle &&
      window.innerWidth <= 991.98 &&
      sidebar.classList.contains("show") &&
      !sidebar.contains(e.target) &&
      !headerSidebarToggle.contains(e.target) &&
      !(sidebarOverlay && sidebarOverlay.contains(e.target))
    ) {
      closeSidebar();
    }
  });

  // View toggle functionality
  const gridViewBtn = document.getElementById("grid-view-btn");
  const listViewBtn = document.getElementById("list-view-btn");
  const gridView = document.getElementById("grid-view");
  const listView = document.getElementById("list-view");

  if (gridViewBtn && listViewBtn && gridView && listView) {
    gridViewBtn.addEventListener("click", function () {
      gridView.classList.remove("d-none");
      listView.classList.add("d-none");
      gridViewBtn.classList.add("btn-primary", "btn-pyri");
      gridViewBtn.classList.remove("btn-outline-secondary");
      listViewBtn.classList.add("btn-outline-secondary");
      listViewBtn.classList.remove("btn-primary", "btn-pyri");
    });

    listViewBtn.addEventListener("click", function () {
      listView.classList.remove("d-none");
      gridView.classList.add("d-none");
      listViewBtn.classList.add("btn-primary", "btn-pyri");
      listViewBtn.classList.remove("btn-outline-secondary");
      gridViewBtn.classList.add("btn-outline-secondary");
      gridViewBtn.classList.remove("btn-primary", "btn-pyri");
    });
  }

  // File upload functionality
  const fileUpload = document.getElementById("file-upload");
  const progressOverlay = document.getElementById("progress-overlay");
  const dragDropZone = document.querySelector(".drag-drop-zone");

  if (fileUpload) {
    fileUpload.addEventListener("change", function (e) {
      if (this.files.length) {
        const file = this.files[0];
        if (progressOverlay) {
          handleFileUpload(file);
        } else {
          alert(`File "${file.name}" selected for upload!`);
        }
      }
    });
  }

  if (dragDropZone) {
    // Prevent default drag behaviors
    ["dragenter", "dragover", "dragleave", "drop"].forEach((eventName) => {
      dragDropZone.addEventListener(
        eventName,
        (e) => {
          e.preventDefault();
          e.stopPropagation();
        },
        false
      );
    });

    // Handle drag highlight
    ["dragenter", "dragover"].forEach((eventName) => {
      dragDropZone.addEventListener(
        eventName,
        () => dragDropZone.classList.add("active"),
        false
      );
    });

    ["dragleave", "drop"].forEach((eventName) => {
      dragDropZone.addEventListener(
        eventName,
        () => dragDropZone.classList.remove("active"),
        false
      );
    });

    // Handle file drop
    dragDropZone.addEventListener(
      "drop",
      (e) => {
        const files = e.dataTransfer.files;
        if (files.length) handleFileUpload(files[0]);
      },
      false
    );
  }

  function handleFileUpload(file) {
    if (progressOverlay) {
      progressOverlay.classList.remove("d-none");
      const progressText = document.getElementById("progress-text");
      let progress = 0;

      const interval = setInterval(() => {
        progress += 5;
        const progressBar = document.querySelector(
          "#progress-overlay .progress-bar"
        );
        if (progress <= 100 && progressBar) {
          progressBar.style.width = `${progress}%`;
          if (progressText) {
            progressText.textContent = `Uploading "${file.name}" (${progress}%)`;
          }
        } else {
          clearInterval(interval);
          setTimeout(() => {
            progressOverlay.classList.add("d-none");
            alert("File uploaded successfully!");
          }, 500);
        }
      }, 100);
    }
  }

  // Interaction Style Preview Update
  const interactionStyle = document.getElementById("interaction-style");
  const previewText = document.querySelector(".bg-blue-50 p.italic");

  const previewExamples = {
    friendly:
      '"I noticed you\'ve been reading about this topic for a while! Here are a few interesting points I thought you might like. Want to dive deeper into any of these?"',
    formal:
      '"The following key points emerge from this section: First, the historical context establishes the foundation. Second, the theoretical framework provides structure. Would you like me to elaborate on either aspect?"',
    analytical:
      '"I\'ve analyzed the key themes in this section. The author establishes three main arguments supported by empirical evidence. Would you like me to elaborate on the statistical significance of their findings?"',
    coaching:
      "\"Great progress with this challenging material! I've noticed you're connecting ideas from earlier chapters - that's excellent critical thinking. What's one insight you'd like to explore further?\"",
  };

  if (interactionStyle && previewText) {
    interactionStyle.addEventListener("change", function () {
      previewText.textContent = previewExamples[this.value];
    });
  }

  // Proactivity Level Selection
  const proactivityOptions = document.querySelectorAll(
    'input[name="proactivity-level"]'
  );

  proactivityOptions.forEach((option) => {
    option.addEventListener("change", function () {
      // Remove highlight from all options
      document
        .querySelectorAll('input[name="proactivity-level"]')
        .forEach((opt) => {
          opt
            .closest(".relative.flex")
            .classList.remove("bg-blue-50", "bg-blue-100");
          opt.closest(".relative.flex").classList.add("hover:bg-gray-50");
        });

      // Add highlight to selected option
      this.closest(".relative.flex").classList.add("bg-blue-50");
      this.closest(".relative.flex").classList.remove("hover:bg-gray-50");
      this.closest(".relative.flex").classList.add("hover:bg-blue-100");
    });
  });

  // Window resize handler
  window.addEventListener("resize", handleResponsiveView);

  // Initial setup
  handleResponsiveView();
});

// Function to initialize active navigation states
function initializeActiveNavigation() {
  const currentPage = window.location.pathname.split("/").pop();

  // Clear all active states first
  document.querySelectorAll(".sidebar-link").forEach((link) => {
    link.classList.remove("active");
  });

  // Find and activate current page link
  const currentLink = document.querySelector(
    `.sidebar-link[href*="${currentPage}"]`
  );
  if (currentLink) {
    currentLink.classList.add("active");

    // Check if this link is inside a submenu
    const parentSubmenu = currentLink.closest(".sidebar-submenu");
    if (parentSubmenu) {
      // Find the parent link that controls this submenu
      const submenuId = parentSubmenu.id;
      const parentLink = document.querySelector(
        `[data-submenu="${submenuId}"]`
      );

      if (parentLink) {
        // Activate parent link
        parentLink.classList.add("active");

        // Show submenu
        parentSubmenu.classList.add("show");

        // Rotate chevron if exists
        const chevron = parentLink.querySelector(".ti-chevron-down");
        if (chevron) {
          chevron.classList.add("rotated");
        }
      }
    }
  }
}

// Analytics Goals Page
const comprehensionSlider = document.getElementById("comprehension-level");
if (comprehensionSlider && typeof noUiSlider !== "undefined") {
  noUiSlider.create(comprehensionSlider, {
    start: [3],
    connect: true,
    range: {
      min: 1,
      max: 5,
    },
    format: {
      to: function (value) {
        return Math.round(value);
      },
      from: function (value) {
        return Number(value);
      },
    },
  });
}

// === Landing Page: Early Access Form Handler ===
function initializeEarlyAccessForms() {
  const forms = document.querySelectorAll("#emailForm");

  forms.forEach((form) => {
    form.addEventListener("submit", async function (e) {
      e.preventDefault();

      const emailInput = form.querySelector(".email-input");
      const submitButton = form.querySelector(".btn-get-access");
      const honeypotField = form.querySelector('input[name="website"]');
      const email = emailInput.value.trim();

      if (!email) {
        showMessage("Please enter your email address", "error");
        return;
      }

      if (!isValidEmail(email)) {
        showMessage("Please enter a valid email address", "error");
        return;
      }

      // Show loading state
      setFormLoadingState(form, true);

      // Prepare request data with honeypot field
      const requestData = { 
        email: email 
      };
      
      // Include honeypot value if field exists (bots will fill this)
      if (honeypotField) {
        requestData._hp = honeypotField.value;
      }

      try {
        const response = await fetch("/api/index---early-access", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
          },
          body: JSON.stringify(requestData),
        });

        const data = await response.json();

        if (data.success) {
          showSuccessPopup(data.message);
          form.reset();
        } else {
          showMessage(data.message, "error");
        }
      } catch (error) {
        log.error("Error submitting form:", error);
        showMessage("An error occurred. Please try again later.", "error");
      } finally {
        setFormLoadingState(form, false);
      }
    });
  });
}

function setFormLoadingState(form, isLoading) {
  const emailInput = form.querySelector(".email-input");
  const submitButton = form.querySelector(".btn-get-access");

  if (isLoading) {
    emailInput.disabled = true;
    submitButton.disabled = true;
    submitButton.innerHTML =
      '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Loading...';
    form.style.opacity = "0.7";
  } else {
    emailInput.disabled = false;
    submitButton.disabled = false;
    submitButton.innerHTML = "Get Early Access";
    form.style.opacity = "1";
  }
}

function showSuccessPopup(message) {
  // Create modal HTML
  const modalHTML = `
        <div class="modal fade" id="successModal" tabindex="-1" aria-labelledby="successModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header border-0">
                        <h5 class="modal-title text-success" id="successModalLabel">
                            <i class="bi bi-check-circle-fill me-2"></i>Success!
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center">
                        <p class="mb-0">${message}</p>
                    </div>
                    <div class="modal-footer border-0 justify-content-center">
                        <button type="button" class="btn btn-primary btn-pyri" data-bs-dismiss="modal">Great!</button>
                    </div>
                </div>
            </div>
        </div>
    `;

  // Remove existing modal if any
  const existingModal = document.getElementById("successModal");
  if (existingModal) {
    existingModal.remove();
  }

  // Add modal to body
  document.body.insertAdjacentHTML("beforeend", modalHTML);

  // Show modal
  const modal = new bootstrap.Modal(document.getElementById("successModal"));
  modal.show();

  // Clean up modal after it's hidden
  document
    .getElementById("successModal")
    .addEventListener("hidden.bs.modal", function () {
      this.remove();
    });
}

function showMessage(message, type = "info") {
  // Create alert element
  const alertClass = type === "error" ? "alert-danger" : "alert-info";
  const iconClass =
    type === "error" ? "bi-exclamation-triangle-fill" : "bi-info-circle-fill";

  const alertHTML = `
        <div class="alert ${alertClass} alert-dismissible fade show position-fixed" style="top: 20px; right: 20px; z-index: 9999; min-width: 300px;" role="alert">
            <i class="bi ${iconClass} me-2"></i>${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    `;

  document.body.insertAdjacentHTML("beforeend", alertHTML);

  // Auto-remove after 5 seconds
  setTimeout(() => {
    const alerts = document.querySelectorAll(".alert");
    alerts.forEach((alert) => {
      if (alert.textContent.includes(message)) {
        alert.remove();
      }
    });
  }, 5000);
}

function isValidEmail(email) {
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  return emailRegex.test(email);
}

// Reading Carousel Manager - REMOVED
// This class was causing conflicts with the home page button handler.
// Reading carousel functionality is now handled directly in home-app-user.html

// === COGNITO AUTHENTICATION HANDLERS ===

/**
 * Handle sign-in button click
 */
async function handleSignIn(event) {
  event.preventDefault();
  
  try {
    // Check if cognitoAuth is available and initialized
    if (window.cognitoAuth && window.cognitoAuth.isInitialized) {
      await window.cognitoAuth.signIn();
    } else {
      log.error('Cognito authentication not initialized');
      showMessage('Authentication system not available. Please try again later.', 'error');
    }
  } catch (error) {
    log.error('Sign-in error:', error);
    showMessage('Failed to sign in. Please try again.', 'error');
  }
}

/**
 * Handle sign-out button click
 */
async function handleSignOut(event) {
  event.preventDefault();
  
  try {
    if (window.cognitoAuth) {
      await window.cognitoAuth.signOut();
    } else {
      // Fallback - redirect to logout
      window.location.href = '/';
    }
  } catch (error) {
    log.error('Sign-out error:', error);
    showMessage('Failed to sign out. Please try again.', 'error');
  }
}

/**
 * Initialize authentication state on page load
 */
async function initializeAuthState() {
  try {
    if (window.cognitoAuth) {
      const isAuthenticated = await window.cognitoAuth.isAuthenticated();
      const user = await window.cognitoAuth.getUser();
      
      if (isAuthenticated && user) {
        log.info('User is authenticated:', user.profile);
        // User is already signed in - could update UI here
        updateAuthenticatedUI(user);
      } else {
        log.info('User is not authenticated');
        updateUnauthenticatedUI();
      }
    } else {
      // If cognitoAuth is not available, default to unauthenticated UI
      log.info('Cognito auth not available, showing unauthenticated UI');
      updateUnauthenticatedUI();
    }
  } catch (error) {
    log.error('Error checking authentication state:', error);
    // On error, default to unauthenticated UI to ensure sign-in buttons are visible
    log.info('Defaulting to unauthenticated UI after auth check error');
    updateUnauthenticatedUI();
  }
}

/**
 * Update UI for authenticated user
 */
function updateAuthenticatedUI(user) {
  // Hide sign-in buttons
  const signInButtons = document.querySelectorAll('.signin-btn');
  signInButtons.forEach(btn => {
    btn.style.display = 'none';
  });
  
  // Could add user profile display here in the future
  log.info('UI updated for authenticated user:', user.profile.email);
}

/**
 * Update UI for unauthenticated user
 */
function updateUnauthenticatedUI() {
  // Show sign-in buttons
  const signInButtons = document.querySelectorAll('.signin-btn');
  signInButtons.forEach(btn => {
    btn.style.display = 'inline-block';
  });
}

// Make functions globally available
window.handleSignIn = handleSignIn;
window.handleSignOut = handleSignOut;

// Initialize authentication and forms
document.addEventListener("DOMContentLoaded", function () {
  initializeEarlyAccessForms();
  
  // Initialize authentication state after page load
  setTimeout(initializeAuthState, 100);
  
  // Redirect when signed in is disabled so the main/landing page is always visible.
  // To re-enable: call checkAuthAndRedirectOnIndex() when path is / or /index
  // if (window.location.pathname === '/' || window.location.pathname === '/index' || window.location.pathname === '/index.html') {
  //   checkAuthAndRedirectOnIndex();
  //   setTimeout(checkAuthAndRedirectOnIndex, 500);
  // }
});

/**
 * Check if user is authenticated on index page and redirect accordingly
 */
async function checkAuthAndRedirectOnIndex() {
  try {
    // Check if user has a JWT token in localStorage
    const authToken = localStorage.getItem('pyri_auth_token');
    
    if (authToken) {
      log.info('User is authenticated, redirecting from index page...');
      
      // Wait for API client to be available
      if (!window.PyriAPIClient) {
        log.info('Waiting for API client to load...');
        setTimeout(checkAuthAndRedirectOnIndex, 100);
        return;
      }
      
      // Configure the API client with the JWT token
      window.PyriAPIClient.ApiClient.instance.authentications['bearerAuth'].accessToken = authToken;
      
      try {
        // Call the user onboarding status API to determine proper redirect using OpenAPI client
        const userApi = new window.PyriAPIClient.UserApi(window.PyriAPIClient.ApiClient.instance);
        const result = await userApi.userOnboardingStatusGet();
        
        if (result.success) {
          const redirectTo = result.data.redirect_to;
          log.info('User onboarding status retrieved for redirect:', {
            isNewUser: result.data.is_new_user,
            redirectTo: redirectTo,
            hasCompletedOnboarding: result.data.user_status.has_completed_onboarding,
            hasActivity: result.data.user_status.has_activity
          });
          
          // Redirect based on onboarding status API response
          window.location.href = `/${redirectTo}`;
        } else {
          throw new Error(result.error || 'Failed to get onboarding status');
        }
      } catch (apiError) {
        log.info('Failed to get onboarding status, using fallback redirect:', apiError);
        
        // Fallback: if we can't determine user status, redirect to home-app-user
        // This matches the auth-callback behavior
        window.location.href = '/home-app-user';
      }
    }
  } catch (error) {
    log.error('Error checking authentication on index page:', error);
    // Don't redirect on error, let user stay on landing page
  }
}
