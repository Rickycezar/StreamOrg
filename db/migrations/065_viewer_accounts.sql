-- =====================================================================
-- Viewer accounts beyond Twitch, and Twitch sign-in for creators.
--
-- viewers: a name of their own (name; display_name keeps following
-- Twitch), an e-mail confirmed through a link (viewer_email_tokens, which
-- also count how many were sent, per viewer and per address; only a
-- confirmed e-mail belongs to one viewer), and
-- once it is confirmed a username and password to sign in without
-- Twitch. The first sign-in is always through Twitch.
--
-- users.twitch_signin: whether the creator may sign in with the Twitch
-- account they connected: NULL until they decide (their first Twitch
-- sign-in asks for the password once, then turns it on), true, or false
-- (turned off on purpose). A Twitch account belongs to one creator at most.
--
-- auth_attempts: the "viewer" scope throttles viewers' password sign-in.
-- =====================================================================

ALTER TABLE viewers
    ADD COLUMN name text CHECK (name IS NULL OR char_length(name) BETWEEN 1 AND 60),
    ADD COLUMN email citext CHECK (email IS NULL OR char_length(email) <= 254),
    ADD COLUMN email_verified_at timestamptz,
    ADD COLUMN username citext CHECK (username IS NULL OR username ~ '^[A-Za-z0-9_.-]{3,32}$'),
    ADD COLUMN password_hash text,
    ADD CONSTRAINT viewers_login_needs_email CHECK (username IS NULL OR email_verified_at IS NOT NULL);

CREATE UNIQUE INDEX viewers_email ON viewers (email) WHERE email_verified_at IS NOT NULL;
CREATE UNIQUE INDEX viewers_username ON viewers (username) WHERE username IS NOT NULL;

CREATE TABLE viewer_email_tokens (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    viewer_id   bigint NOT NULL REFERENCES viewers(id) ON DELETE CASCADE,
    token_hash  text NOT NULL UNIQUE,
    email       citext NOT NULL,
    ip          inet,
    expires_at  timestamptz NOT NULL,
    used_at     timestamptz,
    created_at  timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX viewer_email_tokens_viewer ON viewer_email_tokens (viewer_id);

ALTER TABLE users ADD COLUMN twitch_signin boolean;

CREATE UNIQUE INDEX twitch_connections_twitch_user ON twitch_connections (twitch_user_id);

ALTER TABLE auth_attempts DROP CONSTRAINT auth_attempts_scope_check;
ALTER TABLE auth_attempts ADD CONSTRAINT auth_attempts_scope_check
    CHECK (scope IN ('login', 'vault', 'password', 'reset', 'signup', 'viewer'));
