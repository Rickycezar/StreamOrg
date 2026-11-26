-- =====================================================================
-- The events overlay and the viewer count overlay.
--
-- overlay_signals.kind 'event': something that happened in the channel
--                  that only StreamOrg's chat bot sees (a follow), sent to
--                  the channel's events overlays as a signal (kept an hour,
--                  like the others). Everything that comes through chat
--                  (cheers, subs, gifts, raids) the overlay reads itself.
-- twitch_viewer_counts   a channel's live viewer count, asked of Twitch
--                  at most once a minute whatever the number of overlays
--                  showing it (viewers null: not live).
-- =====================================================================

ALTER TABLE overlay_signals DROP CONSTRAINT IF EXISTS overlay_signals_kind_check;
ALTER TABLE overlay_signals ADD CONSTRAINT overlay_signals_kind_check CHECK (kind IN ('test', 'settings', 'reload', 'stop', 'event'));

CREATE TABLE twitch_viewer_counts (
    twitch_user_id text        PRIMARY KEY CHECK (twitch_user_id ~ '^[0-9]{1,20}$'),
    viewers        integer,
    fetched_at     timestamptz NOT NULL DEFAULT now()
);
