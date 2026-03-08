import { SelectionPopup } from '../journey2/components/SelectionPopup.js';

/**
 * UIManager - Handles theme, settings, and UI interactions
 */
export class UIManager {
    constructor(readingInterface, readingApi) {
        this.readingInterface = readingInterface;
        this.readingApi = readingApi;
        this.selectionPopup = new SelectionPopup({ uiManager: this });
        this.currentTheme = 'light';
        this.currentSettings = {
            theme: 'light',
            fontSize: 18,
            lineSpacing: 1.7,
            lineWidth: 'medium',
            fontFamily: "'Source Serif Pro', Georgia, serif"
        };
    }
    
    // Get DOM element references when needed (like the original)
    get leftPane() {
        return document.getElementById('left-pane');
    }
    
    get rightPane() {
        return document.getElementById('right-pane');
    }

    async loadUserProfile() {
        try {
            // Use UserApi to get profile data
            const userApi = new window.PyriAPIClient.UserApi(this.readingApi.apiClient);
            const data = await userApi.getUserProfile();
            
            if (data.success && data.data.reading_settings) {
                const settings = JSON.parse(data.data.reading_settings);
                this.currentSettings = { ...this.currentSettings, ...settings };
                this.currentTheme = settings.theme || 'light';
                this.applySettings();
            }
        } catch (error) {
            log.warn('Could not load user profile, using defaults:', error);
        }
    }

    initializeThemeControls() {
        // Theme controls
        document.querySelectorAll('.theme-button').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const theme = e.currentTarget.dataset.theme;
                this.changeTheme(theme);
            });
        });

        // Font size controls - prevent dropdown from closing
        const fontSizeIncrease = document.getElementById('font-size-increase');
        const fontSizeDecrease = document.getElementById('font-size-decrease');
        
        if (fontSizeIncrease) {
            fontSizeIncrease.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.adjustFontSize(2);
            });
        }

        if (fontSizeDecrease) {
            fontSizeDecrease.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.adjustFontSize(-2);
            });
        }

        // Line spacing controls
        const lineSpacingIncrease = document.getElementById('line-spacing-increase');
        const lineSpacingDecrease = document.getElementById('line-spacing-decrease');
        
        if (lineSpacingIncrease) {
            lineSpacingIncrease.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.adjustLineSpacing(0.1);
            });
        }

        if (lineSpacingDecrease) {
            lineSpacingDecrease.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.adjustLineSpacing(-0.1);
            });
        }

        // Font family controls
        const fontFamilySelect = document.getElementById('font-family-select');
        if (fontFamilySelect) {
            fontFamilySelect.value = this.currentSettings.fontFamily;
            
            fontFamilySelect.addEventListener('change', (e) => {
                e.stopPropagation();
                this.setFontFamily(e.target.value);
            });
        }

        // Line width controls
        const lineWidthIncrease = document.getElementById('line-width-increase');
        const lineWidthDecrease = document.getElementById('line-width-decrease');
        
        if (lineWidthIncrease) {
            lineWidthIncrease.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.adjustLineWidth(1);
            });
        }

        if (lineWidthDecrease) {
            lineWidthDecrease.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.adjustLineWidth(-1);
            });
        }

        // Update display values
        this.updateDisplayValues();
    }

    changeTheme(theme) {
        this.currentTheme = theme;
        this.currentSettings.theme = theme;
        this.setTheme(theme);
        this.saveThemeSettings();
    }

    setTheme(theme) {
        // Remove existing theme classes
        document.body.classList.remove('theme-light', 'theme-dark', 'theme-auto');
        
        // Add new theme class
        document.body.classList.add(`theme-${theme}`);

        // Update active theme button
        document.querySelectorAll('.theme-button').forEach(btn => {
            btn.classList.remove('active', 'active-theme');
            if (btn.dataset.theme === theme) {
                btn.classList.add('active', 'active-theme');
            }
        });

        // Apply theme to main content areas that might not be covered by body class
        const elementsToTheme = [
            '.center-pane',
            '.app-header',
            '.dropdown-menu',
            '.main-content-row'
        ];

        elementsToTheme.forEach(selector => {
            const elements = document.querySelectorAll(selector);
            elements.forEach(element => {
                element.classList.remove('theme-light', 'theme-dark', 'theme-auto');
                element.classList.add(`theme-${theme}`);
            });
        });

        // Apply theme to elements with data-theme-element attribute
        document.querySelectorAll('[data-theme-element]').forEach(element => {
            element.classList.remove('theme-light', 'theme-dark', 'theme-auto');
            element.classList.add(`theme-${theme}`);
        });

        // Handle Bootstrap background classes for app-header specifically
        const appHeader = document.querySelector('.app-header');
        if (appHeader) {
            if (theme === 'dark') {
                appHeader.classList.remove('bg-light');
                appHeader.classList.add('bg-dark');
            } else {
                appHeader.classList.remove('bg-dark');
                appHeader.classList.add('bg-light');
            }
        }

        // Apply dark theme styling to font-family-select dropdown (workaround for CSS specificity issues)
        const fontSelect = document.querySelector('#font-family-select');
        if (fontSelect) {
            if (theme === 'dark') {
                fontSelect.style.background = '#334155';
                fontSelect.style.color = '#e2e8f0';
                fontSelect.style.borderColor = '#475569';
            } else {
                fontSelect.style.background = '';
                fontSelect.style.color = '';
                fontSelect.style.borderColor = '';
            }
        }

        this.applyContentStyles();
    }

    adjustFontSize(change) {
        this.currentSettings.fontSize += change;
        this.currentSettings.fontSize = Math.max(12, Math.min(32, this.currentSettings.fontSize));

        document.getElementById('font-size-display').textContent = `${this.currentSettings.fontSize}px`;
        this.applyContentStyles();
        this.saveThemeSettings();
    }

    adjustLineSpacing(change) {
        this.currentSettings.lineSpacing += change;
        this.currentSettings.lineSpacing = Math.max(1.0, Math.min(2.5, this.currentSettings.lineSpacing));

        document.getElementById('line-spacing-display').textContent = this.currentSettings.lineSpacing.toFixed(1);
        this.applyContentStyles();
        this.saveThemeSettings();
    }

    setFontFamily(fontFamily) {
        this.currentSettings.fontFamily = fontFamily;
        this.applyContentStyles();
        this.saveThemeSettings();
    }

    adjustLineWidth(direction) {
        const widths = ['narrow', 'medium', 'wide'];
        const currentIndex = widths.indexOf(this.currentSettings.lineWidth);
        const newIndex = Math.max(0, Math.min(widths.length - 1, currentIndex + direction));

        // Capture current scroll position and content dimensions
        const scrollInfo = this.captureScrollInfo();

        this.currentSettings.lineWidth = widths[newIndex];
        document.getElementById('line-width-display').textContent = this.currentSettings.lineWidth.charAt(0).toUpperCase() + this.currentSettings.lineWidth.slice(1);

        this.applyContentStyles();
        this.saveThemeSettings();
        
        // Restore scroll position after line width change with delay for CSS animation to complete (0.3s)
        setTimeout(() => {
            this.restoreScrollPosition(scrollInfo);
            
            // Update note display modes after scroll restoration
            if (this.readingInterface && this.readingInterface.notesManager) {
                this.readingInterface.notesManager.refreshAllNoteDisplayModes();
            }
        }, 350); // Wait longer than the 300ms CSS transition on book-content max-width
    }

    updateDisplayValues() {
        // Update controls with current settings
        const fontSizeDisplay = document.getElementById('font-size-display');
        const lineSpacingDisplay = document.getElementById('line-spacing-display');
        const fontFamilySelect = document.getElementById('font-family-select');
        const lineWidthDisplay = document.getElementById('line-width-display');

        if (fontSizeDisplay) fontSizeDisplay.textContent = `${this.currentSettings.fontSize}px`;
        if (lineSpacingDisplay) lineSpacingDisplay.textContent = this.currentSettings.lineSpacing.toFixed(1);
        if (fontFamilySelect) fontFamilySelect.value = this.currentSettings.fontFamily;
        if (lineWidthDisplay) lineWidthDisplay.textContent = this.currentSettings.lineWidth.charAt(0).toUpperCase() + this.currentSettings.lineWidth.slice(1);

        // Set active theme button
        document.querySelectorAll('.theme-button').forEach(btn => {
            btn.classList.remove('active', 'active-theme');
            if (btn.dataset.theme === this.currentTheme) {
                btn.classList.add('active', 'active-theme');
            }
        });
    }

    applyContentStyles() {
        if (this.readingInterface.isPdfMode) return;
        const content = document.getElementById('book-content');
        if (!content) return;

        // Apply base styles to the main book-content container
        content.style.fontSize = `${this.currentSettings.fontSize}px`;
        content.style.lineHeight = this.currentSettings.lineSpacing;
        content.style.fontFamily = this.currentSettings.fontFamily;

        // Apply line width by adding/removing CSS classes
        content.classList.remove('line-width-narrow', 'line-width-medium', 'line-width-wide', 'line-width-full');
        content.classList.add(`line-width-${this.currentSettings.lineWidth}`);

        // Apply base font size and proportional sizes to headings and special elements
        const baseFontSize = this.currentSettings.fontSize;

        // Apply styles directly to all elements in book-content (since there might not be .book-content divs)
        // This handles both modular and original implementations

        // Scale headings proportionally
        const h1Elements = content.querySelectorAll('h1');
        h1Elements.forEach(h1 => {
            h1.style.fontSize = `${baseFontSize * 2.2}px`; // ~40px when base is 18px
            h1.style.fontFamily = this.currentSettings.fontFamily;
            h1.style.lineHeight = this.currentSettings.lineSpacing;
        });

        const h2Elements = content.querySelectorAll('h2');
        h2Elements.forEach(h2 => {
            h2.style.fontSize = `${baseFontSize * 1.55}px`; // ~28px when base is 18px
            h2.style.fontFamily = this.currentSettings.fontFamily;
            h2.style.lineHeight = this.currentSettings.lineSpacing;
        });

        const h3Elements = content.querySelectorAll('h3');
        h3Elements.forEach(h3 => {
            h3.style.fontSize = `${baseFontSize * 1.55}px`; // ~28px when base is 18px
            h3.style.fontFamily = this.currentSettings.fontFamily;
            h3.style.lineHeight = this.currentSettings.lineSpacing;
        });

        const h4Elements = content.querySelectorAll('h4, h5, h6');
        h4Elements.forEach(h => {
            h.style.fontSize = `${baseFontSize * 1.2}px`; // ~22px when base is 18px
            h.style.fontFamily = this.currentSettings.fontFamily;
            h.style.lineHeight = this.currentSettings.lineSpacing;
        });

        // Scale Project Gutenberg specific header elements
        const pgHeaderElements = content.querySelectorAll('[id*="pg-header"], [id*="pg-machine"]');
        pgHeaderElements.forEach(element => {
            element.style.fontSize = `${baseFontSize * 1.1}px`; // ~20px when base is 18px
            element.style.fontFamily = this.currentSettings.fontFamily;
            element.style.lineHeight = this.currentSettings.lineSpacing;
        });

        // Scale table of contents elements
        const tocElements = content.querySelectorAll('.toc, .toc p, .toc a');
        tocElements.forEach(element => {
            element.style.setProperty('font-size', `${baseFontSize * 1.0}px`, 'important');
            element.style.setProperty('font-family', this.currentSettings.fontFamily, 'important');
            element.style.setProperty('line-height', this.currentSettings.lineSpacing, 'important');
        });

        // Scale all p and a elements in the book content
        const pElements = content.querySelectorAll('p');
        pElements.forEach(p => {
            p.style.setProperty('font-size', `${baseFontSize * 1.0}px`, 'important');
            p.style.setProperty('font-family', this.currentSettings.fontFamily, 'important');
            p.style.setProperty('line-height', this.currentSettings.lineSpacing, 'important');
        });

        const aElements = content.querySelectorAll('a');
        aElements.forEach(a => {
            a.style.setProperty('font-size', `${baseFontSize * 1.0}px`, 'important');
            a.style.setProperty('font-family', this.currentSettings.fontFamily, 'important');
            a.style.setProperty('line-height', this.currentSettings.lineSpacing, 'important');
        });

        // Apply to div and span elements as well
        const divElements = content.querySelectorAll('div');
        divElements.forEach(div => {
            div.style.fontSize = `${baseFontSize}px`;
            div.style.fontFamily = this.currentSettings.fontFamily;
            div.style.lineHeight = this.currentSettings.lineSpacing;
        });

        const spanElements = content.querySelectorAll('span');
        spanElements.forEach(span => {
            span.style.fontSize = `${baseFontSize}px`;
            span.style.fontFamily = this.currentSettings.fontFamily;
            span.style.lineHeight = this.currentSettings.lineSpacing;
        });

        // Also handle specific .book-content divs if they exist (for backward compatibility)
        const bookContentDivs = content.querySelectorAll('.book-content');
        bookContentDivs.forEach(bookContentDiv => {
            bookContentDiv.style.fontSize = `${this.currentSettings.fontSize}px`;
            bookContentDiv.style.lineHeight = this.currentSettings.lineSpacing;
            bookContentDiv.style.fontFamily = this.currentSettings.fontFamily;
        });

        // Refresh highlight styling to match updated content styles
        if (this.readingInterface && this.readingInterface.notesManager) {
            this.readingInterface.notesManager.refreshHighlightStyling();
        }

    }

    applySettings() {
        const allowedFonts = [
            "'Source Serif Pro', Georgia, serif",
            'Georgia, serif',
            "'Literata', Georgia, serif",
            "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
            "'Open Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
            "'OpenDyslexic', -apple-system, BlinkMacSystemFont, sans-serif"
        ];
        const allowedWidths = ['narrow', 'medium', 'wide'];
        if (!allowedFonts.includes(this.currentSettings.fontFamily)) {
            this.currentSettings.fontFamily = allowedFonts[0];
        }
        if (!allowedWidths.includes(this.currentSettings.lineWidth)) {
            this.currentSettings.lineWidth = 'medium';
        }

        this.currentSettings.fontSize = Math.max(12, Math.min(32, this.currentSettings.fontSize));
        this.currentSettings.lineSpacing = Math.max(1.0, Math.min(2.5, this.currentSettings.lineSpacing));
        this.setTheme(this.currentTheme);
        this.applyContentStyles();
    }

    initializeTooltips() {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    }

    updateTooltip(element, text) {
        if (!element) return;
        element.setAttribute('data-bs-title', text);
        element.setAttribute('data-bs-placement', 'bottom');
        const tooltip = bootstrap.Tooltip.getInstance(element);
        if (tooltip) {
            tooltip.setContent({ '.tooltip-inner': text });
        } else if (element.getAttribute('data-bs-toggle') === 'tooltip') {
            new bootstrap.Tooltip(element, { placement: 'bottom' });
        }
    }

    initializePaneClasses() {
        const leftPane = document.getElementById('left-pane');
        const rightPane = document.getElementById('right-pane');
        const centerPane = document.querySelector('.center-pane');
        const backButton = document.getElementById('back-to-library-btn');
        const externalRightToggle = document.getElementById('external-right-toggle-btn');
        const headerRightControls = document.getElementById('header-right-controls');
        const rightPaneHeader = document.querySelector('.right-pane-header');
        
        if (leftPane) leftPane.classList.add('reading-interface-pane');
        if (rightPane) rightPane.classList.add('reading-interface-pane');
        
        if (!leftPane || !rightPane || !centerPane) return;

        if (backButton) {
            const leftPaneNav = document.querySelector('.left-pane-nav');
            const headerLeftControls = document.getElementById('header-left-controls');
            if (leftPane.classList.contains('collapsed')) {
                if (headerLeftControls) {
                    headerLeftControls.appendChild(backButton);
                }
            } else if (leftPaneNav) {
                leftPaneNav.insertBefore(backButton, leftPaneNav.firstElementChild);
            }
        }
        
        // Auto-close left panel on mobile screens (< 991.98px)
        if (window.innerWidth < 991.98 && !leftPane.classList.contains('collapsed')) {
            this.toggleLeftPane();
        }
        
        // Check initial pane states and apply appropriate classes
        if (!leftPane.classList.contains('collapsed')) {
            centerPane.classList.add('with-left-pane');
        }
        if (!rightPane.classList.contains('collapsed')) {
            centerPane.classList.add('with-right-pane');
            document.body.classList.add('right-pane-open');
        }

        if (externalRightToggle && headerRightControls && rightPaneHeader) {
            if (rightPane.classList.contains('collapsed')) {
                headerRightControls.appendChild(externalRightToggle);
                externalRightToggle.setAttribute('aria-label', 'Show Right Panel');
                this.updateTooltip(externalRightToggle, 'Show Right Panel');
            } else {
                rightPaneHeader.appendChild(externalRightToggle);
                externalRightToggle.setAttribute('aria-label', 'Hide Right Panel');
                this.updateTooltip(externalRightToggle, 'Hide Right Panel');
            }
        }

        // Update both-panes-collapsed state for full-width scrolling
        this.updateBothPanesCollapsedState();
    }

    showSelectionToolbar(x, y) {
        if (this.selectionPopup) {
            this.selectionPopup.showAt(x, y);
            return;
        }

        const toolbar = document.getElementById('pyri-selection-toolbar');
        if (!toolbar) return;

        toolbar.style.display = 'flex';
        toolbar.style.visibility = 'visible';
        toolbar.style.opacity = '1';
        toolbar.classList.add('animate-fade-in');
    }

    hideSelectionToolbar() {
        if (this.selectionPopup) {
            this.selectionPopup.hide();
        } else {
            const toolbar = document.getElementById('pyri-selection-toolbar');
            if (toolbar) {
                toolbar.style.display = 'none';
                toolbar.style.visibility = 'hidden';
                toolbar.style.opacity = '0';
                toolbar.classList.remove('animate-fade-in');
            }
        }
        
        // Clear current highlight data when toolbar is hidden
        if (this.readingInterface && this.readingInterface.eventManager) {
            this.readingInterface.eventManager.currentHighlightData = null;
        }
    }

    showLoadingSpinner(container, message = 'Loading...') {
        const spinner = document.createElement('div');
        spinner.className = 'text-center py-4 loading-spinner';
        spinner.innerHTML = `
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">${message}</span>
            </div>
            <p class="mt-2 text-muted">${message}</p>
        `;
        
        container.innerHTML = '';
        container.appendChild(spinner);
        
        return spinner;
    }

    hideLoadingSpinner(container) {
        const spinner = container.querySelector('.loading-spinner');
        if (spinner) {
            spinner.remove();
        }
    }

    showError(container, message, retryCallback = null) {
        const errorDiv = document.createElement('div');
        errorDiv.className = 'alert alert-danger text-center';
        errorDiv.innerHTML = `
            <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
            <h5>Error</h5>
            <p>${message}</p>
            ${retryCallback ? '<button class="btn btn-primary retry-btn">Try Again</button>' : ''}
        `;

        if (retryCallback) {
            errorDiv.querySelector('.retry-btn').addEventListener('click', retryCallback);
        }

        container.innerHTML = '';
        container.appendChild(errorDiv);
    }

    debounce(func, delay) {
        let timeoutId;
        return function (...args) {
            clearTimeout(timeoutId);
            timeoutId = setTimeout(() => func.apply(this, args), delay);
        };
    }

    saveSettingsDebounced = this.debounce(async () => {
        await this.saveThemeSettings();
    }, 1000);

    async saveThemeSettings() {
        if (!this.readingInterface.bookId) {
            log.error('Book ID is not set');
            return;
        }

        try {

            const requestData = {
                book_id: this.readingInterface.bookId,
                theme: this.currentSettings.theme,
                fontSize: this.currentSettings.fontSize,
                lineSpacing: this.currentSettings.lineSpacing,
                lineWidth: this.currentSettings.lineWidth,
                fontFamily: this.currentSettings.fontFamily
            };
            
            // Use ReadingApi to save theme settings
            const data = await this.readingApi.readingInterfacePost('save_theme_settings', requestData);
            if (!data.success) {
                log.error('Error saving theme settings:', data.message);
            }
        } catch (error) {
            log.error('Error saving theme settings:', error);
        }
    }

    // Apply loaded theme settings from API
    applyLoadedSettings(settings) {
        if (!settings) return;
        const allowedFonts = [
            "'Source Serif Pro', Georgia, serif",
            'Georgia, serif',
            "'Literata', Georgia, serif",
            "Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
            "'Open Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
            "'OpenDyslexic', -apple-system, BlinkMacSystemFont, sans-serif"
        ];
        const allowedWidths = ['narrow', 'medium', 'wide'];
        
        // Apply theme
        if (settings.theme) {
            this.currentSettings.theme = settings.theme;
            this.currentTheme = settings.theme;
            this.setTheme(settings.theme);
        }
        
        // Apply font size
        if (settings.fontSize) {
            this.currentSettings.fontSize = Math.max(12, Math.min(32, settings.fontSize));
            const fontSizeDisplay = document.getElementById('font-size-display');
            if (fontSizeDisplay) {
                fontSizeDisplay.textContent = `${this.currentSettings.fontSize}px`;
            }
        }
        
        // Apply line spacing
        if (settings.lineSpacing) {
            this.currentSettings.lineSpacing = Math.max(1.0, Math.min(2.5, settings.lineSpacing));
            const lineSpacingDisplay = document.getElementById('line-spacing-display');
            if (lineSpacingDisplay) {
                lineSpacingDisplay.textContent = this.currentSettings.lineSpacing.toFixed(1);
            }
        }
        
        // Apply line width
        if (settings.lineWidth) {
            this.currentSettings.lineWidth = allowedWidths.includes(settings.lineWidth)
                ? settings.lineWidth
                : 'medium';
            const lineWidthDisplay = document.getElementById('line-width-display');
            if (lineWidthDisplay) {
                lineWidthDisplay.textContent = this.currentSettings.lineWidth.charAt(0).toUpperCase()
                    + this.currentSettings.lineWidth.slice(1);
            }
        }
        
        // Apply font family
        if (settings.fontFamily) {
            this.currentSettings.fontFamily = allowedFonts.includes(settings.fontFamily)
                ? settings.fontFamily
                : allowedFonts[0];
        }

        const fontFamilySelect = document.getElementById('font-family-select');
        if (fontFamilySelect) {
            fontFamilySelect.value = this.currentSettings.fontFamily;
        }
        
        // Apply all content styles
        this.applyContentStyles();
    }

    // Responsive utilities
    isMobile() {
        return window.innerWidth < 768;
    }

    isTablet() {
        return window.innerWidth >= 768 && window.innerWidth < 1024;
    }

    isDesktop() {
        return window.innerWidth >= 1024;
    }

    // Animation utilities
    fadeIn(element, duration = 300) {
        element.style.opacity = '0';
        element.style.display = 'block';
        
        let start = performance.now();
        
        function animate(currentTime) {
            const elapsed = currentTime - start;
            const progress = Math.min(elapsed / duration, 1);
            
            element.style.opacity = progress;
            
            if (progress < 1) {
                requestAnimationFrame(animate);
            }
        }
        
        requestAnimationFrame(animate);
    }

    fadeOut(element, duration = 300) {
        let start = performance.now();
        const initialOpacity = parseFloat(getComputedStyle(element).opacity) || 1;
        
        function animate(currentTime) {
            const elapsed = currentTime - start;
            const progress = Math.min(elapsed / duration, 1);
            
            element.style.opacity = initialOpacity * (1 - progress);
            
            if (progress < 1) {
                requestAnimationFrame(animate);
            } else {
                element.style.display = 'none';
            }
        }
        
        requestAnimationFrame(animate);
    }

    slideDown(element, duration = 300) {
        element.style.height = '0';
        element.style.overflow = 'hidden';
        element.style.display = 'block';
        
        const targetHeight = element.scrollHeight;
        let start = performance.now();
        
        function animate(currentTime) {
            const elapsed = currentTime - start;
            const progress = Math.min(elapsed / duration, 1);
            
            element.style.height = (targetHeight * progress) + 'px';
            
            if (progress < 1) {
                requestAnimationFrame(animate);
            } else {
                element.style.height = '';
                element.style.overflow = '';
            }
        }
        
        requestAnimationFrame(animate);
    }

    slideUp(element, duration = 300) {
        const initialHeight = element.scrollHeight;
        let start = performance.now();
        
        element.style.height = initialHeight + 'px';
        element.style.overflow = 'hidden';
        
        function animate(currentTime) {
            const elapsed = currentTime - start;
            const progress = Math.min(elapsed / duration, 1);
            
            element.style.height = (initialHeight * (1 - progress)) + 'px';
            
            if (progress < 1) {
                requestAnimationFrame(animate);
            } else {
                element.style.display = 'none';
                element.style.height = '';
                element.style.overflow = '';
            }
        }
        
        requestAnimationFrame(animate);
    }

    /**
     * Show Bootstrap toast notification
     */
    showNotification(message, type = 'info') {
        // Create toast container if it doesn't exist
        let toastContainer = document.getElementById('reading-toast-container');
        if (!toastContainer) {
            toastContainer = document.createElement('div');
            toastContainer.id = 'reading-toast-container';
            toastContainer.className = 'position-fixed top-0 end-0 p-3';
            toastContainer.style.zIndex = '1055';
            document.body.appendChild(toastContainer);
        }

        const toastId = 'reading-toast-' + Date.now();
        const bgClass = type === 'success' ? 'bg-success' : type === 'error' ? 'bg-danger' : 'bg-info';
        const iconClass = type === 'success' ? 'bi-check-circle' : type === 'error' ? 'bi-exclamation-circle' : 'bi-info-circle';

        const toastHtml = `
            <div class="toast ${bgClass} text-white" id="${toastId}" role="alert">
                <div class="toast-body d-flex align-items-center">
                    <i class="bi ${iconClass} me-2"></i>
                    <span>${this.escapeHtml(message)}</span>
                </div>
            </div>
        `;

        toastContainer.insertAdjacentHTML('afterbegin', toastHtml);

        const toastElement = document.getElementById(toastId);
        const toast = new bootstrap.Toast(toastElement, { autohide: true, delay: 4000 });

        toast.show();
        toastElement.addEventListener('hidden.bs.toast', () => toastElement.remove());
    }

    /**
     * Escape HTML to prevent XSS
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    toggleLeftPane() {
        const leftPane = document.getElementById('left-pane');
        const centerPane = document.querySelector('.center-pane');
        const toggleButton = document.getElementById('sidebar-toggle');
        const leftPaneNav = document.querySelector('.left-pane-nav');
        const headerLeftControls = document.getElementById('header-left-controls');
        const backButton = document.getElementById('back-to-library-btn');

        if (!leftPane || !centerPane || !toggleButton || !leftPaneNav || !headerLeftControls || !backButton) {
            log.error('Sidebar elements not found');
            return;
        }

        // Toggle the collapsed state on both panes and button
        leftPane.classList.toggle('collapsed');
        centerPane.classList.toggle('collapsed');
        toggleButton.classList.toggle('collapsed');

        // Toggle with-left-pane class for max-width management
        if (leftPane.classList.contains('collapsed')) {
            centerPane.classList.remove('with-left-pane');
        } else {
            centerPane.classList.add('with-left-pane');
        }

        // Move button between containers based on collapsed state
        if (leftPane.classList.contains('collapsed')) {
            // Left pane is collapsed - move back + toggle to header-left-controls
            headerLeftControls.appendChild(backButton);
            headerLeftControls.appendChild(toggleButton);
        } else {
            // Left pane is expanded - move back + toggle back to left-pane-nav
            leftPaneNav.appendChild(backButton);
            leftPaneNav.appendChild(toggleButton);
        }

        const leftLabel = leftPane.classList.contains('collapsed') ? 'Show Left Panel' : 'Hide Left Panel';
        toggleButton.setAttribute('aria-label', leftLabel);
        this.updateTooltip(toggleButton, leftLabel);

        // Update both-panes-collapsed state for full-width scrolling
        this.updateBothPanesCollapsedState();
    }

    /**
     * Update body class when both panes are collapsed to enable full-width scrolling
     */
    updateBothPanesCollapsedState() {
        const leftCollapsed = this.leftPane?.classList.contains('collapsed');
        const rightCollapsed = this.rightPane?.classList.contains('collapsed');

        if (leftCollapsed && rightCollapsed) {
            document.body.classList.add('both-panes-collapsed');
        } else {
            document.body.classList.remove('both-panes-collapsed');
        }
    }

    toggleRightPane() {
        const rightPane = document.getElementById('right-pane');
        const centerPane = document.querySelector('.center-pane');
        const externalRightToggle = document.getElementById('external-right-toggle-btn');
        const headerRightControls = document.getElementById('header-right-controls');
        const rightPaneHeader = document.querySelector('.right-pane-header');

        if (!rightPane || !centerPane || !externalRightToggle || !headerRightControls || !rightPaneHeader) {
            log.error('Right pane elements not found');
            return;
        }

        const wasCollapsed = rightPane.classList.contains('collapsed');

        // Feature 044: Capture currently visible note BEFORE any DOM changes
        let noteIdToScrollTo = null;
        if (wasCollapsed && this.readingInterface && this.readingInterface.notesManager) {
            noteIdToScrollTo = this.readingInterface.notesManager.getCurrentlyVisibleNote();
        }

        rightPane.classList.toggle('collapsed');

        if (!rightPane.classList.contains('collapsed')) {
            // Right pane is now visible - add margin to center pane and update toggle button
            centerPane.classList.add('with-right-pane');
            document.body.classList.add('right-pane-open');

            if (externalRightToggle) {
                externalRightToggle.classList.add('pane-open');
                externalRightToggle.setAttribute('aria-label', 'Hide Right Panel');
                this.updateTooltip(externalRightToggle, 'Hide Right Panel');
                rightPaneHeader.appendChild(externalRightToggle);
            }

            // Feature 044: If pane was previously closed, scroll to the captured note
            if (noteIdToScrollTo) {
                // Wait for pane animation to complete
                setTimeout(() => {
                    // Switch to Notes tab first (if not already active)
                    const notesTab = document.querySelector('.right-pane .pane-tab[data-target="notes-tab"]');
                    if (notesTab && !notesTab.classList.contains('active')) {
                        notesTab.click();

                        // Wait for DOM to update using requestAnimationFrame
                        requestAnimationFrame(() => {
                            requestAnimationFrame(() => {
                                // Now scroll after layout is complete
                                this.readingInterface.notesManager.scrollToNoteInRightPane(noteIdToScrollTo);
                            });
                        });
                    } else {
                        // Notes tab already active, scroll immediately
                        this.readingInterface.notesManager.scrollToNoteInRightPane(noteIdToScrollTo);
                    }
                }, 500); // Wait for pane animation to complete
            }
        } else {
            // Right pane is now hidden - remove margin and reset toggle button
            centerPane.classList.remove('with-right-pane');
            document.body.classList.remove('right-pane-open');

            if (externalRightToggle) {
                externalRightToggle.classList.remove('pane-open');
                externalRightToggle.setAttribute('aria-label', 'Show Right Panel');
                this.updateTooltip(externalRightToggle, 'Show Right Panel');
                headerRightControls.appendChild(externalRightToggle);
            }
        }

        // Update note display modes after right pane toggle with a delay for CSS animation to complete (0.3s)
        if (this.readingInterface && this.readingInterface.notesManager) {
            setTimeout(() => {
                this.readingInterface.notesManager.updateAllFloatingNotePositions();
            }, 350); // Wait longer than the 300ms CSS transition
        }

        // Update both-panes-collapsed state for full-width scrolling
        this.updateBothPanesCollapsedState();
    }


    getTextNodes(element) {
        const textNodes = [];
        const walker = document.createTreeWalker(
            element,
            NodeFilter.SHOW_TEXT,
            {
                acceptNode: (node) => {
                    // Skip empty text nodes and those in script/style tags
                    if (!node.textContent.trim() || 
                        node.parentNode.tagName === 'SCRIPT' || 
                        node.parentNode.tagName === 'STYLE') {
                        return NodeFilter.FILTER_REJECT;
                    }
                    return NodeFilter.FILTER_ACCEPT;
                }
            }
        );

        let node;
        while (node = walker.nextNode()) {
            textNodes.push(node);
        }
        return textNodes;
    }

    captureScrollInfo() {
        const bookContent = document.getElementById('book-content');
        if (!bookContent) return null;

        const currentScroll = this.readingInterface.getScrollTop();
        const viewportHeight = window.innerHeight;
        const viewportCenter = currentScroll + (viewportHeight / 2);
        
        // Find a reference element near the viewport center
        let referenceElement = null;
        let minDistance = Infinity;
        
        // Look for paragraphs, headings, or other substantial elements
        const elements = bookContent.querySelectorAll('p, h1, h2, h3, h4, h5, h6, div[data-highlight-id], span[data-highlight-id]');
        
        for (const element of elements) {
            const rect = element.getBoundingClientRect();
            const elementTop = rect.top + currentScroll;
            const elementCenter = elementTop + (rect.height / 2);
            const distance = Math.abs(elementCenter - viewportCenter);
            
            if (distance < minDistance && rect.height > 0 && element.textContent.trim()) {
                minDistance = distance;
                referenceElement = element;
            }
        }
        
        // Calculate offset of reference element from viewport top
        let referenceOffset = 0;
        if (referenceElement) {
            const rect = referenceElement.getBoundingClientRect();
            referenceOffset = rect.top; // Distance from viewport top
        }
        
        return {
            scrollPosition: currentScroll,
            contentHeight: bookContent.scrollHeight,
            contentWidth: bookContent.clientWidth,
            referenceElement: referenceElement,
            referenceOffset: referenceOffset,
            viewportHeight: viewportHeight
        };
    }

    restoreScrollPosition(scrollInfo) {
        if (!scrollInfo) return;
        
        const bookContent = document.getElementById('book-content');
        if (!bookContent) return;
        
        let newScrollPosition = scrollInfo.scrollPosition;
        
        // If we have a reference element, use it for precise positioning
        if (scrollInfo.referenceElement && scrollInfo.referenceElement.parentNode) {
            try {
                const rect = scrollInfo.referenceElement.getBoundingClientRect();
                const elementCurrentTop = rect.top + this.readingInterface.getScrollTop();
                
                // Calculate where we want the element to be (same offset from viewport top)
                const targetScrollPosition = elementCurrentTop - scrollInfo.referenceOffset;
                
                // Use the reference element position if it's reasonable
                if (targetScrollPosition >= 0 && targetScrollPosition <= bookContent.scrollHeight - window.innerHeight) {
                    newScrollPosition = targetScrollPosition;
                } else {
                    // Fallback to proportional method if reference element positioning fails
                    const newContentHeight = bookContent.scrollHeight;
                    newScrollPosition = scrollInfo.scrollPosition * newContentHeight / scrollInfo.contentHeight;
                }
            } catch (error) {
                // Fallback to proportional method if reference element is no longer valid
                const newContentHeight = bookContent.scrollHeight;
                newScrollPosition = scrollInfo.scrollPosition * newContentHeight / scrollInfo.contentHeight;
            }
        } else {
            // Fallback to proportional method if no reference element
            const newContentHeight = bookContent.scrollHeight;
            newScrollPosition = scrollInfo.scrollPosition * newContentHeight / scrollInfo.contentHeight;
        }
        
        window.scrollTo({
            top: Math.max(0, Math.min(newScrollPosition, bookContent.scrollHeight - window.innerHeight)),
            behavior: 'smooth'
        });
    }
}
