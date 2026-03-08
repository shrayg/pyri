// FAB Chat Component Loader
// This file loads the FAB chat component from the partials folder

/**
 * Load FAB Chat Script
 * Loads the fab-chat.js script after verifying DOM elements are ready
 */
function loadFabChatScript() {
  // Verify DOM elements exist
  if (!document.getElementById('fabChatWindow') ||
      !document.getElementById('fabChatToggle') ||
      !document.getElementById('chatModalMessages')) {
    log.info('FAB Chat: DOM elements not ready, waiting...');
    setTimeout(loadFabChatScript, 50);
    return;
  }

  if (typeof PyriAPIClient === 'undefined') {
    const script = document.createElement('script');
    script.src = '/assets/js/pyri-api-client-bundle.js';
    script.onload = function() {
      // Load FAB chat after API client is loaded
      const fabScript = document.createElement('script');
      fabScript.src = '/assets/js/fab-chat.js';
      document.body.appendChild(fabScript);
      log.info('FAB Chat: fab-chat.js loaded after API client');
    };
    document.head.appendChild(script);
  } else {
    // API client already loaded, just load FAB chat
    const fabScript = document.createElement('script');
    fabScript.src = '/assets/js/fab-chat.js';
    document.body.appendChild(fabScript);
    log.info('FAB Chat: fab-chat.js loaded (API client already present)');
  }
}

/**
 * Load FAB Chat Component
 * Fetches the FAB chat component HTML and injects it into the page
 */
async function loadFabChatComponent() {
  try {
    // Fetch the FAB chat component HTML
    const response = await fetch('/partials/fab-chat-component.html', { cache: 'no-cache' });

    if (!response.ok) {
      throw new Error(`Failed to load FAB chat component: ${response.status}`);
    }

    let html = await response.text();

    // Remove the inline script from the HTML since we'll handle it here
    // This is because insertAdjacentHTML doesn't execute inline scripts
    html = html.replace(/<script>[\s\S]*?<\/script>/g, '');

    // Insert the component HTML at the end of the body
    document.body.insertAdjacentHTML('beforeend', html);

    // Wait for next tick to ensure DOM elements are fully rendered
    await new Promise(resolve => setTimeout(resolve, 10));

    log.info('FAB chat component HTML loaded successfully');

    // Now load the fab-chat.js script
    loadFabChatScript();
  } catch (error) {
    log.error('Error loading FAB chat component:', error);
  }
}

// Auto-load the FAB chat component when DOM is ready
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', loadFabChatComponent);
} else {
  // DOM is already ready
  loadFabChatComponent();
}
