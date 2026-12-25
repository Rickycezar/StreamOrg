-- Usage log for Administration → Usage: page views per person, area and day
-- (signed-in streamers and viewers only), and daily counters for things
-- without a session, such as the games asking for players' looks.

CREATE TABLE IF NOT EXISTS usage_days (
    day       date    NOT NULL,
    user_id   bigint  REFERENCES users(id) ON DELETE CASCADE,
    viewer_id bigint  REFERENCES viewers(id) ON DELETE CASCADE,
    area      text    NOT NULL,
    hits      integer NOT NULL DEFAULT 0,
    CHECK ((user_id IS NULL) <> (viewer_id IS NULL))
);

CREATE UNIQUE INDEX IF NOT EXISTS usage_days_key ON usage_days (day, (coalesce(user_id, 0)), (coalesce(viewer_id, 0)), area);
CREATE INDEX IF NOT EXISTS usage_days_user ON usage_days (user_id) WHERE user_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS usage_days_viewer ON usage_days (viewer_id) WHERE viewer_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS usage_counters (
    day   date    NOT NULL,
    kind  text    NOT NULL,
    ref   text    NOT NULL DEFAULT '',
    hits  integer NOT NULL DEFAULT 0,
    items integer NOT NULL DEFAULT 0,
    PRIMARY KEY (day, kind, ref)
);
