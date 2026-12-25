-- Security log for Administration → Usage → Security: requests per day by
-- kind of visitor (signed in, anonymous, robot, script, scanner), robot
-- and country; the addresses of robots, scripts and scanners (kept 30
-- days); and sign-ins, failed and blocked attempts (kept 90 days).
-- Countries come from a local IP database (GeoIp); their names are kept
-- here as they are first seen.

CREATE TABLE IF NOT EXISTS geo_countries (
    code    text PRIMARY KEY,
    name_en text NOT NULL,
    name_pt text NOT NULL
);

CREATE TABLE IF NOT EXISTS security_days (
    day     date     NOT NULL,
    class   text     NOT NULL,
    agent   text     NOT NULL DEFAULT '',
    country text     NOT NULL DEFAULT '',
    status  smallint NOT NULL,
    hits    integer  NOT NULL DEFAULT 0,
    PRIMARY KEY (day, class, agent, country, status)
);

CREATE TABLE IF NOT EXISTS security_ips (
    day       date        NOT NULL,
    ip        text        NOT NULL,
    class     text        NOT NULL,
    agent     text        NOT NULL DEFAULT '',
    country   text        NOT NULL DEFAULT '',
    asn       text        NOT NULL DEFAULT '',
    hits      integer     NOT NULL DEFAULT 0,
    errors    integer     NOT NULL DEFAULT 0,
    last_at   timestamptz NOT NULL DEFAULT now(),
    last_path text        NOT NULL DEFAULT '',
    last_ua   text        NOT NULL DEFAULT '',
    PRIMARY KEY (day, ip)
);

CREATE TABLE IF NOT EXISTS security_events (
    id         bigserial   PRIMARY KEY,
    at         timestamptz NOT NULL DEFAULT now(),
    kind       text        NOT NULL,
    scope      text        NOT NULL DEFAULT '',
    ip         text,
    country    text        NOT NULL DEFAULT '',
    asn        text        NOT NULL DEFAULT '',
    user_id    bigint      REFERENCES users(id) ON DELETE CASCADE,
    subject    text        NOT NULL DEFAULT '',
    user_agent text        NOT NULL DEFAULT ''
);

CREATE INDEX IF NOT EXISTS security_events_at ON security_events (at);
CREATE INDEX IF NOT EXISTS security_events_user ON security_events (user_id, at) WHERE user_id IS NOT NULL;
