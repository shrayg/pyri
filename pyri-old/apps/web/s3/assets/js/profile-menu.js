// Profile Menu Functions
// This file contains all profile menu related functionality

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
  if (!container) {
    // No profile menu container on this page, skip loading
    return;
  }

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
    // Check if user is authenticated before attempting to load profile
    const token = localStorage.getItem('pyri_auth_token') || localStorage.getItem('auth_token');
    if (!token) {
      // User is not authenticated, skip loading profile
      return null;
    }
    
    // Ensure the API client has the correct token
    if (PyriAPIClient && PyriAPIClient.ApiClient && PyriAPIClient.ApiClient.instance) {
      PyriAPIClient.ApiClient.instance.authentications.bearerAuth.accessToken = function() {
        return localStorage.getItem('pyri_auth_token') || localStorage.getItem('auth_token');
      };
    }
    
    const userApi = new PyriAPIClient.UserApi(PyriAPIClient.ApiClient.instance);
    const apiResponse = await userApi.getUserProfile();
    
    // Check if the response has data (API response might be direct data or wrapped)
    if (!apiResponse) {
      log.warn("User profile response is null:", apiResponse);
      return null;
    }
    
    const data = apiResponse.data || apiResponse; // Handle both wrapped and direct responses
    if (!data || (!data.name && !data.email && data.profileCompletion === undefined)) {
      log.warn("User profile response missing expected fields:", apiResponse);
      return null;
    }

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

    return data;
  } catch (error) {
    // Check if it's a 401 error (authentication failure)
    if (error.status === 401 || error.message?.includes('401') || error.message?.includes('Unauthorized')) {
      // Silently handle authentication errors - the JWT interceptor will handle redirect
      return null;
    }
    
    // Log other errors for debugging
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

// Logout functionality
async function handleLogout() {
  try {
    
    // Clear all authentication data
    clearAllAuthData();
    
    // Simple redirect to homepage (no Cognito logout)
    window.location.href = '/';
    
  } catch (error) {
    log.error('Logout error:', error);
    
    // Force logout even if there's an error
    clearAllAuthData();
    window.location.href = '/';
  }
}

// Helper function to clear all authentication data
function clearAllAuthData() {
  
  // Clear JWT tokens and user data
  sessionStorage.removeItem('pyri_auth_token');
  sessionStorage.removeItem('pyri_user_id');
  sessionStorage.removeItem('pyri_user_email');
  sessionStorage.removeItem('pyri_redirect_after_login');
  
  // Clear any OIDC client state (Cognito uses this)
  sessionStorage.removeItem('cognito_auth_state');
  
  // Clear any remaining OIDC/Cognito session data
  // The oidc-client-ts library stores data with these prefixes
  Object.keys(sessionStorage).forEach(key => {
    if (key.startsWith('oidc.') || key.startsWith('cognito') || key.includes('auth')) {
      sessionStorage.removeItem(key);
    }
  });
  
  // Clear localStorage (reading positions, preferences, etc.) - optional but thorough
  localStorage.clear();
}

// Auto-initialize when DOM is ready
document.addEventListener("DOMContentLoaded", function () {
  // Initialize profile menu if container exists
  initializeProfileMenu('profile-menu-container');
  
  // Load user profile data on page load
  loadUserProfile();
  
  // Set up logout button event listener when profile menu is loaded
  setTimeout(() => {
    const logoutBtn = document.getElementById('logout-btn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', function(e) {
        e.preventDefault();
        handleLogout();
      });
    }
  }, 500); // Increased delay to ensure profile menu is fully loaded
});