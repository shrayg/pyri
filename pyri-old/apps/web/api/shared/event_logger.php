<?php

/**
 * User Event Logger Helper
 *
 * Provides centralized event logging functionality for tracking user interactions
 * across the Pyri application. All events are logged to the user_events table.
 */

require_once __DIR__ . '/db.inc.php';

/**
 * Log a user event to the user_events table.
 *
 * This function provides fail-safe event logging - errors will be logged but will never
 * break the main application flow.
 *
 * @param int $userId User ID performing the action
 * @param string $eventType One of: highlight, mark, chat_message, session_start, session_end,
 *                          scroll_position, objective_set, lattice_update, heartbeat_correction
 * @param array $eventData Arbitrary event payload (will be JSON-encoded)
 * @param string|null $sessionId Optional session identifier
 * @param int|null $bookId Optional book ID for book-related events
 * @param array|null $contentPosition Position in document (will be JSON-encoded)
 *                                     Example: ['chapter_id' => 5, 'paragraph_index' => 12]
 * @return int|false The insert ID on success, false on failure
 */
function logUserEvent(int $userId, string $eventType, array $eventData, ?string $sessionId = null, ?int $bookId = null, ?array $contentPosition = null) {
    global $dblink;

    // Validate event type against allowed values
    $allowedEventTypes = [
        'highlight',
        'mark',
        'chat_message',
        'session_start',
        'session_end',
        'scroll_position',
        'objective_set',
        'lattice_update',
        'heartbeat_correction'
    ];

    if (!in_array($eventType, $allowedEventTypes)) {
        flog(LEVEL_ERROR, "Invalid event type: {$eventType}. Must be one of: " . implode(', ', $allowedEventTypes), 'event_logger');
        return false;
    }

    try {
        // JSON-encode the event data and content position
        $eventDataJson = json_encode($eventData, JSON_UNESCAPED_UNICODE);
        $contentPositionJson = $contentPosition ? json_encode($contentPosition, JSON_UNESCAPED_UNICODE) : null;

        if ($eventDataJson === false) {
            throw new Exception('Failed to JSON-encode event_data: ' . json_last_error_msg());
        }

        if ($contentPosition !== null && $contentPositionJson === false) {
            throw new Exception('Failed to JSON-encode content_position: ' . json_last_error_msg());
        }

        // Generate timestamp with milliseconds
        $microtime = microtime(true);
        $timestamp = date('Y-m-d H:i:s', $microtime) . '.' . sprintf('%03d', ($microtime * 1000) % 1000);

        // Build the INSERT query
        $query = "INSERT INTO user_events
                  (user_id, event_type, event_data, session_id, book_id, content_position, timestamp)
                  VALUES (?, ?, ?, ?, ?, ?, ?)";

        $insertId = sqlQuery($query, 'isssiis', [
            $userId,
            $eventType,
            $eventDataJson,
            $sessionId,
            $bookId,
            $contentPositionJson,
            $timestamp
        ]);

        if ($insertId) {
            flog(LEVEL_DEBUG, "Event logged: {$eventType} for user {$userId} (event_id: {$insertId})", 'event_logger');
            return $insertId;
        } else {
            flog(LEVEL_WARNING, "Event logging returned no insert ID for {$eventType}, user {$userId}", 'event_logger');
            return false;
        }

    } catch (Exception $e) {
        // Event logging should NEVER break the main application flow
        // Log the error and return false to indicate failure
        flog(LEVEL_ERROR, "Failed to log event '{$eventType}' for user {$userId}: " . $e->getMessage(), 'event_logger');
        return false;
    }
}
