-- =====================================================================
-- A giveaway's keyword only has to be unique among the streamer's active
-- giveaways (planned, open, closed). Finished and canceled giveaways are
-- archived and free their keyword for a new giveaway; one that comes back
-- from canceled must still find its keyword free (the site checks first).
-- =====================================================================

DROP INDEX giveaways_user_keyword;

CREATE UNIQUE INDEX giveaways_user_keyword ON giveaways (user_id, keyword)
    WHERE keyword IS NOT NULL AND status NOT IN ('finished', 'cancelled');
