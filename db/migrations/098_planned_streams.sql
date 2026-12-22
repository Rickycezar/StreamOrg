-- =====================================================================
-- Planned streams: a span of time a creator plans to be live, which
-- groups the contents that start inside it. Several can share a day and
-- one can run over several days, but two never overlap (checked by the
-- app). A stream can have its own title (a template when it uses
-- counters, as content titles do), Twitch category, tags and fixed
-- message: what the channel shows when no content is on stage.
--
-- Contents keep their own times: a content belongs to the stream whose
-- span holds its start, and every dated content that is not cancelled has
-- one. Where a content lands outside every stream, one is made for it
-- (auto: made by the app, untitled, deleted once no content is left in it;
-- fitted: its span follows its contents). Saving its form makes it the
-- creator's own; resizing it on the calendar stops the fitting. Contents
-- that existed before this migration are grouped as the calendar drew
-- them until now: runs broken by a planned stream or a pause of 3 hours.
--
-- streamorg_settle_lives keeps this true after every change to contents
-- or streams (triggers): it places contents left outside every stream,
-- grows streams to hold their contents without running into the next
-- one, refits the fitted ones and drops the empty automatic ones. The app
-- pauses it (setting streamorg.settle = off for its transaction) while it
-- moves several things at once, then calls it itself. Two streams of a
-- creator never overlap: the exclusion constraint checks it at commit.
--
-- notification_text is the stream's go-live notification text (Twitch
-- allows 140 characters). Twitch has no API for it yet, so nothing sets
-- or sends it for now; it waits here for when one comes.
--
-- Title counters count per content, per day or now per stream (per):
-- per stream, every content of a stream shares a number and the next
-- stream using the counter gets the next one. The automatic streams
-- count too. A stream's own title can use counters as well.
--
-- A finished (done) content is history: when it is marked done, its title
-- keeps the numbers it went out with, it stops counting, and each counter
-- it used moves its value up to the number it had, noting the day or
-- stream that number belongs to (user_counters.last_unit) so the rest of
-- that day or stream keeps the same number. The planned stream it was in
-- keeps its title from then on too (its template is dropped). Contents
-- already done when this runs are frozen the same way, oldest first.
-- Titles are worked out again whenever anything that groups contents
-- changes: a content's time, length, status or template (with or without
-- a template), a stream, the user's default length or time zone.
-- =====================================================================

CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE planned_streams (
    id             bigserial   PRIMARY KEY,
    user_id        bigint      NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    starts_at      timestamptz NOT NULL,
    ends_at        timestamptz NOT NULL,
    title          text        CHECK (title IS NULL OR char_length(title) BETWEEN 1 AND 140),
    title_template text,
    category_id    text,
    category_name  text,
    tags           text[]      NOT NULL DEFAULT '{}',
    pin_message    text        CHECK (pin_message IS NULL OR char_length(pin_message) BETWEEN 1 AND 500),
    notification_text text     CHECK (notification_text IS NULL OR char_length(notification_text) BETWEEN 1 AND 140),
    auto           boolean     NOT NULL DEFAULT false,
    fitted         boolean     NOT NULL DEFAULT false,
    created_at     timestamptz NOT NULL DEFAULT now(),
    updated_at     timestamptz NOT NULL DEFAULT now(),
    CHECK (ends_at > starts_at AND ends_at <= starts_at + interval '14 days'),
    CHECK (cardinality(tags) <= 10),
    CONSTRAINT planned_streams_no_overlap EXCLUDE USING gist (user_id WITH =, tstzrange(starts_at, ends_at) WITH &&)
        DEFERRABLE INITIALLY DEFERRED
);

CREATE INDEX planned_streams_user_start ON planned_streams (user_id, starts_at);

CREATE TRIGGER planned_streams_touch BEFORE UPDATE ON planned_streams
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();

ALTER TABLE user_counters ADD COLUMN IF NOT EXISTS last_unit text;

ALTER TABLE user_counters ADD COLUMN IF NOT EXISTS per text NOT NULL DEFAULT 'content'
    CHECK (per IN ('content', 'day', 'stream'));

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_name = 'user_counters' AND column_name = 'per_day') THEN
        UPDATE user_counters SET per = 'day' WHERE per_day;
        ALTER TABLE user_counters DROP COLUMN per_day;
    END IF;
END;
$$;

CREATE OR REPLACE FUNCTION streamorg_stream_units(p_user bigint, zone text)
RETURNS TABLE (kind text, item_id bigint, unit text, unit_start timestamptz, day date, at timestamptz, template text)
LANGUAGE sql STABLE AS $$
    SELECT 'content', o.id, 'p' || ps.id, ps.starts_at, (o.scheduled_start AT TIME ZONE zone)::date, o.scheduled_start,
           CASE WHEN o.status = 'done' THEN NULL ELSE o.title_template END
      FROM streams o
      LEFT JOIN LATERAL (
            SELECT p.id, p.starts_at FROM planned_streams p
             WHERE p.user_id = p_user AND o.scheduled_start >= p.starts_at AND o.scheduled_start < p.ends_at
             ORDER BY p.starts_at LIMIT 1
           ) ps ON true
     WHERE o.user_id = p_user AND o.scheduled_start IS NOT NULL AND o.status <> 'cancelled'
    UNION ALL
    SELECT 'stream', ps.id, 'p' || ps.id, ps.starts_at, (ps.starts_at AT TIME ZONE zone)::date, ps.starts_at, ps.title_template
      FROM planned_streams ps
     WHERE ps.user_id = p_user
$$;

CREATE OR REPLACE FUNCTION streamorg_place_content(p_id bigint) RETURNS void
LANGUAGE plpgsql AS $$
DECLARE
    o    record;
    live record;
    nxt  timestamptz;
BEGIN
    SELECT s.id, s.user_id, s.scheduled_start AS starts,
           least(s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)),
                 s.scheduled_start + interval '14 days') AS ends
      INTO o
      FROM streams s
      JOIN users u ON u.id = s.user_id
     WHERE s.id = p_id AND s.scheduled_start IS NOT NULL AND s.status <> 'cancelled';

    IF NOT FOUND THEN
        RETURN;
    END IF;

    SELECT id, starts_at, ends_at INTO live
      FROM planned_streams
     WHERE user_id = o.user_id AND starts_at <= o.starts AND ends_at > o.starts;

    IF NOT FOUND THEN
        SELECT id, starts_at, ends_at INTO live
          FROM planned_streams
         WHERE user_id = o.user_id AND starts_at > o.starts AND starts_at < o.ends
         ORDER BY starts_at LIMIT 1;

        IF FOUND AND live.ends_at <= o.starts + interval '14 days' THEN
            UPDATE planned_streams SET starts_at = o.starts WHERE id = live.id;
            live.starts_at := o.starts;
        ELSE
            INSERT INTO planned_streams (user_id, starts_at, ends_at, auto, fitted)
            VALUES (o.user_id, o.starts, CASE WHEN FOUND THEN live.starts_at ELSE o.ends END, true, true);
            RETURN;
        END IF;
    END IF;

    IF o.ends > live.ends_at THEN
        SELECT min(starts_at) INTO nxt
          FROM planned_streams
         WHERE user_id = o.user_id AND id <> live.id AND starts_at >= live.ends_at;

        UPDATE planned_streams
           SET ends_at = least(o.ends, coalesce(nxt, 'infinity'), starts_at + interval '14 days')
         WHERE id = live.id AND ends_at < least(o.ends, coalesce(nxt, 'infinity'), starts_at + interval '14 days');
    END IF;
END;
$$;

CREATE OR REPLACE FUNCTION streamorg_settle_lives(p_user bigint) RETURNS void
LANGUAGE plpgsql AS $$
DECLARE
    r    record;
    was  text := coalesce(current_setting('streamorg.settle', true), '');
BEGIN
    PERFORM set_config('streamorg.settle', 'off', true);

    FOR r IN
        SELECT s.id
          FROM streams s
         WHERE s.user_id = p_user AND s.scheduled_start IS NOT NULL AND s.status <> 'cancelled'
           AND NOT EXISTS (SELECT 1 FROM planned_streams p
                            WHERE p.user_id = p_user AND s.scheduled_start >= p.starts_at AND s.scheduled_start < p.ends_at)
         ORDER BY s.scheduled_start, s.id
    LOOP
        PERFORM streamorg_place_content(r.id);
    END LOOP;

    DELETE FROM planned_streams p
     WHERE p.user_id = p_user AND p.auto
       AND NOT EXISTS (SELECT 1 FROM streams s
                        WHERE s.user_id = p_user AND s.status <> 'cancelled'
                          AND s.scheduled_start >= p.starts_at AND s.scheduled_start < p.ends_at);

    UPDATE planned_streams p
       SET starts_at = CASE WHEN p.fitted THEN h.first ELSE p.starts_at END,
           ends_at   = CASE WHEN p.fitted THEN least(h.last, h.next, h.first + interval '14 days')
                            ELSE greatest(p.ends_at, least(h.last, h.next, p.starts_at + interval '14 days')) END
      FROM (
            SELECT p2.id, min(s.scheduled_start) AS first,
                   max(s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes))) AS last,
                   coalesce((SELECT min(n.starts_at) FROM planned_streams n
                              WHERE n.user_id = p_user AND n.id <> p2.id AND n.starts_at >= p2.starts_at), 'infinity') AS next
              FROM planned_streams p2
              JOIN streams s ON s.user_id = p_user AND s.status <> 'cancelled'
                            AND s.scheduled_start >= p2.starts_at AND s.scheduled_start < p2.ends_at
              JOIN users u ON u.id = p_user
             WHERE p2.user_id = p_user
             GROUP BY p2.id
           ) h
     WHERE p.id = h.id
       AND (CASE WHEN p.fitted THEN (p.starts_at, p.ends_at) IS DISTINCT FROM (h.first, least(h.last, h.next, h.first + interval '14 days'))
                 ELSE p.ends_at < least(h.last, h.next, p.starts_at + interval '14 days') END);

    PERFORM set_config('streamorg.settle', was, true);
END;
$$;

CREATE OR REPLACE FUNCTION streamorg_fill_units(p_user bigint) RETURNS text
LANGUAGE plpgsql AS $$
DECLARE
    zone text;
BEGIN
    SELECT coalesce((SELECT name FROM pg_timezone_names WHERE name = u.timezone LIMIT 1), 'UTC')
      INTO zone
      FROM users u WHERE u.id = p_user;

    zone := coalesce(zone, 'UTC');

    CREATE TEMP TABLE IF NOT EXISTS streamorg_units (
        kind text, item_id bigint, unit text, unit_start timestamptz, day date, at timestamptz, template text
    ) ON COMMIT DROP;
    TRUNCATE streamorg_units;
    INSERT INTO streamorg_units SELECT * FROM streamorg_stream_units(p_user, zone);

    RETURN zone;
END;
$$;

CREATE OR REPLACE FUNCTION streamorg_counter_number(c_value bigint, c_per text, c_last text, c_name text,
                                                    p_kind text, p_id bigint, p_at timestamptz, zone text)
RETURNS bigint
LANGUAGE plpgsql AS $$
DECLARE
    me  record;
    num bigint;
    d   date;
BEGIN
    IF c_per = 'stream' THEN
        SELECT unit, unit_start INTO me FROM streamorg_units WHERE kind = p_kind AND item_id = p_id LIMIT 1;

        IF me.unit IS NULL THEN
            RETURN NULL;
        ELSIF me.unit = c_last THEN
            RETURN c_value;
        END IF;

        SELECT c_value + count(DISTINCT u.unit) INTO num
          FROM streamorg_units u
         WHERE position('{' || c_name || '}' IN coalesce(u.template, '')) > 0
           AND u.unit IS DISTINCT FROM c_last
           AND (u.unit_start, u.unit) <= (me.unit_start, me.unit);
    ELSIF c_per = 'day' THEN
        d := (p_at AT TIME ZONE zone)::date;

        IF d::text = c_last THEN
            RETURN c_value;
        END IF;

        SELECT c_value + count(DISTINCT u.day) INTO num
          FROM streamorg_units u
         WHERE position('{' || c_name || '}' IN coalesce(u.template, '')) > 0
           AND u.day <= d AND u.day::text IS DISTINCT FROM c_last;
    ELSIF p_kind = 'stream' THEN
        SELECT c_value + count(*) + 1 INTO num
          FROM streamorg_units u
         WHERE u.kind = 'content'
           AND position('{' || c_name || '}' IN coalesce(u.template, '')) > 0
           AND u.at < p_at;
    ELSE
        SELECT c_value + count(*) INTO num
          FROM streamorg_units u
         WHERE u.kind = 'content'
           AND position('{' || c_name || '}' IN coalesce(u.template, '')) > 0
           AND (u.at, u.item_id) <= (p_at, p_id);
    END IF;

    RETURN num;
END;
$$;

CREATE OR REPLACE FUNCTION streamorg_renumber_titles(p_user bigint) RETURNS void
LANGUAGE plpgsql AS $$
DECLARE
    s        record;
    c        record;
    rendered text;
    num      bigint;
    zone     text;
BEGIN
    IF NOT EXISTS (SELECT 1 FROM user_counters WHERE user_id = p_user) THEN
        RETURN;
    END IF;

    zone := streamorg_fill_units(p_user);

    FOR s IN
        SELECT 'content' AS kind, o.id, o.title, o.title_template, o.scheduled_start AS at, o.status
          FROM streams o
         WHERE o.user_id = p_user AND o.title_template IS NOT NULL AND o.status <> 'done'
        UNION ALL
        SELECT 'stream', ps.id, ps.title, ps.title_template, ps.starts_at, 'planned'
          FROM planned_streams ps
         WHERE ps.user_id = p_user AND ps.title_template IS NOT NULL
    LOOP
        rendered := s.title_template;

        FOR c IN SELECT name, value, per, last_unit FROM user_counters WHERE user_id = p_user LOOP
            CONTINUE WHEN position('{' || c.name || '}' IN rendered) = 0;

            IF s.at IS NULL OR s.status = 'cancelled' THEN
                num := NULL;
            ELSE
                num := streamorg_counter_number(c.value, c.per, c.last_unit, c.name, s.kind, s.id, s.at, zone);
            END IF;

            rendered := replace(rendered, '{' || c.name || '}', coalesce(num::text, '?'));
        END LOOP;

        rendered := btrim(rendered);

        IF rendered IS DISTINCT FROM s.title THEN
            IF s.kind = 'content' THEN
                UPDATE streams SET title = rendered WHERE id = s.id;
            ELSE
                UPDATE planned_streams SET title = nullif(rendered, '') WHERE id = s.id;
            END IF;
        END IF;
    END LOOP;
END;
$$;

CREATE OR REPLACE FUNCTION streamorg_freeze_content(p_id bigint) RETURNS void
LANGUAGE plpgsql AS $$
DECLARE
    o      record;
    c      record;
    me     record;
    zone   text;
    nums   bigint[] := '{}';
    ids    bigint[] := '{}';
    units  text[]   := '{}';
    i      int;
BEGIN
    SELECT id, user_id, title_template, scheduled_start INTO o FROM streams WHERE id = p_id;

    IF o.title_template IS NULL OR o.scheduled_start IS NULL THEN
        RETURN;
    END IF;

    zone := streamorg_fill_units(o.user_id);
    UPDATE streamorg_units SET template = o.title_template WHERE kind = 'content' AND item_id = p_id;
    SELECT unit, day INTO me FROM streamorg_units WHERE kind = 'content' AND item_id = p_id LIMIT 1;

    FOR c IN SELECT id, name, value, per, last_unit FROM user_counters WHERE user_id = o.user_id LOOP
        CONTINUE WHEN position('{' || c.name || '}' IN o.title_template) = 0;

        ids   := ids || c.id;
        nums  := nums || streamorg_counter_number(c.value, c.per, c.last_unit, c.name, 'content', p_id, o.scheduled_start, zone);
        units := units || CASE c.per WHEN 'stream' THEN me.unit WHEN 'day' THEN me.day::text END;
    END LOOP;

    FOR i IN 1 .. coalesce(array_length(ids, 1), 0) LOOP
        UPDATE user_counters SET value = nums[i], last_unit = units[i]
         WHERE id = ids[i] AND (value IS DISTINCT FROM nums[i] OR last_unit IS DISTINCT FROM units[i]);
    END LOOP;

    IF me.unit LIKE 'p%' THEN
        UPDATE planned_streams SET title_template = NULL
         WHERE id = substr(me.unit, 2)::bigint AND title_template IS NOT NULL;
    END IF;
END;
$$;

CREATE OR REPLACE FUNCTION streamorg_streams_freeze() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    PERFORM streamorg_freeze_content(NEW.id);
    RETURN NULL;
END;
$$;

DROP TRIGGER IF EXISTS streams_freeze_titles ON streams;
CREATE TRIGGER streams_freeze_titles
    AFTER UPDATE OF status ON streams
    FOR EACH ROW WHEN (NEW.status = 'done' AND OLD.status IS DISTINCT FROM 'done' AND NEW.title_template IS NOT NULL)
    EXECUTE FUNCTION streamorg_streams_freeze();

CREATE OR REPLACE FUNCTION streamorg_streams_renumber() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    PERFORM streamorg_renumber_titles(CASE WHEN TG_OP = 'DELETE' THEN OLD.user_id ELSE NEW.user_id END);
    RETURN NULL;
END;
$$;

DROP TRIGGER IF EXISTS streams_renumber_titles ON streams;
CREATE TRIGGER streams_renumber_titles
    AFTER INSERT OR DELETE OR UPDATE OF scheduled_start, status, title_template, planned_minutes ON streams
    FOR EACH ROW EXECUTE FUNCTION streamorg_streams_renumber();

CREATE OR REPLACE FUNCTION streamorg_users_renumber() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    IF current_setting('streamorg.settle', true) IS DISTINCT FROM 'off' THEN
        PERFORM streamorg_settle_lives(NEW.id);
    END IF;

    PERFORM streamorg_renumber_titles(NEW.id);
    RETURN NULL;
END;
$$;

DROP TRIGGER IF EXISTS users_renumber_titles ON users;
CREATE TRIGGER users_renumber_titles
    AFTER UPDATE OF content_minutes, timezone ON users
    FOR EACH ROW WHEN (OLD.content_minutes IS DISTINCT FROM NEW.content_minutes OR OLD.timezone IS DISTINCT FROM NEW.timezone)
    EXECUTE FUNCTION streamorg_users_renumber();

CREATE OR REPLACE FUNCTION streamorg_planned_streams_renumber() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    PERFORM streamorg_renumber_titles(CASE WHEN TG_OP = 'DELETE' THEN OLD.user_id ELSE NEW.user_id END);
    RETURN NULL;
END;
$$;

DROP TRIGGER IF EXISTS planned_streams_renumber_titles ON planned_streams;
CREATE TRIGGER planned_streams_renumber_titles
    AFTER INSERT OR DELETE OR UPDATE OF starts_at, ends_at, title_template ON planned_streams
    FOR EACH ROW EXECUTE FUNCTION streamorg_planned_streams_renumber();

CREATE OR REPLACE FUNCTION streamorg_lives_settle() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    IF current_setting('streamorg.settle', true) IS DISTINCT FROM 'off' THEN
        PERFORM streamorg_settle_lives(CASE WHEN TG_OP = 'DELETE' THEN OLD.user_id ELSE NEW.user_id END);
    END IF;

    RETURN NULL;
END;
$$;

DROP TRIGGER IF EXISTS streams_lives_settle ON streams;
CREATE TRIGGER streams_lives_settle
    AFTER INSERT OR DELETE OR UPDATE OF scheduled_start, planned_minutes, status ON streams
    FOR EACH ROW EXECUTE FUNCTION streamorg_lives_settle();

DROP TRIGGER IF EXISTS planned_streams_lives_settle ON planned_streams;
CREATE TRIGGER planned_streams_lives_settle
    AFTER DELETE OR UPDATE OF starts_at, ends_at ON planned_streams
    FOR EACH ROW EXECUTE FUNCTION streamorg_lives_settle();

DO $$
DECLARE
    o         record;
    run_user  bigint;
    run_start timestamptz;
    run_end   timestamptz;
    run_last  timestamptz;
BEGIN
    PERFORM set_config('streamorg.settle', 'off', true);
    CREATE TEMP TABLE streamorg_runs (user_id bigint, starts timestamptz, ends timestamptz) ON COMMIT DROP;

    FOR o IN
        SELECT s.user_id, s.scheduled_start AS starts,
               least(s.scheduled_start + make_interval(mins => coalesce(s.planned_minutes, u.content_minutes)),
                     s.scheduled_start + interval '14 days') AS ends
          FROM streams s
          JOIN users u ON u.id = s.user_id
         WHERE s.scheduled_start IS NOT NULL AND s.status <> 'cancelled'
           AND NOT EXISTS (SELECT 1 FROM planned_streams p
                            WHERE p.user_id = s.user_id AND s.scheduled_start >= p.starts_at AND s.scheduled_start < p.ends_at)
         ORDER BY s.user_id, s.scheduled_start, s.id
    LOOP
        IF run_user IS DISTINCT FROM o.user_id OR o.starts - run_end >= interval '3 hours'
           OR EXISTS (SELECT 1 FROM planned_streams p
                       WHERE p.user_id = o.user_id AND p.starts_at > run_last AND p.starts_at <= o.starts) THEN
            IF run_user IS NOT NULL THEN
                INSERT INTO streamorg_runs VALUES (run_user, run_start, run_end);
            END IF;

            run_user  := o.user_id;
            run_start := o.starts;
            run_end   := o.ends;
        ELSIF o.ends > run_end THEN
            run_end := o.ends;
        END IF;

        run_last := o.starts;
    END LOOP;

    IF run_user IS NOT NULL THEN
        INSERT INTO streamorg_runs VALUES (run_user, run_start, run_end);
    END IF;

    INSERT INTO planned_streams (user_id, starts_at, ends_at, auto, fitted)
    SELECT r.user_id, r.starts,
           least(r.ends, r.starts + interval '14 days',
                 coalesce((SELECT min(p.starts_at) FROM planned_streams p WHERE p.user_id = r.user_id AND p.starts_at > r.starts), 'infinity'),
                 coalesce((SELECT min(n.starts) FROM streamorg_runs n WHERE n.user_id = r.user_id AND n.starts > r.starts), 'infinity')),
           true, true
      FROM streamorg_runs r;

    UPDATE user_counters c
       SET last_unit = (SELECT 'p' || p.id
                          FROM streams s
                          JOIN planned_streams p ON p.user_id = s.user_id AND s.scheduled_start >= p.starts_at AND s.scheduled_start < p.ends_at
                         WHERE s.id = substring(c.last_unit FROM '-([0-9]+)$')::bigint)
     WHERE c.per = 'stream' AND c.last_unit LIKE 'd%';

    PERFORM set_config('streamorg.settle', 'on', true);

    FOR o IN SELECT DISTINCT user_id FROM user_counters LOOP
        PERFORM streamorg_renumber_titles(o.user_id);
    END LOOP;
END;
$$;

DO $$
DECLARE
    r record;
BEGIN
    FOR r IN SELECT id FROM streams
              WHERE status = 'done' AND title_template IS NOT NULL AND scheduled_start IS NOT NULL
              ORDER BY user_id, scheduled_start, id
    LOOP
        PERFORM streamorg_freeze_content(r.id);
    END LOOP;
END;
$$;
