/**
 * MarksManager - Handles confusion mark creation and display
 */
export class MarksManager {
    constructor(readingInterface, readingApi) {
        this.readingInterface = readingInterface;
        this.readingApi = readingApi;
        this.marks = [];
        this.isCreating = false;
    }

    initialize() {
        this.bindMarkButton();
        this.bindKeyboardShortcut();
    }

    bindMarkButton() {
        const btn = document.getElementById('mark-confusion-btn');
        if (btn) {
            btn.addEventListener('click', () => this.createMark());
        }
    }

    bindKeyboardShortcut() {
        document.addEventListener('keydown', (e) => {
            // M key (not in text input)
            if (e.key === 'm' || e.key === 'M') {
                const active = document.activeElement;
                const isInput = active && (active.tagName === 'TEXTAREA' || active.tagName === 'INPUT' || active.isContentEditable);
                if (!isInput && !e.ctrlKey && !e.metaKey && !e.altKey) {
                    e.preventDefault();
                    this.createMark();
                }
            }
        });
    }

    async createMark() {
        if (this.isCreating) return;
        this.isCreating = true;

        try {
            // Get current reading position
            const position = this.getCurrentPosition();

            const token = localStorage.getItem('auth_token');
            const response = await fetch('/api/marks---?action=create_mark', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${token}`,
                    'User-Agent': 'Puppeteer'
                },
                body: JSON.stringify({
                    book_id: this.readingInterface.bookId,
                    session_id: this.getSessionId(),
                    chapter_id: this.readingInterface.currentChapter,
                    paragraph_index: position.paragraphIndex,
                    character_offset: position.characterOffset,
                    surrounding_content: position.surroundingContent,
                    heartbeat_state: 'confused',
                    created_at: new Date().toISOString()
                })
            });

            const data = await response.json();
            if (data.success) {
                this.marks.push(data.data);
                this.showMarkFeedback();
                this.renderMarkPin(data.data);

                if (typeof log !== 'undefined') {
                    log.info('Mark created successfully', data.data);
                }
            } else {
                if (typeof log !== 'undefined') {
                    log.error('Failed to create mark:', data.error);
                } else {
                    console.error('Failed to create mark:', data.error);
                }
            }
        } catch (err) {
            if (typeof log !== 'undefined') {
                log.error('Error creating mark:', err);
            } else {
                console.error('Error creating mark:', err);
            }
        } finally {
            this.isCreating = false;
        }
    }

    getCurrentPosition() {
        // Find the paragraph closest to the center of the viewport
        const centerPane = document.querySelector('.center-pane');
        const viewportCenter = centerPane ? centerPane.scrollTop + (centerPane.clientHeight / 2) : window.innerHeight / 2;

        const paragraphs = document.querySelectorAll('.chapter-container p, .chapter-container .paragraph');
        let closestParagraph = null;
        let closestDistance = Infinity;
        let paragraphIndex = 0;

        paragraphs.forEach((p, index) => {
            const rect = p.getBoundingClientRect();
            const centerPaneRect = centerPane ? centerPane.getBoundingClientRect() : { top: 0 };
            const pCenter = rect.top - centerPaneRect.top + centerPane.scrollTop + rect.height / 2;
            const distance = Math.abs(pCenter - viewportCenter);
            if (distance < closestDistance) {
                closestDistance = distance;
                closestParagraph = p;
                paragraphIndex = index;
            }
        });

        // Get surrounding content (up to 500 chars)
        let surroundingContent = '';
        if (closestParagraph) {
            surroundingContent = closestParagraph.textContent.substring(0, 500);
        }

        return {
            paragraphIndex,
            characterOffset: 0,
            surroundingContent
        };
    }

    getSessionId() {
        // Try to get J2 session ID
        if (this.readingInterface.journey2Session && this.readingInterface.journey2Session.sessionId) {
            return this.readingInterface.journey2Session.sessionId;
        }
        return null;
    }

    showMarkFeedback() {
        // Show brief visual feedback
        const btn = document.getElementById('mark-confusion-btn');
        if (btn) {
            btn.classList.add('mark-active');
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = 'bi bi-pin-angle-fill';
            }
            setTimeout(() => {
                btn.classList.remove('mark-active');
                if (icon) {
                    icon.className = 'bi bi-pin-angle';
                }
            }, 1500);
        }

        // Show toast notification
        this.showToast('Confusion point marked');
    }

    showToast(message) {
        const toast = document.createElement('div');
        toast.className = 'mark-toast';
        toast.textContent = message;
        toast.style.cssText = `
            position: fixed;
            bottom: 80px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0,0,0,0.8);
            color: white;
            padding: 8px 20px;
            border-radius: 20px;
            font-size: 13px;
            z-index: 9999;
            opacity: 0;
            transition: opacity 0.3s;
        `;
        document.body.appendChild(toast);
        requestAnimationFrame(() => { toast.style.opacity = '1'; });
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 2000);
    }

    renderMarkPin(markData) {
        // Add a small pin icon in the margin near the marked paragraph
        const paragraphs = document.querySelectorAll('.chapter-container p, .chapter-container .paragraph');
        const targetParagraph = paragraphs[markData.paragraph_index];
        if (!targetParagraph) return;

        const pin = document.createElement('span');
        pin.className = 'mark-pin-icon';
        pin.innerHTML = '<i class="bi bi-pin-angle-fill"></i>';
        pin.title = `Marked as confused at ${new Date(markData.created_at).toLocaleTimeString()}`;
        pin.dataset.markId = markData.id;
        pin.style.cssText = `
            position: absolute;
            left: -30px;
            color: #dc3545;
            font-size: 16px;
            cursor: pointer;
            opacity: 0.7;
            transition: opacity 0.2s;
        `;
        pin.addEventListener('mouseenter', () => { pin.style.opacity = '1'; });
        pin.addEventListener('mouseleave', () => { pin.style.opacity = '0.7'; });

        // Make paragraph position relative for pin placement
        if (getComputedStyle(targetParagraph).position === 'static') {
            targetParagraph.style.position = 'relative';
        }
        targetParagraph.prepend(pin);
    }
}
