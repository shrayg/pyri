/**
 * Node Detail Manager Module
 * VERSION: es6-modules-20251112
 * Handles displaying detailed information about nodes in a modal panel
 */

import { escapeHtml, formatDate } from './Utils.js';
import { getRelationshipColor, getNodeColor } from './GraphCalculations.js';

// Get logger from global scope (exposed by logger-bundle.js)
const log = window.log;

export class NodeDetailManager {
    constructor(stateManager) {
        this.stateManager = stateManager;
    }

    // Extracted from lines 3214-3455
async showNodeDetailModal(node) {
    const cardContent = document.getElementById('nodeDetailContent');

    if (!cardContent) {
        log.error('[NodeDetailManager] nodeDetailContent element not found');
        return;
    }

    // Open right pane if collapsed
    const rightPane = document.getElementById('right-pane');
    if (rightPane && rightPane.classList.contains('collapsed')) {
        rightPane.classList.remove('collapsed');
    }

    // Switch to Node Details tab
    const nodeDetailsTab = document.querySelector('.pane-tab[data-target="node-details-tab"]');
    if (nodeDetailsTab) {
        // Remove active from all tabs
        document.querySelectorAll('#right-pane .pane-tab').forEach(tab => tab.classList.remove('active'));
        document.querySelectorAll('#right-pane .tab-content').forEach(content => content.classList.remove('active'));

        // Activate node details tab
        nodeDetailsTab.classList.add('active');
        document.getElementById('node-details-tab').classList.add('active');
    }

    // Show loading state
    cardContent.innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border spinner-border-sm text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2 text-muted">${escapeHtml(node.name)}</p>
        </div>
    `;

    // No centering/zooming on node click
    // Graph stays at current position for better context

    try {
        // Find source data for this node from graphData
        const graphData = this.stateManager.getGraphData();
        let nodeDetails = null;

        // Handle both chunk_ids array (new format) and chunk_id single value (old format)
        let chunkIds = [];

        if (node.chunk_ids && Array.isArray(node.chunk_ids) && node.chunk_ids.length > 0) {
            // New format: chunk_ids is an array - flatten and filter valid IDs
            chunkIds = node.chunk_ids.flat().filter(id => id != null && !isNaN(id));
        } else if (node.chunk_id && Array.isArray(node.chunk_id) && node.chunk_id.length > 0) {
            // chunk_id might also be an array
            chunkIds = node.chunk_id.flat().filter(id => id != null && !isNaN(id));
        } else if (node.chunk_id && typeof node.chunk_id === 'number') {
            // Old format: chunk_id is a single value
            chunkIds = [node.chunk_id];
        } else if (graphData.node_chunk_map && graphData.node_chunk_map[node.name]) {
            // Fallback: check node_chunk_map
            const mappedValue = graphData.node_chunk_map[node.name];
            const rawIds = Array.isArray(mappedValue) ? mappedValue : [mappedValue];
            chunkIds = rawIds.flat().filter(id => id != null && !isNaN(id));
        }

        if (chunkIds.length > 0) {
            // Try to find all sources with these chunk_ids in local data first
            const sources = graphData.sources?.filter(s => chunkIds.includes(s.chunk_id)) || [];

            if (sources.length > 0) {
                nodeDetails = {
                    sources: sources.map(source => ({
                        title: source.book_title || 'Unknown Book',
                        author: source.author,
                        excerpt: source.chunk_text,
                        chapter_title: source.chapter_title,
                        chunk_id: source.chunk_id,
                        book_id: source.book_id,
                        chapter_number: source.chapter_number
                    }))
                };
            } else {
                // Source data not available locally - fetch from API using OpenAPI client
                log.info('[KG] Fetching chunk text from API for chunk_ids:', chunkIds);

                try {
                    const api = new PyriAPIClient.KnowledgeGraphApi(PyriAPIClient.ApiClient.instance);
                    const request = new PyriAPIClient.KnowledgeGraphChunksPostRequest();
                    request.chunk_ids = chunkIds;

                    const result = await api.knowledgeGraphChunksPost(request);

                    if (result.success && result.data && result.data.length > 0) {
                        nodeDetails = {
                            sources: result.data.map(chunk => ({
                                title: chunk.book_title || 'Unknown Book',
                                author: chunk.author || 'Unknown Author',
                                excerpt: chunk.content || chunk.chunk_text || '',
                                chapter_title: chunk.chapter_title || chunk.chapter || '',
                                chunk_id: chunk.chunk_id || chunk.id,
                                book_id: chunk.book_id,
                                chapter_number: chunk.chapter_number
                            }))
                        };
                        log.info('[KG] Successfully fetched', result.data.length, 'chunks from API');
                    } else {
                        log.info('[KG] API returned empty or unsuccessful response');
                        nodeDetails = {
                            chunk_ids: chunkIds,
                            sources: []
                        };
                    }
                } catch (error) {
                    log.error('[KG] Error fetching chunks from API:', error);
                    nodeDetails = {
                        chunk_ids: chunkIds,
                        sources: []
                    };
                }
            }
        }

        // Handle highlight_ids similarly to chunk_ids
        let highlightIds = [];

        if (node.highlight_ids && Array.isArray(node.highlight_ids) && node.highlight_ids.length > 0) {
            highlightIds = node.highlight_ids.flat().filter(id => id != null && !isNaN(id));
        } else if (node.highlight_id && Array.isArray(node.highlight_id) && node.highlight_id.length > 0) {
            highlightIds = node.highlight_id.flat().filter(id => id != null && !isNaN(id));
        } else if (node.highlight_id && typeof node.highlight_id === 'number') {
            highlightIds = [node.highlight_id];
        }

        if (highlightIds.length > 0) {
            log.info('[KG] Fetching highlight details from API for highlight_ids:', highlightIds);

            try {
                const api = new PyriAPIClient.KnowledgeGraphApi(PyriAPIClient.ApiClient.instance);
                const request = new PyriAPIClient.KnowledgeGraphHighlightsPostRequest();
                request.highlight_ids = highlightIds;

                const result = await api.knowledgeGraphHighlightsPost(request);

                if (result.success && result.data && result.data.length > 0) {
                    // Initialize highlights array in nodeDetails
                    if (!nodeDetails) {
                        nodeDetails = {};
                    }

                    // Map highlights and deduplicate by ID (keep first occurrence)
                    const highlightsMap = new Map();
                    result.data.forEach(highlight => {
                        if (!highlightsMap.has(highlight.id)) {
                            highlightsMap.set(highlight.id, {
                                id: highlight.id,
                                book_id: highlight.book_id,
                                book_title: highlight.book_title || 'Unknown Book',
                                author: highlight.author || 'Unknown Author',
                                selected_text: highlight.selected_text,
                                highlight_color: highlight.highlight_color || 'yellow',
                                chapter_number: highlight.chapter_number,
                                page_number: highlight.page_number,
                                note_text: highlight.note_text,
                                note_id: highlight.note_id,
                                created_at: highlight.created_at
                            });
                        }
                    });

                    nodeDetails.highlights = Array.from(highlightsMap.values());
                    log.info('[KG] Successfully fetched', result.data.length, 'highlights from API (', nodeDetails.highlights.length, 'unique)');
                } else {
                    log.info('[KG] API returned empty or unsuccessful highlight response');
                }
            } catch (error) {
                log.error('[KG] Error fetching highlights from API:', error);
            }
        }

        // Handle book_id metadata - fetch book info for source display
        let bookIds = [];
        if (node.book_id) {
            // Handle both array and single value formats
            bookIds = Array.isArray(node.book_id) ? node.book_id : [node.book_id];
        }

        if (bookIds.length > 0) {
            log.info('[KG] Fetching book info from API for book_ids:', bookIds);

            // Initialize sources array in nodeDetails if not already present
            if (!nodeDetails) {
                nodeDetails = {};
            }
            if (!nodeDetails.sources) {
                nodeDetails.sources = [];
            }

            // Fetch book info for each book_id
            for (const bookId of bookIds) {
                try {
                    const api = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
                    const bookInfo = await api.readingInterfaceGet('get_book_info', bookId);

                    if (bookInfo.success && bookInfo.data) {
                        // Add book as a source
                        // Check if node metadata has chapter information, or use first highlight's chapter
                        let chapterNumber = node.chapter_number || node.metadata?.chapter_number || null;
                        let chapterTitle = node.chapter_title || node.metadata?.chapter_title || null;

                        // If no chapter info yet, try to get it from highlights
                        if (!chapterNumber && nodeDetails.highlights && nodeDetails.highlights.length > 0) {
                            const firstHighlight = nodeDetails.highlights[0];
                            chapterNumber = firstHighlight.chapter_number || null;
                            chapterTitle = firstHighlight.chapter_title || null;
                        }

                        // If still no chapter info, try to get it from sources (chunks)
                        if (!chapterNumber && nodeDetails.sources && nodeDetails.sources.length > 0) {
                            const sourceWithChapter = nodeDetails.sources.find(s => s.chapter_number);
                            if (sourceWithChapter) {
                                chapterNumber = sourceWithChapter.chapter_number;
                                chapterTitle = sourceWithChapter.chapter_title || null;
                            }
                        }

                        nodeDetails.sources.push({
                            book_id: bookInfo.data.id,
                            title: bookInfo.data.title,
                            author: bookInfo.data.author,
                            cover_image: bookInfo.data.cover_image,
                            chapter_number: chapterNumber,
                            chapter_title: chapterTitle,
                            excerpt: '' // Empty string instead of null to prevent rendering errors
                        });
                        log.info('[KG] Successfully fetched book info:', bookInfo.data.title);
                    }
                } catch (error) {
                    log.error('[KG] Error fetching book info from API for book_id', bookId, ':', error);
                }
            }
        }

        // Deduplicate sources by book_id - prefer sources with excerpts and chapter info
        if (nodeDetails && nodeDetails.sources && nodeDetails.sources.length > 0) {
            const seenBookIds = new Map(); // Map of book_id -> source object

            nodeDetails.sources.forEach(source => {
                if (source.book_id) {
                    const existingSource = seenBookIds.get(source.book_id);

                    // Keep this source if:
                    // 1. We haven't seen this book_id before, OR
                    // 2. This source has an excerpt and the existing one doesn't, OR
                    // 3. Both have excerpts but this one has chapter_number and existing doesn't
                    if (!existingSource ||
                        (source.excerpt && !existingSource.excerpt) ||
                        (source.excerpt && existingSource.excerpt && source.chapter_number && !existingSource.chapter_number)) {
                        seenBookIds.set(source.book_id, source);
                    }
                }
            });

            // Replace sources array with deduplicated version
            nodeDetails.sources = Array.from(seenBookIds.values());
            log.info('[KG] Deduplicated sources, now have', nodeDetails.sources.length, 'unique sources');
        }

        // Render node details
        this.renderNodeDetails(cardContent, node, nodeDetails);

    } catch (error) {
        log.error('Error loading node details:', error);
        // Even if lookup fails, show what we have from the graph data
        this.renderNodeDetails(cardContent, node, null);
    }
}

    // Extracted from lines 3460-3465
closeNodeDetail() {
    // Node details are now in a tab, so we just clear the content
    // Or optionally collapse the right pane
    const cardContent = document.getElementById('nodeDetailContent');
    if (cardContent) {
        cardContent.innerHTML = `
            <div class="text-center py-4 text-muted">
                <i class="bi bi-diagram-3 fs-1"></i>
                <p class="mt-3">Select a node to view details</p>
            </div>
        `;
    }
}

    // Extracted from lines 3472-3479
formatRelationType(type) {
    if (!type) return '';
    return type
        .toLowerCase()
        .split('_')
        .map(word => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

    // Extracted from lines 3484-3706
renderNodeDetails(container, node, details) {
    const isCognitiveLevelNode = node.type === 'CognitiveLevel';

    // Find connections to/from this node in graphData
    const graphLinks = window.currentCanvasGraph ? window.currentCanvasGraph.graphData().links : [];

    const connections = [];
    graphLinks.forEach(link => {
        const sourceId = link.source?.id || link.source;
        const targetId = link.target?.id || link.target;
        const sourceName = link.source?.name || link.source;
        const targetName = link.target?.name || link.target;

        const isSourceMatch = sourceId === node.id || (sourceName === node.name && !isCognitiveLevelNode);
        const isTargetMatch = targetId === node.id || (targetName === node.name && !isCognitiveLevelNode);

        if (isSourceMatch || isTargetMatch) {
            connections.push({
                source: sourceName,
                target: targetName,
                type: link.type || 'RELATED_TO',
                relation: link.type || 'RELATED_TO'
            });
        }
    });

    // Deduplicate connections
    const seen = new Set();
    const uniqueConnections = connections.filter(c => {
        const key = `${c.source}|${c.relation || c.type}|${c.target}`;
        if (seen.has(key)) return false;
        seen.add(key);
        return true;
    });

    // Get node type color for the badge
    const nodeColor = getNodeColor(node.type);

    // Format type for display badge
    const displayType = (node.type || 'Unknown').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());

    let html = `
        <div style="padding: 12px 16px 16px;">
            <!-- Header: Name + Type Badge (vibeeating style) -->
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 20px;">
                <h4 style="font-size: 20px; font-weight: 700; color: #1a1a1a; margin: 0; flex: 1; line-height: 1.3;">${escapeHtml(node.name)}</h4>
                <span style="background: ${nodeColor}; color: white; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; white-space: nowrap;">${escapeHtml(displayType)}</span>
                ${node.layer === 'shadow' ? '<span style="background: transparent; color: #888; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; white-space: nowrap; border: 1px dashed #aaa;">Shadow</span>' : ''}
            </div>

            <!-- Mental Model Properties (5 dimensions) -->
            <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 20px;">
                ${(() => {
                    const props = node.properties || {};
                    const alpha = props.confidence_alpha != null ? props.confidence_alpha : (node.confidence_alpha != null ? node.confidence_alpha : null);
                    const beta = props.confidence_beta != null ? props.confidence_beta : (node.confidence_beta != null ? node.confidence_beta : null);
                    const confidence = (alpha != null && beta != null) ? alpha / (alpha + beta) : null;
                    const confPct = confidence != null ? Math.round(confidence * 100) : null;

                    const dimensions = [
                        { label: 'Confidence', value: confPct != null ? confPct + '%' : '—', detail: alpha != null ? 'α=' + alpha.toFixed(1) + ' β=' + beta.toFixed(1) : '', pct: confPct || 0, color: '#B0A3D4', tooltip: 'Bayesian confidence α/(α+β) — how many confirming vs disconfirming observations' },
                        { label: 'Evidence', value: null, key: 'evidence_weight', color: '#6E94BE', tooltip: 'Diversity and quality of evidence for your understanding' },
                        { label: 'Prior', value: null, key: 'prior_strength', color: '#8FB89A', tooltip: 'How resistant this concept is to updating (strong priors from experience)' },
                        { label: 'Generativity', value: null, key: 'generativity', color: '#E8956D', tooltip: 'Your ability to generate novel examples and apply this concept creatively' },
                        { label: 'Exposure', value: null, key: 'exposure_count', color: '#C4A882', tooltip: 'How many times you have encountered this concept across sessions', isCount: true }
                    ];

                    return dimensions.map(dim => {
                        let displayValue, barWidth;
                        if (dim.value != null) {
                            displayValue = dim.value;
                            barWidth = dim.pct;
                        } else if (dim.isCount) {
                            const count = props[dim.key] || node[dim.key] || 0;
                            displayValue = count.toString();
                            barWidth = Math.min(count * 20, 100);
                        } else {
                            const val = props[dim.key] != null ? props[dim.key] : (node[dim.key] != null ? node[dim.key] : null);
                            const pct = val != null ? Math.round(val * 100) : null;
                            displayValue = pct != null ? pct + '%' : '—';
                            barWidth = pct != null ? pct : 0;
                        }

                        return '<div style="flex: 1 1 calc(50% - 3px); min-width: 120px; background: #f8f7f4; padding: 10px 12px; border-radius: 8px;" title="' + escapeHtml(dim.tooltip) + '">' +
                            '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">' +
                                '<div style="font-size: 11px; color: #888; text-transform: uppercase; font-weight: 600;">' + dim.label + '</div>' +
                                '<div style="font-size: 13px; font-weight: 700; color: #1a1a1a;">' + displayValue + '</div>' +
                            '</div>' +
                            (dim.detail ? '<div style="font-size: 10px; color: #aaa; margin-bottom: 4px;">' + dim.detail + '</div>' : '') +
                            '<div style="height: 4px; background: #e9e6e0; border-radius: 2px; overflow: hidden;">' +
                                '<div style="height: 100%; width: ' + barWidth + '%; background: ' + dim.color + '; border-radius: 2px; transition: width 0.3s ease;"></div>' +
                            '</div>' +
                        '</div>';
                    }).join('');
                })()}
            </div>

            <!-- Maturity Stage Badge -->
            ${(() => {
                const maturity = node.maturity || 'placeholder';
                const maturityColors = {
                    placeholder: { bg: '#e0e0e0', text: '#666' },
                    fast_mapped: { bg: '#e3f2fd', text: '#1565c0' },
                    partial: { bg: '#fff8e1', text: '#f57f17' },
                    integrated: { bg: '#e8f5e9', text: '#2e7d32' },
                    generative: { bg: '#f3e5f5', text: '#7b1fa2' }
                };
                const maturityLabels = {
                    placeholder: 'Placeholder',
                    fast_mapped: 'Fast Mapped',
                    partial: 'Partial',
                    integrated: 'Integrated',
                    generative: 'Generative'
                };
                const colors = maturityColors[maturity] || maturityColors.placeholder;
                const label = maturityLabels[maturity] || 'Unknown';
                return '<div style="margin-bottom: 20px;">' +
                    '<span style="font-size: 11px; color: #888; text-transform: uppercase; font-weight: 600; margin-right: 8px;">Maturity</span>' +
                    '<span style="background: ' + colors.bg + '; color: ' + colors.text + '; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 600;">' + label + '</span>' +
                '</div>';
            })()}

            <!-- Sources Section (vibeeating style) -->
            ${details && details.sources && details.sources.length > 0 ? `
            <div style="background: #f5f5f5; padding: 10px 14px; border-radius: 6px; margin-bottom: 8px;">
                <span style="font-size: 14px; font-weight: 600; color: #1a1a1a;">Sources (${details.sources.length})</span>
            </div>
            <div style="max-height: 250px; overflow-y: auto;">
            ${details.sources.map(source => {
                const bookUrl = source.book_id
                    ? `/reading-interface?book_id=${source.book_id}${source.chapter_number ? '&chapter=' + source.chapter_number : ''}`
                    : null;

                let excerptText = '';
                if (source.excerpt && source.excerpt.length > 0) {
                    excerptText = escapeHtml(source.excerpt.substring(0, 300));
                    const needsEndEllipsis = source.excerpt.length > 300;

                    const nodeWords = node.name.split(/\s+/).filter(w => w.length > 3);
                    nodeWords.forEach(word => {
                        const escapedWord = escapeHtml(word).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                        const regex = new RegExp(`([^\\s<>]*${escapedWord}[^\\s<>]*)`, 'gi');
                        excerptText = excerptText.replace(regex, '<mark style="background-color: #fff9c4; padding: 1px 3px; border-radius: 2px;">$1</mark>');
                    });

                    excerptText = '"...' + excerptText;
                    if (needsEndEllipsis) excerptText += ' ..."';
                    else excerptText += '"';
                }

                return `
                <div style="padding: 14px 0; border-bottom: 1px solid #eee;">
                    ${excerptText ? `
                        <div style="font-size: 13px; font-style: italic; color: #555; line-height: 1.6; margin-bottom: 10px;">
                            ${excerptText}
                        </div>
                    ` : ''}
                    <div style="font-size: 13px; font-weight: 600; color: #333; margin-bottom: 2px;">
                        ${bookUrl
                            ? `<a href="${bookUrl}" style="color: #333; text-decoration: none;" title="Open in reading interface">${escapeHtml(source.title || 'Unknown Book')}</a>`
                            : escapeHtml(source.title || 'Unknown Book')
                        }
                    </div>
                    ${source.author ? `<div style="font-size: 12px; color: #888;">${escapeHtml(source.author)}</div>` : ''}
                    ${source.chapter_title ? `<div style="font-size: 12px; color: #4a90d9; margin-top: 2px;">${escapeHtml(source.chapter_title)}</div>` : ''}
                </div>
                `;
            }).join('')}
            </div>
            ` : ''}

            <!-- Connections Section (vibeeating style) -->
            ${uniqueConnections.length > 0 ? `
            <div style="background: #f5f5f5; padding: 10px 14px; border-radius: 6px; margin-bottom: 8px; margin-top: 16px; display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 14px; font-weight: 600; color: #1a1a1a;">Connections (${uniqueConnections.length})</span>
            </div>
            <div style="margin-bottom: 8px;">
                <input type="text" placeholder="Search connections..." style="width: 100%; padding: 6px 10px; border: 1px solid #e5e7eb; border-radius: 6px; font-size: 12px; outline: none; background: #fafafa;" onkeyup="(function(input) { var filter = input.value.toLowerCase(); var items = input.parentElement.nextElementSibling.children; for (var i = 0; i < items.length; i++) { items[i].style.display = items[i].textContent.toLowerCase().includes(filter) ? '' : 'none'; } })(this)">
            </div>
            <div style="max-height: 300px; overflow-y: auto;">
            ${uniqueConnections.map(c => {
                const relationType = c.relation || c.type;
                const relationColor = getRelationshipColor(relationType);
                const formattedRelation = this.formatRelationType(relationType);
                const isOutgoing = c.source === node.name;

                return `
                <div style="display: flex; align-items: center; gap: 6px; padding: 10px 0; border-bottom: 1px solid #f0f0f0; font-size: 13px; flex-wrap: wrap;">
                    <span style="background: #2c3e50; color: white; padding: 2px 8px; border-radius: 4px; font-weight: 500; font-size: 12px;">${escapeHtml(isOutgoing ? node.name : c.source)}</span>
                    <span style="color: #999;">&rarr;</span>
                    <span style="background: ${relationColor}20; color: ${relationColor}; padding: 2px 8px; border-radius: 4px; font-weight: 600; font-size: 11px; border: 1px solid ${relationColor}40;">${escapeHtml(formattedRelation)}</span>
                    <span style="color: #999;">&rarr;</span>
                    <span style="font-weight: 600; color: #1a1a1a;">${escapeHtml(isOutgoing ? c.target : node.name)}</span>
                </div>
                `;
            }).join('')}
            </div>
            ` : ''}

            <!-- Highlights Section -->
            ${details && details.highlights && details.highlights.length > 0 ? `
            <div style="background: #f5f5f5; padding: 10px 14px; border-radius: 6px; margin-bottom: 12px; margin-top: 16px;">
                <span style="font-size: 14px; font-weight: 600; color: #1a1a1a;">Highlights (${details.highlights.length})</span>
            </div>
            ${details.highlights.map(highlight => {
                const colorMap = {
                    'yellow': '#FB8C00',
                    'green': 'rgba(76, 175, 80, 0.8)',
                    'blue': 'rgba(33, 150, 243, 0.8)',
                    'purple': 'rgba(156, 39, 176, 0.6)',
                    'pink': 'rgba(233, 30, 99, 0.6)'
                };
                const borderColor = colorMap[highlight.highlight_color] || colorMap['yellow'];
                const highlightUrl = `/reading-interface?book_id=${highlight.book_id}${highlight.chapter_number ? '&chapter=' + highlight.chapter_number : ''}&highlight=${highlight.id}`;

                return `
                <a href="${highlightUrl}" style="text-decoration: none; color: inherit; display: block;">
                    <div style="padding: 12px 0; border-bottom: 1px solid #f0f0f0;">
                        <div style="font-style: italic; font-size: 13px; line-height: 1.6; color: #555; border-left: 3px solid ${borderColor}; padding-left: 12px; margin-bottom: 6px;">
                            "${escapeHtml(highlight.selected_text)}"
                        </div>
                        ${highlight.note_text ? `
                            <div style="font-size: 13px; color: #333; margin-bottom: 4px; padding-left: 15px;">
                                ${escapeHtml(highlight.note_text)}
                            </div>
                        ` : ''}
                        <div style="font-size: 11px; color: #999; padding-left: 15px;">
                            ${escapeHtml(highlight.book_title)} ${highlight.chapter_number ? `• Ch. ${highlight.chapter_number}` : ''}
                        </div>
                    </div>
                </a>
                `;
            }).join('')}
            ` : ''}
        </div>
    `;

    container.innerHTML = html;
}
}
