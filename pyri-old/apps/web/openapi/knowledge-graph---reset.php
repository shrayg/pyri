<?php
/**
 * OpenAPI Annotations for Knowledge Graph Reset API
 * CRITICAL: This file contains ONLY OpenAPI annotations, NO API logic
 */

/**
 * @OA\Delete(
 *     path="/knowledge-graph---reset",
 *     tags={"Knowledge Graph"},
 *     summary="Reset user's Personal Knowledge Graph",
 *     description="**WARNING: DESTRUCTIVE OPERATION** - Permanently deletes all Personal Knowledge Graph data for the authenticated user, including all nodes, relationships, evidence, topics, and insights. This action cannot be undone. Calls DELETE /api/v1/users/{user_id} on the Persona microservice to remove all Neo4j graph data.",
 *     security={{"bearerAuth": {}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         description="Action to perform (must be 'reset_pkg')",
 *         @OA\Schema(
 *             type="string",
 *             enum={"reset_pkg"}
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Knowledge graph successfully reset",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Knowledge graph has been completely reset"),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="user_id", type="integer", example=1),
 *                 @OA\Property(property="deleted_at", type="string", format="date-time", example="2025-01-15 14:30:00")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Invalid or missing authentication token"
 *     ),
 *     @OA\Response(
 *         response=405,
 *         description="Method Not Allowed - Only DELETE method is allowed"
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server Error - Failed to reset knowledge graph",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="An error occurred while resetting the knowledge graph"),
 *             @OA\Property(property="error", type="string", nullable=true, description="Error details (only in development mode)")
 *         )
 *     )
 * )
 */
