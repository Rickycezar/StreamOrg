-- =====================================================================
-- A viewer's own profile picture, uploaded or copied from Twitch and
-- stored like a streamer's (public/media/avatars). With no stored picture
-- the viewer's Twitch picture shows, unless they removed their picture
-- on purpose: avatar_updated_at set with no avatar_path.
-- =====================================================================

ALTER TABLE viewers
    ADD COLUMN avatar_path       text,
    ADD COLUMN avatar_updated_at timestamptz;
