-- =====================================================================
-- Automatic shoutouts, set by each streamer on the bot's Shoutouts tab:
-- the channels on their list are shouted out the first time they chat
-- in each live (and, when asked, anyone who raids), with the streamer's
-- message, the shoutout overlay's card and, when asked, Twitch's own
-- /shoutout (the bot must be a moderator there). The log keeps who was
-- shouted out in which broadcast, so a restart never repeats one.
--
-- And the accounts the viewer statistics leave out (chat bots and the
-- like), kept by administrators; it starts with the list the code had.
-- =====================================================================

CREATE TABLE bot_auto_shoutouts (
    user_id         bigint PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    is_enabled      boolean NOT NULL DEFAULT false,
    logins          text[]  NOT NULL DEFAULT '{}' CHECK (cardinality(logins) <= 200),
    on_raid         boolean NOT NULL DEFAULT false,
    twitch_shoutout boolean NOT NULL DEFAULT false,
    message         text    NOT NULL CHECK (char_length(message) BETWEEN 1 AND 300),
    updated_at      timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE bot_auto_shoutout_log (
    user_id      bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    broadcast_id text   NOT NULL,
    login        text   NOT NULL,
    at           timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (user_id, broadcast_id, login)
);

CREATE TABLE stats_ignored_accounts (
    login      text PRIMARY KEY CHECK (login ~ '^[a-z0-9_]{1,25}$'),
    note       text CHECK (note IS NULL OR char_length(note) <= 200),
    created_by bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now()
);

INSERT INTO stats_ignored_accounts (login) VALUES
    ('streamorg'), ('streamelements'), ('nightbot'), ('streamlabs'), ('pokemoncommunitygame'), ('moobot'), ('wizebot'),
    ('fossabot'), ('sery_bot'), ('soundalerts'), ('kofistreambot'), ('botrixoficial'), ('creatisbot'), ('botnobbie01');
