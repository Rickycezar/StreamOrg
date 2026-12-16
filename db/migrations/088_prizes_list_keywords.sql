-- =====================================================================
-- !prizes (!premios) now lists each running giveaway as the command to
-- type, with its keyword and name: "!premios natal (Natal de Chaves) ·
-- !premios niver (Aniversário)". The default question around that list
-- drops its own "type !prizes <name>", now said by every item. Only
-- defaults still holding the old text change; streamers' own versions
-- are left as they wrote them.
-- =====================================================================

UPDATE bot_commands
   SET messages = jsonb_set(messages, '{ask}', '"@{user} which giveaway? {list}"'), updated_at = now()
 WHERE user_id IS NULL AND code = 'prizes' AND locale = 'en'
   AND messages->>'ask' = 'Which giveaway? Type {command} <name>: {list}';

UPDATE bot_commands
   SET messages = jsonb_set(messages, '{ask}', '"@{user} qual sorteio? {list}"'), updated_at = now()
 WHERE user_id IS NULL AND code = 'prizes' AND locale = 'pt-BR'
   AND messages->>'ask' = 'Qual sorteio? Digite {command} <nome>: {list}';

UPDATE bot_commands
   SET messages = jsonb_set(messages, '{unknown}', '"@{user} no giveaway called \"{name}\". Try: {list}"'), updated_at = now()
 WHERE user_id IS NULL AND code = 'prizes' AND locale = 'en'
   AND messages->>'unknown' = 'No giveaway called "{name}". Try: {list}';

UPDATE bot_commands
   SET messages = jsonb_set(messages, '{unknown}', '"@{user} não achei o sorteio \"{name}\". Tente: {list}"'), updated_at = now()
 WHERE user_id IS NULL AND code = 'prizes' AND locale = 'pt-BR'
   AND messages->>'unknown' = 'Não achei o sorteio "{name}". Tente: {list}';
