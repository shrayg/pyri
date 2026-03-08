"""
DSPy Modules for Journey 2

Contains the core LLM modules:
- ResponseModule: Generate Pyri dialogue responses
- ChapterPreReadModule: Extract concepts from chapters
- TargetDeltaModule: Construct personalized learning targets
- SummaryModule: Generate session summaries

@see PYR-19 through PYR-22
"""

from .response_module import ResponseModule
from .chapter_preread_module import ChapterPreReadModule
from .target_delta_module import TargetDeltaModule
from .summary_module import SummaryModule
from .objective_inference_module import ObjectiveInferenceModule
from .lattice_service import LatticeService

__all__ = [
    "ResponseModule",
    "ChapterPreReadModule",
    "TargetDeltaModule",
    "SummaryModule",
    "ObjectiveInferenceModule",
    "LatticeService",
]
