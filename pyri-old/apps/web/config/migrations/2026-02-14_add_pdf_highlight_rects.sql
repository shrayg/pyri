-- Adds PDF highlight geometry storage for PDF.js overlays.
-- Idempotent-ish: run once.

ALTER TABLE highlights
  ADD COLUMN pdf_highlight_rects LONGTEXT NULL AFTER after_text;

