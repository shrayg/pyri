<?php

namespace Pyri\OpenAPI;

/**
 * Admin AI Performance Metrics API Endpoint
 * 
 * @OA\Get(
 *     path="/admin-ai-performance-metrics---",
 *     summary="Get AI Performance Metrics",
 *     description="Retrieve AI model performance metrics for administrative monitoring",
 *     tags={"Admin"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="period",
 *         in="query",
 *         required=false,
 *         description="Time period for metrics",
 *         @OA\Schema(type="string", enum={"hourly", "daily", "weekly", "monthly"}, default="daily")
 *     ),
 *     @OA\Parameter(
 *         name="start_date",
 *         in="query",
 *         required=false,
 *         description="Start date for metrics range",
 *         @OA\Schema(type="string", format="date")
 *     ),
 *     @OA\Parameter(
 *         name="end_date",
 *         in="query",
 *         required=false,
 *         description="End date for metrics range",
 *         @OA\Schema(type="string", format="date")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Performance metrics retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="metrics",
 *                 type="array",
 *                 @OA\Items(ref="#/components/schemas/PerformanceMetric")
 *             ),
 *             @OA\Property(
 *                 property="summary",
 *                 type="object",
 *                 @OA\Property(property="average_response_time", type="number", example=250.5),
 *                 @OA\Property(property="total_requests", type="integer", example=1500),
 *                 @OA\Property(property="error_rate", type="number", example=0.02),
 *                 @OA\Property(property="success_rate", type="number", example=0.98)
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Admin access required",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */
class AdminAIPerformanceMetricsAnnotations {}