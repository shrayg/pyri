/**
 * Personal Goal Setup JavaScript
 * Handles form interactions, API calls, and dynamic updates
 */

let formData = {
    goal_types: { reading: [], writing: [] },
    periods: [],
    default_domains: [],
    user_domains: []
};

let readingPaceSlider, reflectionFrequencySlider;

// Initialize the page when DOM is loaded
document.addEventListener('DOMContentLoaded', async function() {
    try {
        // Load user info (non-critical, don't fail if this fails)
        loadUserProfile().catch(error => {
            log.warn('User profile could not be loaded:', error);
        });
        
        // Load form data (critical - must succeed)
        await loadFormData();
        
        // Initialize sliders
        try {
            initializeSliders();
            log.info('Sliders initialized');
        } catch (e) {
            log.error('Error initializing sliders:', e);
        }
        
        // Setup event listeners
        try {
            setupEventListeners();
            log.info('Event listeners setup');
        } catch (e) {
            log.error('Error setting up event listeners:', e);
        }
        
        // Load existing goals after everything is initialized
        try {
            loadExistingGoals();
            log.info('Existing goals loaded');
        } catch (e) {
            log.error('Error loading existing goals:', e);
        }
        
    } catch (error) {
        log.error('Initialization error:', error);
        showError('Failed to load page data. Please refresh and try again.');
    }
});

/**
 * Load user information for the welcome section
 */
async function loadUserInfo() {
    try {
        const response = await fetch('/api/_user-profile');
        const data = await response.json();
        
        if (data.name) {
            const welcomeMsg = document.getElementById('welcomeMessage');
            const firstName = data.name.split(' ')[0];
            if (firstName) {
                welcomeMsg.textContent = `Welcome to Pyri, ${firstName}!`;
            }
            
            // Set avatar - use provided avatar or fall back to default
            const avatarElement = document.getElementById('userAvatar');
            if (data.avatar && data.avatar !== null) {
                avatarElement.src = data.avatar;
            } else {
                // Use the same default as in other pages
                avatarElement.src = '/assets/images/profile/user.png';
            }
        }
    } catch (error) {
        log.error('Error loading user info:', error);
        // Don't show error for this as it's not critical
    }
}

/**
 * Load form data from API
 */
async function loadFormData() {
    try {
        log.info('Loading form data from API...');
        const response = await fetch('/api/personal-goal-setup---?action=load');
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const data = await response.json();
        log.info('Form data received:', data);
        
        if (!data.success) {
            throw new Error(data.message || 'Failed to load form data');
        }
        
        formData = data.data;
        
        // Populate form elements
        try {
            populateGoalTypes();
            log.info('Goal types populated');
        } catch (e) {
            log.error('Error populating goal types:', e);
        }
        
        try {
            populatePeriods();
            log.info('Periods populated');
        } catch (e) {
            log.error('Error populating periods:', e);
        }
        
        try {
            populateIntellectualDomains();
            log.info('Intellectual domains populated');
        } catch (e) {
            log.error('Error populating intellectual domains:', e);
        }
        
        // Note: loadExistingGoals() is called after sliders are initialized
        
        log.info('Form data loaded and populated successfully');
        
    } catch (error) {
        log.error('Error loading form data:', error);
        throw error;
    }
}

/**
 * Populate goal type dropdowns
 */
function populateGoalTypes() {
    const readingSelect = document.getElementById('readingGoalType');
    const writingSelect = document.getElementById('writingGoalType');
    
    // Clear existing options (except placeholder)
    readingSelect.innerHTML = '<option value="">Select a goal type...</option>';
    writingSelect.innerHTML = '<option value="">Select a goal type...</option>';
    
    // Populate reading goals
    formData.goal_types.reading.forEach(type => {
        const option = document.createElement('option');
        option.value = type.id;
        option.textContent = type.type_name;
        option.dataset.key = type.type_key;
        readingSelect.appendChild(option);
    });
    
    // Populate writing goals
    formData.goal_types.writing.forEach(type => {
        const option = document.createElement('option');
        option.value = type.id;
        option.textContent = type.type_name;
        option.dataset.key = type.type_key;
        writingSelect.appendChild(option);
    });
}

/**
 * Populate period dropdowns
 */
function populatePeriods() {
    const readingPeriodSelect = document.getElementById('readingGoalPeriod');
    const writingPeriodSelect = document.getElementById('writingGoalPeriod');
    
    // Clear existing options
    readingPeriodSelect.innerHTML = '<option value="">Select period...</option>';
    writingPeriodSelect.innerHTML = '<option value="">Select period...</option>';
    
    formData.periods.forEach(period => {
        // Reading period option
        const readingOption = document.createElement('option');
        readingOption.value = period.id;
        readingOption.textContent = period.period_name;
        readingOption.dataset.key = period.period_key;
        readingPeriodSelect.appendChild(readingOption);
        
        // Writing period option
        const writingOption = document.createElement('option');
        writingOption.value = period.id;
        writingOption.textContent = period.period_name;
        writingOption.dataset.key = period.period_key;
        writingPeriodSelect.appendChild(writingOption);
    });
}

/**
 * Populate intellectual domains
 */
function populateIntellectualDomains() {
    const container = document.getElementById('intellectualDomains');
    container.innerHTML = '';
    
    const selectedDomains = new Set();
    const addedDomains = new Set(); // Track which domains we've already added
    
    // Build set of selected domains from user preferences
    formData.user_domains.forEach(domain => {
        if (domain.is_selected) {
            selectedDomains.add(domain.domain_name);
        }
    });
    
    // Add default domains first
    formData.default_domains.forEach(domain => {
        const isSelected = selectedDomains.has(domain.domain_name);
        const tag = createDomainTag(domain.domain_name, domain.domain_icon, true, isSelected);
        container.appendChild(tag);
        addedDomains.add(domain.domain_name);
    });
    
    // Add custom domains that aren't already added (avoid duplicates)
    formData.user_domains.forEach(domain => {
        if (!domain.is_default && domain.is_selected && !addedDomains.has(domain.domain_name)) {
            const tag = createDomainTag(domain.domain_name, 'ti-tag', false, true);
            container.appendChild(tag);
            addedDomains.add(domain.domain_name);
        }
    });
}

/**
 * Create a domain tag element
 */
function createDomainTag(name, icon, isDefault, isSelected) {
    const tag = document.createElement('div');
    tag.className = `tag-with-icon ${isSelected ? 'selected' : ''}`;
    tag.dataset.domain = name.toLowerCase().replace(/\s+/g, '-');
    tag.dataset.isDefault = isDefault;
    
    // Handle different icon types - emoji vs tabler icons
    let iconHtml = '';
    if (icon && icon.length <= 3) {
        // Likely an emoji, display directly
        iconHtml = `<span class="me-2">${icon}</span>`;
    } else if (icon && icon.startsWith('ti-')) {
        // Tabler icon class
        iconHtml = `<i class="ti ${icon} me-2"></i>`;
    } else {
        // Default icon for unknown cases
        iconHtml = '<i class="ti ti-tag me-2"></i>';
    }
    
    tag.innerHTML = `
        ${iconHtml}${name}
        ${!isDefault ? '<i class="ti ti-x ms-2 remove-domain" title="Remove custom domain"></i>' : ''}
    `;
    
    // Add click handler for selection
    tag.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-domain')) {
            e.stopPropagation();
            removeCustomDomain(tag);
        } else {
            toggleDomainSelection(tag);
        }
    });
    
    return tag;
}

/**
 * Toggle domain selection
 */
function toggleDomainSelection(tag) {
    tag.classList.toggle('selected');
}

/**
 * Remove custom domain
 */
function removeCustomDomain(tag) {
    // Create a styled confirmation modal based on design template
    const modalId = 'confirmRemoveDomain';
    const domainName = tag.textContent.trim().replace('×', '').trim();
    
    // Remove existing modal if it exists
    const existingModal = document.getElementById(modalId);
    if (existingModal) {
        existingModal.remove();
    }
    
    // Create modal HTML using design template style
    const modalHTML = `
        <div class="modal fade" id="${modalId}" tabindex="-1" aria-labelledby="confirmRemoveDomainLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content modal-filled bg-warning-subtle">
                    <div class="modal-body p-4">
                        <div class="text-center text-warning">
                            <i class="ti ti-alert-triangle fs-7"></i>
                            <h4 class="mt-2">Remove Domain</h4>
                            <p class="mt-3 text-warning-emphasis">
                                Are you sure you want to remove the custom domain "<strong>${domainName}</strong>"?
                            </p>
                            <div class="d-flex justify-content-center gap-2 mt-4">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                                    Cancel
                                </button>
                                <button type="button" class="btn btn-warning" id="confirmRemoveBtn">
                                    Remove Domain
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Add modal to page
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    
    // Show modal
    const modal = new bootstrap.Modal(document.getElementById(modalId));
    modal.show();
    
    // Add event listener for confirm button
    document.getElementById('confirmRemoveBtn').addEventListener('click', function() {
        tag.remove();
        modal.hide();
    });
    
    // Remove modal from DOM after it's hidden
    document.getElementById(modalId).addEventListener('hidden.bs.modal', function() {
        this.remove();
    });
}

/**
 * Load existing user goals and populate the form
 */
function loadExistingGoals() {
    if (!formData.existing_goals) {
        log.info('No existing goals data found');
        return;
    }
    
    log.info('Loading existing goals:', formData.existing_goals);
    
    // Load reading goals
    if (formData.existing_goals.reading && formData.existing_goals.reading.length > 0) {
        const readingGoal = formData.existing_goals.reading[0]; // Assuming one goal per category
        log.info('Loading reading goal:', readingGoal);
        
        // Set reading goal type
        const readingGoalTypeSelect = document.getElementById('readingGoalType');
        if (readingGoalTypeSelect) {
            readingGoalTypeSelect.value = readingGoal.goal_type_id;
            log.info('Set reading goal type to:', readingGoal.goal_type_id);
        }
        
        // Set reading goal period
        const readingGoalPeriodSelect = document.getElementById('readingGoalPeriod');
        if (readingGoalPeriodSelect) {
            readingGoalPeriodSelect.value = readingGoal.period_id;
            log.info('Set reading goal period to:', readingGoal.period_id);
        }
        
        // Set reading target value
        const readingGoalTargetInput = document.getElementById('readingGoalTarget');
        if (readingGoalTargetInput) {
            readingGoalTargetInput.value = readingGoal.target_value;
            log.info('Set reading goal target to:', readingGoal.target_value);
        }
        
        // Set reading pace slider
        if (readingPaceSlider && readingGoal.pace_level) {
            readingPaceSlider.set(readingGoal.pace_level);
            log.info('Set reading pace slider to:', readingGoal.pace_level);
        }
        
        // Update the target unit display after a brief delay to ensure dropdowns are populated
        setTimeout(() => {
            if (readingGoalTypeSelect.value && readingGoalPeriodSelect.value) {
                updateReadingTargets();
            }
        }, 200);
    }
    
    // Load writing goals
    if (formData.existing_goals.writing && formData.existing_goals.writing.length > 0) {
        const writingGoal = formData.existing_goals.writing[0]; // Assuming one goal per category
        log.info('Loading writing goal:', writingGoal);
        
        // Set writing goal type
        const writingGoalTypeSelect = document.getElementById('writingGoalType');
        if (writingGoalTypeSelect) {
            writingGoalTypeSelect.value = writingGoal.goal_type_id;
            log.info('Set writing goal type to:', writingGoal.goal_type_id);
        }
        
        // Set writing goal period
        const writingGoalPeriodSelect = document.getElementById('writingGoalPeriod');
        if (writingGoalPeriodSelect) {
            writingGoalPeriodSelect.value = writingGoal.period_id;
            log.info('Set writing goal period to:', writingGoal.period_id);
        }
        
        // Set writing target value
        const writingGoalTargetInput = document.getElementById('writingGoalTarget');
        if (writingGoalTargetInput) {
            writingGoalTargetInput.value = writingGoal.target_value;
            log.info('Set writing goal target to:', writingGoal.target_value);
        }
        
        // Set reflection frequency slider
        if (reflectionFrequencySlider && writingGoal.prompts_frequency) {
            reflectionFrequencySlider.set(writingGoal.prompts_frequency);
            log.info('Set reflection frequency slider to:', writingGoal.prompts_frequency);
        }
        
        // Update the target unit display after a brief delay to ensure dropdowns are populated
        setTimeout(() => {
            if (writingGoalTypeSelect.value && writingGoalPeriodSelect.value) {
                updateWritingTargets();
            }
        }, 200);
    }
}

/**
 * Initialize sliders
 */
function initializeSliders() {
    // Reading pace slider
    try {
        const readingPaceElement = document.getElementById('readingPaceSlider');
        if (readingPaceElement) {
            // Check if slider is already initialized
            if (readingPaceElement.noUiSlider) {
                readingPaceElement.noUiSlider.destroy();
            }
            
            readingPaceSlider = noUiSlider.create(readingPaceElement, {
                range: { min: 1, max: 5 },
                step: 1,
                start: 3,
                connect: [true, false]
            });
            log.info('Reading pace slider initialized');
        }
    } catch (e) {
        log.error('Error initializing reading pace slider:', e);
    }
    
    // Reflection frequency slider
    try {
        const reflectionElement = document.getElementById('reflectionFrequencySlider');
        if (reflectionElement) {
            // Check if slider is already initialized
            if (reflectionElement.noUiSlider) {
                reflectionElement.noUiSlider.destroy();
            }
            
            reflectionFrequencySlider = noUiSlider.create(reflectionElement, {
                range: { min: 1, max: 5 },
                step: 1,
                start: 2,
                connect: [true, false]
            });
            log.info('Reflection frequency slider initialized');
        }
    } catch (e) {
        log.error('Error initializing reflection frequency slider:', e);
    }
}

/**
 * Setup event listeners
 */
function setupEventListeners() {
    // Goal type changes
    document.getElementById('readingGoalType').addEventListener('change', updateReadingTargets);
    document.getElementById('readingGoalPeriod').addEventListener('change', updateReadingTargets);
    document.getElementById('writingGoalType').addEventListener('change', updateWritingTargets);
    document.getElementById('writingGoalPeriod').addEventListener('change', updateWritingTargets);
    
    // Custom domain addition
    document.getElementById('addCustomDomain').addEventListener('click', addCustomDomain);
    document.getElementById('customDomainInput').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            addCustomDomain();
        }
    });
    
    // Form submission
    document.getElementById('goalSetupForm').addEventListener('submit', handleFormSubmit);
}

/**
 * Update reading target options based on goal type and period
 */
async function updateReadingTargets() {
    const goalTypeSelect = document.getElementById('readingGoalType');
    const periodSelect = document.getElementById('readingGoalPeriod');
    const targetInput = document.getElementById('readingGoalTarget');
    const targetUnit = document.getElementById('readingTargetUnit');
    
    if (!goalTypeSelect.value || !periodSelect.value) {
        return;
    }
    
    try {
        const response = await fetch(`/api/personal-goal-setup---?action=targets&goal_type_id=${goalTypeSelect.value}&period_id=${periodSelect.value}`);
        const data = await response.json();
        
        if (data.success && data.targets) {
            targetInput.min = data.targets.min;
            targetInput.max = data.targets.max;
            targetInput.value = data.targets.default;
            
            const goalTypeText = goalTypeSelect.options[goalTypeSelect.selectedIndex].textContent.toLowerCase();
            const periodText = periodSelect.options[periodSelect.selectedIndex].dataset.key;
            // Convert goal type to noun form for reading goals
            const goalTypeNoun = goalTypeText.includes('book') ? 'books' : goalTypeText.includes('page') ? 'pages' : goalTypeText.includes('minute') ? 'minutes' : goalTypeText.split(' ').slice(-1)[0];
            // Convert period to noun form (daily -> day, weekly -> week, monthly -> month, yearly -> year)
            const periodNoun = periodText.replace('daily', 'day').replace('weekly', 'week').replace('monthly', 'month').replace('yearly', 'year');
            targetUnit.textContent = `${goalTypeNoun} per ${periodNoun}`;
        }
    } catch (error) {
        log.error('Error updating reading targets:', error);
    }
}

/**
 * Update writing target options based on goal type and period
 */
async function updateWritingTargets() {
    const goalTypeSelect = document.getElementById('writingGoalType');
    const periodSelect = document.getElementById('writingGoalPeriod');
    const targetInput = document.getElementById('writingGoalTarget');
    const targetUnit = document.getElementById('writingTargetUnit');
    
    if (!goalTypeSelect.value || !periodSelect.value) {
        return;
    }
    
    try {
        const response = await fetch(`/api/personal-goal-setup---?action=targets&goal_type_id=${goalTypeSelect.value}&period_id=${periodSelect.value}`);
        const data = await response.json();
        
        if (data.success && data.targets) {
            targetInput.min = data.targets.min;
            targetInput.max = data.targets.max;
            targetInput.value = data.targets.default;
            
            const goalTypeText = goalTypeSelect.options[goalTypeSelect.selectedIndex].textContent.toLowerCase();
            const periodText = periodSelect.options[periodSelect.selectedIndex].dataset.key;
            // Convert goal type to noun form for writing goals
            const goalTypeNoun = goalTypeText.includes('word') ? 'words' : goalTypeText.includes('session') ? 'sessions' : goalTypeText.includes('minute') ? 'minutes' : goalTypeText.split(' ').slice(-1)[0];
            // Convert period to noun form (daily -> day, weekly -> week, monthly -> month, yearly -> year)
            const periodNoun = periodText.replace('daily', 'day').replace('weekly', 'week').replace('monthly', 'month').replace('yearly', 'year');
            targetUnit.textContent = `${goalTypeNoun} per ${periodNoun}`;
        }
    } catch (error) {
        log.error('Error updating writing targets:', error);
    }
}

/**
 * Add custom domain
 */
function addCustomDomain() {
    const input = document.getElementById('customDomainInput');
    const errorDiv = document.getElementById('customDomainError');
    const domainName = input.value.trim();
    
    // Clear previous errors
    errorDiv.style.display = 'none';
    input.classList.remove('is-invalid');
    
    // Validate input
    if (!domainName) {
        showInputError(input, errorDiv, 'Please enter a domain name.');
        return;
    }
    
    if (domainName.length > 100) {
        showInputError(input, errorDiv, 'Domain name must be 100 characters or less.');
        return;
    }
    
    // Check if domain already exists (case-insensitive)
    const existingTags = document.querySelectorAll('.tag-with-icon');
    const existingNames = Array.from(existingTags).map(tag => 
        tag.textContent.trim().replace('×', '').trim().toLowerCase()
    );
    
    // Also check against default domain names
    const defaultNames = formData.default_domains.map(domain => domain.domain_name.toLowerCase());
    
    if (existingNames.includes(domainName.toLowerCase()) || defaultNames.includes(domainName.toLowerCase())) {
        showInputError(input, errorDiv, 'This domain already exists.');
        return;
    }
    
    // Create and add the new tag
    const container = document.getElementById('intellectualDomains');
    const tag = createDomainTag(domainName, 'ti-tag', false, true);
    container.appendChild(tag);
    
    // Clear input
    input.value = '';
}

/**
 * Show input error
 */
function showInputError(input, errorDiv, message) {
    input.classList.add('is-invalid');
    errorDiv.textContent = message;
    errorDiv.style.display = 'block';
}

/**
 * Handle form submission
 */
async function handleFormSubmit(e) {
    e.preventDefault();
    
    // Validate form
    if (!validateForm()) {
        return;
    }
    
    // Show loading modal
    const loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
    loadingModal.show();
    
    try {
        // Collect form data
        const submitData = collectFormData();
        
        // Submit to API
        const response = await fetch('/api/personal-goal-setup---', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(submitData)
        });
        
        const result = await response.json();
        
        loadingModal.hide();
        
        if (result.success) {
            // Redirect to next step
            window.location.href = '/cognitive-domain-preferences';
        } else {
            showError(result.message || 'Failed to save goals. Please try again.');
        }
        
    } catch (error) {
        loadingModal.hide();
        log.error('Form submission error:', error);
        showError('An error occurred while saving your goals. Please try again.');
    }
}

/**
 * Validate form
 */
function validateForm() {
    let isValid = true;
    
    // Clear previous validation
    document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    
    // Validate reading goals
    const readingGoalType = document.getElementById('readingGoalType');
    const readingGoalPeriod = document.getElementById('readingGoalPeriod');
    const readingGoalTarget = document.getElementById('readingGoalTarget');
    
    if (!readingGoalType.value) {
        readingGoalType.classList.add('is-invalid');
        isValid = false;
    }
    
    if (!readingGoalPeriod.value) {
        readingGoalPeriod.classList.add('is-invalid');
        isValid = false;
    }
    
    if (!readingGoalTarget.value || readingGoalTarget.value < 1) {
        readingGoalTarget.classList.add('is-invalid');
        isValid = false;
    }
    
    // Validate writing goals
    const writingGoalType = document.getElementById('writingGoalType');
    const writingGoalPeriod = document.getElementById('writingGoalPeriod');
    const writingGoalTarget = document.getElementById('writingGoalTarget');
    
    if (!writingGoalType.value) {
        writingGoalType.classList.add('is-invalid');
        isValid = false;
    }
    
    if (!writingGoalPeriod.value) {
        writingGoalPeriod.classList.add('is-invalid');
        isValid = false;
    }
    
    if (!writingGoalTarget.value || writingGoalTarget.value < 1) {
        writingGoalTarget.classList.add('is-invalid');
        isValid = false;
    }
    
    // Check if at least one domain is selected
    const selectedDomains = document.querySelectorAll('.tag-with-icon.selected');
    if (selectedDomains.length === 0) {
        showError('Please select at least one intellectual domain.');
        isValid = false;
    }
    
    // Scroll to first invalid field
    if (!isValid) {
        const firstInvalid = document.querySelector('.is-invalid');
        if (firstInvalid) {
            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
    
    return isValid;
}

/**
 * Collect form data for submission
 */
function collectFormData() {
    // Reading goals
    const readingGoals = [{
        goal_type_id: parseInt(document.getElementById('readingGoalType').value),
        period_id: parseInt(document.getElementById('readingGoalPeriod').value),
        target_value: parseInt(document.getElementById('readingGoalTarget').value),
        pace_level: Math.round(readingPaceSlider.get())
    }];
    
    // Writing goals
    const writingGoals = [{
        goal_type_id: parseInt(document.getElementById('writingGoalType').value),
        period_id: parseInt(document.getElementById('writingGoalPeriod').value),
        target_value: parseInt(document.getElementById('writingGoalTarget').value),
        prompts_frequency: Math.round(reflectionFrequencySlider.get())
    }];
    
    // Intellectual domains
    const selectedDomains = [];
    document.querySelectorAll('.tag-with-icon.selected').forEach(tag => {
        const domainName = tag.textContent.trim().replace('×', '').trim();
        selectedDomains.push({ domain_name: domainName });
    });
    
    return {
        reading_goals: readingGoals,
        writing_goals: writingGoals,
        domains: selectedDomains
    };
}

/**
 * Show error modal
 */
function showError(message) {
    document.getElementById('errorMessage').textContent = message;
    const errorModal = new bootstrap.Modal(document.getElementById('errorModal'));
    errorModal.show();
}