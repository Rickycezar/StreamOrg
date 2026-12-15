-- =====================================================================
-- The bot's !prizes names the games of the giveaway ({games}) and says so
-- when it has no prizes yet ("empty"); !profile tells someone asking about
-- themselves, without a public page, where to turn it on ("setup", with
-- the address the site keeps in app_settings bot.profile_setup_urls).
-- Only the default texts change; a channel's own version keeps its own,
-- and its missing message falls back to the old answer.
-- =====================================================================

UPDATE bot_commands SET response = '🎁 Prizes of {giveaway} ({games}): {link}'
 WHERE user_id IS NULL AND code = 'prizes' AND locale = 'en' AND response = '🎁 Prizes of {giveaway}: {link}';
UPDATE bot_commands SET response = '🎁 Prêmios de {giveaway} ({games}): {link}'
 WHERE user_id IS NULL AND code = 'prizes' AND locale = 'pt-BR' AND response = '🎁 Prêmios de {giveaway}: {link}';

UPDATE bot_commands SET messages = messages || '{"empty": "@{user} the prizes of {giveaway} are not announced yet."}'::jsonb
 WHERE user_id IS NULL AND code = 'prizes' AND locale = 'en';
UPDATE bot_commands SET messages = messages || '{"empty": "@{user} os prêmios de {giveaway} ainda não foram anunciados."}'::jsonb
 WHERE user_id IS NULL AND code = 'prizes' AND locale = 'pt-BR';

UPDATE bot_commands SET messages = messages || '{"setup": "@{user} you have no public page yet. Turn yours on at {link}"}'::jsonb
 WHERE user_id IS NULL AND code = 'profile' AND locale = 'en';
UPDATE bot_commands SET messages = messages || '{"setup": "@{user} você ainda não tem página pública. Ligue a sua em {link}"}'::jsonb
 WHERE user_id IS NULL AND code = 'profile' AND locale = 'pt-BR';
