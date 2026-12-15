-- =====================================================================
-- Looks given to many viewers at a set date and time: the gift waits
-- here with its criteria, and who fits them is worked out when the moment
-- comes, not when it was set (someone who fits only by then still gets
-- it). Nothing runs on a timer: the first time anything reads viewers'
-- looks after the moment (a game, a profile, a picker, the admin pages),
-- the gifts due are given, each once (done_at). Replaces giving right away
-- with cosmetic_grants.available_at, which no gift uses any more.
-- =====================================================================

CREATE TABLE look_gift_schedules (
    id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    game         text   NOT NULL,
    items        jsonb  NOT NULL CHECK (jsonb_typeof(items) = 'array' AND jsonb_array_length(items) > 0),
    criteria     jsonb  NOT NULL CHECK (jsonb_typeof(criteria) = 'array' AND jsonb_array_length(criteria) > 0),
    match        text   NOT NULL CHECK (match IN ('all', 'any')),
    channel      text,
    release_at   timestamptz NOT NULL,
    created_by   bigint REFERENCES users(id) ON DELETE SET NULL,
    created_at   timestamptz NOT NULL DEFAULT now(),
    done_at      timestamptz,
    people       integer,
    given        integer,
    error        text,
    cancelled_at timestamptz
);

CREATE INDEX look_gift_schedules_due ON look_gift_schedules (release_at) WHERE done_at IS NULL AND cancelled_at IS NULL;
