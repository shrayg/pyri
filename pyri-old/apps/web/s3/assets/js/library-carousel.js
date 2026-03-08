// Library Carousel Functionality
class LibraryCarousel {
    constructor(carouselId, prevBtnId, nextBtnId) {
        this.carousel = document.getElementById(carouselId);
        this.prevBtn = document.getElementById(prevBtnId);
        this.nextBtn = document.getElementById(nextBtnId);
        this.wrapper = this.carousel?.parentElement;
        
        if (!this.carousel || !this.prevBtn || !this.nextBtn) {
            log.warn('Carousel elements not found:', carouselId);
            return;
        }
        
        this.scrollAmount = 0;
        this.init();
    }
    
    init() {
        // Set up event listeners
        this.prevBtn.addEventListener('click', () => this.scrollLeft());
        this.nextBtn.addEventListener('click', () => this.scrollRight());
        
        // Check scroll position on load and scroll
        this.carousel.addEventListener('scroll', () => this.checkScrollPosition());
        window.addEventListener('resize', () => this.checkScrollPosition());
        
        // Initial check
        setTimeout(() => this.checkScrollPosition(), 100);
    }
    
    getScrollAmount() {
        // Calculate how much to scroll based on visible items
        const containerWidth = this.carousel.clientWidth;
        const items = this.carousel.querySelectorAll('.carousel-book-item');
        if (items.length === 0) return 200;
        
        const itemWidth = items[0].offsetWidth;
        const gap = 20; // From CSS
        const visibleItems = Math.floor(containerWidth / (itemWidth + gap));
        
        // Scroll by the number of visible items minus 1 (for continuity)
        return (itemWidth + gap) * Math.max(1, visibleItems - 1);
    }
    
    scrollLeft() {
        const scrollAmount = this.getScrollAmount();
        this.carousel.scrollBy({
            left: -scrollAmount,
            behavior: 'smooth'
        });
    }
    
    scrollRight() {
        const scrollAmount = this.getScrollAmount();
        this.carousel.scrollBy({
            left: scrollAmount,
            behavior: 'smooth'
        });
    }
    
    checkScrollPosition() {
        if (!this.carousel || !this.wrapper) return;
        
        const scrollLeft = this.carousel.scrollLeft;
        const scrollWidth = this.carousel.scrollWidth;
        const clientWidth = this.carousel.clientWidth;
        
        // Check if we're at the start
        const atStart = scrollLeft <= 0;
        this.prevBtn.disabled = atStart;
        
        // Check if we're at the end (with small tolerance for rounding)
        const atEnd = scrollLeft + clientWidth >= scrollWidth - 1;
        this.nextBtn.disabled = atEnd;
        
        // Update fade edges
        this.wrapper.classList.toggle('has-scroll-left', !atStart);
        this.wrapper.classList.toggle('has-scroll-right', !atEnd);
    }
}

// Initialize carousels when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    // Main books carousel
    window.booksCarousel = new LibraryCarousel('books-grid', 'books-prev', 'books-next');
    
    // Completed books carousel
    window.completedCarousel = new LibraryCarousel('completed-books', 'completed-prev', 'completed-next');
});

// Helper function to update book card structure for carousel
function updateBookCardForCarousel(bookCard) {
    // Remove Bootstrap column classes and add carousel-specific class
    const parentCol = bookCard.closest('.col-sm-6, .col-lg-4, .col-xl-3');
    if (parentCol) {
        parentCol.className = 'carousel-book-item';
    }
    return parentCol || bookCard;
}

// Export for use in library.js
window.updateBookCardForCarousel = updateBookCardForCarousel;