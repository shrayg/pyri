// Sidebar Navigation Functions
// This file contains all sidebar-related functionality

// Load sidebar navigation from partial
async function loadSidebarNavigation() {
  try {
    const container = document.getElementById("sidebar-navigation-container");
    if (!container) {
      // No sidebar container on this page, skip loading
      return;
    }

    // Decide which partial to load: admin vs default
    const path = window.location.pathname;
    const isAdminPage = /\/admin-/.test(path);
    const adminPartial = "/partials/admin-navigation.html";
    const defaultPartial = "/partials/sidebar-navigation.html";

    let html;
    if (isAdminPage) {
      try {
        const resAdmin = await fetch(adminPartial, { cache: 'no-cache' });
        if (resAdmin.ok) {
          html = await resAdmin.text();
        }
      } catch (e) {
        // ignore and fallback
      }
    }

    if (!html) {
      const resDefault = await fetch(defaultPartial, { cache: 'no-cache' });
      html = await resDefault.text();
    }

    container.innerHTML = html;

    // Execute any scripts in the loaded content
    const scripts = container.querySelectorAll("script");
    scripts.forEach((script) => {
      const newScript = document.createElement("script");
      newScript.textContent = script.textContent;
      document.head.appendChild(newScript);
    });
  } catch (error) {
    log.error("Error loading sidebar navigation:", error);
  }
}

// Function to initialize active navigation states
function initializeActiveNavigation() {
  const currentPage = window.location.pathname.split("/").pop();

  // Clear all active states first
  document.querySelectorAll(".sidebar-link").forEach((link) => {
    link.classList.remove("active");
  });

  // Handle page groups (for pages that should activate a group but aren't exact matches)
  const pageGroupMappings = {
    'home-new-user': 'home-app-user',
    'research-dashboard': 'write',
    'writing-workspace': 'write'
  };

  let targetPage = currentPage;
  
  // Check if current page has a mapping
  if (pageGroupMappings[currentPage]) {
    targetPage = pageGroupMappings[currentPage];
  }

  // Find and activate current page link
  const currentLink = document.querySelector(
    `.sidebar-link[href*="${targetPage}"]`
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

  // If we still haven't found a match, try looking for data-page-group attribute
  if (!currentLink && pageGroupMappings[currentPage]) {
    const mappedPage = pageGroupMappings[currentPage];
    const groupLink = document.querySelector(`[data-page-group="${mappedPage}"]`);
    if (groupLink) {
      groupLink.classList.add('active');
      const submenuId = groupLink.getAttribute('data-submenu');
      if (submenuId) {
        const submenu = document.getElementById(submenuId);
        if (submenu) {
          submenu.classList.add('show');
        }
      }
    }
  }
}

// Sidebar toggle functionality
function toggleSidebar() {
  const sidebar = document.getElementById("left-sidebar");
  const mainContent = document.querySelector(".main-content-with-sidebar");
  const sidebarOverlay = document.getElementById("sidebarOverlay");
  
  if (!sidebar || !mainContent) return;
  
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
  const sidebar = document.getElementById("left-sidebar");
  const mainContent = document.querySelector(".main-content-with-sidebar");
  const sidebarOverlay = document.getElementById("sidebarOverlay");
  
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

// Handle responsive behavior
function handleResponsiveView() {
  const sidebar = document.getElementById("left-sidebar");
  const mainContent = document.querySelector(".main-content-with-sidebar");
  const sidebarOverlay = document.getElementById("sidebarOverlay");
  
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

// Initialize sidebar functionality
function initializeSidebar() {
  // Sidebar elements
  const sidebar = document.getElementById("left-sidebar");
  const headerSidebarToggle = document.getElementById("headerSidebarToggle");
  const sidebarCloseBtn = document.getElementById("sidebarCloseBtn");
  const sidebarOverlay = document.getElementById("sidebarOverlay");
  
  // If no sidebar elements exist, skip initialization
  if (!sidebar && !headerSidebarToggle && !sidebarCloseBtn && !sidebarOverlay) {
    return;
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

  // Setup all parent dropdown links
  const dropdownLinks = document.querySelectorAll("[data-submenu]");
  dropdownLinks.forEach(setupDropdown);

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

  // Window resize handler
  window.addEventListener("resize", handleResponsiveView);

  // Initial setup
  handleResponsiveView();
}

// Auto-initialize when DOM is ready
document.addEventListener("DOMContentLoaded", async function() {
  // Load sidebar navigation first and wait for it to complete
  await loadSidebarNavigation();
  
  // Initialize active navigation after sidebar is loaded
  initializeActiveNavigation();
  
  // Initialize sidebar functionality
  initializeSidebar();
});