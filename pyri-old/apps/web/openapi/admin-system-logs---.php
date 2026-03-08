<?php
use OpenApi\Annotations as OA;

/**
 * @OA\Get(
 *     path="/admin-system-logs",
 *     summary="Get system logs and monitoring data",
 *     description="Retrieve error logs, performance metrics, and job health status for admin monitoring",
 *     tags={"Admin System Logs"},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         description="Action to perform",
 *         required=false,
 *         @OA\Schema(
 *             type="string",
 *             enum={"dashboard", "log_context"},
 *             default="dashboard"
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="period",
 *         in="query",
 *         description="Time period for log filtering",
 *         required=false,
 *         @OA\Schema(
 *             type="string",
 *             enum={"24h", "7d", "30d"},
 *             default="24h"
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="log_type",
 *         in="query",
 *         description="Type of log file to get context from (required when action=log_context)",
 *         required=false,
 *         @OA\Schema(
 *             type="string",
 *             enum={"api-error", "sql", "api-access"}
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="line_number",
 *         in="query",
 *         description="Line number to get context around (required when action=log_context)",
 *         required=false,
 *         @OA\Schema(type="integer")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="System logs and monitoring data retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(
 *                     property="error_logs",
 *                     type="array",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="timestamp", type="string", format="date-time", example="2025-05-12 15:42:18"),
 *                         @OA\Property(property="error_type", type="string", example="DatabaseConnectionError"),
 *                         @OA\Property(property="affected_module", type="string", example="Knowledge Graph Service"),
 *                         @OA\Property(property="severity", type="string", enum={"critical", "warning", "info"}, example="critical"),
 *                         @OA\Property(property="message", type="string", example="Connection timeout to database"),
 *                         @OA\Property(property="line_number", type="integer", example=1234),
 *                         @OA\Property(property="context_start", type="integer", example=1229),
 *                         @OA\Property(property="context_end", type="integer", example=1239)
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="system_load",
 *                     type="object",
 *                     @OA\Property(property="cpu_utilization", type="integer", example=62),
 *                     @OA\Property(property="memory_usage", type="integer", example=48),
 *                     @OA\Property(property="database_load", type="integer", example=35),
 *                     @OA\Property(property="load_1min", type="number", format="float", example=0.85),
 *                     @OA\Property(property="load_5min", type="number", format="float", example=0.72),
 *                     @OA\Property(property="load_15min", type="number", format="float", example=0.68)
 *                 ),
 *                 @OA\Property(
 *                     property="response_times",
 *                     type="object",
 *                     @OA\Property(property="read_api", type="string", example="124ms"),
 *                     @OA\Property(property="search_api", type="string", example="328ms"),
 *                     @OA\Property(property="ai_api", type="string", example="847ms"),
 *                     @OA\Property(property="auth_api", type="string", example="98ms")
 *                 ),
 *                 @OA\Property(
 *                     property="job_health",
 *                     type="array",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="id", type="integer", example=1),
 *                         @OA\Property(property="script_name", type="string", example="parse_books.php"),
 *                         @OA\Property(property="script_path", type="string", example="/var/www/html/console/parse_books.php"),
 *                         @OA\Property(property="description", type="string", example="Parse and index book content"),
 *                         @OA\Property(property="last_run_at", type="string", format="date-time", example="2025-05-12 12:30:05"),
 *                         @OA\Property(property="status", type="string", enum={"success", "failed", "partial", "running"}, example="success"),
 *                         @OA\Property(property="error_message", type="string", nullable=true, example=null),
 *                         @OA\Property(property="execution_time", type="integer", nullable=true, example=45),
 *                         @OA\Property(property="output", type="string", nullable=true, example="Successfully processed 150 books"),
 *                         @OA\Property(property="created_at", type="string", format="date-time", example="2025-05-01 10:00:00"),
 *                         @OA\Property(property="updated_at", type="string", format="date-time", example="2025-05-12 12:30:05")
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="context",
 *                     type="array",
 *                     description="Log context (only when action=log_context)",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="line_number", type="integer", example=1234),
 *                         @OA\Property(property="content", type="string", example="[2025-05-12 15:42:18] [api] Database connection failed"),
 *                         @OA\Property(property="highlight", type="boolean", example=true)
 *                     )
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - Invalid parameters",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Invalid action")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Internal server error")
 *         )
 *     )
 * )
 */

/**
 * @OA\Post(
 *     path="/admin-system-logs",
 *     summary="Execute system operations",
 *     description="Run console scripts or perform system administration tasks",
 *     tags={"Admin System Logs"},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             oneOf={
 *                 @OA\Schema(
 *                     @OA\Property(property="action", type="string", enum={"run_script"}, example="run_script"),
 *                     @OA\Property(property="script_name", type="string", example="parse_books.php")
 *                 ),
 *                 @OA\Schema(
 *                     @OA\Property(property="action", type="string", enum={"run_all_scripts"}, example="run_all_scripts")
 *                 )
 *             }
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Script execution completed successfully",
 *         @OA\JsonContent(
 *             oneOf={
 *                 @OA\Schema(
 *                     description="Single script execution result",
 *                     @OA\Property(property="success", type="boolean", example=true),
 *                     @OA\Property(property="status", type="string", enum={"success", "failed", "partial"}, example="success"),
 *                     @OA\Property(property="output", type="string", example="Successfully processed 150 books"),
 *                     @OA\Property(property="execution_time", type="integer", example=45)
 *                 ),
 *                 @OA\Schema(
 *                     description="Multiple scripts execution results",
 *                     @OA\Property(property="success", type="boolean", example=true),
 *                     @OA\Property(
 *                         property="results",
 *                         type="array",
 *                         @OA\Items(
 *                             type="object",
 *                             @OA\Property(property="script_name", type="string", example="parse_books.php"),
 *                             @OA\Property(
 *                                 property="result",
 *                                 type="object",
 *                                 @OA\Property(property="success", type="boolean", example=true),
 *                                 @OA\Property(property="status", type="string", example="success"),
 *                                 @OA\Property(property="output", type="string", example="Successfully processed 150 books"),
 *                                 @OA\Property(property="execution_time", type="integer", example=45)
 *                             )
 *                         )
 *                     )
 *                 )
 *             }
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - Invalid parameters or script execution failed",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Script name is required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=405,
 *         description="Method not allowed",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Method not allowed")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Internal server error")
 *         )
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="SystemLogEntry",
 *     type="object",
 *     @OA\Property(property="timestamp", type="string", format="date-time", description="When the log entry was created"),
 *     @OA\Property(property="error_type", type="string", description="Type of error or event"),
 *     @OA\Property(property="affected_module", type="string", description="System module that generated the log"),
 *     @OA\Property(property="severity", type="string", enum={"critical", "warning", "info"}, description="Severity level of the log entry"),
 *     @OA\Property(property="message", type="string", description="Log message content"),
 *     @OA\Property(property="line_number", type="integer", description="Line number in the log file"),
 *     @OA\Property(property="context_start", type="integer", description="Starting line for context view"),
 *     @OA\Property(property="context_end", type="integer", description="Ending line for context view")
 * )
 */

/**
 * @OA\Schema(
 *     schema="SystemLoadMetrics",
 *     type="object",
 *     @OA\Property(property="cpu_utilization", type="integer", description="CPU utilization percentage"),
 *     @OA\Property(property="memory_usage", type="integer", description="Memory usage percentage"),
 *     @OA\Property(property="database_load", type="integer", description="Database load percentage"),
 *     @OA\Property(property="load_1min", type="number", format="float", description="1-minute load average"),
 *     @OA\Property(property="load_5min", type="number", format="float", description="5-minute load average"),
 *     @OA\Property(property="load_15min", type="number", format="float", description="15-minute load average")
 * )
 */

/**
 * @OA\Schema(
 *     schema="ResponseTimeMetrics",
 *     type="object",
 *     @OA\Property(property="read_api", type="string", description="Read API response time"),
 *     @OA\Property(property="search_api", type="string", description="Search API response time"),
 *     @OA\Property(property="ai_api", type="string", description="AI API response time"),
 *     @OA\Property(property="auth_api", type="string", description="Authentication API response time")
 * )
 */

/**
 * @OA\Schema(
 *     schema="JobHealthStatus",
 *     type="object",
 *     @OA\Property(property="id", type="integer", description="Job ID"),
 *     @OA\Property(property="script_name", type="string", description="Name of the script"),
 *     @OA\Property(property="script_path", type="string", description="Full path to the script"),
 *     @OA\Property(property="description", type="string", description="Job description"),
 *     @OA\Property(property="last_run_at", type="string", format="date-time", nullable=true, description="When the job was last executed"),
 *     @OA\Property(property="status", type="string", enum={"success", "failed", "partial", "running"}, description="Current job status"),
 *     @OA\Property(property="error_message", type="string", nullable=true, description="Error message if job failed"),
 *     @OA\Property(property="execution_time", type="integer", nullable=true, description="Execution time in seconds"),
 *     @OA\Property(property="output", type="string", nullable=true, description="Job output"),
 *     @OA\Property(property="created_at", type="string", format="date-time", description="When the job was created"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", description="When the job was last updated")
 * )
 */

/**
 * @OA\Schema(
 *     schema="LogContextLine",
 *     type="object",
 *     @OA\Property(property="line_number", type="integer", description="Line number in the log file"),
 *     @OA\Property(property="content", type="string", description="Content of the log line"),
 *     @OA\Property(property="highlight", type="boolean", description="Whether this line should be highlighted")
 * )
 */
?>