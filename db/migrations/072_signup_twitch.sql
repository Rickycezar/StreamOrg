-- =====================================================================
-- Streamer accounts created from "Sign in with Twitch".
--
-- users.signup_twitch_user_id   the Twitch account that asked for this
--                               new account (from a Twitch sign-in with no
--                               linked account). Once the e-mail is
--                               confirmed and the account works, signing
--                               in with that Twitch account signs into it,
--                               connects the channel and clears this.
-- =====================================================================

ALTER TABLE users ADD COLUMN signup_twitch_user_id text;

CREATE UNIQUE INDEX users_signup_twitch ON users (signup_twitch_user_id) WHERE signup_twitch_user_id IS NOT NULL;
