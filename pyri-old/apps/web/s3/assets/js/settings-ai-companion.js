// AI Companion Settings page functionality
// Global variables to store current settings
let currentSettings = {};
let originalSettings = {};

// Domains functionality (from onboarding)
let selectedCommonDomains = [];
let selectedOtherDomains = [];
let domainsData = null;

// DOM elements
let commonDomainsGrid = null;
let otherDomainsSelect = null;

// OpenAPI client instances
const settingsApi = new PyriAPIClient.SettingsApi(PyriAPIClient.ApiClient.instance);
const onboardingApi = new PyriAPIClient.OnboardingApi(PyriAPIClient.ApiClient.instance);

// Initialize settings when DOM is ready
$(document).ready(function() {
    commonDomainsGrid = document.getElementById('commonDomainsGrid');
    otherDomainsSelect = document.getElementById('otherDomainsSelect');
    
    if (!commonDomainsGrid || !otherDomainsSelect) {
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
    
    initializeProfileMenu('profile-menu-container');
    loadSettings();
});

// Load all settings data
async function loadSettings() {
    try {
        // Use OpenAPI client
        const data = await settingsApi.getAICompanionSettings();

        currentSettings = data.settings || {};
        originalSettings = JSON.parse(JSON.stringify(currentSettings));

        // Load dropdown options
        loadInteractionStyles(data.interactionStyles || []);
        loadProactivityLevels(data.proactivityLevels || []);

        // Load domains data (combining onboarding domains with existing knowledge areas)
        await loadDomainsData();

        // Set current values
        setCurrentValues();

    } catch (error) {
        log.error('Error loading settings:', error);
        showGlobalError('Failed to load settings. Please refresh the page.');
    }
}

// Load domains data from onboarding API
async function loadDomainsData() {
    try {
        // Use OpenAPI client
        const result = await onboardingApi.getOnboardingData('load');

        if (!result.success) {
            throw new Error(result.error || 'Failed to load domains data');
        }

        domainsData = result.data;

        // Populate the UI with loaded data
        populateDomains(domainsData.default_domains);
        preselectUserDomains(domainsData.user_domains);

    } catch (error) {
        log.error('Error loading domains data:', error);
        showGlobalError('Failed to load specialty knowledge areas. Some functionality may be limited.');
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
        pill.dataset.gutenbergTopicIds = domain.gutenberg_topic_ids ? JSON.stringify(domain.gutenberg_topic_ids) : '[]';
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
    let gutenbergTopicIds = [];
    
    try {
        const rawData = pill.dataset.gutenbergTopicIds || '[]';
        // Handle potential double JSON encoding
        let parsed = JSON.parse(rawData);
        if (typeof parsed === 'string') {
            parsed = JSON.parse(parsed);
        }
        gutenbergTopicIds = Array.isArray(parsed) ? parsed : [];
    } catch (e) {
        log.warn('Error parsing gutenberg topic ids:', e);
        gutenbergTopicIds = [];
    }
    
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

// Preselect user's existing domains
function preselectUserDomains(userDomains) {
    if (!userDomains || userDomains.length === 0) {
        return;
    }
    
    // Clear any existing selections first
    selectedCommonDomains = [];
    selectedOtherDomains = [];
    
    // Build arrays to set Select2 values all at once
    const select2Values = [];
    
    // Apply the selections
    userDomains.forEach(userDomain => {
        if (userDomain.is_selected) {
            // Check if it's a custom domain (no default_domain_id or explicitly marked as custom)
            if (userDomain.is_custom || (!userDomain.default_domain_id && !userDomain.is_default)) {
                // Custom domain - add to Select2 as custom tag
                const customValue = 'custom:' + userDomain.domain_name;
                
                // First add it as an option if it doesn't exist
                const existingOption = $('#otherDomainsSelect').find(`option[value="${customValue}"]`);
                if (existingOption.length === 0) {
                    const newOption = new Option(userDomain.domain_name, customValue, true, true);
                    $('#otherDomainsSelect').append(newOption);
                }
                
                select2Values.push(customValue);
            } else if (userDomain.default_domain_id) {
                // Check if it's a common domain
                const isCommon = domainsData.default_domains.find(d => d.id === userDomain.default_domain_id && d.is_common);
                
                if (isCommon) {
                    // Select common domain pill
                    const pill = commonDomainsGrid.querySelector(`[data-domain-id="${userDomain.default_domain_id}"]`);
                    if (pill && !pill.classList.contains('selected')) {
                        toggleCommonDomainSelection(pill);
                    }
                } else {
                    // Other default domain - add to Select2 selection
                    select2Values.push(userDomain.default_domain_id.toString());
                }
            }
        }
    });
    
    // Set all Select2 values at once
    if (select2Values.length > 0) {
        $('#otherDomainsSelect').val(select2Values).trigger('change');
    }
    
    log.info('User domains preselected:', userDomains);
    log.info('Select2 values:', select2Values);
}

// Load interaction styles dropdown
function loadInteractionStyles(styles) {
    const select = document.getElementById('interaction-style');
    select.innerHTML = '<option value="">Select an interaction style</option>';
    
    styles.forEach(style => {
        const option = document.createElement('option');
        option.value = style.id;
        option.textContent = style.name;
        option.dataset.example = style.example || '';
        select.appendChild(option);
    });
    
    // Add change event listener
    select.addEventListener('change', function() {
        const selectedOption = this.options[this.selectedIndex];
        const example = selectedOption.dataset.example || '';
        
        const previewDiv = document.getElementById('style-preview');
        const exampleP = document.getElementById('style-example');
        
        if (example) {
            exampleP.textContent = example;
            previewDiv.style.display = 'block';
        } else {
            previewDiv.style.display = 'none';
        }
        
        currentSettings.interaction_style_id = this.value;
    });
}

// Load proactivity levels
function loadProactivityLevels(levels) {
    const container = document.getElementById('proactivity-levels');
    container.innerHTML = '';
    
    levels.forEach(level => {
        const div = document.createElement('div');
        div.className = 'position-relative d-flex align-items-start p-3 border rounded cursor-pointer';
        div.innerHTML = `
            <div class="d-flex align-items-center">
                <input id="proactivity-${level.id}" name="proactivity-level" type="radio" class="form-check-input" value="${level.id}">
            </div>
            <div class="ms-3">
                <label for="proactivity-${level.id}" class="fw-medium cursor-pointer">${level.name}</label>
                <p class="text-muted mt-1 mb-0">${level.description}</p>
            </div>
        `;
        container.appendChild(div);
        
        // Add click event to entire div
        div.addEventListener('click', function() {
            const radio = this.querySelector('input[type="radio"]');
            radio.checked = true;
            currentSettings.proactivity_level_id = radio.value;
            
            // Update visual state
            container.querySelectorAll('.position-relative').forEach(el => {
                el.classList.remove('bg-primary', 'bg-opacity-10');
            });
            this.classList.add('bg-primary', 'bg-opacity-10');
        });
    });
}

// Set current values from loaded settings
function setCurrentValues() {
    // Set interaction style
    if (currentSettings.interaction_style_id) {
        const select = document.getElementById('interaction-style');
        select.value = currentSettings.interaction_style_id;
        select.dispatchEvent(new Event('change'));
    }
    
    // Set proactivity level
    if (currentSettings.proactivity_level_id) {
        const radio = document.querySelector(`input[name="proactivity-level"][value="${currentSettings.proactivity_level_id}"]`);
        if (radio) {
            radio.checked = true;
            radio.closest('.position-relative').classList.add('bg-primary', 'bg-opacity-10');
        }
    }
}

// Get currently selected domains
function getCurrentlySelectedDomains() {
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
    return [
        ...selectedCommonDomains,
        ...selectedOtherDomains
    ];
}

// Save changes
document.addEventListener('DOMContentLoaded', function() {
    const saveBtn = document.getElementById('save-btn');
    const cancelBtn = document.getElementById('cancel-btn');
    
    if (saveBtn) {
        saveBtn.addEventListener('click', async function() {
            const loader = document.getElementById('saveLoader');
            
            try {
                saveBtn.disabled = true;
                loader.classList.remove('d-none');
                hideGlobalMessages();
                
                // Get selected domains
                const allSelectedDomains = getCurrentlySelectedDomains();

                // Save AI companion settings using OpenAPI client
                const aiResult = await settingsApi.saveAICompanionSettings(currentSettings);

                if (!aiResult.success) {
                    throw new Error(aiResult.message || 'Failed to save AI companion settings');
                }

                // Save intellectual domains using onboarding API
                if (allSelectedDomains.length > 0) {
                    const domainsResult = await onboardingApi.saveOnboardingData({
                        intellectual_domains: allSelectedDomains
                    });

                    if (!domainsResult.success) {
                        log.warn('Failed to save intellectual domains:', domainsResult.error);
                        // Don't fail the whole operation for domains
                    }
                }
                
                originalSettings = JSON.parse(JSON.stringify(currentSettings));
                showGlobalSuccess('Settings saved successfully!');
                
            } catch (error) {
                log.error('Error saving settings:', error);
                showGlobalError('Failed to save settings. Please try again.');
            } finally {
                saveBtn.disabled = false;
                loader.classList.add('d-none');
            }
        });
    }
    
    if (cancelBtn) {
        cancelBtn.addEventListener('click', function() {
            currentSettings = JSON.parse(JSON.stringify(originalSettings));
            setCurrentValues();
            
            // Reset domain selections
            if (domainsData && domainsData.user_domains) {
                // Clear current selections
                const selectedPills = document.querySelectorAll('.topic-pill.selected');
                selectedPills.forEach(pill => pill.classList.remove('selected'));
                $('#otherDomainsSelect').val([]).trigger('change');
                
                // Reapply original selections
                preselectUserDomains(domainsData.user_domains);
            }
            
            showGlobalSuccess('Changes cancelled');
        });
    }
});

// Utility functions for notifications
function showGlobalSuccess(message) {
    const element = document.getElementById('globalSuccess');
    element.textContent = message;
    element.classList.remove('d-none');
    setTimeout(() => element.classList.add('d-none'), 5000);
}

function showGlobalError(message) {
    const element = document.getElementById('globalError');
    element.textContent = message;
    element.classList.remove('d-none');
}

function hideGlobalMessages() {
    document.getElementById('globalSuccess').classList.add('d-none');
    document.getElementById('globalError').classList.add('d-none');
}