// Top Toolbar Functions
// This file contains all top toolbar related functionality

// Bootstrap components initialization
function initializeBootstrapComponents() {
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
          // Default options - can be overridden through data attributes
          trigger: "click", // default trigger
          placement: "top",
          html: true, // enables HTML content
          sanitize: false, // if you need HTML content
        });
      });

      return popoverList;
    } else {
      log.warn("Bootstrap not loaded - popovers cannot be initialized");
      return [];
    }
  }

  // Function to destroy all popovers (useful for cleanup)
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

  // Function to add popover programmatically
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

  // Initialize tooltips as well since they're similar
  function initializeTooltips() {
    if (typeof bootstrap !== "undefined") {
      const tooltipTriggerList = document.querySelectorAll(
        '[data-bs-toggle="tooltip"]'
      );
      const tooltipList = [...tooltipTriggerList].map((tooltipTriggerEl) => {
        return new bootstrap.Tooltip(tooltipTriggerEl);
      });
      return tooltipList;
    }
    return [];
  }

  // Initialize components immediately
  const initializedPopovers = initializePopovers();
  initializeTooltips();

  // Make functions globally available if needed
  window.initializePopovers = initializePopovers;
  window.destroyPopovers = destroyPopovers;
  window.addPopover = addPopover;
  window.initializeTooltips = initializeTooltips;
}

// View toggle functionality for pages with grid/list views
function initializeViewToggle() {
  const gridViewBtn = document.getElementById("grid-view-btn");
  const listViewBtn = document.getElementById("list-view-btn");
  const gridView = document.getElementById("grid-view");
  const listView = document.getElementById("list-view");

  // Only initialize if all required elements exist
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
}

// File upload functionality
function initializeFileUpload() {
  const fileUpload = document.getElementById("file-upload");
  const progressOverlay = document.getElementById("progress-overlay");
  const dragDropZone = document.querySelector(".drag-drop-zone");

  // Skip initialization if no file upload elements exist
  if (!fileUpload && !dragDropZone) {
    return;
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

  if (fileUpload) {
    fileUpload.addEventListener("change", function (e) {
      if (this.files.length) {
        const file = this.files[0];
        if (progressOverlay) {
          handleFileUpload(file);
        } else {
          // Use LibraryManager if available, otherwise show nice upload modal
          if (window.libraryManager) {
            window.libraryManager.handleFileUpload([file]);
          } else {
            // Fallback - just start upload with nice modal
            showUploadModal(file);
          }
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
}

// Fallback function for nice upload modal when LibraryManager is not available
async function showUploadModal(file) {
  // Create upload modal if it doesn't exist
  if (!document.getElementById('uploadProgressModal')) {
    const modalHTML = `
      <div class="modal fade" id="uploadProgressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title">Uploading Book</h5>
            </div>
            <div class="modal-body">
              <div class="mb-3">
                <div class="progress">
                  <div class="progress-bar" role="progressbar" style="width: 0%"></div>
                </div>
              </div>
              <div class="text-center">
                <small class="text-muted" id="uploadProgressText">Preparing upload...</small>
              </div>
            </div>
          </div>
        </div>
      </div>
    `;
    document.body.insertAdjacentHTML('beforeend', modalHTML);
  }

  const modal = new bootstrap.Modal(document.getElementById('uploadProgressModal'));
  modal.show();

  try {
    // Update progress to show processing
    const progressBar = document.querySelector('#uploadProgressModal .progress-bar');
    const progressText = document.getElementById('uploadProgressText');
    
    if (progressText) {
      progressText.textContent = `Uploading ${file.name}...`;
    }

    // Prepare form data
    const formData = new FormData();
    formData.append('book_file', file);
    formData.append('title', file.name.replace(/\.[^/.]+$/, ""));

    // Upload file
    const response = await fetch('/api/library---?action=upload', {
      method: 'POST',
      body: formData
    });

    const data = await response.json();
    
    if (progressBar) {
      progressBar.style.width = '100%';
      progressBar.textContent = '100%';
    }

    if (data.success) {
      if (progressText) {
        progressText.textContent = 'Upload completed successfully!';
      }
      
      // Hide modal after short delay
      setTimeout(() => {
        modal.hide();
        // Reload page or trigger refresh if needed
        if (window.location.pathname.includes('library')) {
          window.location.reload();
        }
      }, 1500);
    } else {
      throw new Error(data.message || 'Upload failed');
    }
  } catch (error) {
    log.error('Upload error:', error);
    const progressText = document.getElementById('uploadProgressText');
    if (progressText) {
      progressText.innerHTML = `<span class="text-danger">Upload failed: ${error.message}</span>`;
    }
    
    // Add close button for error state
    const modalBody = document.querySelector('#uploadProgressModal .modal-body');
    if (modalBody && !modalBody.querySelector('.btn-close-manual')) {
      modalBody.insertAdjacentHTML('beforeend', 
        '<div class="text-center mt-3"><button type="button" class="btn btn-secondary btn-close-manual" data-bs-dismiss="modal">Close</button></div>'
      );
    }
  }
}

// Auto-initialize when DOM is ready
document.addEventListener("DOMContentLoaded", function () {
  // Initialize bootstrap components
  initializeBootstrapComponents();
  
  // Initialize view toggle
  initializeViewToggle();
  
  // Initialize file upload
  initializeFileUpload();
});