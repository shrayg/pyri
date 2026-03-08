"""
Dependencies for Lattice API endpoints.

Simplified dependencies for the consolidated AI service.
"""

from fastapi import Depends, Request, Path, HTTPException
from neo4j import AsyncDriver
from typing import Annotated

from app.core.lattice_database import LatticeDatabase
from app.core.logging_config import get_logger

logger = get_logger(__name__)


async def get_neo4j_driver(request: Request) -> AsyncDriver:
    """Get the Neo4j driver from app.state, with auto-reconnect."""
    driver = getattr(request.app.state, 'neo4j_driver', None)

    # If driver is None, attempt reconnect
    if driver is None:
        from app.main import reconnect_neo4j
        logger.warning("Neo4j driver is None, attempting reconnect...")
        if await reconnect_neo4j(request.app):
            return request.app.state.neo4j_driver
        raise HTTPException(
            status_code=503,
            detail="Neo4j driver not initialized"
        )

    # Verify the driver is still alive
    try:
        async with driver.session() as session:
            await session.run("RETURN 1")
    except Exception as e:
        logger.warning(f"Neo4j connection stale ({e}), attempting reconnect...")
        from app.main import reconnect_neo4j
        if await reconnect_neo4j(request.app):
            return request.app.state.neo4j_driver
        raise HTTPException(
            status_code=503,
            detail="Neo4j connection lost and reconnection failed"
        )

    return driver


async def get_lattice_db(
    driver: AsyncDriver = Depends(get_neo4j_driver)
) -> LatticeDatabase:
    """Get LatticeDatabase instance."""
    return LatticeDatabase(driver)


async def validate_user_id(
    user_id: str = Path(..., description="The unique identifier for the user")
) -> str:
    """
    Validate user_id format.

    For now, just ensure it's not empty. The full user validation
    will be handled by the PHP layer which authenticates requests.
    """
    if not user_id or not user_id.strip():
        raise HTTPException(
            status_code=400,
            detail="user_id cannot be empty"
        )
    return user_id.strip()


# Type aliases for cleaner endpoint signatures
Neo4jDriverDep = Annotated[AsyncDriver, Depends(get_neo4j_driver)]
LatticeDbDep = Annotated[LatticeDatabase, Depends(get_lattice_db)]
UserIdDep = Annotated[str, Depends(validate_user_id)]
