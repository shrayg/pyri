/**
 * ScoreCalculator - Reusable utility for fetching comprehension and engagement scores
 * Used by both reading-interface and book-detail pages
 */
class ScoreCalculator {
    /**
     * Fetch comprehension and engagement scores from the server
     * @param {number} bookId - The book ID
     * @returns {Promise<{reading: number, comprehension: number, engagement: number}|null>}
     */
    static async fetchScores(bookId) {
        try {
            // Use PyriAPIClient if available
            if (typeof PyriAPIClient !== 'undefined' && PyriAPIClient.ReadingApi) {
                const readingApi = new PyriAPIClient.ReadingApi(PyriAPIClient.ApiClient.instance);
                const data = await readingApi.readingInterfaceGet('calculate_scores', bookId);

                if (data.success) {
                    return {
                        reading: data.data.reading_progress || 0,
                        comprehension: data.data.comprehension_score || 0,
                        engagement: data.data.engagement_score || 0,
                        metrics: data.data.metrics || null
                    };
                }
            } else {
                // Fallback to direct fetch
                const token = localStorage.getItem('pyri_auth_token');
                const response = await fetch(`/api/reading-interface---?action=calculate_scores&book_id=${bookId}`, {
                    headers: {
                        'Authorization': `Bearer ${token}`,
                        'Content-Type': 'application/json'
                    }
                });

                if (response.ok) {
                    const data = await response.json();
                    if (data.success) {
                        return {
                            reading: data.data.reading_progress || 0,
                            comprehension: data.data.comprehension_score || 0,
                            engagement: data.data.engagement_score || 0,
                            metrics: data.data.metrics || null
                        };
                    }
                }
            }
        } catch (error) {
            if (typeof log !== 'undefined') {
                log.warn('[ScoreCalculator] Could not fetch scores:', error);
            } else {
                console.warn('[ScoreCalculator] Could not fetch scores:', error);
            }
        }

        return null;
    }

    /**
     * Fetch scores and update an AppleRingsComponent
     * @param {number} bookId - The book ID
     * @param {AppleRingsComponent} ringsComponent - The rings component to update
     * @param {number} [readingProgress] - Optional reading progress to use (if already known)
     * @returns {Promise<{reading: number, comprehension: number, engagement: number}|null>}
     */
    static async fetchAndUpdateRings(bookId, ringsComponent, readingProgress = null) {
        const scores = await this.fetchScores(bookId);

        if (scores && ringsComponent) {
            // Use provided reading progress or the one from scores
            const reading = readingProgress !== null ? readingProgress : scores.reading;
            ringsComponent.updateProgress(reading, scores.comprehension, scores.engagement);
        }

        return scores;
    }
}

// Export for ES6 modules if available
if (typeof module !== 'undefined' && module.exports) {
    module.exports = ScoreCalculator;
}

// Make available globally
if (typeof window !== 'undefined') {
    window.ScoreCalculator = ScoreCalculator;
}
