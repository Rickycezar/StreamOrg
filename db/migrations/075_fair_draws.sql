-- =====================================================================
-- Fairer draws.
--
-- game_preferences.exclude_winners is now on by default, and on for every
-- creator: who already won a giveaway stays out of its later draws unless
-- the creator turns it off (no battle draw had been recorded yet, so no
-- creator had relied on the old default).
--
-- giveaway_game_draws.result_hash: a fingerprint of a game's result, so
-- the same result (a second "confirm" while the first was still saving)
-- is never recorded twice for a giveaway.
--
-- giveaway_winners.entrants: how many people were in the draw that picked
-- the winner (StreamOrg's own draw, or the game's players), so draws can
-- be checked for fairness later; entries themselves are deleted when a
-- giveaway finishes.
-- =====================================================================

ALTER TABLE game_preferences ALTER COLUMN exclude_winners SET DEFAULT true;
UPDATE game_preferences SET exclude_winners = true;

ALTER TABLE giveaway_game_draws ADD COLUMN result_hash text;
CREATE UNIQUE INDEX giveaway_game_draws_result ON giveaway_game_draws (giveaway_id, result_hash) WHERE result_hash IS NOT NULL;

ALTER TABLE giveaway_winners ADD COLUMN entrants integer CHECK (entrants IS NULL OR entrants >= 0);
