-- =====================================================================
-- Planned streams: a span of time a creator plans to be live, which
-- groups the contents that start inside it. Several can share a day and
-- one can run over several days, but two never overlap (checked by the
-- app). A stream can have its own title (a template when it uses
-- counters, as content titles do), Twitch category, tags and fixed
-- message: what the channel shows when no content is on stage.
--
-- Contents keep their own times: a content belongs to the planned stream
-- whose span holds its start. Dated contents outside every planned
-- stream make one automatic, untitled stream per day (in the creator's
-- time zone), never stored.
--
-- Title counters count per content, per day or now per stream (per):
-- per stream, every content of a stream shares a number and the next
-- stream using the counter gets the next one. The automatic streams
-- count too. A stream's own title can use counters as well.
-- =====================================================================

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
    created_at     timestamptz NOT NULL DEFAULT now(),
    updated_at     timestamptz NOT NULL DEFAULT now(),
    CHECK (ends_at > starts_at AND ends_at <= starts_at + interval '14 days'),
    CHECK (cardinality(tags) <= 10)
);

CREATE INDEX planned_streams_user_start ON planned_streams (user_id, starts_at);

CREATE TRIGGER planned_streams_touch BEFORE UPDATE ON planned_streams
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();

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
    WITH dated AS (
        SELECT o.id, o.scheduled_start, o.title_template,
               (o.scheduled_start AT TIME ZONE zone)::date AS day,
               (SELECT ps.id FROM planned_streams ps
                 WHERE ps.user_id = p_user AND o.scheduled_start >= ps.starts_at AND o.scheduled_start < ps.ends_at
                 ORDER BY ps.starts_at LIMIT 1) AS plan_id
          FROM streams o
         WHERE o.user_id = p_user AND o.scheduled_start IS NOT NULL AND o.status <> 'cancelled'
    )
    SELECT 'content', d.id,
           CASE WHEN d.plan_id IS NULL THEN 'd' || d.day ELSE 'p' || d.plan_id END,
           CASE WHEN d.plan_id IS NULL THEN min(d.scheduled_start) OVER (PARTITION BY d.day, d.plan_id IS NULL)
                ELSE (SELECT ps.starts_at FROM planned_streams ps WHERE ps.id = d.plan_id) END,
           d.day, d.scheduled_start, d.title_template
      FROM dated d
    UNION ALL
    SELECT 'stream', ps.id, 'p' || ps.id, ps.starts_at, (ps.starts_at AT TIME ZONE zone)::date, ps.starts_at, ps.title_template
      FROM planned_streams ps
     WHERE ps.user_id = p_user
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
    SELECT coalesce((SELECT name FROM pg_timezone_names WHERE name = u.timezone LIMIT 1), 'UTC')
      INTO zone
      FROM users u WHERE u.id = p_user;

    zone := coalesce(zone, 'UTC');

    CREATE TEMP TABLE IF NOT EXISTS streamorg_units (
        kind text, item_id bigint, unit text, unit_start timestamptz, day date, at timestamptz, template text
    ) ON COMMIT DROP;
    TRUNCATE streamorg_units;
    INSERT INTO streamorg_units SELECT * FROM streamorg_stream_units(p_user, zone);

    FOR s IN
        SELECT 'content' AS kind, o.id, o.title, o.title_template, o.scheduled_start AS at, o.status
          FROM streams o
         WHERE o.user_id = p_user AND o.title_template IS NOT NULL
        UNION ALL
        SELECT 'stream', ps.id, ps.title, ps.title_template, ps.starts_at, 'planned'
          FROM planned_streams ps
         WHERE ps.user_id = p_user AND ps.title_template IS NOT NULL
    LOOP
        rendered := s.title_template;

        FOR c IN SELECT name, value, per FROM user_counters WHERE user_id = p_user LOOP
            CONTINUE WHEN position('{' || c.name || '}' IN rendered) = 0;

            IF s.at IS NULL OR s.status = 'cancelled' THEN
                num := NULL;
            ELSIF c.per = 'stream' THEN
                SELECT c.value + count(DISTINCT u.unit) INTO num
                  FROM streamorg_units u, streamorg_units me
                 WHERE me.kind = s.kind AND me.item_id = s.id
                   AND position('{' || c.name || '}' IN coalesce(u.template, '')) > 0
                   AND (u.unit_start, u.unit) <= (me.unit_start, me.unit);
            ELSIF c.per = 'day' THEN
                SELECT c.value + count(DISTINCT u.day) INTO num
                  FROM streamorg_units u
                 WHERE position('{' || c.name || '}' IN coalesce(u.template, '')) > 0
                   AND u.day <= (s.at AT TIME ZONE zone)::date;
            ELSIF s.kind = 'stream' THEN
                SELECT c.value + count(*) + 1 INTO num
                  FROM streamorg_units u
                 WHERE u.kind = 'content'
                   AND position('{' || c.name || '}' IN coalesce(u.template, '')) > 0
                   AND u.at < s.at;
            ELSE
                SELECT c.value + count(*) INTO num
                  FROM streamorg_units u
                 WHERE u.kind = 'content'
                   AND position('{' || c.name || '}' IN coalesce(u.template, '')) > 0
                   AND (u.at, u.item_id) <= (s.at, s.id);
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

CREATE OR REPLACE FUNCTION streamorg_planned_streams_renumber() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    PERFORM streamorg_renumber_titles(CASE WHEN TG_OP = 'DELETE' THEN OLD.user_id ELSE NEW.user_id END);
    RETURN NULL;
END;
$$;

CREATE TRIGGER planned_streams_renumber_titles
    AFTER INSERT OR DELETE OR UPDATE OF starts_at, ends_at, title_template ON planned_streams
    FOR EACH ROW EXECUTE FUNCTION streamorg_planned_streams_renumber();
