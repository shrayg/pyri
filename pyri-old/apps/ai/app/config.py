"""
Configuration for DSPy Microservice

Loads settings from environment variables with sensible defaults.

@see PYR-18 DSPy Microservice Setup
"""

import os
from dataclasses import dataclass
from typing import Optional


@dataclass
class LLMConfig:
    """Configuration for a specific LLM task."""
    model: str
    temperature: float
    max_tokens: int


@dataclass
class Config:
    """Application configuration."""

    # Service settings
    host: str = "0.0.0.0"
    port: int = 8001
    debug: bool = False

    # MLflow settings
    mlflow_tracking_uri: str = "http://mlflow:5001"
    mlflow_experiment: str = "pyri-journey2"
    mlflow_enabled: bool = True

    # Redis settings (for caching)
    redis_host: str = "redis"
    redis_port: int = 6379
    redis_db: int = 0

    # PostgreSQL settings (for chat embeddings via pgvector)
    postgres_host: str = "postgres-2026-claude"
    postgres_port: int = 5432
    postgres_user: str = "pyri"
    postgres_password: str = "pyri_pg_pw"
    postgres_db: str = "pyri_chat"

    # Brave Search settings
    brave_api_key: Optional[str] = None
    brave_search_results: int = 5

    # Neo4j Configuration
    neo4j_uri: str = os.getenv("NEO4J_URI", "bolt://neo4j:7687")
    neo4j_user: str = os.getenv("NEO4J_USER", "neo4j")
    neo4j_password: str = os.getenv("NEO4J_PASSWORD", "password")


    # LLM API Keys (loaded from environment)
    anthropic_api_key: Optional[str] = None
    openai_api_key: Optional[str] = None
    google_api_key: Optional[str] = None

    # Sentry Error Monitoring
    sentry_dsn: Optional[str] = None
    sentry_environment: str = "development"
    sentry_traces_sample_rate: float = 1.0
    sentry_profiles_sample_rate: float = 1.0

    # Novita AI Configuration (DeepSeek OCR-2 for PDF Text View)
    novita_api_key: Optional[str] = None
    novita_base_url: str = "https://api.novita.ai/openai"
    novita_ocr_model: str = "deepseek/deepseek-ocr-2"

    # OCR correction (Level 2) — Claude reviews/fixes OCR output
    ocr_correction_enabled: bool = True
    ocr_correction_model: str = "claude-haiku-4-5-20251001"
    ocr_correction_vision_model: str = "claude-haiku-4-5-20251001"
    ocr_correction_max_tokens: int = 4096
    ocr_correction_temperature: float = 0.1

    # Embedding Model Configuration
    embedding_model: str = "text-embedding-3-small"
    embedding_dimensions: int = 1536

    # LLM Model Configuration per Task
    # Based on Journey 2 LLM Routing Matrix (PYR-17)
    response_generation: LLMConfig = None
    chapter_preread: LLMConfig = None
    target_delta: LLMConfig = None
    objective_inference: LLMConfig = None
    lattice_update: LLMConfig = None
    summary_generation: LLMConfig = None
    # Adlerian Two-Phase Pre-Read (per user request)
    inspectional_read: LLMConfig = None
    analytical_read: LLMConfig = None

    # Chat Agent Configuration
    chat_response: LLMConfig = None  # Main response generation
    chat_routing: LLMConfig = None   # Query routing (Haiku fallback)

    def __post_init__(self):
        """Initialize LLM configs with defaults from routing matrix."""
        # Response Generation - Claude Opus 4.5 (best dialogue quality)
        self.response_generation = LLMConfig(
            model=os.getenv("RESPONSE_MODEL", "claude-opus-4-5-20251101"),
            temperature=float(os.getenv("RESPONSE_TEMPERATURE", "0.7")),
            max_tokens=int(os.getenv("RESPONSE_MAX_TOKENS", "1000"))
        )

        # Chapter Pre-Read - Claude Sonnet 4.5 (fallback from Gemini 2.5 Pro)
        # Primary: gemini-2.5-pro (1M context), Fallback: claude-sonnet-4-5 (200K context)
        # Using fallback due to Gemini API quota exhaustion
        # Per MODEL-LOOKUP-TABLE.md: claude-sonnet-4-5-20250929 (200K context, reasoning 98, JSON ~95)
        self.chapter_preread = LLMConfig(
            model=os.getenv("PREREAD_MODEL", "claude-sonnet-4-5-20250929"),
            temperature=float(os.getenv("PREREAD_TEMPERATURE", "0.2")),
            max_tokens=int(os.getenv("PREREAD_MAX_TOKENS", "8000"))
        )

        # Target Delta - Claude Sonnet 4.5 (fallback from GPT-5.2)
        # Primary: gpt-5.2-2025-12-11 (model not yet available)
        # Fallback: claude-sonnet-4-5-20250929 (reasoning 98, strong personalization)
        # Per MODEL-LOOKUP-TABLE.md fallback table
        self.target_delta = LLMConfig(
            model=os.getenv("TARGET_DELTA_MODEL", "claude-sonnet-4-5-20250929"),
            temperature=float(os.getenv("TARGET_DELTA_TEMPERATURE", "0.3")),
            max_tokens=int(os.getenv("TARGET_DELTA_MAX_TOKENS", "4000"))
        )

        # Objective Inference - Claude Opus 4.5 (chapter-scoped, personalized)
        # Upgraded from Haiku to Opus for better chapter context understanding
        self.objective_inference = LLMConfig(
            model=os.getenv("OBJECTIVE_MODEL", "claude-opus-4-5-20251101"),
            temperature=float(os.getenv("OBJECTIVE_TEMPERATURE", "0.5")),
            max_tokens=int(os.getenv("OBJECTIVE_MAX_TOKENS", "200"))
        )

        # Lattice Update - GPT-5 nano (fastest, reliable JSON)
        # KPI: Speed priority, simple JSON classification task
        # Per MODEL-LOOKUP-TABLE.md: gpt-5-nano-2025-08-07 (speed ~200 t/s, JSON ~90)
        self.lattice_update = LLMConfig(
            model=os.getenv("LATTICE_MODEL", "gpt-5-nano-2025-08-07"),
            temperature=float(os.getenv("LATTICE_TEMPERATURE", "0.1")),
            max_tokens=int(os.getenv("LATTICE_MAX_TOKENS", "200"))
        )

        # Summary Generation - Claude Sonnet 4.5 (fallback from Gemini 2.5 Pro)
        # Primary: gemini-2.5-pro (1M context), Fallback: claude-sonnet-4-5 (200K context)
        # Using fallback due to Gemini API quota exhaustion
        # Per MODEL-LOOKUP-TABLE.md: claude-sonnet-4-5-20250929 (200K context, reasoning 98, JSON ~95)
        self.summary_generation = LLMConfig(
            model=os.getenv("SUMMARY_MODEL", "claude-sonnet-4-5-20250929"),
            temperature=float(os.getenv("SUMMARY_TEMPERATURE", "0.4")),
            max_tokens=int(os.getenv("SUMMARY_MAX_TOKENS", "2000"))
        )

        # Adlerian Two-Phase Pre-Read System
        # Based on Mortimer Adler's "How to Read a Book" methodology

        # Phase 1: Inspectional Read - Claude Sonnet 4.5
        # Fast structural analysis for Rules 1-4: classification, thesis, structure, problem
        # Per MODEL-LOOKUP-TABLE.md: claude-sonnet-4-5-20250929 (200K context, reasoning 98, JSON ~95)
        self.inspectional_read = LLMConfig(
            model=os.getenv("INSPECTIONAL_MODEL", "claude-sonnet-4-5-20250929"),
            temperature=float(os.getenv("INSPECTIONAL_TEMPERATURE", "0.2")),
            max_tokens=int(os.getenv("INSPECTIONAL_MAX_TOKENS", "4000"))
        )

        # Phase 2: Analytical Read - Claude Opus 4.5
        # Deep reasoning per section for Rules 5-8: terms, propositions, arguments, solutions
        # Sequential calls with evolving Lattice - needs best reasoning model
        # Per user request: "Opus for phase 2 only"
        self.analytical_read = LLMConfig(
            model=os.getenv("ANALYTICAL_MODEL", "claude-opus-4-5-20251101"),
            temperature=float(os.getenv("ANALYTICAL_TEMPERATURE", "0.3")),
            max_tokens=int(os.getenv("ANALYTICAL_MAX_TOKENS", "6000"))
        )

        # Chat Agent - Response Generation
        # Uses Claude Sonnet 4.5 for quality dialogue with tool use
        # Per pyri-chat-requirements-v2.md: balance quality + cost
        self.chat_response = LLMConfig(
            model=os.getenv("CHAT_RESPONSE_MODEL", "claude-sonnet-4-5-20250929"),
            temperature=float(os.getenv("CHAT_RESPONSE_TEMPERATURE", "0.7")),
            max_tokens=int(os.getenv("CHAT_RESPONSE_MAX_TOKENS", "2000"))
        )

        # Chat Agent - Query Routing (Haiku fallback for ambiguous queries)
        # Per pyri-chat-requirements-v2.md: <200ms latency budget
        # Haiku only used when pattern + embedding routing uncertain
        self.chat_routing = LLMConfig(
            model=os.getenv("CHAT_ROUTING_MODEL", "claude-3-5-haiku-20241022"),
            temperature=float(os.getenv("CHAT_ROUTING_TEMPERATURE", "0.1")),
            max_tokens=int(os.getenv("CHAT_ROUTING_MAX_TOKENS", "256"))
        )


def load_config() -> Config:
    """Load configuration from environment variables."""
    config = Config(
        host=os.getenv("DSPY_HOST", "0.0.0.0"),
        port=int(os.getenv("DSPY_PORT", "8001")),
        debug=os.getenv("DSPY_DEBUG", "false").lower() == "true",

        mlflow_tracking_uri=os.getenv("MLFLOW_TRACKING_URI", "http://mlflow:5001"),
        mlflow_experiment=os.getenv("MLFLOW_EXPERIMENT", "pyri-journey2"),
        mlflow_enabled=os.getenv("MLFLOW_ENABLED", "true").lower() == "true",

        redis_host=os.getenv("REDIS_HOST", "redis"),
        redis_port=int(os.getenv("REDIS_PORT", "6379")),
        redis_db=int(os.getenv("REDIS_DB", "0")),

        postgres_host=os.getenv("POSTGRES_HOST", "postgres-2026-claude"),
        postgres_port=int(os.getenv("POSTGRES_PORT", "5432")),
        postgres_user=os.getenv("POSTGRES_USER", "pyri"),
        postgres_password=os.getenv("POSTGRES_PASSWORD", "pyri_pg_pw"),
        postgres_db=os.getenv("POSTGRES_DB", "pyri_chat"),

        brave_api_key=os.getenv("BRAVE_API_KEY"),
        brave_search_results=int(os.getenv("BRAVE_SEARCH_RESULTS", "5")),

        anthropic_api_key=os.getenv("ANTHROPIC_API_KEY"),
        openai_api_key=os.getenv("OPENAI_API_KEY"),
        google_api_key=os.getenv("GOOGLE_API_KEY"),

        sentry_dsn=os.getenv("SENTRY_DSN"),
        sentry_environment=os.getenv("SENTRY_ENVIRONMENT", "development"),
        sentry_traces_sample_rate=float(os.getenv("SENTRY_TRACES_SAMPLE_RATE", "1.0")),
        sentry_profiles_sample_rate=float(os.getenv("SENTRY_PROFILES_SAMPLE_RATE", "1.0")),

        novita_api_key=os.getenv("NOVITA_API_KEY"),
        novita_base_url=os.getenv("NOVITA_BASE_URL", "https://api.novita.ai/openai"),
        novita_ocr_model=os.getenv("NOVITA_OCR_MODEL", "deepseek/deepseek-ocr-2"),

        ocr_correction_enabled=os.getenv("OCR_CORRECTION_ENABLED", "true").lower() == "true",
        ocr_correction_model=os.getenv("OCR_CORRECTION_MODEL", "claude-haiku-4-5-20251001"),
        ocr_correction_vision_model=os.getenv("OCR_CORRECTION_VISION_MODEL", "claude-haiku-4-5-20251001"),
        ocr_correction_max_tokens=int(os.getenv("OCR_CORRECTION_MAX_TOKENS", "4096")),
        ocr_correction_temperature=float(os.getenv("OCR_CORRECTION_TEMPERATURE", "0.1")),

        embedding_model=os.getenv("EMBEDDING_MODEL", "text-embedding-3-small"),
        embedding_dimensions=int(os.getenv("EMBEDDING_DIMENSIONS", "1536")),
    )

    return config


# Global config instance
config = load_config()
