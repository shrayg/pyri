// Reading Interface Functionality with Enhanced AI Processing Indicators
document.addEventListener('DOMContentLoaded', function() {
    log.info('Enhanced reading interface script loaded');

    // Element references
    const sidebarToggle = document.getElementById('sidebar-toggle')
    const externalRightToggle = document.getElementById('external-right-toggle-btn')
    const rightPane = document.getElementById('right-pane')
    const leftPane = document.getElementById('left-pane')
    const centerPane = document.querySelector('.center-pane')
    const readingToggle = document.getElementById('reading-mode-toggle')

    // AI Processing elements
    const breathingOrb = document.querySelector('.pyri-breathing-orb')
    const progressRings = document.querySelectorAll('.section-progress-ring')

    // Reading mode state
    let isReadingMode = false

    // AI Processing simulation state
    let aiProcessingState = 'dormant' // dormant, processing, insight-ready

    // Active margin indicators tracking
    let activeIndicators = new Map(); // Store timeouts for cleanup

    // Initialize AI Processing Indicators
    function initializeAIIndicators() {
        // Start with dormant state
        setBreathingOrbState('dormant')
        
        // Create header processing bar
        createHeaderProcessingBar()
        
        // Simulate AI processing after user starts reading
        setTimeout(() => {
            simulateAIProcessing()
        }, 3000)

        // Add ripple effects periodically
        setInterval(() => {
            if (Math.random() > 0.7) { // 30% chance
                createRippleEffect()
            }
        }, 12000)
    }

    // Create and show margin indicator when text is selected
function createMarginIndicator(paragraph) {
    const insightType = paragraph.getAttribute('data-insight')
    if (!insightType) return

    // Remove existing indicator if present
    const existingIndicator = paragraph.querySelector('.margin-insight-indicator')
    if (existingIndicator) {
        existingIndicator.remove()
    }

    // Clear existing timeout for this paragraph
    if (activeIndicators.has(paragraph)) {
        clearTimeout(activeIndicators.get(paragraph))
    }

    // Create new indicator
    const indicator = document.createElement('div')
    indicator.className = `margin-insight-indicator ${insightType} active visible` // Dodaj 'active' i 'visible' odmah
    paragraph.appendChild(indicator)

    // Ne treba setTimeout za visible klasu - već je dodana
    // setTimeout(() => {
    //     indicator.classList.add('visible')
    // }, 50)

    // Create ripple effects during active state
    const rippleInterval = setInterval(() => {
        if (indicator.parentNode) {
            createIndicatorRipple(indicator)
        } else {
            clearInterval(rippleInterval)
        }
    }, 3000)

    // Set timeout to remove indicator after 20 seconds
    const timeout = setTimeout(() => {
        if (indicator && indicator.parentNode) {
            indicator.classList.add('fade-out')
            setTimeout(() => {
                if (indicator.parentNode) {
                    indicator.parentNode.removeChild(indicator)
                }
            }, 500)
        }
        clearInterval(rippleInterval)
        activeIndicators.delete(paragraph)
    }, 10000)

    // Store timeout for cleanup
    activeIndicators.set(paragraph, timeout)
}

    // Create ripple effect around margin indicator
    function createIndicatorRipple(indicator) {
        const ripple = document.createElement('div')
        ripple.className = 'indicator-ripple'
        
        // Position relative to indicator
        ripple.style.position = 'absolute'
        ripple.style.left = '50%'
        ripple.style.top = '50%'
        ripple.style.transform = 'translate(-50%, -50%)'
        ripple.style.width = '3px'
        ripple.style.height = '3px'
        ripple.style.pointerEvents = 'none'
        
        // DON'T change indicator position - remove this line:
        // indicator.style.position = 'relative'
        
        // Instead, ensure indicator already has relative positioning via CSS
        indicator.appendChild(ripple)

        // Remove ripple after animation
        setTimeout(() => {
            if (ripple.parentNode) {
                ripple.parentNode.removeChild(ripple)
            }
        }, 2000)
    }

    // Create header processing bar
    function createHeaderProcessingBar() {
        const appHeader = document.querySelector('.app-header')
        if (!appHeader) return

        const processingBar = document.createElement('div')
        processingBar.className = 'pyri-processing-bar'
        appHeader.appendChild(processingBar)
    }

    // Update header processing bar
    function updateHeaderProcessingBar(progress) {
        const processingBar = document.querySelector('.pyri-processing-bar')
        if (!processingBar) return

        if (progress === 0) {
            processingBar.style.width = '0%'
            processingBar.classList.remove('active')
        } else if (progress === 100) {
            processingBar.style.width = '100%'
            setTimeout(() => {
                processingBar.style.width = '0%'
                processingBar.classList.remove('active')
            }, 1000)
        } else {
            processingBar.style.width = progress + '%'
            processingBar.classList.add('active')
        }
    }

    // Set breathing orb state
    function setBreathingOrbState(state) {
        if (!breathingOrb) return
        
        breathingOrb.classList.remove('dormant', 'processing', 'insight-ready')
        breathingOrb.classList.add(state)
        aiProcessingState = state

        // Update header processing bar based on state
        if (state === 'processing') {
            updateHeaderProcessingBar(30) // Start processing
        } else if (state === 'insight-ready') {
            updateHeaderProcessingBar(100) // Complete
        } else {
            updateHeaderProcessingBar(0) // Reset
        }
    }

    // Simulate AI processing cycles
    function simulateAIProcessing() {
        const cycles = [
            { state: 'processing', duration: 5000 },
            { state: 'insight-ready', duration: 1200 },
            { state: 'dormant', duration: 8000 },
            { state: 'processing', duration: 4000 },
            { state: 'insight-ready', duration: 1500 },
            { state: 'dormant', duration: 6000 },
            { state: 'processing', duration: 6000 },
            { state: 'insight-ready', duration: 1000 },
            { state: 'dormant', duration: 10000 }
        ]

        let currentCycle = 0

        function nextCycle() {
            const cycle = cycles[currentCycle % cycles.length]
            setBreathingOrbState(cycle.state)
            
            // Update progress rings during processing
            if (cycle.state === 'processing') {
                setTimeout(() => {
                    updateProgressRing()
                }, cycle.duration * 0.7)
            }

            setTimeout(() => {
                currentCycle++
                nextCycle()
            }, cycle.duration)
        }

        nextCycle()
    }

    // Update progress ring
    function updateProgressRing() {
        const processingRings = document.querySelectorAll('.section-progress-ring.processing')
        if (processingRings.length > 0) {
            const ring = processingRings[0]
            ring.classList.remove('processing')
            ring.classList.add('complete')
            
            // Find next ring to start processing
            setTimeout(() => {
                const nextRing = document.querySelector('.section-progress-ring:not(.processing):not(.complete)')
                if (nextRing) {
                    nextRing.classList.add('processing')
                }
            }, 2000)
        }
    }

    // Create ripple effect
    function createRippleEffect() {
        if (!breathingOrb || aiProcessingState !== 'processing') return

        const ripple = document.createElement('div')
        ripple.className = 'ripple'
        ripple.style.position = 'absolute'
        ripple.style.left = '50%'
        ripple.style.top = '50%'
        ripple.style.transform = 'translate(-50%, -50%)'
        ripple.style.width = '4px'
        ripple.style.height = '4px'

        breathingOrb.style.position = 'relative'
        breathingOrb.appendChild(ripple)

        setTimeout(() => {
            if (ripple.parentNode) {
                ripple.parentNode.removeChild(ripple)
            }
        }, 1500)
    }

    // Reading mode toggle - disabled in favor of reading-interface.js implementation
    // if (readingToggle) {
    //     readingToggle.addEventListener('click', function() {
    //         isReadingMode = !isReadingMode
    //         toggleReadingMode()
    //     })
    //     log.info('Reading mode toggle found and connected')
    // } else {
    //     log.warn('Reading mode toggle button not found in HTML')
    // }

    // Toggle reading mode function - disabled in favor of reading-interface.js implementation
    // function toggleReadingMode() {
    //     const appHeader = document.querySelector('.app-header')
    //     
    //     if (!appHeader || !readingToggle) return

    //     if (isReadingMode) {
    //         appHeader.classList.add('reading-mode')
    //         readingToggle.classList.remove('btn-outline-secondary')
    //         readingToggle.classList.add('btn-secondary')
    //         readingToggle.title = 'Exit Reading Mode'
    //         log.info('Reading mode: ON')
    //     } else {
    //         appHeader.classList.remove('reading-mode', 'hidden-on-scroll')
    //         readingToggle.classList.remove('btn-secondary')
    //         readingToggle.classList.add('btn-outline-secondary')
    //         readingToggle.title = 'Enter Reading Mode'
    //         log.info('Reading mode: OFF')
    //     }
    // }

    // Header position update function
    function updateHeaderPosition() {
        const appHeader = document.querySelector('.app-header')
        if (!appHeader || !leftPane) return
        
        if (leftPane.classList.contains('collapsed')) {
            appHeader.style.left = '0'
            appHeader.style.width = '100%'
        } else {
            appHeader.style.left = '300px'
            appHeader.style.width = 'calc(100% - 300px)'
        }
    }

    // Tab functionality
    document.querySelectorAll('.pane-tab').forEach(tab => {
        tab.addEventListener('click', function () {
            const tabsContainer = this.parentElement
            const tabs = tabsContainer.querySelectorAll('.pane-tab')
            const tabContents = this.closest('.left-pane, .right-pane').querySelectorAll('.tab-content')

            tabs.forEach(t => t.classList.remove('active'))
            this.classList.add('active')

            tabContents.forEach(content => content.classList.remove('active'))
            const targetContent = document.getElementById(this.dataset.target)
            if (targetContent) {
                targetContent.classList.add('active')
            }
        })
    })

    // Left sidebar toggle
    if (sidebarToggle && leftPane && centerPane) {
        sidebarToggle.addEventListener('click', function () {
            leftPane.classList.toggle('collapsed')
            sidebarToggle.classList.toggle('collapsed')
            centerPane.classList.toggle('collapsed')
            updateHeaderPosition()

            if (window.innerWidth < 768 && externalRightToggle) {
                externalRightToggle.classList.toggle('hide')
            }
        })
    }

    // Right sidebar toggle
    if (externalRightToggle && rightPane && centerPane) {
        externalRightToggle.addEventListener('click', function () {
            rightPane.classList.toggle('collapsed')
            
            if (!rightPane.classList.contains('collapsed')) {
                if (window.innerWidth >= 768) {
                    centerPane.style.marginRight = '380px'
                }
                const icon = externalRightToggle.querySelector('i')
                if (icon) {
                    externalRightToggle.style.transform = 'rotate(180deg)'
                    icon.classList.remove('bi-layout-sidebar-inset')
                    icon.classList.add('bi-chevron-right')
                }
            } else {
                centerPane.style.marginRight = '0'
                externalRightToggle.style.transform = 'unset'
                const icon = externalRightToggle.querySelector('i')
                if (icon) {
                    icon.classList.remove('bi-chevron-right')
                    icon.classList.add('bi-layout-sidebar-inset')
                }
            }

            if (window.innerWidth < 768) {
                if (sidebarToggle) sidebarToggle.classList.toggle('hide')
                centerPane.style.marginRight = '0'
            }
        })
    }

    // Window resize handler
    window.addEventListener('resize', function () {
        if (window.innerWidth > 768) {
            if (leftPane) leftPane.classList.remove('mobile', 'collapsed')
            if (centerPane) centerPane.classList.remove('collapsed')
            if (sidebarToggle) sidebarToggle.classList.remove('collapsed', 'hide')
            if (rightPane) {
                rightPane.classList.add('collapsed')
                centerPane.style.marginRight = '0'
            }
            if (externalRightToggle) {
                externalRightToggle.classList.remove('hide')
                externalRightToggle.style.transform = 'unset'
                const icon = externalRightToggle.querySelector('i')
                if (icon) {
                    icon.classList.remove('bi-chevron-right')
                    icon.classList.add('bi-layout-sidebar-inset')
                }
            }
        } else {
            if (leftPane) leftPane.classList.add('collapsed')
            if (centerPane) {
                centerPane.classList.add('collapsed')
                centerPane.style.marginRight = '0'
            }
            if (sidebarToggle) sidebarToggle.classList.add('collapsed')
            if (rightPane) rightPane.classList.add('collapsed')
            if (externalRightToggle) {
                externalRightToggle.style.transform = 'unset'
                externalRightToggle.classList.remove('hide')
                const icon = externalRightToggle.querySelector('i')
                if (icon) {
                    icon.classList.remove('bi-chevron-right')
                    icon.classList.add('bi-layout-sidebar-inset')
                }
            }
        }
        updateHeaderPosition()
    })

    // Initial setup
    function initializeLayout() {
        if (window.innerWidth > 768) {
            if (leftPane) leftPane.classList.remove('mobile', 'collapsed')
            if (centerPane) centerPane.classList.remove('collapsed')
            if (sidebarToggle) sidebarToggle.classList.remove('collapsed', 'hide')
            if (rightPane) rightPane.classList.add('collapsed')
            if (externalRightToggle) externalRightToggle.classList.remove('hide')
        } else {
            if (leftPane) leftPane.classList.add('collapsed')
            if (centerPane) centerPane.classList.add('collapsed')
            if (sidebarToggle) sidebarToggle.classList.add('collapsed')
            if (rightPane) rightPane.classList.add('collapsed')
            if (externalRightToggle) externalRightToggle.classList.remove('hide')
        }
        updateHeaderPosition()
    }

    // TOC navigation
    document.querySelectorAll('.toc-item, .toc-sub-item').forEach(item => {
        item.addEventListener('click', function () {
            document.querySelectorAll('.toc-item, .toc-sub-item').forEach(i => {
                i.classList.remove('active')
            })
            this.classList.add('active')
        })
    })

    // Book Outlines toggle function
    function toggleOutlineSection(header) {
        const section = header.parentElement;
        section.classList.toggle('collapsed');
    }

    // Make toggleOutlineSection globally available
    window.toggleOutlineSection = toggleOutlineSection;

    // Add event listeners for concept items
    document.querySelectorAll('.concept-item').forEach(item => {
        item.addEventListener('click', function() {
            log.info('Navigate to concept:', this.querySelector('.concept-text').textContent);
        });
    });

    // Dropdown functionality
    document.querySelectorAll('.dropdown-menu').forEach(function (menu) {
        menu.addEventListener('click', function (e) {
            e.stopPropagation()
        })
    })

    // Scroll functionality
    function throttle(callback, delay) {
        let lastCall = 0
        return function () {
            const now = Date.now()
            if (now - lastCall >= delay) {
                callback()
                lastCall = now
            }
        }
    }

    let lastScrollY = window.scrollY
    const progressBar = document.getElementById('progressBar')
    let isHovering = false

    // Handle hover on progress bar container
    const btnWrapper = document.querySelector('.w-100.d-flex.justify-content-start')
    if (btnWrapper) {
        btnWrapper.addEventListener('mouseenter', () => {
            isHovering = true
            if (progressBar) progressBar.classList.remove('hide-on-scroll')
        })

        btnWrapper.addEventListener('mouseleave', () => {
            isHovering = false
        })
    }

    // Clean header visibility logic
    window.addEventListener('scroll', throttle(() => {
        const currentScrollY = window.scrollY
        const appHeader = document.querySelector('.app-header')
        const scrollDirection = currentScrollY > lastScrollY ? 'down' : 'up'

        function showHeader() {
            if (progressBar) {
                progressBar.classList.remove('hide-on-scroll')
                progressBar.style.opacity = '1'
                progressBar.style.transform = 'translateY(0)'
            }
            if (appHeader) {
                appHeader.classList.remove('hidden-on-scroll')
                appHeader.style.opacity = '1'
                appHeader.style.transform = 'translateY(0)'
                appHeader.style.visibility = 'visible'
            }
        }

        function hideHeader() {
            if (progressBar) {
                progressBar.classList.add('hide-on-scroll')
            }
            if (appHeader) {
                appHeader.classList.add('hidden-on-scroll')
            }
        }

        // MAIN DECISION LOGIC
        const shouldShowHeader = 
            isHovering ||                    // Always show when hovering
            !isReadingMode ||                // Always show when NOT in reading mode
            (isReadingMode && currentScrollY <= 100) // Show in reading mode ONLY at top

        if (shouldShowHeader) {
            showHeader()
        } else {
            hideHeader()
        }

        // Mobile behavior
        if (window.innerWidth < 768) {
            if (scrollDirection === 'down' && currentScrollY > 100) {
                if (sidebarToggle) sidebarToggle.style.opacity = '0'
                if (externalRightToggle) externalRightToggle.style.opacity = '0'
            } else {
                if (sidebarToggle) sidebarToggle.style.opacity = '1'
                if (externalRightToggle) externalRightToggle.style.opacity = '1'
            }
        }

        lastScrollY = currentScrollY
    }, 50))

    // Text selection functionality with AI processing trigger and pulse effect
    const bookContentEl = document.querySelector('.book-content')
    if (bookContentEl) {
        bookContentEl.addEventListener('mouseup', function (e) {
            const selection = window.getSelection()
            if (selection.toString().length > 0) {
                log.info('Text selected:', selection.toString())
                
                // Trigger AI processing when user highlights text
                if (aiProcessingState === 'dormant') {
                    setBreathingOrbState('processing')
                }
                
                // Create pulse effect around selection
                const range = selection.getRangeAt(0)
                const selectionRect = range.getBoundingClientRect()
                
                // Find the paragraph containing the selection
                let parentParagraph = selection.anchorNode
                while (parentParagraph && parentParagraph.nodeType !== Node.ELEMENT_NODE) {
                    parentParagraph = parentParagraph.parentNode
                }
                while (parentParagraph && parentParagraph.tagName !== 'P') {
                    parentParagraph = parentParagraph.parentNode
                }
                
                if (parentParagraph && parentParagraph.hasAttribute('data-insight')) {
                    createMarginIndicator(parentParagraph)
                }
            }
        })
    }

    // Selection toolbar functionality
    const editor = document.querySelector('.book-content')
    const toolbar = document.getElementById('pyri-selection-toolbar')
    
    if (editor && toolbar) {
        let lastRange = null
        let highlightedSpan = null

        toolbar.style.display = 'none'
        toolbar.style.visibility = 'hidden'
        toolbar.style.opacity = '0'

        function applyHighlight() {
            const selection = window.getSelection()
            if (!selection.rangeCount) return

            const range = selection.getRangeAt(0)
            const selectedText = range.toString().trim()
            
            if (selectedText.length === 0) return

            const span = document.createElement('span')
            span.className = 'highlight-yellow'
            span.textContent = selectedText

            range.deleteContents()
            range.insertNode(span)
            highlightedSpan = span
        }

        function showToolbar(rect) {
            toolbar.style.visibility = 'visible'
            toolbar.style.opacity = '1'
            toolbar.style.left = (window.scrollX + rect.left + rect.width/2 - toolbar.offsetWidth/2) + 'px'
            toolbar.style.top = (window.scrollY + rect.top - toolbar.offsetHeight - 8) + 'px'
            toolbar.style.display = 'flex'
            toolbar.classList.add('show')
            applyHighlight()
        }

        function hideToolbar() {
            toolbar.classList.remove('show')
            toolbar.style.display = 'none'
            toolbar.style.visibility = 'hidden'
            toolbar.style.opacity = '0'
        }

        editor.addEventListener('mouseup', function(e) {
            setTimeout(() => {
                const sel = window.getSelection()
                if (sel.rangeCount && sel.toString().trim().length > 0 && editor.contains(sel.anchorNode)) {
                    const range = sel.getRangeAt(0)
                    lastRange = range
                    const rect = range.getBoundingClientRect()
                    showToolbar(rect)
                } else {
                    hideToolbar()
                }
            }, 10)
        })

        document.addEventListener('mousedown', function(e) {
            if (toolbar.classList.contains('show') && !toolbar.contains(e.target)) {
                hideToolbar()
            }
        })

        window.addEventListener('scroll', function() {
            if (toolbar.classList.contains('show') && lastRange) {
                const rect = lastRange.getBoundingClientRect()
                showToolbar(rect)
            }
        })

        // Toolbar button handlers
        const toolbarButtons = toolbar.querySelectorAll('button')
        toolbarButtons.forEach((button, index) => {
            button.addEventListener('click', function(e) {
                e.preventDefault()
                e.stopPropagation()
                
                if (index === 0) {
                    // Close button
                    if (highlightedSpan) {
                        const parent = highlightedSpan.parentNode
                        if (parent) {
                            parent.replaceChild(document.createTextNode(highlightedSpan.textContent), highlightedSpan)
                            parent.normalize()
                        }
                    }
                    hideToolbar()
                } else if (highlightedSpan) {
                    // Color buttons
                    const colors = ['', 'yellow', 'blue', 'green']
                    const color = colors[index]
                    if (color) {
                        highlightedSpan.className = `highlight-${color}`
                    }
                    hideToolbar()
                }
            })
        })
    }

    // Initialize everything
    initializeLayout()
    initializeAIIndicators()
});