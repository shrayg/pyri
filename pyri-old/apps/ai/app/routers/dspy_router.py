"""
DSPy Router: Additional DSPy endpoints.

Holds new DSPy endpoints that are being migrated from legacy services.
"""

import time
from fastapi import APIRouter, HTTPException

from ..schemas import ObjectiveInferenceRequest, ObjectiveInferenceResponse
from ..modules.objective_inference_module import get_objective_inference_module


router = APIRouter()


@router.post("/dspy/objective-inference", response_model=ObjectiveInferenceResponse)
async def objective_inference(request: ObjectiveInferenceRequest):
    """
    Generate a personalized reading objective for a user.

    Migrated from legacy pyri-chat objective generation.
    """
    try:
        start_time = time.time()
        module = get_objective_inference_module()
        result = await module.generate(request)
        inference_time_ms = (time.time() - start_time) * 1000.0

        return ObjectiveInferenceResponse(
            objective=result["objective"],
            model_used=result["model_used"],
            inference_time_ms=inference_time_ms,
        )
    except RuntimeError as e:
        # LLM configuration errors (missing API key, empty response)
        print(f"[Error] Objective inference LLM failure: {e}")
        raise HTTPException(
            status_code=503,
            detail=str(e),
        )
    except Exception as e:
        print(f"[Error] Objective inference failed: {e}")
        raise HTTPException(
            status_code=500,
            detail=f"Objective inference failed: {str(e)}",
        )
