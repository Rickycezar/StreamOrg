-- =====================================================================
-- The bot's !profile (!perfil in Portuguese): the link to a viewer's
-- public page, the sender's or the one named after the command; "none"
-- when that viewer has no public page turned on. The site keeps the
-- page's address per language in app_settings bot.profile_page_urls.
-- =====================================================================

INSERT INTO bot_commands (code, locale, trigger, response, permission, cooldown_seconds, messages) VALUES
    ('profile', 'en', 'profile', '🛡️ {target}''s page: {link}', 'everyone', 10,
     '{"none": "@{user} {target} has no public page yet."}'),
    ('profile', 'pt-BR', 'perfil', '🛡️ Página de {target}: {link}', 'everyone', 10,
     '{"none": "@{user} {target} ainda não tem página pública."}');
