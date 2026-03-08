<?php
/**
 * PostHog Analytics Service
 *
 * Singleton wrapper for PostHog PHP SDK.
 * Captures product events and error tracking for Journey 2.
 *
 * @see ADR-007 PostHog for Product Analytics & LLM Observability
 */

namespace Pyri\Journey2;

require_once __DIR__ . '/../../vendor/autoload.php';

use PostHog\PostHog;

class PostHogService
{
    private static ?PostHogService $instance = null;
    private bool $initialized = false;

    private function __construct()
    {
        $apiKey = getenv('POSTHOG_API_KEY') ?: ($_ENV['POSTHOG_API_KEY'] ?? null);
        $host = getenv('POSTHOG_HOST') ?: ($_ENV['POSTHOG_HOST'] ?? 'https://us.i.posthog.com');

        if ($apiKey) {
            PostHog::init($apiKey, ['host' => $host]);
            $this->initialized = true;
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Capture a product event.
     *
     * @param int|string $userId Distinct user ID
     * @param string $event Event name
     * @param array $properties Event properties
     */
    public function capture($userId, string $event, array $properties = []): void
    {
        if (!$this->initialized) {
            return;
        }

        PostHog::capture([
            'distinctId' => (string) $userId,
            'event' => $event,
            'properties' => $properties,
        ]);
    }

    /**
     * Capture an exception/error.
     *
     * @param int|string $userId Distinct user ID
     * @param \Throwable $exception The exception to capture
     * @param array $context Additional context properties
     */
    public function captureException($userId, \Throwable $exception, array $context = []): void
    {
        if (!$this->initialized) {
            return;
        }

        PostHog::capture([
            'distinctId' => (string) $userId,
            'event' => '$exception',
            'properties' => array_merge([
                '$exception_message' => $exception->getMessage(),
                '$exception_type' => get_class($exception),
                '$exception_stack_trace_raw' => $exception->getTraceAsString(),
            ], $context),
        ]);
    }

    /**
     * Flush any queued events.
     */
    public function flush(): void
    {
        if (!$this->initialized) {
            return;
        }

        PostHog::flush();
    }
}
