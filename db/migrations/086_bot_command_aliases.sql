-- =====================================================================
-- Extra words a chat bot command also answers to. Each command (a
-- built-in's default or a streamer's own version, and a custom command)
-- keeps its main trigger and may add up to five aliases, set by whoever
-- edits it; none are added by default. Same rules as a trigger: lower
-- case letters, digits and "_", up to 25 characters.
-- =====================================================================

ALTER TABLE bot_commands
    ADD COLUMN aliases text[] NOT NULL DEFAULT '{}'
        CHECK (cardinality(aliases) <= 5 AND (cardinality(aliases) = 0 OR array_to_string(aliases, ',') ~ '^[a-z0-9_]{1,25}(,[a-z0-9_]{1,25})*$'));

ALTER TABLE bot_custom_commands
    ADD COLUMN aliases text[] NOT NULL DEFAULT '{}'
        CHECK (cardinality(aliases) <= 5 AND (cardinality(aliases) = 0 OR array_to_string(aliases, ',') ~ '^[a-z0-9_]{1,25}(,[a-z0-9_]{1,25})*$'));
