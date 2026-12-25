-- Failed sign-ins: a name that is no account's waits encrypted (sealed)
-- for a day and is erased, unless its address turns out suspicious (flag:
-- "names" for three or more different names, "account" for five or more
-- tries on the same one). who says which attempts were for the same name:
-- an account, or a keyed code of an unknown name, erased with it. NULL who:
-- recorded before this migration, sorted by the hourly job.
--
-- auth_attempts now keeps a keyed code instead of the name; its rows only
-- matter for minutes, so the old ones simply go.

ALTER TABLE security_events ADD COLUMN IF NOT EXISTS who text;
ALTER TABLE security_events ADD COLUMN IF NOT EXISTS sealed text;
ALTER TABLE security_events ADD COLUMN IF NOT EXISTS flag text NOT NULL DEFAULT '';

CREATE INDEX IF NOT EXISTS security_events_ip ON security_events (ip, at) WHERE kind IN ('failed', 'blocked');

DELETE FROM auth_attempts;
