document.addEventListener('DOMContentLoaded', function() {
    let formData = {
        bloomsTaxonomy: [],
        learningStyles: [],
        engagementPreferences: []
    };
    
    let sliders = {
        complexity: null,
        interaction: null
    };
    
    // Initialize the page
    initializePage();
    
    function initializePage() {
        // Load user info (non-critical, don't fail if this fails)
        loadUserProfile().catch(error => {
            log.warn('User profile could not be loaded:', error);
        });
        
        loadFormData();
        setupFormSubmission();
    }
    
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
    
    function loadFormData() {
        fetch('/api/cognitive-domain-preferences---?action=load')
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    populateBloomsTaxonomy(data.data.blooms_taxonomy);
                    populateLearningStyles(data.data.learning_styles);
                    populateEngagementPreferences(data.data.engagement_preferences);
                    initializeSliders();
                    
                    // Restore existing preferences if any
                    if (data.data.existing_preferences) {
                        restoreExistingPreferences(data.data.existing_preferences);
                    }
                } else {
                    showError('Failed to load form data: ' + data.message);
                }
            })
            .catch(error => {
                log.error('Error loading form data:', error.message || error);
                showError('Failed to load form data. Please refresh the page.');
            });
    }
    
    function populateBloomsTaxonomy(bloomsData) {
        const container = document.getElementById('bloomsTaxonomyContainer');
        container.innerHTML = '';
        
        const icons = {
            'remembering': 'ti-bookmark',
            'understanding': 'ti-bulb',
            'applying': 'ti-settings',
            'analyzing': 'ti-hierarchy-3',
            'evaluating': 'ti-circle-check',
            'creating': 'ti-circle-plus'
        };
        
        bloomsData.forEach(item => {
            const icon = icons[item.flag_name] || 'ti-circle';
            const tag = document.createElement('div');
            tag.className = 'tag-with-icon';
            tag.setAttribute('data-flag-name', item.flag_name);
            tag.setAttribute('data-bit-value', item.bit_value);
            tag.innerHTML = `<i class="ti ${icon} me-2"></i>${item.flag_name.charAt(0).toUpperCase() + item.flag_name.slice(1)}`;
            tag.title = item.description;
            
            tag.addEventListener('click', function() {
                this.classList.toggle('selected');
                updateBloomsTaxonomySelection();
            });
            
            container.appendChild(tag);
        });
    }
    
    function populateLearningStyles(stylesData) {
        const container = document.getElementById('learningStylesContainer');
        container.innerHTML = '';
        
        stylesData.forEach(style => {
            const checkDiv = document.createElement('div');
            checkDiv.className = 'form-check mb-2';
            
            const checkbox = document.createElement('input');
            checkbox.className = 'form-check-input';
            checkbox.type = 'checkbox';
            checkbox.id = `learning_${style.style_key}`;
            checkbox.setAttribute('data-style-key', style.style_key);
            checkbox.setAttribute('data-bit-value', style.bit_value);
            
            const label = document.createElement('label');
            label.className = 'form-check-label';
            label.setAttribute('for', checkbox.id);
            label.textContent = style.style_name;
            label.title = style.description;
            
            checkbox.addEventListener('change', updateLearningStylesSelection);
            
            checkDiv.appendChild(checkbox);
            checkDiv.appendChild(label);
            container.appendChild(checkDiv);
        });
    }
    
    function populateEngagementPreferences(preferencesData) {
        const container = document.getElementById('engagementPreferencesContainer');
        container.innerHTML = '';
        
        preferencesData.forEach(preference => {
            const checkDiv = document.createElement('div');
            checkDiv.className = 'form-check mb-2';
            
            const checkbox = document.createElement('input');
            checkbox.className = 'form-check-input';
            checkbox.type = 'checkbox';
            checkbox.id = `engagement_${preference.preference_key}`;
            checkbox.setAttribute('data-preference-key', preference.preference_key);
            checkbox.setAttribute('data-bit-value', preference.bit_value);
            
            const label = document.createElement('label');
            label.className = 'form-check-label';
            label.setAttribute('for', checkbox.id);
            label.textContent = preference.preference_name;
            label.title = preference.description;
            
            checkbox.addEventListener('change', updateEngagementPreferencesSelection);
            
            checkDiv.appendChild(checkbox);
            checkDiv.appendChild(label);
            container.appendChild(checkDiv);
        });
    }
    
    function initializeSliders() {
        // Complexity slider
        const complexitySlider = document.getElementById('complexitySlider');
        if (complexitySlider && !sliders.complexity && !complexitySlider.noUiSlider) {
            sliders.complexity = noUiSlider.create(complexitySlider, {
                start: [3],
                connect: [true, false],
                range: {
                    'min': 1,
                    'max': 5
                },
                step: 1,
                tooltips: [false],
                format: {
                    to: function(value) {
                        const levels = ['', 'Basic', 'Beginner', 'Intermediate', 'Advanced', 'Expert'];
                        return levels[Math.round(value)];
                    },
                    from: function(value) {
                        const levels = {'Basic': 1, 'Beginner': 2, 'Intermediate': 3, 'Advanced': 4, 'Expert': 5};
                        return levels[value] || 3;
                    }
                }
            });
        } else if (complexitySlider && complexitySlider.noUiSlider) {
            sliders.complexity = complexitySlider.noUiSlider;
        }
        
        // Interaction slider
        const interactionSlider = document.getElementById('interactionSlider');
        if (interactionSlider && !sliders.interaction && !interactionSlider.noUiSlider) {
            sliders.interaction = noUiSlider.create(interactionSlider, {
                start: [3],
                connect: [true, false],
                range: {
                    'min': 1,
                    'max': 5
                },
                step: 1,
                tooltips: [false],
                format: {
                    to: function(value) {
                        const levels = ['', 'Independent', 'Mostly Independent', 'Balanced', 'Mostly Collaborative', 'Collaborative'];
                        return levels[Math.round(value)];
                    },
                    from: function(value) {
                        const levels = {'Independent': 1, 'Mostly Independent': 2, 'Balanced': 3, 'Mostly Collaborative': 4, 'Collaborative': 5};
                        return levels[value] || 3;
                    }
                }
            });
        } else if (interactionSlider && interactionSlider.noUiSlider) {
            sliders.interaction = interactionSlider.noUiSlider;
        }
    }
    
    function restoreExistingPreferences(preferences) {
        try {
            // Restore Bloom's taxonomy selections
            if (preferences.blooms_taxonomy_flags) {
                const bloomsTags = document.querySelectorAll('#bloomsTaxonomyContainer .tag-with-icon');
                bloomsTags.forEach(tag => {
                    const bitValue = parseInt(tag.getAttribute('data-bit-value'));
                    if (preferences.blooms_taxonomy_flags & bitValue) {
                        tag.classList.add('selected');
                    }
                });
                updateBloomsTaxonomySelection();
            }
            
            // Restore learning styles selections
            if (preferences.learning_styles_flags) {
                const learningCheckboxes = document.querySelectorAll('#learningStylesContainer input[type="checkbox"]');
                learningCheckboxes.forEach(checkbox => {
                    const bitValue = parseInt(checkbox.getAttribute('data-bit-value'));
                    if (preferences.learning_styles_flags & bitValue) {
                        checkbox.checked = true;
                    }
                });
                updateLearningStylesSelection();
            }
            
            // Restore engagement preferences selections
            if (preferences.engagement_preferences_flags) {
                const engagementCheckboxes = document.querySelectorAll('#engagementPreferencesContainer input[type="checkbox"]');
                engagementCheckboxes.forEach(checkbox => {
                    const bitValue = parseInt(checkbox.getAttribute('data-bit-value'));
                    if (preferences.engagement_preferences_flags & bitValue) {
                        checkbox.checked = true;
                    }
                });
                updateEngagementPreferencesSelection();
            }
            
            // Restore slider values
            if (sliders.complexity && preferences.complexity_level) {
                sliders.complexity.set(preferences.complexity_level);
            }
            
            if (sliders.interaction && preferences.interaction_level) {
                sliders.interaction.set(preferences.interaction_level);
            }
        } catch (error) {
            log.error('Error restoring existing preferences:', error.message || error);
            // Don't throw - just log the error and continue
        }
    }
    
    function updateBloomsTaxonomySelection() {
        const selectedTags = document.querySelectorAll('#bloomsTaxonomyContainer .tag-with-icon.selected');
        formData.bloomsTaxonomy = Array.from(selectedTags).map(tag => tag.getAttribute('data-flag-name'));
    }
    
    function updateLearningStylesSelection() {
        const selectedCheckboxes = document.querySelectorAll('#learningStylesContainer input[type="checkbox"]:checked');
        formData.learningStyles = Array.from(selectedCheckboxes).map(checkbox => checkbox.getAttribute('data-style-key'));
    }
    
    function updateEngagementPreferencesSelection() {
        const selectedCheckboxes = document.querySelectorAll('#engagementPreferencesContainer input[type="checkbox"]:checked');
        formData.engagementPreferences = Array.from(selectedCheckboxes).map(checkbox => checkbox.getAttribute('data-preference-key'));
    }
    
    function setupFormSubmission() {
        document.getElementById('cognitivePreferencesForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            if (validateForm()) {
                submitForm();
            }
        });
    }
    
    function validateForm() {
        const errors = [];
        
        // Update selections
        updateBloomsTaxonomySelection();
        updateLearningStylesSelection();
        updateEngagementPreferencesSelection();
        
        // Validate Bloom's taxonomy selection
        if (formData.bloomsTaxonomy.length === 0) {
            errors.push('Please select at least one Bloom\'s taxonomy level.');
        }
        
        // Validate learning styles selection
        if (formData.learningStyles.length === 0) {
            errors.push('Please select at least one learning style.');
        }
        
        // Validate engagement preferences selection
        if (formData.engagementPreferences.length === 0) {
            errors.push('Please select at least one engagement preference.');
        }
        
        if (errors.length > 0) {
            showError(errors.join('<br>'));
            return false;
        }
        
        return true;
    }
    
    function submitForm() {
        const submitButton = document.getElementById('nextButton');
        const originalText = submitButton.innerHTML;
        
        // Disable button and show loading state
        submitButton.disabled = true;
        submitButton.innerHTML = '<i class="ti ti-loader-2 me-2"></i>Saving...';
        
        const formPayload = {
            blooms_taxonomy: formData.bloomsTaxonomy,
            complexity_level: Math.round(sliders.complexity.get()),
            learning_styles: formData.learningStyles,
            interaction_level: Math.round(sliders.interaction.get()),
            engagement_preferences: formData.engagementPreferences
        };
        
        fetch('/api/cognitive-domain-preferences---', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(formPayload)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showSuccess('Cognitive domain preferences saved successfully!');
                // Redirect to next step after short delay
                setTimeout(() => {
                    window.location.href = './ai-companion-setup';
                }, 1500);
            } else {
                showError('Failed to save preferences: ' + data.message);
                // Re-enable button
                submitButton.disabled = false;
                submitButton.innerHTML = originalText;
            }
        })
        .catch(error => {
            log.error('Error saving preferences:', error);
            showError('Failed to save preferences. Please try again.');
            // Re-enable button
            submitButton.disabled = false;
            submitButton.innerHTML = originalText;
        });
    }
    
    function showError(message) {
        // Remove any existing alerts
        const existingAlert = document.querySelector('.alert');
        if (existingAlert) {
            existingAlert.remove();
        }
        
        const alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-danger alert-dismissible fade show';
        alertDiv.innerHTML = `
            <strong>Error!</strong> ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        
        const container = document.querySelector('.container-xxl');
        container.insertBefore(alertDiv, container.firstChild);
        
        // Scroll to top
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    
    function showSuccess(message) {
        // Remove any existing alerts
        const existingAlert = document.querySelector('.alert');
        if (existingAlert) {
            existingAlert.remove();
        }
        
        const alertDiv = document.createElement('div');
        alertDiv.className = 'alert alert-success alert-dismissible fade show';
        alertDiv.innerHTML = `
            <strong>Success!</strong> ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        
        const container = document.querySelector('.container-xxl');
        container.insertBefore(alertDiv, container.firstChild);
        
        // Scroll to top
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
});