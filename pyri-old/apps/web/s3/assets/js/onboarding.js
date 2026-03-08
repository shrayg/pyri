// Onboarding page functionality
let selectedCommonDomains = [];
let selectedOtherDomains = [];
let domainsData = null;

// DOM elements
let commonDomainsGrid = null;
let otherDomainsSelect = null;
let startButton = null;
let loadPreviousContainer = null;
let loadPreviousLink = null;

// Initialize onboarding when DOM is ready
$(document).ready(function() {
    commonDomainsGrid = document.getElementById('commonDomainsGrid');
    otherDomainsSelect = document.getElementById('otherDomainsSelect');
    startButton = document.getElementById('startButton');
    loadPreviousContainer = document.getElementById('loadPreviousContainer');
    loadPreviousLink = document.getElementById('loadPreviousLink');
    
    if (!commonDomainsGrid || !otherDomainsSelect || !startButton) {
        log.error('Required DOM elements not found');
        return;
    }
    
    // Initialize Select2 with tags support
    $('#otherDomainsSelect').select2({
        tags: true,
        tokenSeparators: [','],
        createTag: function(params) {
            const term = $.trim(params.term);
            if (term === '') {
                return null;
            }
            return {
                id: 'custom:' + term,
                text: term,
                newTag: true
            };
        },
        templateResult: function(data) {
            let $result = $('<span></span>');
            $result.text(data.text);
            if (data.newTag) {
                $result.append(' <em>(custom)</em>');
            }
            return $result;
        }
    });
    
    // Load initial data
    loadOnboardingData();
    
    // Set up event listeners
    setupEventListeners();
});

// Set up event listeners
function setupEventListeners() {
    startButton.addEventListener('click', handleStartButton);
    
    // Add event listener for load previous link
    if (loadPreviousLink) {
        loadPreviousLink.addEventListener('click', function(e) {
            e.preventDefault();
            loadPreviousSelections();
        });
    }
}

// Load onboarding data from API
async function loadOnboardingData() {
    try {
        // Use OpenAPI client (handles authentication via JWT interceptor)
        const onboardingApi = new PyriAPIClient.OnboardingApi(PyriAPIClient.ApiClient.instance);
        const result = await onboardingApi.getOnboardingData();

        if (!result.success) {
            throw new Error(result.error || 'Failed to load onboarding data');
        }

        domainsData = result.data;
        
        // Populate the UI with loaded data
        populateDomains(domainsData.default_domains);
        preselectUserDomains(domainsData.user_domains);
        
    } catch (error) {
        log.error('Error loading onboarding data:', error);
        showError('Failed to load onboarding data. Please refresh the page and try again.');
    }
}

// Populate domains - common as tags, others in Select2
function populateDomains(domains) {
    if (!domains || domains.length === 0) {
        commonDomainsGrid.innerHTML = '<p class="text-muted text-center">No domains available</p>';
        return;
    }
    
    const commonDomains = domains.filter(d => d.is_common);
    const otherDomains = domains.filter(d => !d.is_common);
    
    // Display common domains as clickable tags
    commonDomainsGrid.innerHTML = '';
    commonDomains.forEach(domain => {
        const iconClass = domain.domain_icon || 'ti-tag';
        const pill = document.createElement('div');
        pill.className = 'topic-pill';
        pill.dataset.domainId = domain.id;
        pill.dataset.domainName = domain.domain_name;
        pill.dataset.gutenbergTopicIds = JSON.stringify(domain.gutenberg_topic_ids || []);
        pill.innerHTML = `
            <i class="ti ${iconClass} fs-5"></i>
            ${domain.domain_name}
        `;
        
        pill.addEventListener('click', function() {
            toggleCommonDomainSelection(this);
        });
        
        commonDomainsGrid.appendChild(pill);
    });
    
    // Populate Select2 with other domains
    let options = '';
    otherDomains.forEach(domain => {
        options += `<option value="${domain.id}" data-gutenberg-topic-ids='${JSON.stringify(domain.gutenberg_topic_ids || [])}'>${domain.domain_name}</option>`;
    });
    $('#otherDomainsSelect').html(options).trigger('change');
}

// Toggle common domain selection
function toggleCommonDomainSelection(pill) {
    const domainId = parseInt(pill.dataset.domainId);
    const domainName = pill.dataset.domainName;
    const gutenbergTopicIds = JSON.parse(pill.dataset.gutenbergTopicIds || '[]');
    
    if (pill.classList.contains('selected')) {
        // Remove from selection
        pill.classList.remove('selected');
        selectedCommonDomains = selectedCommonDomains.filter(d => d.id !== domainId);
    } else {
        // Add to selection
        pill.classList.add('selected');
        selectedCommonDomains.push({
            id: domainId,
            name: domainName,
            gutenberg_topic_ids: gutenbergTopicIds
        });
    }
}


// Preselect user's existing domains - DISABLED for fresh onboarding experience
function preselectUserDomains(userDomains) {
    // Note: We intentionally don't preselect previous domains to give users a fresh start
    // each time they visit the onboarding page. This ensures they can reconsider their
    // choices rather than being locked into previous selections.
    
    // Optional: Store user's previous selections for potential "Load Previous" functionality
    if (userDomains && userDomains.length > 0) {
        // Store in session for potential future use (e.g., "Load my previous selections" button)
        sessionStorage.setItem('previous_onboarding_selections', JSON.stringify(userDomains));
        
        // Show the "Load Previous" option if they have previous selections
        if (loadPreviousContainer) {
            loadPreviousContainer.style.display = 'block';
        }
    }
    
    // Log for debugging purposes
    log.info('Previous user domains available but not preselected:', userDomains);
}

// Load previous selections when user clicks the link
function loadPreviousSelections() {
    const previousSelectionsStr = sessionStorage.getItem('previous_onboarding_selections');
    if (!previousSelectionsStr) {
        log.info('No previous selections found');
        return;
    }
    
    try {
        const userDomains = JSON.parse(previousSelectionsStr);
        
        // Apply the selections using the original logic
        userDomains.forEach(userDomain => {
            if (userDomain.is_selected) {
                const isCommon = domainsData.default_domains.find(d => d.id === userDomain.default_domain_id && d.is_common);
                
                if (isCommon) {
                    // Select common domain pill
                    const pill = commonDomainsGrid.querySelector(`[data-domain-id="${userDomain.default_domain_id}"]`);
                    if (pill && !pill.classList.contains('selected')) {
                        toggleCommonDomainSelection(pill);
                    }
                } else if (userDomain.default_domain_id) {
                    // Add to Select2 selection
                    const currentVal = $('#otherDomainsSelect').val() || [];
                    if (!currentVal.includes(userDomain.default_domain_id.toString())) {
                        currentVal.push(userDomain.default_domain_id.toString());
                        $('#otherDomainsSelect').val(currentVal).trigger('change');
                    }
                } else {
                    // Custom domain - add to Select2 as custom tag
                    const customValue = 'custom:' + userDomain.domain_name;
                    const currentVal = $('#otherDomainsSelect').val() || [];
                    if (!currentVal.includes(customValue)) {
                        currentVal.push(customValue);
                        $('#otherDomainsSelect').val(currentVal).trigger('change');
                    }
                }
            }
        });
        
        // Hide the load previous link after using it
        if (loadPreviousContainer) {
            loadPreviousContainer.style.display = 'none';
        }
        
        log.info('Previous selections loaded successfully');
        
    } catch (error) {
        log.error('Error loading previous selections:', error);
    }
}


// Handle start button click
async function handleStartButton() {
    // Get currently selected common domains from the UI
    const commonPills = document.querySelectorAll('.topic-pill.selected');
    selectedCommonDomains = Array.from(commonPills).map(pill => {
        return {
            id: parseInt(pill.dataset.domainId),
            name: pill.dataset.domainName,
            gutenberg_topic_ids: JSON.parse(pill.dataset.gutenbergTopicIds || '[]')
        };
    });
    
    // Get selected values from Select2
    const select2Values = $('#otherDomainsSelect').val() || [];
    selectedOtherDomains = select2Values.map(val => {
        if (val.startsWith('custom:')) {
            return {
                id: null,
                name: val.substring(7),
                isCustom: true,
                gutenberg_topic_ids: []
            };
        } else {
            const domainId = parseInt(val);
            const domain = domainsData.default_domains.find(d => d.id === domainId);
            return {
                id: domainId,
                name: domain ? domain.domain_name : val,
                isCustom: false,
                gutenberg_topic_ids: domain ? JSON.parse(domain.gutenberg_topic_ids || '[]') : []
            };
        }
    });
    
    // Combine all selections
    const allSelectedDomains = [
        ...selectedCommonDomains,
        ...selectedOtherDomains
    ];
    
    if (allSelectedDomains.length === 0) {
        alert('Please select at least one area of growth to continue.');
        return;
    }
    
    // Show loading state
    const originalText = startButton.innerHTML;
    startButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Saving...';
    startButton.disabled = true;
    
    try {
        // Use OpenAPI client (handles authentication via JWT interceptor)
        const onboardingApi = new PyriAPIClient.OnboardingApi(PyriAPIClient.ApiClient.instance);
        const result = await onboardingApi.saveOnboardingData({
            intellectual_domains: allSelectedDomains
        });

        if (!result.success) {
            throw new Error(result.error || 'Failed to save onboarding preferences');
        }
        
        // Store selected domains for library page
        sessionStorage.setItem('onboarding_domains', JSON.stringify(allSelectedDomains));
        
        // Navigate to library with Gutenberg search if applicable
        if (result.gutenberg_mappings && result.gutenberg_mappings.length > 0) {
            // Navigate to library page with multiple domain mappings
            const searchParams = new URLSearchParams();
            searchParams.append('tab', 'add-new-item');
            searchParams.append('openGutenberg', 'true');
            
            // Pass all mappings for multi-domain search
            searchParams.append('mappings', JSON.stringify(result.gutenberg_mappings));
            searchParams.append('domains', JSON.stringify(result.selected_domains || []));
            
            // Keep backward compatibility with single search parameter
            if (result.gutenberg_search) {
                searchParams.append('search', result.gutenberg_search);
            }
            
            window.location.href = `/library?${searchParams.toString()}`;
        } else {
            // Navigate to library page with add new item tab active and open Gutenberg modal
            window.location.href = '/library?tab=add-new-item&openGutenberg=true';
        }
        
    } catch (error) {
        log.error('Error saving onboarding preferences:', error);
        showError('Failed to save preferences. Please try again.');
        
        // Restore button state
        startButton.innerHTML = originalText;
        startButton.disabled = false;
    }
}

// Show error message
function showError(message) {
    // Create or update error message element
    let errorElement = document.querySelector('.onboarding-error');
    
    if (!errorElement) {
        errorElement = document.createElement('div');
        errorElement.className = 'alert alert-danger onboarding-error mt-3';
        
        // Insert before the start button
        startButton.parentNode.insertBefore(errorElement, startButton);
    }
    
    errorElement.textContent = message;
    errorElement.style.display = 'block';
    
    // Auto-hide after 5 seconds
    setTimeout(() => {
        if (errorElement) {
            errorElement.style.display = 'none';
        }
    }, 5000);
}

// Hide error message
function hideError() {
    const errorElement = document.querySelector('.onboarding-error');
    if (errorElement) {
        errorElement.style.display = 'none';
    }
}