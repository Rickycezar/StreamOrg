/**
 * BossDraw texts
 *
 * Every text the draw shows, by key, in Brazilian Portuguese and English
 * (the shipped defaults). Keys are stable ids ([a-z0-9_.]): StreamOrg's
 * "Game texts" tool keeps translations by key, so a key is renamed only when
 * its meaning changes. A text comes from, in order: the overrides in use
 * (texts/overrides/<locale>.json next to the page, or the embedding config),
 * the defaults of the language, the English defaults, the key itself.
 *
 * @author Henrique Cezar
 * @license MIT
 */

/** Built-in texts, by locale. */
const DRAW_LANG = {
    'pt-BR': {
        'side.ranged': 'À distância',
        'side.melee': 'Corpo a corpo',
        'boss.goblin': 'Rei Goblin',
        'boss.orc': 'Chefe Orc',
        'boss.troll': 'Troll da Ponte',
        'boss.mech': 'Goblin Mecânico',
        'boss.demon_lord': 'Senhor Demônio',
        'cosmetic.hero.adventurer': 'Aventureiro',
        'cosmetic.hero.dwarf': 'Anão',
        'cosmetic.hero.shadow_blade': 'Lâmina Sombria',
        'cosmetic.hero.elven_druid': 'Druida Élfico',
        'cosmetic.hero.archaeologist': 'Arqueólogo',
        'cosmetic.hero.battle_mage': 'Mago de Batalha',
        'cosmetic.hero.elven_druid_of_the_raven': 'Druida do Corvo',
        'cosmetic.hero.adventurer_female': 'Aventureira',
        'cosmetic.hero.adventurer_naked': 'Aventureiro (Sem Roupa)',
        'cosmetic.hero.santa': 'Papai Noel',
        'cosmetic.hero.healer': 'Sacerdotisa',
        'cosmetic.hero.succubus': 'Súcubo',
        'cosmetic.hero.dwarf_berserker': 'Anão Berserker',
        'cosmetic.hero.elite_knight': 'Cavaleiro de Elite',
        'cosmetic.hero.elven_assassin': 'Assassino Élfico',
        'cosmetic.hero.gladiator': 'Gladiador',
        'cosmetic.hero.monk': 'Monge',
        'cosmetic.hero.royal_spearman': 'Lanceiro Real',
        'cosmetic.hero.royal_knight': 'Cavaleiro Real',
        'cosmetic.hero.royal_knight_alternate': 'Cavaleiro Real (Alternativo)',
        'cosmetic.hero.royal_knight_alternate_2': 'Cavaleiro Real (Alternativo 2)',
        'cosmetic.hero.royal_knight_green': 'Cavaleiro Real (Verde)',
        'cosmetic.hero.royal_knight_poor': 'Cavaleiro Real (Humilde)',
        'cosmetic.hero.royal_knight_red': 'Cavaleiro Real (Vermelho)',
        'cosmetic.hero.ravenfolk_adventurer': 'Aventureiro Corvino',
        'cosmetic.hero.elite_mage': 'Mago de Elite',
        'cosmetic.hero.elven_archeress': 'Arqueira Élfica',
        'cosmetic.hero.elven_wizard': 'Feiticeiro Élfico',
        'cosmetic.hero.hooded_gunner': 'Atirador Encapuzado',
        'cosmetic.hero.space_soldier': 'Soldado Espacial',
        'cosmetic.hero.elite_archer': 'Arqueiro de Elite',
        'cosmetic.hero.elite_archer_alternate': 'Arqueiro de Elite (Alternativo)',
        'cosmetic.hero.elite_archer_alternate_2': 'Arqueiro de Elite (Alternativo 2)',
        'cosmetic.hero.elite_archer_green': 'Arqueiro de Elite (Verde)',
        'cosmetic.hero.elite_archer_purple': 'Arqueiro de Elite (Roxo)',
        'cosmetic.hero.elite_archer_red': 'Arqueiro de Elite (Vermelho)',
        'cosmetic.hero.royal_arbalest': 'Besteiro Real',
        'cosmetic.hero.royal_arbalest_alternate': 'Besteiro Real (Alternativo)',
        'cosmetic.hero.royal_arbalest_green': 'Besteiro Real (Verde)',
        'cosmetic.hero.royal_arbalest_red': 'Besteiro Real (Vermelho)',
        'cosmetic.hero.witch': 'Bruxa',
        'cosmetic.effect.sparkles': 'Brilhos',
        'cosmetic.effect.sparkles.hint': 'Um brilho dourado envolve o herói, pulsando suavemente.',
        'cosmetic.finale.classic': 'Clássico',
        'cosmetic.finale.classic.hint': 'O herói brilha em dourado, carrega o golpe com a tela tremendo e dispara um raio de luz que explode no chefão e clareia a tela.',
        'cosmetic.finale.sword': 'Espada Espectral',
        'cosmetic.finale.sword.hint': 'Uma luz sagrada envolve o herói e uma espada espectral surge sobre ele, mira o chefão, junta poder e dispara num corte branco que toma a tela.',
        'cosmetic.finale.holy': 'Coro dos Anjos',
        'cosmetic.finale.holy.hint': 'A sacerdotisa se eleva numa luz sagrada e quatro gatos-anjo surgem diante dela, cercam o chefão e o bombardeiam até ele explodir em luz. Só da Sacerdotisa.',
        'cosmetic.finale.pact': 'Pacto Sombrio',
        'cosmetic.finale.pact.hint': 'O herói se concentra entre labaredas e três fantasmas sobem do chão, agarram o chefão sobre um círculo arcano e o arrastam para baixo da terra.',
        'cosmetic.finale.gifts': 'Entrega Explosiva',
        'cosmetic.finale.gifts.hint': 'Papai Noel joga presentes que viram duendes, os duendes cercam o chefão de presentes e ele salta, para no ar em câmera lenta e esmaga tudo numa explosão natalina. Só do Papai Noel.',
        'boss.label': 'Chefão {n}: {name}',
        'boss.waiting': 'Aguardando heróis',
        'boss.appears': 'Chefão {n}: {name} apareceu!',
        'boss.custom_appears': '{name} apareceu!',
        'boss.defeated': 'Chefão {n} derrotado! Sobreviventes curados',
        'player.miss': 'ERROU!',
        'player.kick': '✕ Remover',
        'player.kick_cancel': 'Cancelar',
        'result.winner': 'Vencedor',
        'preview.you': 'Você',
        'preview.replay': '↻ Repetir',
        'result.winners': 'Vencedores',
        'result.nobody': 'Ninguém',
        'result.meta': 'Chefões alcançados: {bosses} · {seconds} s',
        'showdown.prompt': '{names}, fale no chat antes que o chefão chegue!',
        'showdown.executed': 'EXECUTADO!',
        'showdown.lost_title': 'O prêmio se perdeu',
        'showdown.lost_line': 'Perderam o prêmio: {names}',
        'showdown.lost_panel': 'Perderam o prêmio (calados): {names}',
        'showdown.redraw': 'Sortear outro',
        'showdown.test': 'Hora de falar:',
        'showdown.present': '✔ {name} falou',
        'entries.min': 'Precisa de pelo menos {n} participantes',
        'entries.open': 'Inscrições abertas!',
        'entries.open_pick': 'Digite {command} melee (corpo a corpo) ou {command} ranged (à distância) — só {command} cai no lado menor',
        'entries.open_phrase': 'Digite "{phrase}" no chat para entrar',
        'entries.leave': '!sair para sair',
        'entries.closed': 'Inscrições fechadas',
        'entries.closed_wait': 'Aguarde o streamer abrir',
        'entries.only_subs': 'Só inscritos podem entrar',
        'entries.only_subs_vips': 'Só inscritos e VIPs podem entrar',
        'entries.badges_only': 'Só quem tem a insígnia:',
        'entries.badge_roles': '(ou {roles})',
        'role.subscriber': 'inscritos',
        'role.vip': 'VIPs',
        'role.moderator': 'moderadores',
        'page.title': 'Batalha do Chefão',
        'page.sound_gate': 'Clique para ativar o som',
        'page.speed': 'Velocidade',
        'page.panel': '⚙ Painel',
        'page.panel_result': '⚙ Resultado',
        'page.fullscreen': 'Tela cheia (F)',
        'page.fullscreen_exit': 'Sair da tela cheia (F)',
        'page.fullscreen_failed': 'Tela cheia indisponível aqui',
        'page.too_small': 'Aumente a janela ou use a tela cheia',
        'page.language': 'Idioma',
        'page.locked': 'Definido pelo StreamOrg',
        'page.giveaway': 'Sorteio: {name}',
        'page.effects_toggle': 'Efeitos sonoros: ligar/desligar',
        'page.music_toggle': 'Música: ligar/desligar',
        'tab.main': 'Partida',
        'tab.advanced': 'Avançado',
        'tab.rules': 'Regras',
        'stream.title': 'Transmissão',
        'stream.channel': 'Canal da Twitch',
        'stream.channel_hint': 'nome do canal',
        'stream.connect': 'Conectar',
        'stream.disconnected': 'Chat desconectado',
        'stream.connecting': 'Conectando a #{channel}…',
        'stream.connected': 'Conectado a #{channel}',
        'draw.title': 'Sorteio',
        'draw.prize': 'Texto no topo (o prêmio, por exemplo)',
        'draw.prize_hint': 'Ex.: Sorteio de uma chave de jogo',
        'draw.entry': 'Comando para entrar',
        'draw.entry_help': 'Com um comando que começa com ! (como !join), cada um pode escolher o lado: !join melee ou !join ranged. Com qualquer outra frase, o lado é sorteado.',
        'draw.winners': 'Vencedores',
        'draw.hearts': 'Corações por jogador',
        'draw.showdown': 'Hora de falar',
        'draw.showdown_seconds': 'segundos',
        'draw.showdown_help': 'No fim, o vencedor precisa falar no chat antes que o chefão o alcance, ou perde o prêmio.',
        'draw.hide_dead': 'Tirar da tela quem morreu (deixa o campo mais limpo)',
        'option.hearts': 'Corações por jogador',
        'option.hearts.hint': 'Quantos golpes cada jogador aguenta (1–5).',
        'option.showdown': 'Hora de falar',
        'option.showdown.hint': 'No fim, o vencedor precisa falar no chat antes que o chefão o alcance, ou perde o prêmio.',
        'option.showdown_seconds': 'Segundos para falar',
        'option.showdown_seconds.hint': 'Quanto tempo o vencedor tem para falar (10–300).',
        'option.entry_from': 'Quem pode entrar',
        'option.entry_from.hint': 'Restringe as inscrições aos inscritos (e VIPs, se quiser). A Twitch mostra no chat quem é inscrito.',
        'option.entry_from.everyone': 'Todo mundo',
        'option.entry_from.subs': 'Só inscritos',
        'option.entry_from.subs_vips': 'Inscritos e VIPs',
        'option.sub_bonus': 'Bônus para inscritos',
        'option.sub_bonus.hint': 'Escudos para inscritos: ficam acima dos corações e se perdem primeiro. Mais chances de sobreviver e vencer.',
        'option.sub_bonus.none': 'Nenhum',
        'option.sub_bonus.flat': 'Igual para todo inscrito',
        'option.sub_bonus.tier': 'Pelo nível (Tier 1: +1 escudo, Tier 2: +2, Tier 3: +3)',
        'option.sub_bonus_hearts': 'Escudos por inscrito',
        'option.sub_bonus_hearts.hint': 'Usado no bônus igual para todos (1–3).',
        'option.extra_regen': 'Escudos voltam quando um chefão cai',
        'option.extra_regen.hint': 'Desligado: escudos perdidos (de inscrito ou da lista) não voltam; os corações voltam normalmente.',
        'group.battle': 'Batalha',
        'group.draw': 'Sorteio',
        'group.rules': 'Regras',
        'rules.kicked': 'Removidos',
        'rules.kicked_help': 'Quem foi removido não consegue entrar de novo até ser liberado aqui.',
        'rules.kicked_none': 'Ninguém foi removido.',
        'rules.unkick': 'Liberar',
        'rules.unkick_all': 'Liberar todos',
        'rules.list': 'Lista de participantes',
        'option.list_duplicates': 'Nomes repetidos na lista',
        'option.list_duplicates.hint': 'Cada repetição pode valer um escudo (a vida total fica entre o mínimo e o máximo).',
        'option.list_duplicates.ignore': 'Ignorar (entra uma vez)',
        'option.list_duplicates.hearts': 'Somar escudos (cada repetição = +1)',
        'option.list_min_hearts': 'Vida mínima (corações + escudos)',
        'option.list_min_hearts.hint': 'Vida total mínima de quem vem da lista.',
        'option.list_max_hearts': 'Vida máxima (corações + escudos)',
        'option.list_max_hearts.hint': 'Vida total máxima de quem vem da lista.',
        'option.boss_custom': 'Nome personalizado para o chefão',
        'option.boss_custom.hint': 'Cada chefão recebe um número: Nome (1), Nome (2)…',
        'option.boss_name': 'Nome do chefão',
        'option.scene': 'Cenário',
        'option.scene.hint': 'Onde acontece a luta. "Aleatório" sorteia um a cada sorteio.',
        'option.scene.royal': 'Arena real',
        'option.scene.volcano': 'Vulcão',
        'option.scene.graveyard': 'Cemitério',
        'option.scene.dungeon': 'Masmorra',
        'option.scene.swamp': 'Pântano',
        'option.scene.random': 'Aleatório',
        'option.boss_name.hint': 'Vazio = o nome do canal.',
        'entries.title': 'Inscrições',
        'entries.counts': '{total} inscritos · {ranged} à distância · {melee} corpo a corpo',
        'entries.open_button': 'Abrir inscrições',
        'entries.start_button': 'Fechar e lutar!',
        'entries.reopen_button': 'Reabrir (manter jogadores)',
        'entries.clear_button': 'Limpar tudo',
        'bar.open': 'Abrir',
        'bar.start': 'Lutar!',
        'bar.reopen': 'Reabrir',
        'bar.clear': 'Limpar',
        'bar.open_title': 'Abrir as inscrições',
        'bar.start_title': 'Fechar as inscrições e lutar',
        'bar.reopen_title': 'Reabrir as inscrições mantendo os jogadores',
        'bar.clear_title': 'Tirar todos os jogadores e liberar os removidos',
        'entries.skip': 'Pular para o resultado',
        'entries.back': 'Voltar às inscrições',
        'result.title': 'Resultado',
        'result.none': 'Ninguém venceu',
        'result.rerun': 'Lutar de novo',
        'result.confirm_send': 'Confirmar e enviar',
        'result.sending': 'Enviando…',
        'result.no_answer': 'Sem resposta do StreamOrg. Tente de novo.',
        'result.fewer': 'Só {n} de {total} vencedores: não há participantes suficientes para sortear outro.',
        'sound.title': 'Som',
        'sound.mute': 'Mudo',
        'sound.effects': 'Efeitos',
        'sound.music': 'Música',
        'adv.battle': 'Batalha',
        'adv.group_players': 'Jogadores',
        'adv.group_boss': 'Chefão',
        'adv.group_attacks': 'Ataques do chefão',
        'adv.group_match': 'Partida',
        'adv.seed': 'Semente (vazio = aleatória)',
        'adv.seed_hint': 'aleatória',
        'adv.reset_params': 'Restaurar padrões',
        'adv.tests': 'Testes',
        'adv.name_hint': 'nome',
        'adv.color': 'Cor do nome na Twitch',
        'adv.no_side': 'sem lado',
        'adv.not_sub': 'não inscrito',
        'adv.vip': 'VIP',
        'adv.mod': 'Moderador',
        'adv.join': 'Entrar',
        'adv.fakes': 'Participantes falsos',
        'adv.simulate': 'Simular chat',
        'adv.simulate_stop': 'Parar chat',
        'adv.paste_hint': 'nome [#cor] [melee|ranged] [t1|t2|t3] [vip], um por linha',
        'adv.paste_add': 'Adicionar lista',
        'adv.sounds': 'Sons',
        'adv.sounds_help': 'Cada som é uma lista de números do ZzFX: crie um no editor do ZzFX e cole aqui.',
        'adv.music_play': '▶ Música',
        'adv.music_stop': '■ Música',
        'adv.reset_sounds': 'Restaurar sons',
        'adv.last_result': 'Dados do último resultado',
        'param.ranged_share': 'Parte à distância sem escolha (0–1)',
        'param.tick_ms': 'Intervalo dos ataques dos jogadores (ms)',
        'param.player_damage_min': 'Dano mínimo do jogador',
        'param.player_damage_max': 'Dano máximo do jogador',
        'param.boss_hp': 'Vida do primeiro chefão',
        'param.boss_hp_from': 'Vida do primeiro chefão é',
        'param.boss_hp_from.fixed': 'fixa',
        'param.boss_hp_from.entrants': 'por participante',
        'param.boss_hp_from.alive': 'por vivo',
        'param.boss_hp_per_entrant': 'Vida por jogador (se não fixa)',
        'param.boss_hp_growth': 'Aumento de vida por chefão',
        'param.first_attack_ms': 'Primeiro ataque após surgir (ms)',
        'param.attack_min_ms': 'Intervalo mínimo entre ataques (ms)',
        'param.attack_max_ms': 'Intervalo máximo entre ataques (ms)',
        'param.boss_focus': 'Chefão prefere o lado maior (0 = não)',
        'param.target_ratio': 'Parte atingida (0–1)',
        'param.target_base': 'Parte atingida de',
        'param.target_base.side': 'o lado',
        'param.target_base.alive': 'todos vivos',
        'param.target_base.entrants': 'participantes',
        'param.min_targets': 'Mínimo de alvos',
        'param.min_wipes_side': 'Mínimo pode atingir um lado inteiro',
        'param.min_wipes_side.yes': 'sim',
        'param.min_wipes_side.no': 'não',
        'param.respawn_ms': 'Tempo até o próximo chefão (ms)',
        'param.max_duration_ms': 'Tempo limite (ms)'
    },
    en: {
        'side.ranged': 'Ranged',
        'side.melee': 'Melee',
        'boss.goblin': 'Goblin King',
        'boss.orc': 'Orc Chieftain',
        'boss.troll': 'Bridge Troll',
        'boss.mech': 'Goblin Mech',
        'boss.demon_lord': 'Demon Lord',
        'cosmetic.hero.adventurer': 'Adventurer',
        'cosmetic.hero.dwarf': 'Dwarf',
        'cosmetic.hero.shadow_blade': 'Shadow Blade',
        'cosmetic.hero.elven_druid': 'Elven Druid',
        'cosmetic.hero.archaeologist': 'Archaeologist',
        'cosmetic.hero.battle_mage': 'Battle Mage',
        'cosmetic.hero.elven_druid_of_the_raven': 'Raven Druid',
        'cosmetic.hero.adventurer_female': 'Adventuress',
        'cosmetic.hero.adventurer_naked': 'Adventurer (Naked)',
        'cosmetic.hero.santa': 'Santa',
        'cosmetic.hero.healer': 'Priestess',
        'cosmetic.hero.succubus': 'Succubus',
        'cosmetic.hero.dwarf_berserker': 'Dwarf Berserker',
        'cosmetic.hero.elite_knight': 'Elite Knight',
        'cosmetic.hero.elven_assassin': 'Elven Assassin',
        'cosmetic.hero.gladiator': 'Gladiator',
        'cosmetic.hero.monk': 'Monk',
        'cosmetic.hero.royal_spearman': 'Royal Spearman',
        'cosmetic.hero.royal_knight': 'Royal Knight',
        'cosmetic.hero.royal_knight_alternate': 'Royal Knight (Alternate)',
        'cosmetic.hero.royal_knight_alternate_2': 'Royal Knight (Alternate 2)',
        'cosmetic.hero.royal_knight_green': 'Royal Knight (Green)',
        'cosmetic.hero.royal_knight_poor': 'Royal Knight (Poor)',
        'cosmetic.hero.royal_knight_red': 'Royal Knight (Red)',
        'cosmetic.hero.ravenfolk_adventurer': 'Ravenfolk Adventurer',
        'cosmetic.hero.elite_mage': 'Elite Mage',
        'cosmetic.hero.elven_archeress': 'Elven Archeress',
        'cosmetic.hero.elven_wizard': 'Elven Wizard',
        'cosmetic.hero.hooded_gunner': 'Hooded Gunner',
        'cosmetic.hero.space_soldier': 'Space Soldier',
        'cosmetic.hero.elite_archer': 'Elite Archer',
        'cosmetic.hero.elite_archer_alternate': 'Elite Archer (Alternate)',
        'cosmetic.hero.elite_archer_alternate_2': 'Elite Archer (Alternate 2)',
        'cosmetic.hero.elite_archer_green': 'Elite Archer (Green)',
        'cosmetic.hero.elite_archer_purple': 'Elite Archer (Purple)',
        'cosmetic.hero.elite_archer_red': 'Elite Archer (Red)',
        'cosmetic.hero.royal_arbalest': 'Royal Arbalest',
        'cosmetic.hero.royal_arbalest_alternate': 'Royal Arbalest (Alternate)',
        'cosmetic.hero.royal_arbalest_green': 'Royal Arbalest (Green)',
        'cosmetic.hero.royal_arbalest_red': 'Royal Arbalest (Red)',
        'cosmetic.hero.witch': 'Witch',
        'cosmetic.effect.sparkles': 'Sparkles',
        'cosmetic.effect.sparkles.hint': 'A golden sparkle wraps the hero, gently pulsing.',
        'cosmetic.finale.classic': 'Classic',
        'cosmetic.finale.classic.hint': 'The hero glows gold, charges the blow as the screen shakes, and fires a light bolt that explodes on the boss and floods the screen white.',
        'cosmetic.finale.sword': 'Spectral Sword',
        'cosmetic.finale.sword.hint': 'A holy light surrounds the hero and a spectral sword rises over them, aims at the boss, gathers power and darts in a white slash that takes the screen.',
        'cosmetic.finale.holy': 'Angel Choir',
        'cosmetic.finale.holy.hint': 'The priestess rises in a holy light and four angel cats appear before her, surround the boss and pelt it until it bursts in light. Priestess only.',
        'cosmetic.finale.pact': 'Dark Pact',
        'cosmetic.finale.pact.hint': 'The hero concentrates amid flames and three ghosts rise from the ground, grab the boss over an arcane circle and drag it under the earth.',
        'cosmetic.finale.gifts': 'Explosive Delivery',
        'cosmetic.finale.gifts.hint': 'Santa throws presents that pop into elves, the elves pile presents around the boss and he leaps, hangs in slow motion and slams it all in a Christmas blast. Santa only.',
        'boss.label': 'Boss {n}: {name}',
        'boss.waiting': 'Waiting for heroes',
        'boss.appears': 'Boss {n}: {name} appears!',
        'boss.custom_appears': '{name} appears!',
        'boss.defeated': 'Boss {n} defeated! Survivors heal',
        'player.miss': 'MISS!',
        'player.kick': '✕ Remove',
        'player.kick_cancel': 'Cancel',
        'result.winner': 'Winner',
        'preview.you': 'You',
        'preview.replay': '↻ Replay',
        'result.winners': 'Winners',
        'result.nobody': 'Nobody',
        'result.meta': 'Bosses reached: {bosses} · {seconds} s',
        'showdown.prompt': '{names}, speak in chat before the boss gets you!',
        'showdown.executed': 'EXECUTED!',
        'showdown.lost_title': 'The prize was lost',
        'showdown.lost_line': 'Lost the prize: {names}',
        'showdown.lost_panel': 'Lost the prize (stayed silent): {names}',
        'showdown.redraw': 'Draw another',
        'showdown.test': 'Time to speak:',
        'showdown.present': '✔ {name} spoke',
        'entries.min': 'At least {n} entrants are needed',
        'entries.open': 'Entries open!',
        'entries.open_pick': 'Type {command} melee or {command} ranged (plain {command} goes to the smaller side)',
        'entries.open_phrase': 'Type "{phrase}" in chat to join',
        'entries.leave': '!leave to leave',
        'entries.closed': 'Entries closed',
        'entries.closed_wait': 'Waiting for the streamer to open them',
        'entries.only_subs': 'Subscribers only',
        'entries.only_subs_vips': 'Subscribers and VIPs only',
        'entries.badges_only': 'Only with the badge:',
        'entries.badge_roles': '(or {roles})',
        'role.subscriber': 'subscribers',
        'role.vip': 'VIPs',
        'role.moderator': 'moderators',
        'page.title': 'Boss Battle',
        'page.sound_gate': 'Click to enable sound',
        'page.speed': 'Speed',
        'page.panel': '⚙ Panel',
        'page.panel_result': '⚙ Result',
        'page.fullscreen': 'Fullscreen (F)',
        'page.fullscreen_exit': 'Exit fullscreen (F)',
        'page.fullscreen_failed': 'Fullscreen is not available here',
        'page.too_small': 'Make the window bigger or use fullscreen',
        'page.language': 'Language',
        'page.locked': 'Set by StreamOrg',
        'page.giveaway': 'Giveaway: {name}',
        'page.effects_toggle': 'Sound effects: on/off',
        'page.music_toggle': 'Music: on/off',
        'tab.main': 'Match',
        'tab.advanced': 'Advanced',
        'tab.rules': 'Rules',
        'stream.title': 'Stream',
        'stream.channel': 'Twitch channel',
        'stream.channel_hint': 'channel name',
        'stream.connect': 'Connect',
        'stream.disconnected': 'Chat not connected',
        'stream.connecting': 'Connecting to #{channel}…',
        'stream.connected': 'Connected to #{channel}',
        'draw.title': 'Giveaway',
        'draw.prize': 'Text on top (the prize, for example)',
        'draw.prize_hint': 'E.g. Giveaway of a game key',
        'draw.entry': 'Entry command',
        'draw.entry_help': 'With a command starting with ! (like !join), everyone may pick a side: !join melee or !join ranged. With any other phrase, sides are drawn.',
        'draw.winners': 'Winners',
        'draw.hearts': 'Hearts per player',
        'draw.showdown': 'Time to speak',
        'draw.showdown_seconds': 'seconds',
        'draw.showdown_help': 'At the end, the winner must speak in chat before the boss reaches them, or they lose the prize.',
        'draw.hide_dead': 'Remove the dead from the field (a clearer view)',
        'option.hearts': 'Hearts per player',
        'option.hearts.hint': 'How many hits each player takes (1–5).',
        'option.showdown': 'Time to speak',
        'option.showdown.hint': 'At the end, the winner must speak in chat before the boss reaches them, or they lose the prize.',
        'option.showdown_seconds': 'Seconds to speak',
        'option.showdown_seconds.hint': 'How long the winner has to speak (10–300).',
        'option.entry_from': 'Who can enter',
        'option.entry_from.hint': 'Limits entries to subscribers (and VIPs, if you like). Twitch shows in chat who is subscribed.',
        'option.entry_from.everyone': 'Everyone',
        'option.entry_from.subs': 'Subscribers only',
        'option.entry_from.subs_vips': 'Subscribers and VIPs',
        'option.sub_bonus': 'Subscriber bonus',
        'option.sub_bonus.hint': 'Shields for subscribers: shown above the hearts and lost first. More chances to survive and win.',
        'option.sub_bonus.none': 'None',
        'option.sub_bonus.flat': 'Same for every subscriber',
        'option.sub_bonus.tier': 'By tier (Tier 1: +1 shield, Tier 2: +2, Tier 3: +3)',
        'option.sub_bonus_hearts': 'Shields per subscriber',
        'option.sub_bonus_hearts.hint': 'Used by the same-for-everyone bonus (1–3).',
        'option.extra_regen': 'Shields come back when a boss falls',
        'option.extra_regen.hint': 'Off: lost shields (from subs or the list) do not come back; hearts heal as usual.',
        'group.battle': 'Battle',
        'group.draw': 'Giveaway',
        'group.rules': 'Rules',
        'rules.kicked': 'Kicked',
        'rules.kicked_help': 'Kicked players cannot join again until let back in here.',
        'rules.kicked_none': 'Nobody was kicked.',
        'rules.unkick': 'Let back in',
        'rules.unkick_all': 'Let everyone back in',
        'rules.list': 'Entrant list',
        'option.list_duplicates': 'Repeated names in the list',
        'option.list_duplicates.hint': 'Each repeat may be worth a shield (total life stays between the minimum and maximum).',
        'option.list_duplicates.ignore': 'Ignore (joins once)',
        'option.list_duplicates.hearts': 'Add shields (each repeat = +1)',
        'option.list_min_hearts': 'Minimum life (hearts + shields)',
        'option.list_min_hearts.hint': 'Least total life for someone from the list.',
        'option.list_max_hearts': 'Maximum life (hearts + shields)',
        'option.list_max_hearts.hint': 'Most total life for someone from the list.',
        'option.boss_custom': 'Custom boss name',
        'option.boss_custom.hint': 'Each boss gets a number: Name (1), Name (2)…',
        'option.boss_name': 'Boss name',
        'option.scene': 'Scene',
        'option.scene.hint': 'Where the fight happens. "Random" picks one for each draw.',
        'option.scene.royal': 'Royal arena',
        'option.scene.volcano': 'Volcano',
        'option.scene.graveyard': 'Graveyard',
        'option.scene.dungeon': 'Dungeon',
        'option.scene.swamp': 'Swamp',
        'option.scene.random': 'Random',
        'option.boss_name.hint': 'Empty = the channel name.',
        'entries.title': 'Entries',
        'entries.counts': '{total} entrants · {ranged} ranged · {melee} melee',
        'entries.open_button': 'Open entries',
        'entries.start_button': 'Close and fight!',
        'entries.reopen_button': 'Reopen (keep players)',
        'entries.clear_button': 'Clear all',
        'bar.open': 'Open',
        'bar.start': 'Fight!',
        'bar.reopen': 'Reopen',
        'bar.clear': 'Clear',
        'bar.open_title': 'Open entries',
        'bar.start_title': 'Close entries and fight',
        'bar.reopen_title': 'Reopen entries keeping the players',
        'bar.clear_title': 'Remove every player and let the kicked ones back',
        'entries.skip': 'Skip to the result',
        'entries.back': 'Back to entries',
        'result.title': 'Result',
        'result.none': 'Nobody won',
        'result.rerun': 'Fight again',
        'result.confirm_send': 'Confirm and send',
        'result.sending': 'Sending…',
        'result.no_answer': 'No answer from StreamOrg. Try again.',
        'result.fewer': 'Only {n} of {total} winners: not enough entrants left to draw another.',
        'sound.title': 'Sound',
        'sound.mute': 'Mute',
        'sound.effects': 'Effects',
        'sound.music': 'Music',
        'adv.battle': 'Battle',
        'adv.group_players': 'Players',
        'adv.group_boss': 'Boss',
        'adv.group_attacks': 'Boss attacks',
        'adv.group_match': 'Match',
        'adv.seed': 'Seed (empty = random)',
        'adv.seed_hint': 'random',
        'adv.reset_params': 'Restore defaults',
        'adv.tests': 'Tests',
        'adv.name_hint': 'name',
        'adv.color': 'Twitch name colour',
        'adv.no_side': 'no side',
        'adv.not_sub': 'not subscribed',
        'adv.vip': 'VIP',
        'adv.mod': 'Moderator',
        'adv.join': 'Join',
        'adv.fakes': 'Fake entrants',
        'adv.simulate': 'Simulate chat',
        'adv.simulate_stop': 'Stop chat',
        'adv.paste_hint': 'name [#colour] [melee|ranged] [t1|t2|t3] [vip], one per line',
        'adv.paste_add': 'Add list',
        'adv.sounds': 'Sounds',
        'adv.sounds_help': 'Each sound is a ZzFX number list: design one in the ZzFX editor and paste it here.',
        'adv.music_play': '▶ Music',
        'adv.music_stop': '■ Music',
        'adv.reset_sounds': 'Restore sounds',
        'adv.last_result': 'Data of the last result',
        'param.ranged_share': 'Ranged share without a pick (0–1)',
        'param.tick_ms': 'Player attack interval (ms)',
        'param.player_damage_min': 'Player damage min',
        'param.player_damage_max': 'Player damage max',
        'param.boss_hp': 'First boss HP',
        'param.boss_hp_from': 'First boss HP is',
        'param.boss_hp_from.fixed': 'fixed',
        'param.boss_hp_from.entrants': 'per entrant',
        'param.boss_hp_from.alive': 'per survivor',
        'param.boss_hp_per_entrant': 'HP per player (if not fixed)',
        'param.boss_hp_growth': 'HP growth per boss',
        'param.first_attack_ms': 'First attack after spawning (ms)',
        'param.attack_min_ms': 'Minimum gap between attacks (ms)',
        'param.attack_max_ms': 'Maximum gap between attacks (ms)',
        'param.boss_focus': 'Boss prefers the bigger side (0 = no)',
        'param.target_ratio': 'Share hit (0–1)',
        'param.target_base': 'Share hit of',
        'param.target_base.side': 'the side',
        'param.target_base.alive': 'everyone alive',
        'param.target_base.entrants': 'entrants',
        'param.min_targets': 'Minimum targets',
        'param.min_wipes_side': 'Minimum may hit a whole side',
        'param.min_wipes_side.yes': 'yes',
        'param.min_wipes_side.no': 'no',
        'param.respawn_ms': 'Time until the next boss (ms)',
        'param.max_duration_ms': 'Time limit (ms)'
    }
};

/** Languages with built-in texts. */
const DRAW_SHIPPED = Object.keys(DRAW_LANG);

/** Current language and its validated overrides. */
const drawTexts = { lang: 'pt-BR', overrides: {} };

/**
 * Whether a value looks like a language tag (pt-BR, en, es, zh-Hant…).
 *
 * @param {*} tag
 * @returns {boolean}
 */
function drawIsLanguageTag(tag) {
    return typeof tag === 'string' && tag.length <= 35 && /^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$/.test(tag);
}

/**
 * The language to use for an asked one: a shipped language (exact, any case,
 * or by its first part: pt → pt-BR), else the asked tag itself when it looks
 * valid (texts come from overrides, English for gaps), else English.
 *
 * @param {string} asked
 * @returns {string}
 */
function drawPickLanguage(asked) {
    if (!drawIsLanguageTag(asked)) {
        return 'en';
    }
    const lower = asked.toLowerCase();
    const exact = DRAW_SHIPPED.find(l => l.toLowerCase() === lower);
    if (exact) {
        return exact;
    }
    const base = lower.split('-')[0];
    return DRAW_SHIPPED.find(l => l.toLowerCase().split('-')[0] === base) || asked;
}

/**
 * The {placeholders} of a text, sorted.
 *
 * @param {string} text
 * @returns {string[]}
 */
function drawPlaceholders(text) {
    return (String(text).match(/\{\w+\}/g) || []).sort();
}

/**
 * Keeps only valid overrides: known keys, plain text up to 500 characters,
 * and every {placeholder} the default has.
 *
 * @param {*} texts - Flat object key → text (untrusted).
 * @returns {Object<string, string>}
 */
function drawCleanTexts(texts) {
    const out = {};
    if (!texts || typeof texts !== 'object' || Array.isArray(texts)) {
        return out;
    }
    for (const [key, value] of Object.entries(texts)) {
        const base = DRAW_LANG.en[key];
        if (base === undefined || typeof value !== 'string' || value.length > 500) {
            continue;
        }
        const needed = drawPlaceholders(base);
        const has = new Set(drawPlaceholders(value));
        if (needed.every(p => has.has(p))) {
            out[key] = value;
        }
    }
    return out;
}

/**
 * Switches the language of the texts.
 *
 * @param {string} lang - Language (see drawPickLanguage).
 * @param {object} [overrides] - Changed texts for it (validated here).
 */
function drawSetLanguage(lang, overrides = {}) {
    drawTexts.lang = drawPickLanguage(lang);
    drawTexts.overrides = drawCleanTexts(overrides);
    if (typeof document !== 'undefined') {
        document.documentElement.lang = drawTexts.lang;
    }
}

/**
 * Fetches a JSON file next to the page, giving up after a few seconds.
 *
 * @param {string} path - Relative path.
 * @param {number} [ms] - Timeout.
 * @returns {Promise<*>} The parsed JSON, or null on any failure.
 */
async function drawFetchJson(path, ms = 3000) {
    const abort = typeof AbortController !== 'undefined' ? new AbortController() : null;
    const timer = setTimeout(() => abort && abort.abort(), ms);
    try {
        const res = await fetch(path, { signal: abort ? abort.signal : undefined, cache: 'no-cache' });
        return res.ok ? await res.json() : null;
    } catch (e) {
        return null;
    } finally {
        clearTimeout(timer);
    }
}

/**
 * The text overrides published for a language (texts/overrides/<lang>.json);
 * none when missing, broken or slow.
 *
 * @param {string} lang
 * @returns {Promise<Object<string, string>>}
 */
async function drawFetchOverrides(lang) {
    if (!drawIsLanguageTag(lang)) {
        return {};
    }
    return drawCleanTexts(await drawFetchJson(`texts/overrides/${lang}.json`));
}

/**
 * Every language on offer: the shipped ones plus those with published
 * overrides (texts/overrides/index.json).
 *
 * @returns {Promise<string[]>}
 */
async function drawFetchLanguages() {
    const index = await drawFetchJson('texts/overrides/index.json');
    const extra = index && Array.isArray(index.languages) ? index.languages.filter(drawIsLanguageTag).slice(0, 50) : [];
    return [...new Set([...DRAW_SHIPPED, ...extra.map(drawPickLanguage)])];
}

/**
 * A number written the way the current language writes it (1,234 in
 * English, 1.234 in Portuguese).
 *
 * @param {number} n
 * @returns {string}
 */
function drawNumber(n) {
    try {
        return n.toLocaleString(drawTexts.lang);
    } catch (e) {
        // a language tag the browser doesn't know (published overrides)
        return n.toLocaleString('en');
    }
}

/**
 * A text by key, with {placeholders} filled in (numbers written in the
 * current language).
 *
 * @param {string} key
 * @param {Object<string, *>} [vars]
 * @returns {string}
 */
function drawT(key, vars = {}) {
    const local = DRAW_LANG[drawTexts.lang] || {};
    const text = drawTexts.overrides[key] ?? local[key] ?? DRAW_LANG.en[key] ?? key;
    return text.replace(/\{(\w+)\}/g, (m, name) => (!(name in vars) ? m : typeof vars[name] === 'number' ? drawNumber(vars[name]) : String(vars[name])));
}

/**
 * Fills the texts of a page: data-t (text), data-t-placeholder, data-t-title.
 *
 * @param {ParentNode} [root]
 */
function drawTranslatePage(root = document) {
    for (const el of root.querySelectorAll('[data-t]')) {
        el.textContent = drawT(el.dataset.t);
    }
    for (const el of root.querySelectorAll('[data-t-placeholder]')) {
        el.placeholder = drawT(el.dataset.tPlaceholder);
    }
    for (const el of root.querySelectorAll('[data-t-title]')) {
        el.title = drawT(el.dataset.tTitle);
    }
}

if (typeof module !== 'undefined' && module.exports) {
    module.exports = { DRAW_LANG, drawT, drawNumber, drawSetLanguage, drawCleanTexts, drawPickLanguage };
}
