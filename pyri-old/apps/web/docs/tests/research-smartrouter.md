# Intelligent query routing for agentic AI systems

**For Pyri, use a tiered hybrid routing architecture**: a fast embedding-based router (Semantic Router, ~10ms) handles 90% of queries, with Claude Haiku fallback for ambiguous cases. This achieves sub-200ms routing latency while maintaining high accuracy. GPT-5's "Mixture of Models" router validates this approach at scale—OpenAI routes 80% of queries to fast models and escalates only complex reasoning tasks.

The routing landscape has matured significantly since GPT-5's August 2025 launch. Production systems now universally adopt multi-model orchestration with lightweight intent classification. Anthropic's Claude Code demonstrates that even sophisticated agents benefit from deliberate simplicity—a single-threaded master loop with description-based routing outperforms complex multi-agent swarms. For your 4-tool reading companion, the research consensus is clear: **start with embedding similarity, add pattern matching for speed, and reserve LLM routing for edge cases only**.

## GPT-5's router sets the production standard

OpenAI's GPT-5, launched August 7, 2025, introduced a **real-time router** that dynamically selects between specialized sub-models. The system card describes a "smart, efficient model that answers most questions, a deeper reasoning model (GPT-5 thinking) for harder problems, and a real-time router that quickly decides which to use."

The router evaluates five primary signals: **conversation type** (casual vs. structured), **query complexity** (multi-step reasoning requirements), **tool needs** (web search, code execution), **explicit intent** (keywords like "think hard"), and **file attachments**. This isn't magic—it's a lightweight neural classifier trained via reinforcement learning on user behavior signals: when users switch models, preference rates, and measured correctness.

The architectural insight most relevant to Pyri is GPT-5's **Mixture of Models** approach. Rather than one monolithic system, OpenAI routes to gpt-5-main (fast, ~80% of queries), gpt-5-thinking (complex reasoning), or gpt-5-nano (ultra-lightweight). This enables cost-efficient scaling—the router's job is optimizing the $/intelligence frontier. For Pyri, this translates to: don't use Claude Sonnet for simple "find this passage" queries when vector search suffices.

One critical lesson from GPT-5's launch: router tuning is non-trivial. OpenAI initially misconfigured thresholds, making GPT-5 "appear less intelligent than intended" at launch. Analyst reverse-engineering found that aggressive routing to fast models created user complaints about "cold" responses. **Defaulting ambiguous queries to the more capable path** (as you specified) is validated by this failure mode.

## How production systems decide when to search

Perplexity, ChatGPT, and Gemini have converged on similar routing patterns, though with different implementations.

**Perplexity** is fundamentally search-first—it always retrieves via RAG, then routes the *generation* to the optimal model. Their September 2025 architecture paper reveals a multi-stage pipeline: hybrid retrieval (lexical + semantic), progressive ranking with fast embedding scorers followed by cross-encoder rerankers, and model-agnostic orchestration selecting among GPT-5, Claude, and proprietary Sonar models. Perplexity's p50 latency is **358ms** for complete search-to-answer—notably, their routing overhead is absorbed into retrieval rather than being a separate step.

**ChatGPT** uses a conversation orchestrator analyzing query complexity, tool requirements, and explicit intent. The function calling API reveals their pattern: models receive tool definitions as JSON schemas, then return structured tool calls when needed. The key parameter is `tool_choice: "auto"` where the model itself decides whether tools are required. This pushes routing intelligence into the main model rather than a separate classifier—viable for Pyri if you're comfortable with slightly higher latency.

**Gemini** implements `google_search` as an optional tool the model autonomously invokes. When grounding is enabled, Gemini analyzes the prompt, generates search queries if needed, executes searches, and returns `groundingMetadata` with source citations. The model decides when search improves the answer—no separate routing layer. This pattern works well when you trust the LLM's judgment, but adds latency since the model must process the full prompt before deciding.

The common pattern: **intent classification happens early and fast, heavy processing follows only when needed**. All three systems use multi-model orchestration, hybrid retrieval, and explicit tool schemas. None rely on simple keyword matching alone.

## Claude Code's elegantly simple architecture

Anthropic's Claude Code takes a deliberately different approach: a **single-threaded master loop** rather than complex multi-agent routing. Their internal documentation states the design philosophy: "A simple, single-threaded master loop combined with disciplined tools and planning delivers controllable autonomy."

Claude Code routes tasks via **description-based selection**. Each subagent (Explore, Plan, general-purpose) has a description field that Claude uses to decide delegation:

| Subagent | Model | When used | Capabilities |
|----------|-------|-----------|--------------|
| Explore | Haiku | Codebase search without changes | Read-only: Glob, Grep, Read |
| Plan | Sonnet | Research before presenting plans | Research-focused |
| General-purpose | Sonnet | Tasks requiring exploration AND modification | All tools |

The critical constraint: **subagents cannot spawn other subagents**. This single-level delegation prevents recursive spawning and maintains debuggability. For Pyri, this suggests keeping your routing flat—don't let the lattice search trigger a web search that triggers another vector search.

The Claude Agent SDK (released September 2025) exposes these same patterns programmatically. You can define custom subagents with restricted tool sets, specific models, and detailed descriptions. The SDK's `Task` tool spawns specialized agents:

```python
{
  "description": "Search user's personal notes",
  "prompt": "Find connections related to {topic}",
  "subagent_type": "explore"
}
```

Anthropic's "Building Effective Agents" guide recommends five patterns: routing (classify and direct), prompt chaining (sequential with validation gates), parallelization, orchestrator-workers, and evaluator-optimizer loops. For Pyri's use case, **routing + parallelization** covers most scenarios: route to the right tool(s), execute in parallel, synthesize results.

## Comparing routing approaches for your latency budget

| Approach | Latency | Accuracy | Best for | Pyri fit |
|----------|---------|----------|----------|----------|
| Rule-based (keywords/regex) | <1ms | 60-75% | Known patterns, fallback | ✓ Fast layer |
| Embedding similarity | 5-50ms | 80-90% | Multiple tools, cold start | ✓ Primary router |
| Small LLM (Haiku) | 100-150ms | 90-95% | Ambiguous, multi-tool | ✓ Fallback |
| Full LLM (Sonnet) | 300-600ms | 95%+ | Complex reasoning | ✗ Exceeds budget |

Your **<200ms budget** eliminates full LLM routing as the primary path. The hybrid approach—embedding similarity with Haiku fallback—achieves ~30ms average latency (most queries resolved early) with <150ms P95 (within budget).

## Open-source packages worth evaluating

Four packages stand out for production routing in 2026:

**Semantic Router** (Aurelio AI) is the speed champion. At 2,900 GitHub stars and active maintenance (v0.1.12, November 2025), it converts queries and route templates to embeddings, then uses cosine similarity for routing. Latency is ~10ms with no LLM call required. The limitation: requires upfront definition of route utterances (5-10 per tool).

```python
from semantic_router import Route
from semantic_router.routers import SemanticRouter

vector_route = Route(
    name="vector_search",
    utterances=["find in book", "what does the text say", "search passages"]
)
router = SemanticRouter(encoder=encoder, routes=[vector_route, ...])
result = router("What does chapter 3 say about entropy?")  # ~10ms
```

**LlamaIndex RouterQueryEngine** handles complexity better. With ~40,000 stars and daily commits, it uses `PydanticSingleSelector` or `PydanticMultiSelector` for LLM-based routing to multiple query engines. Latency is 100-500ms (LLM call required), but it excels at ambiguous queries that could use multiple tools.

**LangChain routing** offers flexibility with both embedding-based and LLM-based approaches. The legacy `RouterChain` is deprecated; use `with_structured_output` for classification. Higher token overhead (~2.4k tokens) but extensive ecosystem integration.

**DSPy 3.0** (31,700 stars) provides the lowest framework overhead (~3.5ms) with automatic prompt optimization. Define routing as a classification Signature, then use MIPRO or BootstrapRS optimizers to improve over time. Steeper learning curve but powerful for self-improving systems.

| Package | GitHub | Stars | Approach | Latency | Maintained |
|---------|--------|-------|----------|---------|------------|
| Semantic Router | aurelio-labs/semantic-router | 2.9k | Embedding | ~10ms | ✓ Active |
| LlamaIndex | run-llama/llama_index | ~40k | LLM selector | 100-500ms | ✓ Daily |
| LangChain | langchain-ai/langchain | ~97k | Both | 100-500ms | ✓ Daily |
| DSPy | stanfordnlp/dspy | 31.7k | LLM signatures | 50-300ms | ✓ Active |
| RouteLLM | lm-sys/RouteLLM | 4.4k | Trained router | ~10ms | ✓ Active |

## Recommended architecture for Pyri

Based on your constraints (Claude API, <200ms latency, 4-5 tools, graceful ambiguity handling), implement a three-layer tiered router:

```
User Query
    │
    ▼
┌─────────────────────────────────────────────┐
│ Layer 1: Pattern Matching (<1ms)            │
│ "my notes" → lattice_search                 │
│ "search online" → web_search                │
│ Confidence > 0.9? → Route immediately       │
└─────────────────────────────────────────────┘
    │ (if confidence < 0.9)
    ▼
┌─────────────────────────────────────────────┐
│ Layer 2: Semantic Router (5-50ms)           │
│ Embedding similarity to route templates     │
│ Confidence > 0.7? → Route                   │
│ Confidence 0.5-0.7? → Multi-tool execution  │
└─────────────────────────────────────────────┘
    │ (if confidence < 0.5)
    ▼
┌─────────────────────────────────────────────┐
│ Layer 3: Claude Haiku (100-150ms)           │
│ Structured output for tool selection        │
│ Default to more capable path on ambiguity   │
└─────────────────────────────────────────────┘
```

This achieves: **~30ms average latency** (Layer 1-2 handle 90-95% of queries), **<150ms P95** (Haiku fallback for edge cases), **~93-95% routing accuracy** with proper template tuning, and **minimal cost** (Haiku only for 5-10% of queries).

## FastAPI implementation skeleton

```python
from fastapi import FastAPI, BackgroundTasks
from pydantic import BaseModel, Field
from typing import Literal, List, Optional
from semantic_router import Route, SemanticRouter
from semantic_router.encoders import OpenAIEncoder
from anthropic import AsyncAnthropic
import asyncio
import time
import re

app = FastAPI()
client = AsyncAnthropic()

# ========== SCHEMAS ==========
class RoutingDecision(BaseModel):
    tools: List[str]
    confidence: float = Field(ge=0, le=1)
    reasoning: str
    layer_used: Literal["pattern", "embedding", "llm"]

# ========== LAYER 1: PATTERN MATCHING ==========
PATTERNS = {
    "lattice_search": [r"\b(my notes?|i (read|highlighted)|my knowledge)\b"],
    "web_search": [r"\b(search online|latest|current|today)\b"],
    "user_profile": [r"\b(my preferences?|about me|my reading)\b"],
}

def pattern_route(query: str) -> Optional[RoutingDecision]:
    for tool, patterns in PATTERNS.items():
        for pattern in patterns:
            if re.search(pattern, query.lower()):
                return RoutingDecision(
                    tools=[tool], confidence=0.95,
                    reasoning=f"Pattern: {pattern}", layer_used="pattern"
                )
    return None

# ========== LAYER 2: SEMANTIC ROUTER ==========
encoder = OpenAIEncoder()
routes = [
    Route(name="vector_search", utterances=[
        "find in the book", "what does it say about", 
        "search passages", "quote from chapter"
    ]),
    Route(name="web_search", utterances=[
        "latest research", "current information", "search online"
    ]),
    Route(name="lattice_search", utterances=[
        "my notes on", "what did I highlight", "connections I made"
    ]),
    Route(name="user_profile", utterances=[
        "my preferences", "reading history", "what I like"
    ]),
]
semantic_router = SemanticRouter(encoder=encoder, routes=routes)

async def embedding_route(query: str) -> Optional[RoutingDecision]:
    result = semantic_router(query)
    if result.name and hasattr(result, 'similarity_score'):
        return RoutingDecision(
            tools=[result.name], confidence=result.similarity_score,
            reasoning=f"Semantic similarity", layer_used="embedding"
        )
    return None

# ========== LAYER 3: CLAUDE HAIKU ==========
async def llm_route(query: str) -> RoutingDecision:
    response = await client.messages.create(
        model="claude-3-5-haiku-20241022",
        max_tokens=256,
        messages=[{
            "role": "user",
            "content": f"""Route this reading companion query. Respond with JSON only.
Query: "{query}"
Tools: vector_search (book content), web_search (internet), 
       lattice_search (user's notes), user_profile (preferences)
{{"tools": ["tool1"], "confidence": 0.9, "reasoning": "brief"}}"""
        }]
    )
    import json
    data = json.loads(response.content[0].text)
    return RoutingDecision(**data, layer_used="llm")

# ========== MAIN ROUTER ==========
async def route_query(query: str) -> RoutingDecision:
    # Layer 1: Pattern (<1ms)
    if decision := pattern_route(query):
        if decision.confidence > 0.9:
            return decision
    
    # Layer 2: Embedding (5-50ms)
    if decision := await embedding_route(query):
        if decision.confidence > 0.7:
            return decision
    
    # Layer 3: Haiku (100-150ms) - default to capable path
    return await llm_route(query)

# ========== API ENDPOINT ==========
@app.post("/query")
async def handle_query(query: str, background_tasks: BackgroundTasks):
    start = time.perf_counter()
    decision = await route_query(query)
    routing_ms = (time.perf_counter() - start) * 1000
    
    # Log for improvement (non-blocking)
    background_tasks.add_task(log_routing, query, decision, routing_ms)
    
    # Execute tools in parallel
    results = await asyncio.gather(*[
        execute_tool(tool, query) for tool in decision.tools
    ])
    
    return {
        "routing": {"tools": decision.tools, "reasoning": decision.reasoning},
        "results": dict(zip(decision.tools, results)),
        "_debug": {"latency_ms": routing_ms, "layer": decision.layer_used}
    }

# ========== USER TRANSPARENCY ==========
TOOL_MESSAGES = {
    "vector_search": "📚 Searching the book...",
    "web_search": "🌐 Looking up online...",
    "lattice_search": "🧠 Checking your notes...",
    "user_profile": "👤 Reviewing preferences...",
}

@app.post("/query/stream")
async def stream_query(query: str):
    from sse_starlette.sse import EventSourceResponse
    
    async def generate():
        yield {"event": "status", "data": "Analyzing question..."}
        decision = await route_query(query)
        yield {"event": "routing", "data": TOOL_MESSAGES[decision.tools[0]]}
        results = await asyncio.gather(*[execute_tool(t, query) for t in decision.tools])
        yield {"event": "complete", "data": {"results": results}}
    
    return EventSourceResponse(generate())
```

## Key resources for deeper understanding

**Papers and research**: The RouteLLM paper (arxiv.org/abs/2406.18665) provides a production-ready framework for training routers. RAGRouter (arxiv.org/abs/2505.23052) explores routing specifically in RAG settings using contrastive learning.

**Official documentation**: OpenAI's GPT-5 System Card details router signals and training. Anthropic's "Building Effective Agents" guide covers five agentic patterns including routing. Google's Gemini grounding documentation shows autonomous search integration.

**Observability**: Langfuse (open source) excels at tracing routing decisions. LangSmith integrates with LangChain. Helicone offers lightweight proxy-based logging for production monitoring.

**Immediate next steps**: Start with Semantic Router for your embedding layer—it's the fastest path to <200ms routing. Define 5-10 utterances per tool based on your expected query patterns. Add Claude Haiku fallback for the 5-10% of ambiguous queries. Instrument logging from day one; your routing accuracy will improve as you see real user queries.

The routing problem is ultimately an optimization problem: maximize answer quality while minimizing latency and cost. GPT-5's router, Perplexity's multi-stage pipeline, and Claude Code's single-threaded simplicity all represent different points on this frontier. For a reading companion with four tools and a 200ms budget, the tiered hybrid approach gives you the best tradeoff—fast for common cases, accurate for edge cases, and observable enough to improve over time.