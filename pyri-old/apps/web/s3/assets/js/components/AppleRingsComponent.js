/**
 * Apple Rings Progress Component
 * Reusable component for displaying reading progress with three rings:
 * - Outer ring: Reading Progress (yellow)
 * - Middle ring: Comprehension (green)
 * - Inner ring: Engagement (blue)
 */
class AppleRingsComponent {
    constructor(container, options = {}) {
        this.container = typeof container === 'string' ? document.getElementById(container) : container;
        if (!this.container) {
            throw new Error('AppleRingsComponent: Container element not found');
        }
        
        this.options = {
            size: options.size || 32,
            showTooltips: options.showTooltips !== false,
            animated: options.animated !== false,
            mode: options.mode || 'scores', // 'scores' (3 rings) or 'reading' (2 rings)
            colors: {
                reading: options.colors?.reading || '#F59E0B',     // Yellow
                comprehension: options.colors?.comprehension || '#10B981', // Green
                engagement: options.colors?.engagement || '#3B82F6',   // Blue
                book: options.colors?.book || '#3B82F6', // Blue
                chapter: options.colors?.chapter || '#F59E0B' // Yellow
            },
            ...options
        };
        
        this.progress = this.options.mode === 'reading'
            ? { book: 0, chapter: 0 }
            : { reading: 0, comprehension: 0, engagement: 0 };
        
        this.render();
        this.initializeTooltips();
    }
    
    render() {
        const size = this.options.size;
        const viewBox = `0 0 ${size} ${size}`;
        const center = size / 2;
        
        // Calculate ring radii based on size
        const outerRadius = (size / 2) - 2;
        const innerRadius = outerRadius - 4;
        const middleRadius = outerRadius - 3;

        const svg = this.options.mode === 'reading'
            ? `
            <svg width="${size}" height="${size}" viewBox="${viewBox}" class="apple-rings-svg">
                <!-- Outer ring - Book Progress -->
                <circle cx="${center}" cy="${center}" r="${outerRadius}"
                    stroke="#e5e7eb" stroke-width="2" fill="none" />
                <circle cx="${center}" cy="${center}" r="${outerRadius}"
                    stroke="${this.options.colors.book}" stroke-width="2" fill="none"
                    stroke-dasharray="${2 * Math.PI * outerRadius}"
                    stroke-dashoffset="${2 * Math.PI * outerRadius}"
                    stroke-linecap="round"
                    transform="rotate(-90 ${center} ${center})"
                    class="ring-outer" />

                <!-- Inner ring - Chapter Progress -->
                <circle cx="${center}" cy="${center}" r="${innerRadius}"
                    stroke="#e5e7eb" stroke-width="2" fill="none" />
                <circle cx="${center}" cy="${center}" r="${innerRadius}"
                    stroke="${this.options.colors.chapter}" stroke-width="2" fill="none"
                    stroke-dasharray="${2 * Math.PI * innerRadius}"
                    stroke-dashoffset="${2 * Math.PI * innerRadius}"
                    stroke-linecap="round"
                    transform="rotate(-90 ${center} ${center})"
                    class="ring-inner" />
            </svg>
            `
            : `
            <svg width="${size}" height="${size}" viewBox="${viewBox}" class="apple-rings-svg">
                <!-- Outer ring - Reading Progress -->
                <circle cx="${center}" cy="${center}" r="${outerRadius}"
                    stroke="#e5e7eb" stroke-width="2" fill="none" />
                <circle cx="${center}" cy="${center}" r="${outerRadius}"
                    stroke="${this.options.colors.reading}" stroke-width="2" fill="none"
                    stroke-dasharray="${2 * Math.PI * outerRadius}"
                    stroke-dashoffset="${2 * Math.PI * outerRadius}"
                    stroke-linecap="round"
                    transform="rotate(-90 ${center} ${center})"
                    class="ring-outer" />

                <!-- Middle ring - Comprehension -->
                <circle cx="${center}" cy="${center}" r="${middleRadius}"
                    stroke="#e5e7eb" stroke-width="2" fill="none" />
                <circle cx="${center}" cy="${center}" r="${middleRadius}"
                    stroke="${this.options.colors.comprehension}" stroke-width="2" fill="none"
                    stroke-dasharray="${2 * Math.PI * middleRadius}"
                    stroke-dashoffset="${2 * Math.PI * middleRadius}"
                    stroke-linecap="round"
                    transform="rotate(-90 ${center} ${center})"
                    class="ring-middle" />

                <!-- Inner ring - Engagement -->
                <circle cx="${center}" cy="${center}" r="${innerRadius}"
                    stroke="#e5e7eb" stroke-width="2" fill="none" />
                <circle cx="${center}" cy="${center}" r="${innerRadius}"
                    stroke="${this.options.colors.engagement}" stroke-width="2" fill="none"
                    stroke-dasharray="${2 * Math.PI * innerRadius}"
                    stroke-dashoffset="${2 * Math.PI * innerRadius}"
                    stroke-linecap="round"
                    transform="rotate(-90 ${center} ${center})"
                    class="ring-inner" />
            </svg>
            `;
        
        this.container.innerHTML = svg;
        this.container.classList.add('apple-rings-container');

        // Store references to rings for updates
        this.rings = this.options.mode === 'reading'
            ? {
                outer: this.container.querySelector('.ring-outer'),
                inner: this.container.querySelector('.ring-inner')
            }
            : {
                outer: this.container.querySelector('.ring-outer'),
                middle: this.container.querySelector('.ring-middle'),
                inner: this.container.querySelector('.ring-inner')
            };

        // Store circumferences for calculations
        this.circumferences = this.options.mode === 'reading'
            ? {
                outer: 2 * Math.PI * outerRadius,
                inner: 2 * Math.PI * innerRadius
            }
            : {
                outer: 2 * Math.PI * outerRadius,
                middle: 2 * Math.PI * middleRadius,
                inner: 2 * Math.PI * innerRadius
            };

        // Add CSS transition for smooth animations
        if (this.options.animated) {
            Object.values(this.rings).forEach(ring => {
                ring.style.transition = 'stroke-dashoffset 0.6s ease-in-out';
            });
        }

        // Add combined tooltip to container
        this.container.setAttribute('data-bs-toggle', 'tooltip');
        this.container.setAttribute('data-bs-placement', 'bottom');
        this.container.setAttribute('data-bs-html', 'true');
        this.container.setAttribute('data-bs-title', this.getCombinedTooltipText());
        this.container.style.cursor = 'pointer';
    }
    
    getCombinedTooltipText() {
        if (this.options.mode === 'reading') {
            const book = Math.round(this.progress.book);
            const chapter = Math.round(this.progress.chapter);
            return `<div style="text-align: left; line-height: 1.6;">
                <strong>Book:</strong> ${book}%<br>
                <strong>Chapter:</strong> ${chapter}%
            </div>`;
        }

        const reading = Math.round(this.progress.reading);
        const comprehension = Math.round(this.progress.comprehension);
        const engagement = Math.round(this.progress.engagement);

        return `<div style="text-align: left; line-height: 1.6;">
            <strong>Reading:</strong> ${reading}%<br>
            <strong>Comprehension:</strong> ${comprehension}%<br>
            <strong>Engagement:</strong> ${engagement}%
        </div>`;
    }

    initializeTooltips() {
        if (this.options.showTooltips && typeof bootstrap !== 'undefined') {
            // Initialize tooltip on container with high z-index
            new bootstrap.Tooltip(this.container, {
                trigger: 'hover focus',
                container: 'body',
                html: true,
                customClass: 'apple-rings-tooltip'
            });
        }
    }
    
    updateProgress(reading = 0, comprehension = 0, engagement = 0) {
        if (this.options.mode === 'reading') {
            this.updateReadingProgress(reading, comprehension);
            return;
        }

        this.progress = {
            reading: Math.max(0, Math.min(100, reading)),
            comprehension: Math.max(0, Math.min(100, comprehension)),
            engagement: Math.max(0, Math.min(100, engagement))
        };
        
        this.updateRing('outer', this.progress.reading, 'Reading Progress');
        this.updateRing('middle', this.progress.comprehension, 'Comprehension');
        this.updateRing('inner', this.progress.engagement, 'Engagement');
    }

    updateReadingProgress(book = 0, chapter = 0) {
        this.progress = {
            book: Math.max(0, Math.min(100, book)),
            chapter: Math.max(0, Math.min(100, chapter))
        };

        this.updateRing('outer', this.progress.book, 'Book Progress');
        this.updateRing('inner', this.progress.chapter, 'Chapter Progress');
    }
    
    updateRing(ringType, percentage, label) {
        const ring = this.rings[ringType];
        const circumference = this.circumferences[ringType];

        if (!ring) return;

        // Calculate stroke-dashoffset for the progress
        const offset = circumference - (percentage / 100) * circumference;
        ring.style.strokeDashoffset = offset;

        // Update combined tooltip on container
        if (this.options.showTooltips) {
            const combinedText = this.getCombinedTooltipText();
            this.container.setAttribute('data-bs-title', combinedText);

            // Update tooltip instance if exists
            const tooltip = bootstrap.Tooltip.getInstance(this.container);
            if (tooltip) {
                tooltip.setContent({
                    '.tooltip-inner': combinedText
                });
            }
        }
    }
    
    getProgress() {
        return { ...this.progress };
    }
    
    destroy() {
        // Clean up tooltips
        if (this.options.showTooltips && typeof bootstrap !== 'undefined') {
            const tooltipElements = this.container.querySelectorAll('[data-bs-toggle="tooltip"]');
            tooltipElements.forEach(element => {
                const tooltip = bootstrap.Tooltip.getInstance(element);
                if (tooltip) {
                    tooltip.dispose();
                }
            });
        }
        
        // Clear container
        this.container.innerHTML = '';
        this.container.classList.remove('apple-rings-container');
    }
}

// Export for ES6 modules if available
if (typeof module !== 'undefined' && module.exports) {
    module.exports = AppleRingsComponent;
}

// Make available globally
if (typeof window !== 'undefined') {
    window.AppleRingsComponent = AppleRingsComponent;
}
