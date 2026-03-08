<?php
/**
 * OpenAPI Annotations for Admin Queue Metrics API
 *
 * IMPORTANT: This file contains ONLY OpenAPI annotations.
 * Actual API logic is in /api/admin-queue-metrics---.php
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Get(
 *     path="/admin-queue-metrics---",
 *     summary="Admin Queue Metrics Dashboard API",
 *     description="Retrieves queue performance metrics, job statistics, circuit breaker status, and error distribution for admin monitoring",
 *     tags={"Admin Queue Metrics"},
 *     security={{"bearerAuth": {}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         description="Action to perform",
 *         required=false,
 *         @OA\Schema(
 *             type="string",
 *             enum={"dashboard", "job_history", "circuit_status", "performance_trends"},
 *             default="dashboard"
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="period",
 *         in="query",
 *         description="Time period for metrics (dashboard action)",
 *         required=false,
 *         @OA\Schema(
 *             type="string",
 *             enum={"1h", "6h", "24h", "7d", "30d"},
 *             default="24h"
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="job_type",
 *         in="query",
 *         description="Filter by job type (job_history action)",
 *         required=false,
 *         @OA\Schema(
 *             type="string",
 *             enum={"microservice_embedding", "highlight_processing", "batch_highlight_import"}
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="event_type",
 *         in="query",
 *         description="Filter by event type (job_history action)",
 *         required=false,
 *         @OA\Schema(
 *             type="string",
 *             enum={"queued", "processing", "completed", "failed", "retried", "buried", "circuit_blocked"}
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="limit",
 *         in="query",
 *         description="Maximum number of records to return (job_history action)",
 *         required=false,
 *         @OA\Schema(
 *             type="integer",
 *             default=100,
 *             minimum=1,
 *             maximum=1000
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="service_name",
 *         in="query",
 *         description="Service name for circuit breaker status (circuit_status action)",
 *         required=false,
 *         @OA\Schema(
 *             type="string",
 *             default="chat_microservice"
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Success response",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 description="Response data varies by action",
 *                 @OA\Property(
 *                     property="overview",
 *                     type="object",
 *                     description="Overview metrics (dashboard action)",
 *                     @OA\Property(property="total_queued", type="integer", example=1250),
 *                     @OA\Property(property="total_completed", type="integer", example=1180),
 *                     @OA\Property(property="total_failed", type="integer", example=45),
 *                     @OA\Property(property="total_buried", type="integer", example=25),
 *                     @OA\Property(property="success_rate", type="number", format="float", example=94.4),
 *                     @OA\Property(property="avg_retry_count", type="number", format="float", example=1.2),
 *                     @OA\Property(property="avg_processing_time_ms", type="integer", example=2500)
 *                 ),
 *                 @OA\Property(
 *                     property="by_job_type",
 *                     type="array",
 *                     description="Metrics grouped by job type",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="job_type", type="string", example="microservice_embedding"),
 *                         @OA\Property(property="jobs_queued", type="string", example="50"),
 *                         @OA\Property(property="jobs_completed", type="string", example="485"),
 *                         @OA\Property(property="jobs_failed", type="string", example="15"),
 *                         @OA\Property(property="jobs_retried", type="string", example="10"),
 *                         @OA\Property(property="jobs_buried", type="string", example="5"),
 *                         @OA\Property(property="avg_retry_count", type="string", nullable=true, example="2.5"),
 *                         @OA\Property(property="avg_processing_time_ms", type="string", nullable=true, example="250.5")
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="circuit_breaker_status",
 *                     type="array",
 *                     description="Circuit breaker state information",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="service_name", type="string", example="chat_microservice"),
 *                         @OA\Property(property="state", type="string", enum={"closed", "open", "half_open"}, example="closed"),
 *                         @OA\Property(property="failure_count", type="integer", example=0),
 *                         @OA\Property(property="last_failure_time", type="string", format="date-time", nullable=true)
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="recent_failures",
 *                     type="array",
 *                     description="Recent job failures",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="job_id", type="integer", example=12345),
 *                         @OA\Property(property="job_type", type="string", example="highlight_processing"),
 *                         @OA\Property(property="error_message", type="string", example="Connection timeout"),
 *                         @OA\Property(property="created_at", type="string", format="date-time")
 *                     )
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - invalid parameters",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Invalid action parameter")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - authentication required",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Authentication required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Database connection failed")
 *         )
 *     )
 * )
 */
