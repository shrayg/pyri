<?php

namespace Pyri\OpenAPI;

/**
 * Admin Usage Analytics API Endpoint
 * 
 * @OA\Get(
 *     path="/admin-usage-analytics---",
 *     summary="Get Usage Analytics",
 *     description="Retrieve platform usage analytics for administrative monitoring",
 *     tags={"Admin"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="period",
 *         in="query",
 *         required=false,
 *         description="Analytics period",
 *         @OA\Schema(type="string", enum={"daily", "weekly", "monthly", "yearly"}, default="daily")
 *     ),
 *     @OA\Parameter(
 *         name="start_date",
 *         in="query",
 *         required=false,
 *         description="Start date for analytics",
 *         @OA\Schema(type="string", format="date")
 *     ),
 *     @OA\Parameter(
 *         name="end_date",
 *         in="query",
 *         required=false,
 *         description="End date for analytics",
 *         @OA\Schema(type="string", format="date")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Usage analytics retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="analytics", ref="#/components/schemas/UsageAnalytics"),
 *             @OA\Property(
 *                 property="trends",
 *                 type="object",
 *                 @OA\Property(property="user_growth", type="number", example=12.5),
 *                 @OA\Property(property="engagement_rate", type="number", example=0.75),
 *                 @OA\Property(property="retention_rate", type="number", example=0.85)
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
class AdminUsageAnalyticsAnnotations {}