-- =====================================================================
-- Follower lists read on demand by an administrator, for the statistics
-- that tell followers from viewers who do not follow (Administration →
-- Channels → one channel → Followers and viewers). Kept apart from the
-- daily look of the Unfollows feature (channel_followers), so reading a
-- list here never hides or invents an unfollow there.
--
-- stats_follower_lists: one per channel. A load reads the list a few
--   pages at a time (cursor) from started_at; once complete, finished_at
--   and ready_at are set and whoever was not seen again is dropped. The
--   last complete list (ready_at, ready_count) stays in use while a new
--   load runs or after one fails.
-- stats_followers: the followers read (seen_at: when last read), until
--   a later complete load no longer finds them or the channel's account
--   is deleted.
-- =====================================================================

CREATE TABLE stats_follower_lists (
    user_id     bigint      PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
    started_at  timestamptz NOT NULL DEFAULT clock_timestamp(),
    finished_at timestamptz,
    total       integer,
    loaded      integer     NOT NULL DEFAULT 0,
    cursor      text,
    last_error  text,
    ready_at    timestamptz,
    ready_count integer,
    loaded_by   bigint      REFERENCES users (id) ON DELETE SET NULL
);

CREATE TABLE stats_followers (
    user_id     bigint      NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    follower_id text        NOT NULL,
    login       text        NOT NULL,
    followed_at timestamptz,
    seen_at     timestamptz NOT NULL DEFAULT clock_timestamp(),
    PRIMARY KEY (user_id, follower_id)
);
