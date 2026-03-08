let formData = {
    personalityTraits: [],
    interactionMethods: [],
    learningSupportTypes: []
};

let sliders = {
    formality: null,
    proactivity: null,
    detail: null
};

document.addEventListener('DOMContentLoaded', function() {
    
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
    
    async function loadUserProfile() {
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
        fetch('/api/ai-companion-setup---?action=load')
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    populatePersonalityTraits(data.data.personality_traits);
                    populateInteractionMethods(data.data.interaction_methods);
                    populateLearningSupportTypes(data.data.learning_support_types);
                    initializeSliders();
                    
                    // Restore existing preferences if any
                    if (data.data.existing_preferences) {
                        // Wait for sliders to be fully initialized before restoring
                        setTimeout(() => {
                            restoreExistingPreferences(data.data.existing_preferences);
                        }, 100);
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
    
    function populatePersonalityTraits(traitsData) {
        const container = document.getElementById('personalityTraitsContainer');
        container.innerHTML = '';
        
        const icons = {
            'friendly': 'ti-mood-smile',
            'professional': 'ti-id-badge-2',
            'casual': 'ti-mood-happy',
            'formal': 'ti-id',
            'humorous': 'ti-mood-wink',
            'serious': 'ti-user'
        };
        
        traitsData.forEach(trait => {
            const icon = icons[trait.trait_key] || 'ti-circle';
            const tag = document.createElement('div');
            tag.className = 'tag-with-icon';
            tag.setAttribute('data-trait-key', trait.trait_key);
            tag.setAttribute('data-bit-value', trait.bit_value);
            tag.innerHTML = `<i class="ti ${icon} me-2"></i>${trait.trait_name}`;
            tag.title = trait.description;
            
            tag.addEventListener('click', function() {
                this.classList.toggle('selected');
                updatePersonalityTraitsSelection();
            });
            
            container.appendChild(tag);
        });
    }
    
    function populateInteractionMethods(methodsData) {
        const container = document.getElementById('interactionMethodsContainer');
        container.innerHTML = '';
        
        methodsData.forEach(method => {
            const checkDiv = document.createElement('div');
            checkDiv.className = 'form-check mb-2';
            
            const checkbox = document.createElement('input');
            checkbox.className = 'form-check-input';
            checkbox.type = 'checkbox';
            checkbox.id = `interaction_${method.method_key}`;
            checkbox.setAttribute('data-method-key', method.method_key);
            checkbox.setAttribute('data-bit-value', method.bit_value);
            
            const label = document.createElement('label');
            label.className = 'form-check-label';
            label.setAttribute('for', checkbox.id);
            label.textContent = method.method_name;
            label.title = method.description;
            
            checkbox.addEventListener('change', updateInteractionMethodsSelection);
            
            checkDiv.appendChild(checkbox);
            checkDiv.appendChild(label);
            container.appendChild(checkDiv);
        });
    }
    
    function populateLearningSupportTypes(typesData) {
        const container = document.getElementById('learningSupportTypesContainer');
        container.innerHTML = '';
        
        typesData.forEach(type => {
            const checkDiv = document.createElement('div');
            checkDiv.className = 'form-check mb-2';
            
            const checkbox = document.createElement('input');
            checkbox.className = 'form-check-input';
            checkbox.type = 'checkbox';
            checkbox.id = `learning_${type.type_key}`;
            checkbox.setAttribute('data-type-key', type.type_key);
            checkbox.setAttribute('data-bit-value', type.bit_value);
            
            const label = document.createElement('label');
            label.className = 'form-check-label';
            label.setAttribute('for', checkbox.id);
            label.textContent = type.type_name;
            label.title = type.description;
            
            checkbox.addEventListener('change', updateLearningSupportTypesSelection);
            
            checkDiv.appendChild(checkbox);
            checkDiv.appendChild(label);
            container.appendChild(checkDiv);
        });
    }
    
    function initializeSliders() {
        // Formality slider
        const formalitySlider = document.getElementById('formalitySlider');
        if (formalitySlider && !formalitySlider.noUiSlider) {
            noUiSlider.create(formalitySlider, {
                start: [3],
                connect: [true, false],
                range: {
                    'min': 1,
                    'max': 5
                },
                step: 1
            });
            sliders.formality = formalitySlider.noUiSlider;
        }
        
        // Proactivity slider
        const proactivitySlider = document.getElementById('proactivitySlider');
        if (proactivitySlider && !proactivitySlider.noUiSlider) {
            noUiSlider.create(proactivitySlider, {
                start: [3],
                connect: [true, false],
                range: {
                    'min': 1,
                    'max': 5
                },
                step: 1
            });
            sliders.proactivity = proactivitySlider.noUiSlider;
        }
        
        // Detail slider
        const detailSlider = document.getElementById('detailSlider');
        if (detailSlider && !detailSlider.noUiSlider) {
            noUiSlider.create(detailSlider, {
                start: [3],
                connect: [true, false],
                range: {
                    'min': 1,
                    'max': 5
                },
                step: 1
            });
            sliders.detail = detailSlider.noUiSlider;
        }
    }
    
    function restoreExistingPreferences(preferences) {
        try {
            // Restore personality traits selections
            if (preferences.personality_traits_flags) {
                const personalityTags = document.querySelectorAll('#personalityTraitsContainer .tag-with-icon');
                personalityTags.forEach(tag => {
                    const bitValue = parseInt(tag.getAttribute('data-bit-value'));
                    if (preferences.personality_traits_flags & bitValue) {
                        tag.classList.add('selected');
                    }
                });
                updatePersonalityTraitsSelection();
            }
            
            // Restore interaction methods selections
            if (preferences.interaction_methods_flags) {
                const interactionCheckboxes = document.querySelectorAll('#interactionMethodsContainer input[type="checkbox"]');
                interactionCheckboxes.forEach(checkbox => {
                    const bitValue = parseInt(checkbox.getAttribute('data-bit-value'));
                    if (preferences.interaction_methods_flags & bitValue) {
                        checkbox.checked = true;
                    }
                });
                updateInteractionMethodsSelection();
            }
            
            // Restore learning support types selections
            if (preferences.learning_support_types_flags) {
                const learningSupportCheckboxes = document.querySelectorAll('#learningSupportTypesContainer input[type="checkbox"]');
                learningSupportCheckboxes.forEach(checkbox => {
                    const bitValue = parseInt(checkbox.getAttribute('data-bit-value'));
                    if (preferences.learning_support_types_flags & bitValue) {
                        checkbox.checked = true;
                    }
                });
                updateLearningSupportTypesSelection();
            }
            
            // Restore slider values immediately - sliders should be ready by now
            restoreSliderValues(preferences);
        } catch (error) {
            log.error('Error restoring existing preferences:', error.message || error);
            // Don't throw - just log the error and continue
        }
    }
    
    function restoreSliderValues(preferences) {
        log.info('Restoring slider values:', preferences);
        
        // Get sliders directly from DOM elements
        const formalitySlider = document.getElementById('formalitySlider');
        const proactivitySlider = document.getElementById('proactivitySlider');
        const detailSlider = document.getElementById('detailSlider');
        
        // Set formality slider
        if (formalitySlider && formalitySlider.noUiSlider && preferences.formality_level !== undefined) {
            formalitySlider.noUiSlider.set(preferences.formality_level);
            log.info(`Formality slider set to ${preferences.formality_level}`);
        }
        
        // Set proactivity slider
        if (proactivitySlider && proactivitySlider.noUiSlider && preferences.proactivity_level !== undefined) {
            proactivitySlider.noUiSlider.set(preferences.proactivity_level);
            log.info(`Proactivity slider set to ${preferences.proactivity_level}`);
        }
        
        // Set detail slider
        if (detailSlider && detailSlider.noUiSlider && preferences.detail_level !== undefined) {
            detailSlider.noUiSlider.set(preferences.detail_level);
            log.info(`Detail slider set to ${preferences.detail_level}`);
        }
    }
    
    function updatePersonalityTraitsSelection() {
        const selectedTags = document.querySelectorAll('#personalityTraitsContainer .tag-with-icon.selected');
        formData.personalityTraits = Array.from(selectedTags).map(tag => tag.getAttribute('data-trait-key'));
    }
    
    function updateInteractionMethodsSelection() {
        const selectedCheckboxes = document.querySelectorAll('#interactionMethodsContainer input[type="checkbox"]:checked');
        formData.interactionMethods = Array.from(selectedCheckboxes).map(checkbox => checkbox.getAttribute('data-method-key'));
    }
    
    function updateLearningSupportTypesSelection() {
        const selectedCheckboxes = document.querySelectorAll('#learningSupportTypesContainer input[type="checkbox"]:checked');
        formData.learningSupportTypes = Array.from(selectedCheckboxes).map(checkbox => checkbox.getAttribute('data-type-key'));
    }
    
    function setupFormSubmission() {
        document.getElementById('aiCompanionSetupForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            if (validateForm()) {
                submitForm();
            }
        });
    }
    
    function validateForm() {
        const errors = [];
        
        // Update selections
        updatePersonalityTraitsSelection();
        updateInteractionMethodsSelection();
        updateLearningSupportTypesSelection();
        
        // Validate personality traits selection
        if (formData.personalityTraits.length === 0) {
            errors.push('Please select at least one personality trait.');
        }
        
        // Validate interaction methods selection
        if (formData.interactionMethods.length === 0) {
            errors.push('Please select at least one interaction method.');
        }
        
        // Validate learning support types selection
        if (formData.learningSupportTypes.length === 0) {
            errors.push('Please select at least one learning support type.');
        }
        
        if (errors.length > 0) {
            showError(errors.join('<br>'));
            return false;
        }
        
        return true;
    }
    
    function submitForm() {
        const submitButton = document.getElementById('completeSetupBtn');
        const originalText = submitButton.innerHTML;
        
        // Show loading modal
        const loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
        loadingModal.show();
        
        // Disable button and show loading state
        submitButton.disabled = true;
        submitButton.innerHTML = '<i class="ti ti-loader-2 me-2"></i>Completing...';
        
        // Ensure sliders are initialized before accessing them, get direct references if needed
        const formalitySlider = sliders.formality || document.getElementById('formalitySlider').noUiSlider;
        const proactivitySlider = sliders.proactivity || document.getElementById('proactivitySlider').noUiSlider;
        const detailSlider = sliders.detail || document.getElementById('detailSlider').noUiSlider;
        
        if (!formalitySlider || !proactivitySlider || !detailSlider) {
            loadingModal.hide();
            submitButton.disabled = false;
            submitButton.innerHTML = originalText;
            showError('Form not properly initialized. Please refresh the page and try again.');
            return;
        }
        
        const formPayload = {
            personality_traits: formData.personalityTraits,
            formality_level: Math.round(formalitySlider.get()),
            interaction_methods: formData.interactionMethods,
            proactivity_level: Math.round(proactivitySlider.get()),
            learning_support_types: formData.learningSupportTypes,
            detail_level: Math.round(detailSlider.get())
        };
        
        fetch('/api/ai-companion-setup---', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(formPayload)
        })
        .then(response => response.json())
        .then(data => {
            loadingModal.hide();
            
            if (data.success) {
                showSuccess('AI companion setup completed successfully!');
                // Redirect to home page after short delay
                setTimeout(() => {
                    window.location.href = '/home-new-user';
                }, 1500);
            } else {
                showError('Failed to save preferences: ' + data.message);
                // Re-enable button
                submitButton.disabled = false;
                submitButton.innerHTML = originalText;
            }
        })
        .catch(error => {
            loadingModal.hide();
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