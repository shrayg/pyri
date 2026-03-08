/**
 * MLflow Logger for LLM Calls
 *
 * Wrapper for logging all LLM API calls to MLflow.
 * Required for debugging and future DSPy optimization.
 *
 * IMPORTANT: All LLM calls MUST go through this logger.
 * Direct API calls without logging are prohibited.
 *
 * @see PYR-14 MLflow Logging Infrastructure
 */

import { JOURNEY2_CONFIG } from '../../config/journey2/journey2.config';

// =============================================================================
// TYPES
// =============================================================================

/**
 * Supported LLM providers
 */
export type LLMProvider = 'anthropic' | 'openai' | 'google' | 'openrouter';

/**
 * Log entry for an LLM call
 */
export interface LLMLogEntry {
  // Identification
  runId: string;
  experimentId: string;
  taskName: string;

  // Model information
  provider: LLMProvider;
  model: string;
  temperature: number;
  maxOutputTokens: number;

  // Input/Output
  systemPrompt?: string;
  userPrompt: string;
  response: string;

  // Metrics
  inputTokens: number;
  outputTokens: number;
  latencyMs: number;
  timestamp: string;

  // Context
  sessionId?: string;
  userId?: string;
  chapterId?: string;

  // Error handling
  success: boolean;
  errorMessage?: string;
}

/**
 * Configuration for MLflow connection
 */
export interface MLflowConfig {
  trackingUri: string;
  experimentName: string;
  enabled: boolean;
}

// =============================================================================
// MLFLOW LOGGER CLASS
// =============================================================================

/**
 * MLflow Logger singleton for LLM call logging.
 *
 * Usage:
 * ```typescript
 * const logger = MLflowLogger.getInstance();
 * const logEntry = await logger.logLLMCall({
 *   taskName: 'responseGeneration',
 *   provider: 'anthropic',
 *   model: 'claude-opus-4-5-20251101',
 *   // ... other params
 * });
 * ```
 */
export class MLflowLogger {
  private static instance: MLflowLogger;
  private config: MLflowConfig;
  private runIdCounter: number = 0;
  private logs: LLMLogEntry[] = [];  // In-memory buffer for batch writes

  private constructor() {
    this.config = {
      trackingUri: process.env.MLFLOW_TRACKING_URI || 'http://localhost:5001',
      experimentName: process.env.MLFLOW_EXPERIMENT || 'pyri-journey2',
      enabled: process.env.MLFLOW_ENABLED !== 'false',
    };

    if (this.config.enabled) {
      console.log(`[MLflowLogger] Initialized with tracking URI: ${this.config.trackingUri}`);
    }
  }

  /**
   * Get singleton instance
   */
  public static getInstance(): MLflowLogger {
    if (!MLflowLogger.instance) {
      MLflowLogger.instance = new MLflowLogger();
    }
    return MLflowLogger.instance;
  }

  /**
   * Generate unique run ID
   */
  private generateRunId(): string {
    this.runIdCounter++;
    const timestamp = Date.now().toString(36);
    const counter = this.runIdCounter.toString(36).padStart(4, '0');
    return `run-${timestamp}-${counter}`;
  }

  /**
   * Log an LLM API call
   *
   * @param params - Parameters for the log entry
   * @returns The created log entry
   */
  public async logLLMCall(params: {
    taskName: string;
    provider: LLMProvider;
    model: string;
    temperature: number;
    maxOutputTokens: number;
    systemPrompt?: string;
    userPrompt: string;
    response: string;
    inputTokens: number;
    outputTokens: number;
    latencyMs: number;
    sessionId?: string;
    userId?: string;
    chapterId?: string;
    success: boolean;
    errorMessage?: string;
  }): Promise<LLMLogEntry> {
    const entry: LLMLogEntry = {
      runId: this.generateRunId(),
      experimentId: this.config.experimentName,
      timestamp: new Date().toISOString(),
      ...params,
    };

    // Add to in-memory buffer
    this.logs.push(entry);

    // Log to console for debugging (respects JOURNEY2_CONFIG.logging settings)
    if (JOURNEY2_CONFIG.logging.logLLMOutputs) {
      this.logToConsole(entry);
    }

    // Send to MLflow if enabled
    if (this.config.enabled) {
      await this.sendToMLflow(entry);
    }

    return entry;
  }

  /**
   * Log to console with truncation
   */
  private logToConsole(entry: LLMLogEntry): void {
    const maxLen = JOURNEY2_CONFIG.logging.maxLogStringLength;

    const truncate = (s: string) =>
      s.length > maxLen ? s.substring(0, maxLen) + '...' : s;

    console.log(`[MLflowLogger] LLM Call:`, {
      runId: entry.runId,
      taskName: entry.taskName,
      model: entry.model,
      success: entry.success,
      latencyMs: entry.latencyMs,
      inputTokens: entry.inputTokens,
      outputTokens: entry.outputTokens,
      prompt: JOURNEY2_CONFIG.logging.logLLMInputs
        ? truncate(entry.userPrompt)
        : '[hidden]',
      response: truncate(entry.response),
      error: entry.errorMessage,
    });
  }

  /**
   * Send log entry to MLflow tracking server
   */
  private async sendToMLflow(entry: LLMLogEntry): Promise<void> {
    try {
      // Create or get experiment
      const experimentId = await this.getOrCreateExperiment(entry.experimentId);

      // Start a run
      const runResponse = await fetch(`${this.config.trackingUri}/api/2.0/mlflow/runs/create`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          experiment_id: experimentId,
          start_time: Date.now(),
          tags: [
            { key: 'task_name', value: entry.taskName },
            { key: 'model', value: entry.model },
            { key: 'provider', value: entry.provider },
            { key: 'session_id', value: entry.sessionId || 'none' },
          ],
        }),
      });

      if (!runResponse.ok) {
        console.warn(`[MLflowLogger] Failed to create run: ${runResponse.status}`);
        return;
      }

      const runData = await runResponse.json();
      const mlflowRunId = runData.run?.info?.run_id;

      if (!mlflowRunId) {
        console.warn('[MLflowLogger] No run_id in response');
        return;
      }

      // Log metrics
      await this.logMetrics(mlflowRunId, entry);

      // Log parameters
      await this.logParams(mlflowRunId, entry);

      // End the run
      await fetch(`${this.config.trackingUri}/api/2.0/mlflow/runs/update`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          run_id: mlflowRunId,
          status: 'FINISHED',
          end_time: Date.now(),
        }),
      });

    } catch (error) {
      // Log error but don't throw - logging should not break the main flow
      console.error('[MLflowLogger] Error sending to MLflow:', error);
    }
  }

  /**
   * Get or create MLflow experiment
   */
  private async getOrCreateExperiment(name: string): Promise<string> {
    try {
      // Try to get existing experiment
      const getResponse = await fetch(
        `${this.config.trackingUri}/api/2.0/mlflow/experiments/get-by-name?experiment_name=${encodeURIComponent(name)}`
      );

      if (getResponse.ok) {
        const data = await getResponse.json();
        return data.experiment?.experiment_id || '0';
      }

      // Create new experiment
      const createResponse = await fetch(`${this.config.trackingUri}/api/2.0/mlflow/experiments/create`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ name }),
      });

      if (createResponse.ok) {
        const data = await createResponse.json();
        return data.experiment_id || '0';
      }

      return '0';  // Default experiment
    } catch {
      return '0';  // Default experiment on error
    }
  }

  /**
   * Log metrics to MLflow run
   */
  private async logMetrics(runId: string, entry: LLMLogEntry): Promise<void> {
    const metrics = [
      { key: 'latency_ms', value: entry.latencyMs, timestamp: Date.now(), step: 0 },
      { key: 'input_tokens', value: entry.inputTokens, timestamp: Date.now(), step: 0 },
      { key: 'output_tokens', value: entry.outputTokens, timestamp: Date.now(), step: 0 },
      { key: 'success', value: entry.success ? 1 : 0, timestamp: Date.now(), step: 0 },
    ];

    await fetch(`${this.config.trackingUri}/api/2.0/mlflow/runs/log-batch`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        run_id: runId,
        metrics,
      }),
    });
  }

  /**
   * Log parameters to MLflow run
   */
  private async logParams(runId: string, entry: LLMLogEntry): Promise<void> {
    const params = [
      { key: 'task_name', value: entry.taskName },
      { key: 'model', value: entry.model },
      { key: 'provider', value: entry.provider },
      { key: 'temperature', value: String(entry.temperature) },
      { key: 'max_output_tokens', value: String(entry.maxOutputTokens) },
    ];

    await fetch(`${this.config.trackingUri}/api/2.0/mlflow/runs/log-batch`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        run_id: runId,
        params,
      }),
    });
  }

  /**
   * Get all logs from in-memory buffer
   */
  public getLogs(): LLMLogEntry[] {
    return [...this.logs];
  }

  /**
   * Get logs filtered by task name
   */
  public getLogsByTask(taskName: string): LLMLogEntry[] {
    return this.logs.filter(log => log.taskName === taskName);
  }

  /**
   * Get logs filtered by session
   */
  public getLogsBySession(sessionId: string): LLMLogEntry[] {
    return this.logs.filter(log => log.sessionId === sessionId);
  }

  /**
   * Clear in-memory log buffer
   */
  public clearLogs(): void {
    this.logs = [];
  }

  /**
   * Get summary statistics
   */
  public getStats(): {
    totalCalls: number;
    successfulCalls: number;
    failedCalls: number;
    avgLatencyMs: number;
    totalInputTokens: number;
    totalOutputTokens: number;
    byTask: Record<string, number>;
    byModel: Record<string, number>;
  } {
    const totalCalls = this.logs.length;
    const successfulCalls = this.logs.filter(l => l.success).length;
    const failedCalls = totalCalls - successfulCalls;

    const avgLatencyMs = totalCalls > 0
      ? this.logs.reduce((sum, l) => sum + l.latencyMs, 0) / totalCalls
      : 0;

    const totalInputTokens = this.logs.reduce((sum, l) => sum + l.inputTokens, 0);
    const totalOutputTokens = this.logs.reduce((sum, l) => sum + l.outputTokens, 0);

    const byTask: Record<string, number> = {};
    const byModel: Record<string, number> = {};

    for (const log of this.logs) {
      byTask[log.taskName] = (byTask[log.taskName] || 0) + 1;
      byModel[log.model] = (byModel[log.model] || 0) + 1;
    }

    return {
      totalCalls,
      successfulCalls,
      failedCalls,
      avgLatencyMs,
      totalInputTokens,
      totalOutputTokens,
      byTask,
      byModel,
    };
  }

  /**
   * Export logs to JSON
   */
  public exportToJSON(): string {
    return JSON.stringify({
      exportedAt: new Date().toISOString(),
      stats: this.getStats(),
      logs: this.logs,
    }, null, 2);
  }
}

// =============================================================================
// CONVENIENCE FUNCTIONS
// =============================================================================

/**
 * Get the MLflow logger instance
 */
export function getMLflowLogger(): MLflowLogger {
  return MLflowLogger.getInstance();
}

/**
 * Log an LLM call (convenience wrapper)
 */
export async function logLLMCall(
  params: Parameters<MLflowLogger['logLLMCall']>[0]
): Promise<LLMLogEntry> {
  return MLflowLogger.getInstance().logLLMCall(params);
}

// =============================================================================
// LLM CLIENT WRAPPER
// =============================================================================

/**
 * Options for LLM call
 */
export interface LLMCallOptions {
  taskName: keyof typeof JOURNEY2_CONFIG.llm.models;
  systemPrompt?: string;
  userPrompt: string;
  sessionId?: string;
  userId?: string;
  chapterId?: string;
}

/**
 * Result from LLM call
 */
export interface LLMCallResult {
  response: string;
  logEntry: LLMLogEntry;
}

/**
 * Logged LLM client that wraps all API calls with MLflow logging.
 *
 * Usage:
 * ```typescript
 * const client = new LoggedLLMClient();
 * const result = await client.call({
 *   taskName: 'responseGeneration',
 *   systemPrompt: buildResponseSystemPrompt(),
 *   userPrompt: buildResponseUserPrompt(input),
 * });
 * console.log(result.response);
 * ```
 *
 * IMPORTANT: Use this client for ALL LLM calls. Direct API calls are prohibited.
 */
export class LoggedLLMClient {
  private logger: MLflowLogger;

  constructor() {
    this.logger = MLflowLogger.getInstance();
  }

  /**
   * Make an LLM API call with automatic logging.
   *
   * Uses model configuration from JOURNEY2_CONFIG based on taskName.
   */
  public async call(options: LLMCallOptions): Promise<LLMCallResult> {
    const startTime = Date.now();

    // Get model configuration
    const model = JOURNEY2_CONFIG.llm.models[options.taskName];
    const temperature = JOURNEY2_CONFIG.llm.temperatures[options.taskName];
    const maxOutputTokens = JOURNEY2_CONFIG.llm.maxOutputTokens[options.taskName];

    // Determine provider from model name
    const provider = this.getProviderFromModel(model);

    let response = '';
    let inputTokens = 0;
    let outputTokens = 0;
    let success = true;
    let errorMessage: string | undefined;

    try {
      // Make the actual API call (placeholder - implement per provider)
      const result = await this.makeAPICall(provider, model, {
        systemPrompt: options.systemPrompt,
        userPrompt: options.userPrompt,
        temperature,
        maxOutputTokens,
      });

      response = result.response;
      inputTokens = result.inputTokens;
      outputTokens = result.outputTokens;
    } catch (error) {
      success = false;
      errorMessage = error instanceof Error ? error.message : String(error);
      response = '';
    }

    const latencyMs = Date.now() - startTime;

    // Log the call
    const logEntry = await this.logger.logLLMCall({
      taskName: options.taskName,
      provider,
      model,
      temperature,
      maxOutputTokens,
      systemPrompt: options.systemPrompt,
      userPrompt: options.userPrompt,
      response,
      inputTokens,
      outputTokens,
      latencyMs,
      sessionId: options.sessionId,
      userId: options.userId,
      chapterId: options.chapterId,
      success,
      errorMessage,
    });

    return { response, logEntry };
  }

  /**
   * Determine provider from model name
   */
  private getProviderFromModel(model: string): LLMProvider {
    if (model.includes('claude')) return 'anthropic';
    if (model.includes('gpt')) return 'openai';
    if (model.includes('gemini')) return 'google';
    return 'openrouter';
  }

  /**
   * Make API call to provider
   *
   * TODO: Implement actual API calls per provider
   * This is a placeholder that returns mock data for testing
   */
  private async makeAPICall(
    provider: LLMProvider,
    model: string,
    params: {
      systemPrompt?: string;
      userPrompt: string;
      temperature: number;
      maxOutputTokens: number;
    }
  ): Promise<{
    response: string;
    inputTokens: number;
    outputTokens: number;
  }> {
    // TODO: Implement actual API calls
    // For now, return mock response for testing

    // Simulate API latency
    await new Promise(resolve => setTimeout(resolve, 100));

    // Estimate tokens (rough approximation: 1 token ≈ 4 chars)
    const inputTokens = Math.ceil(
      ((params.systemPrompt?.length || 0) + params.userPrompt.length) / 4
    );

    // Mock response
    const mockResponse = `[Mock ${provider}/${model} response for: "${params.userPrompt.substring(0, 50)}..."]`;
    const outputTokens = Math.ceil(mockResponse.length / 4);

    return {
      response: mockResponse,
      inputTokens,
      outputTokens,
    };
  }
}

/**
 * Get a logged LLM client instance
 */
export function getLoggedLLMClient(): LoggedLLMClient {
  return new LoggedLLMClient();
}
