export class SelectionPopup {
    constructor({ toolbarId = 'pyri-selection-toolbar', uiManager = null } = {}) {
        this.toolbarId = toolbarId;
        this.uiManager = uiManager;
        this.toolbar = document.getElementById(this.toolbarId);
        this.isVisible = false;

        this.handleKeydown = this.handleKeydown.bind(this);

        if (this.toolbar) {
            this.toolbar.setAttribute('role', 'toolbar');
            this.toolbar.setAttribute('aria-label', 'Selection actions');

            this.toolbar.querySelectorAll('button').forEach((button) => {
                if (!button.getAttribute('aria-label') && button.title) {
                    button.setAttribute('aria-label', button.title);
                }
            });

            this.toolbar.addEventListener('keydown', this.handleKeydown);
        }
    }

    showAt(x, y) {
        if (!this.toolbar) return;

        const isMobile = this.uiManager && typeof this.uiManager.isMobile === 'function'
            ? this.uiManager.isMobile()
            : window.innerWidth < 768;

        this.applyPosition(x, y, isMobile);

        this.toolbar.style.display = 'flex';
        this.toolbar.style.visibility = 'visible';
        this.toolbar.style.opacity = '1';
        this.toolbar.classList.add('animate-fade-in');

        if (isMobile) {
            this.toolbar.style.minHeight = '50px';
            this.toolbar.style.padding = '10px 15px';
        } else {
            this.toolbar.style.minHeight = '';
            this.toolbar.style.padding = '';
        }

        this.isVisible = true;
        this.focusFirstButton();
    }

    hide() {
        if (!this.toolbar) return;

        this.toolbar.style.display = 'none';
        this.toolbar.style.visibility = 'hidden';
        this.toolbar.style.opacity = '0';
        this.toolbar.classList.remove('animate-fade-in');

        this.isVisible = false;
    }

    applyPosition(x, y, isMobile) {
        if (!this.toolbar) return;

        const previousDisplay = this.toolbar.style.display;
        const previousVisibility = this.toolbar.style.visibility;

        this.toolbar.style.visibility = 'hidden';
        this.toolbar.style.display = 'flex';

        const toolbarWidth = this.toolbar.offsetWidth || (isMobile ? 200 : 150);
        const toolbarHeight = this.toolbar.offsetHeight || (isMobile ? 50 : 40);
        const margin = isMobile ? 15 : 10;

        let left = x - toolbarWidth / 2;
        let top = y - toolbarHeight - margin;

        const minLeft = margin;
        const maxLeft = window.innerWidth - toolbarWidth - margin;
        left = Math.max(minLeft, Math.min(maxLeft, left));

        if (isMobile) {
            if (y > window.innerHeight / 2) {
                if (top < margin) {
                    top = y + margin + 20;
                }
            } else {
                top = y + margin + 20;
            }
        } else if (top < margin) {
            top = y + margin + 20;
        }

        this.toolbar.style.left = `${left}px`;
        this.toolbar.style.top = `${top}px`;

        this.toolbar.style.display = previousDisplay;
        this.toolbar.style.visibility = previousVisibility;
    }

    focusFirstButton() {
        if (!this.toolbar) return;

        const firstButton = this.toolbar.querySelector('button');
        if (firstButton) {
            firstButton.focus({ preventScroll: true });
        }
    }

    handleKeydown(event) {
        if (!this.toolbar) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            if (this.uiManager) {
                this.uiManager.hideSelectionToolbar();
            } else {
                this.hide();
            }
            window.getSelection().removeAllRanges();
            return;
        }

        if (event.key === 'Enter' || event.key === ' ') {
            const activeElement = document.activeElement;
            if (activeElement && this.toolbar.contains(activeElement) && typeof activeElement.click === 'function') {
                event.preventDefault();
                activeElement.click();
            }
        }
    }
}
