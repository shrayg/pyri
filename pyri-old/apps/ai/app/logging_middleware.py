"""
MLflow Logging Middleware for DSPy Microservice

Logs all LLM calls to MLflow for debugging and future DSPy optimization.

@see PYR-18 DSPy Microservice Setup
@see PYR-14 MLflow Logging Infrastructure
"""

import time
import uuid
from dataclasses import dataclass, asdict
from datetime import datetime
from typing import Optional, List, Dict, Any

import requests

from .config import config
from .posthog_analytics import posthog_analytics


@dataclass
class LLMLogEntry:
    """Log entry for an LLM call."""
    run_id: str
    experiment_id: str
    task_name: str
    provider: str
    model: str
    temperature: float
    max_output_tokens: int
    system_prompt: Optional[str]
    user_prompt: str
    response: str
    input_tokens: int
    output_tokens: int
    latency_ms: int
    timestamp: str
    session_id: Optional[str] = None
    user_id: Optional[str] = None
    chapter_id: Optional[str] = None
    success: bool = True
    error_message: Optional[str] = None


class MLflowLogger:
    """Logger for LLM calls to MLflow tracking server."""

    def __init__(self):
        self.tracking_uri = config.mlflow_tracking_uri
        self.experiment_name = config.mlflow_experiment
        self.enabled = config.mlflow_enabled
        self._experiment_id: Optional[str] = None
        self._logs: List[LLMLogEntry] = []

        if self.enabled:
            print(f"[MLflowLogger] Initialized with tracking URI: {self.tracking_uri}")

    def _generate_run_id(self) -> str:
        """Generate unique run ID."""
        return f"run-{uuid.uuid4().hex[:12]}"

    def _get_or_create_experiment(self) -> Optional[str]:
        """Get or create MLflow experiment."""
        if self._experiment_id:
            return self._experiment_id

        try:
            # Try to get existing experiment
            response = requests.get(
                f"{self.tracking_uri}/api/2.0/mlflow/experiments/get-by-name",
                params={"experiment_name": self.experiment_name},
                timeout=5
            )
            if response.status_code == 200:
                data = response.json()
                self._experiment_id = data.get("experiment", {}).get("experiment_id")
                return self._experiment_id

            # Create new experiment
            response = requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/experiments/create",
                json={"name": self.experiment_name},
                timeout=5
            )
            if response.status_code == 200:
                data = response.json()
                self._experiment_id = data.get("experiment_id", "0")
                return self._experiment_id

            return "0"
        except requests.exceptions.RequestException as e:
            print(f"[MLflowLogger] Error getting experiment: {e}")
            return "0"

    async def log_llm_call(
        self,
        task_name: str,
        provider: str,
        model: str,
        temperature: float,
        max_output_tokens: int,
        user_prompt: str,
        response: str,
        input_tokens: int,
        output_tokens: int,
        latency_ms: int,
        system_prompt: Optional[str] = None,
        session_id: Optional[str] = None,
        user_id: Optional[str] = None,
        chapter_id: Optional[str] = None,
        success: bool = True,
        error_message: Optional[str] = None,
    ) -> LLMLogEntry:
        """Log an LLM API call."""
        entry = LLMLogEntry(
            run_id=self._generate_run_id(),
            experiment_id=self.experiment_name,
            task_name=task_name,
            provider=provider,
            model=model,
            temperature=temperature,
            max_output_tokens=max_output_tokens,
            system_prompt=system_prompt,
            user_prompt=user_prompt,
            response=response,
            input_tokens=input_tokens,
            output_tokens=output_tokens,
            latency_ms=latency_ms,
            timestamp=datetime.utcnow().isoformat(),
            session_id=session_id,
            user_id=user_id,
            chapter_id=chapter_id,
            success=success,
            error_message=error_message,
        )

        # Add to in-memory buffer
        self._logs.append(entry)

        # Log to console
        self._log_to_console(entry)

        # Send to MLflow if enabled
        if self.enabled:
            await self._send_to_mlflow(entry)

        # Send to PostHog (ADR-007)
        posthog_analytics.capture_llm_generation(
            task_name=entry.task_name,
            provider=entry.provider,
            model=entry.model,
            input_tokens=entry.input_tokens,
            output_tokens=entry.output_tokens,
            latency_ms=entry.latency_ms,
            success=entry.success,
            session_id=entry.session_id,
            user_id=entry.user_id,
            input_text=entry.user_prompt,
            output_text=entry.response,
            error_message=entry.error_message,
        )

        return entry

    def _log_to_console(self, entry: LLMLogEntry) -> None:
        """Log to console with truncation."""
        max_len = 200
        truncate = lambda s: s[:max_len] + "..." if len(s) > max_len else s

        print(f"[MLflowLogger] LLM Call: task={entry.task_name} model={entry.model} "
              f"success={entry.success} latency={entry.latency_ms}ms "
              f"tokens_in={entry.input_tokens} tokens_out={entry.output_tokens}")

    async def _send_to_mlflow(self, entry: LLMLogEntry) -> None:
        """Send log entry to MLflow tracking server."""
        try:
            experiment_id = self._get_or_create_experiment()

            # Create run
            run_response = requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/create",
                json={
                    "experiment_id": experiment_id,
                    "start_time": int(time.time() * 1000),
                    "tags": [
                        {"key": "task_name", "value": entry.task_name},
                        {"key": "model", "value": entry.model},
                        {"key": "provider", "value": entry.provider},
                        {"key": "session_id", "value": entry.session_id or "none"},
                    ],
                },
                timeout=5
            )

            if not run_response.ok:
                print(f"[MLflowLogger] Failed to create run: {run_response.status_code}")
                return

            run_data = run_response.json()
            mlflow_run_id = run_data.get("run", {}).get("info", {}).get("run_id")

            if not mlflow_run_id:
                print("[MLflowLogger] No run_id in response")
                return

            # Log metrics
            timestamp = int(time.time() * 1000)
            metrics = [
                {"key": "latency_ms", "value": entry.latency_ms, "timestamp": timestamp, "step": 0},
                {"key": "input_tokens", "value": entry.input_tokens, "timestamp": timestamp, "step": 0},
                {"key": "output_tokens", "value": entry.output_tokens, "timestamp": timestamp, "step": 0},
                {"key": "success", "value": 1 if entry.success else 0, "timestamp": timestamp, "step": 0},
            ]
            requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/log-batch",
                json={"run_id": mlflow_run_id, "metrics": metrics},
                timeout=5
            )

            # Log params
            params = [
                {"key": "task_name", "value": entry.task_name},
                {"key": "model", "value": entry.model},
                {"key": "provider", "value": entry.provider},
                {"key": "temperature", "value": str(entry.temperature)},
                {"key": "max_output_tokens", "value": str(entry.max_output_tokens)},
            ]
            requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/log-batch",
                json={"run_id": mlflow_run_id, "params": params},
                timeout=5
            )

            # End run
            requests.post(
                f"{self.tracking_uri}/api/2.0/mlflow/runs/update",
                json={
                    "run_id": mlflow_run_id,
                    "status": "FINISHED",
                    "end_time": int(time.time() * 1000),
                },
                timeout=5
            )

        except Exception as e:
            # Log error but don't throw - logging should not break main flow
            print(f"[MLflowLogger] Error sending to MLflow: {e}")

    def get_logs(self) -> List[LLMLogEntry]:
        """Get all logs from in-memory buffer."""
        return list(self._logs)

    def get_stats(self) -> Dict[str, Any]:
        """Get summary statistics."""
        total = len(self._logs)
        successful = sum(1 for l in self._logs if l.success)
        failed = total - successful

        avg_latency = (
            sum(l.latency_ms for l in self._logs) / total if total > 0 else 0
        )

        by_task: Dict[str, int] = {}
        by_model: Dict[str, int] = {}

        for log in self._logs:
            by_task[log.task_name] = by_task.get(log.task_name, 0) + 1
            by_model[log.model] = by_model.get(log.model, 0) + 1

        return {
            "total_calls": total,
            "successful_calls": successful,
            "failed_calls": failed,
            "avg_latency_ms": avg_latency,
            "total_input_tokens": sum(l.input_tokens for l in self._logs),
            "total_output_tokens": sum(l.output_tokens for l in self._logs),
            "by_task": by_task,
            "by_model": by_model,
        }


# Global logger instance
mlflow_logger = MLflowLogger()
