/**
 * AudioNotificationManager - Manages audio notifications for the reading interface
 *
 * Generates pleasant chime sounds using Web Audio API for thought captures,
 * objective shifts, and other notification events.
 */
export class AudioNotificationManager {
    constructor() {
        this.audioContext = null;
        this.soundEnabled = true;
        this.volume = 0.3; // Default volume (0-1)
        this.init();
    }

    /**
     * Initialize Web Audio API context
     */
    init() {
        try {
            // Create audio context on user interaction to avoid autoplay restrictions
            this.audioContext = new (window.AudioContext || window.webkitAudioContext)();
            log.info('AudioNotificationManager: Initialized');
        } catch (error) {
            log.warn('AudioNotificationManager: Web Audio API not supported', error);
        }
    }

    /**
     * Resume audio context if suspended (required after user interaction)
     */
    async resumeContext() {
        if (this.audioContext && this.audioContext.state === 'suspended') {
            await this.audioContext.resume();
        }
    }

    /**
     * Play a pleasant notification chime
     * Uses a two-tone ascending chime pattern
     */
    async playChime() {
        if (!this.soundEnabled || !this.audioContext) {
            return;
        }

        try {
            await this.resumeContext();

            const now = this.audioContext.currentTime;

            // Create gain node for volume control
            const gainNode = this.audioContext.createGain();
            gainNode.connect(this.audioContext.destination);
            gainNode.gain.setValueAtTime(this.volume, now);

            // First tone - lower pitch
            this.playTone(523.25, now, 0.15, gainNode); // C5

            // Second tone - higher pitch (pleasant ascending interval)
            this.playTone(659.25, now + 0.1, 0.2, gainNode); // E5

            log.info('AudioNotificationManager: Chime played');
        } catch (error) {
            log.warn('AudioNotificationManager: Failed to play chime', error);
        }
    }

    /**
     * Play a single tone
     * @param {number} frequency - Frequency in Hz
     * @param {number} startTime - Start time relative to audio context
     * @param {number} duration - Duration in seconds
     * @param {GainNode} gainNode - Gain node to connect to
     */
    playTone(frequency, startTime, duration, gainNode) {
        const oscillator = this.audioContext.createOscillator();
        const toneGain = this.audioContext.createGain();

        oscillator.connect(toneGain);
        toneGain.connect(gainNode);

        // Use sine wave for soft, pleasant sound
        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(frequency, startTime);

        // Envelope: quick attack, gradual decay for bell-like sound
        toneGain.gain.setValueAtTime(0, startTime);
        toneGain.gain.linearRampToValueAtTime(1, startTime + 0.02); // Quick attack
        toneGain.gain.exponentialRampToValueAtTime(0.01, startTime + duration); // Decay

        oscillator.start(startTime);
        oscillator.stop(startTime + duration);
    }

    /**
     * Play a softer notification sound (for less important events)
     */
    async playSoftChime() {
        if (!this.soundEnabled || !this.audioContext) {
            return;
        }

        try {
            await this.resumeContext();

            const now = this.audioContext.currentTime;

            const gainNode = this.audioContext.createGain();
            gainNode.connect(this.audioContext.destination);
            gainNode.gain.setValueAtTime(this.volume * 0.5, now); // Softer

            // Single soft tone
            this.playTone(440, now, 0.2, gainNode); // A4

            log.info('AudioNotificationManager: Soft chime played');
        } catch (error) {
            log.warn('AudioNotificationManager: Failed to play soft chime', error);
        }
    }

    /**
     * Enable/disable notification sounds
     * @param {boolean} enabled
     */
    setSoundEnabled(enabled) {
        this.soundEnabled = enabled;
        log.info('AudioNotificationManager: Sound', enabled ? 'enabled' : 'disabled');
    }

    /**
     * Set volume level
     * @param {number} volume - Volume level 0-1
     */
    setVolume(volume) {
        this.volume = Math.max(0, Math.min(1, volume));
        log.info('AudioNotificationManager: Volume set to', this.volume);
    }

    /**
     * Check if sounds are enabled
     * @returns {boolean}
     */
    isSoundEnabled() {
        return this.soundEnabled;
    }
}
