-- =====================================================================
-- StreamOrg's voice: the events overlays read aloud with it from now on.
-- Their saved voice was the computer's because it was the only one, so
-- it becomes StreamOrg's (which falls back to the computer's when the
-- voice service is unavailable).
-- =====================================================================

UPDATE overlays
   SET settings = jsonb_set(settings, '{tts_provider}', '"streamorg"')
 WHERE type = 'events' AND settings->>'tts_provider' = 'browser';
