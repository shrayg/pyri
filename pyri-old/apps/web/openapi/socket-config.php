<?php
/**
 * @OA\Get(
 *     path="/socket-config",
 *     tags={"Configuration"},
 *     summary="Get Socket.IO configuration",
 *     description="Returns Socket.IO connection configuration for frontend clients including server URL and connection options",
 *     operationId="getSocketConfig",
 *     @OA\Response(
 *         response=200,
 *         description="Successful response",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="url", type="string", example="http://localhost:3005"),
 *                 @OA\Property(property="path", type="string", example="/socket.io"),
 *                 @OA\Property(
 *                     property="transports",
 *                     type="array",
 *                     @OA\Items(type="string", example="websocket")
 *                 ),
 *                 @OA\Property(property="reconnection", type="boolean", example=true),
 *                 @OA\Property(property="reconnectionAttempts", type="integer", example=5),
 *                 @OA\Property(property="reconnectionDelay", type="integer", example=1000),
 *                 @OA\Property(property="reconnectionDelayMax", type="integer", example=5000),
 *                 @OA\Property(property="timeout", type="integer", example=20000),
 *                 @OA\Property(property="autoConnect", type="boolean", example=false)
 *             ),
 *             @OA\Property(property="timestamp", type="integer", example=1640000000)
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Failed to load socket configuration"),
 *             @OA\Property(property="timestamp", type="integer", example=1640000000)
 *         )
 *     )
 * )
 */
