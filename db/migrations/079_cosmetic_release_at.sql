-- =====================================================================
-- Looks given ahead of time: a grant can carry the moment it is
-- released. Until then nobody sees it as owned (pickers, games,
-- profiles); from then on it simply is, with nothing to run at that
-- moment. Empty means owned from the start, as before.
-- =====================================================================

ALTER TABLE cosmetic_grants ADD COLUMN available_at timestamptz;
