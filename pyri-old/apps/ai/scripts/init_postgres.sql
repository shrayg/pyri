-- Pyri Chat PostgreSQL Schema
-- Purpose: Store chat transcripts and embeddings for semantic search
-- Database: pyri_chat (configured in docker-compose)

-- Enable pgvector extension for embedding storage
CREATE EXTENSION IF NOT EXISTS vector;

-- ===========================================
-- CHAT TRANSCRIPTS
-- ===========================================
-- Stores raw conversation turns with embeddings for semantic search
CREATE TABLE IF NOT EXISTS chat_transcripts (
    id SERIAL PRIMARY KEY,
    session_id VARCHAR(64) NOT NULL,
    user_id INTEGER NOT NULL,
    turn_number INTEGER NOT NULL,
    role VARCHAR(16) NOT NULL CHECK (role IN ('user', 'assistant')),
    content TEXT NOT NULL,
    embedding vector(1536),  -- OpenAI text-embedding-3-small dimension
    tool_calls JSONB,        -- Tools used in this turn (if any)
    metadata JSONB,          -- Additional context (book_id, chapter, etc.)
    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT unique_session_turn UNIQUE (session_id, turn_number, role)
);

-- HNSW index for fast cosine similarity search (works without data, unlike ivfflat)
CREATE INDEX IF NOT EXISTS idx_transcripts_embedding
    ON chat_transcripts
    USING hnsw (embedding vector_cosine_ops);

-- Index for session lookups
CREATE INDEX IF NOT EXISTS idx_transcripts_session
    ON chat_transcripts (session_id, turn_number);

-- Index for user history queries
CREATE INDEX IF NOT EXISTS idx_transcripts_user
    ON chat_transcripts (user_id, created_at DESC);


-- ===========================================
-- BOOK CHUNKS (for vector search)
-- ===========================================
-- Stores book content chunks with embeddings
CREATE TABLE IF NOT EXISTS book_chunks (
    id SERIAL PRIMARY KEY,
    book_id INTEGER NOT NULL,
    chapter_number INTEGER,
    chunk_index INTEGER NOT NULL,
    content TEXT NOT NULL,
    embedding vector(1536),
    metadata JSONB,          -- title, author, page_number, etc.
    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT unique_book_chunk UNIQUE (book_id, chapter_number, chunk_index)
);

-- HNSW index for semantic search
CREATE INDEX IF NOT EXISTS idx_book_chunks_embedding
    ON book_chunks
    USING hnsw (embedding vector_cosine_ops);

-- Index for book/chapter filtering
CREATE INDEX IF NOT EXISTS idx_book_chunks_book
    ON book_chunks (book_id, chapter_number);


-- ===========================================
-- ROUTING LOGS (for improving the router)
-- ===========================================
-- Tracks routing decisions for analysis and improvement
CREATE TABLE IF NOT EXISTS routing_logs (
    id SERIAL PRIMARY KEY,
    session_id VARCHAR(64) NOT NULL,
    query TEXT NOT NULL,
    query_embedding vector(1536),
    layer_used VARCHAR(16) NOT NULL CHECK (layer_used IN ('pattern', 'embedding', 'llm')),
    tools_selected TEXT[] NOT NULL,
    confidence REAL NOT NULL,
    latency_ms INTEGER NOT NULL,
    user_feedback VARCHAR(16),  -- 'helpful', 'not_helpful', NULL
    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
);

-- Index for analyzing routing patterns
CREATE INDEX IF NOT EXISTS idx_routing_logs_layer
    ON routing_logs (layer_used, created_at);

-- Index for embedding similarity search on past queries
CREATE INDEX IF NOT EXISTS idx_routing_logs_embedding
    ON routing_logs
    USING hnsw (query_embedding vector_cosine_ops);


-- ===========================================
-- GRANTS
-- ===========================================
-- Ensure the pyri user has full access
GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public TO pyri;
GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public TO pyri;
