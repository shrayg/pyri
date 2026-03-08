"""
Backfill embeddings for existing lattice nodes.

Run from apps/ai directory:
    python -m scripts.backfill_lattice_embeddings

Connects to Neo4j and generates OpenAI embeddings for all user_lattice
nodes that don't have an embedding property yet.
"""

import asyncio
import logging
import os
import sys

from openai import AsyncOpenAI

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
logger = logging.getLogger(__name__)

# Neo4j connection defaults
NEO4J_URI = os.getenv("NEO4J_URI", "bolt://localhost:7689")
NEO4J_USER = os.getenv("NEO4J_USER", "neo4j")
NEO4J_PASSWORD = os.getenv("NEO4J_PASSWORD", "password")

# OpenAI
OPENAI_API_KEY = os.getenv("OPENAI_API_KEY")
EMBEDDING_MODEL = "text-embedding-3-small"
BATCH_SIZE = 20  # OpenAI supports batched embeddings


async def get_nodes_without_embeddings(driver) -> list:
    """Find all user_lattice nodes missing embedding property."""
    query = """
        MATCH (n:user_lattice)
        WHERE n.embedding IS NULL
        RETURN n.uuid as uuid,
               n.display_name as display_name,
               n.canonical_name as canonical_name,
               COALESCE(n.description, '') as description
    """
    async with driver.session() as session:
        result = await session.run(query)
        return await result.data()


async def generate_embeddings(client: AsyncOpenAI, texts: list[str]) -> list[list[float]]:
    """Generate embeddings for a batch of texts."""
    response = await client.embeddings.create(
        model=EMBEDDING_MODEL,
        input=texts
    )
    return [item.embedding for item in response.data]


async def write_embedding(driver, uuid: str, embedding: list[float]):
    """Write embedding back to a node."""
    query = """
        MATCH (n:user_lattice {uuid: $uuid})
        SET n.embedding = $embedding
    """
    async with driver.session() as session:
        await session.run(query, parameters={"uuid": uuid, "embedding": embedding})


async def main():
    if not OPENAI_API_KEY:
        logger.error("OPENAI_API_KEY environment variable not set")
        sys.exit(1)

    from neo4j import AsyncGraphDatabase

    driver = AsyncGraphDatabase.driver(
        NEO4J_URI,
        auth=(NEO4J_USER, NEO4J_PASSWORD)
    )

    try:
        # Test connection
        async with driver.session() as session:
            result = await session.run("RETURN 1 as n")
            await result.single()
        logger.info(f"Connected to Neo4j at {NEO4J_URI}")

        # Find nodes without embeddings
        nodes = await get_nodes_without_embeddings(driver)
        logger.info(f"Found {len(nodes)} nodes without embeddings")

        if not nodes:
            logger.info("Nothing to backfill")
            return

        client = AsyncOpenAI(api_key=OPENAI_API_KEY)

        # Process in batches
        success_count = 0
        error_count = 0

        for i in range(0, len(nodes), BATCH_SIZE):
            batch = nodes[i:i + BATCH_SIZE]

            # Build text for each node
            texts = []
            for node in batch:
                name = node.get("display_name") or node.get("canonical_name", "")
                desc = node.get("description", "")
                texts.append(f"{name} {desc}".strip())

            try:
                embeddings = await generate_embeddings(client, texts)

                # Write each embedding
                for node, embedding in zip(batch, embeddings):
                    await write_embedding(driver, node["uuid"], embedding)
                    success_count += 1

                logger.info(f"Batch {i // BATCH_SIZE + 1}: wrote {len(batch)} embeddings")
            except Exception as e:
                logger.error(f"Batch {i // BATCH_SIZE + 1} failed: {e}")
                error_count += len(batch)

        logger.info(f"Backfill complete: {success_count} success, {error_count} errors")

    finally:
        await driver.close()


if __name__ == "__main__":
    asyncio.run(main())
