-- =====================================================================
-- !clip, made as whoever typed it. A viewer allows StreamOrg once, on
-- their clips page, to create clips on their Twitch account (clips:edit):
-- the tokens are kept here, encrypted with APP_KEY like the streamers',
-- and dropped when they take it back or Twitch stops accepting them. A
-- streamer clips with their own channel connection (clips:edit is now
-- one of its permissions; older connections are asked to reconnect).
--
-- The bot creates the clip with that token, waits for Twitch to finish
-- it, and posts its link itself; every attempt is logged (viewer_clips),
-- the ones that worked with the clip. !clip works in every channel the
-- bot is in; a streamer may turn it off (Chat bot → Commands) or keep
-- some viewers from using it (bot_clip_blocked).
-- =====================================================================

CREATE TABLE viewer_twitch_tokens (
    viewer_id     bigint PRIMARY KEY REFERENCES viewers(id) ON DELETE CASCADE,
    access_token  text NOT NULL,
    refresh_token text NOT NULL,
    expires_at    timestamptz NOT NULL,
    scopes        text NOT NULL DEFAULT '',
    granted_at    timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE viewer_clips (
    id             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id        bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    twitch_user_id text   NOT NULL,
    twitch_login   text   NOT NULL,
    outcome        text   NOT NULL CHECK (outcome IN ('made', 'offline', 'permission', 'blocked', 'busy', 'failed', 'denied')),
    clip_id        text,
    created_at     timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX viewer_clips_by_viewer ON viewer_clips (twitch_user_id, created_at DESC);
CREATE INDEX viewer_clips_by_channel ON viewer_clips (user_id, created_at DESC);

CREATE TABLE bot_clip_blocked (
    user_id    bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    login      text   NOT NULL CHECK (login ~ '^[a-z0-9_]{1,25}$'),
    created_at timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (user_id, login)
);

INSERT INTO bot_commands (code, locale, trigger, response, is_enabled, permission, cooldown_seconds, messages) VALUES
    ('clip', 'en', 'clip', '🎬 Clip by @{user}: {link}', true, 'everyone', 30,
     '{"making": "🎬 @{user} is clipping…", "permission": "@{user} to clip as yourself, allow StreamOrg once on your clips page: {link}", "offline": "@{user} clips can only be made while the channel is live.", "blocked": "@{user} Twitch did not let you clip here: the channel may limit who can clip, or clips are off.", "denied": "", "busy": "@{user} Twitch is holding clips back for a moment: try again in a minute.", "failed": "@{user} the clip did not come out this time: try again."}'),
    ('clip', 'pt-BR', 'clip', '🎬 Clipe de @{user}: {link}', true, 'everyone', 30,
     '{"making": "🎬 @{user} está clipando…", "permission": "@{user} para clipar como você, autorize o StreamOrg uma vez na sua página de clipes: {link}", "offline": "@{user} só dá para clipar enquanto o canal está ao vivo.", "blocked": "@{user} a Twitch não deixou você clipar aqui: o canal pode limitar quem clipa, ou os clipes estão desligados.", "denied": "", "busy": "@{user} a Twitch está segurando os clipes por um instante: tente de novo em um minuto.", "failed": "@{user} o clipe não saiu desta vez: tente de novo."}');
