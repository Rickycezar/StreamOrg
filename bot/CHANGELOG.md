# Bot changelog

Releases of the StreamOrg chat bot, newest first. The bot has its own
version (in `package.json`), separate from the site's, and each release is
tagged in git as `bot-v<version>`.

`package.json` → `streamorg.requiresMigration` names the newest StreamOrg
migration this version needs. Migrations only run when the site is
released, so a bot change that needs a database change is released
together with the site, site first; until the migration is applied the bot
waits (and says so in its health check and logs) instead of running.

## 0.8.6 — 2026-12-29

Needs migration 112, like 0.8.5. Released with StreamOrg 0.23.7.

### Changed
- Clips made with !clip are 60 seconds long unless the streamer sets
  another length (it was 30).

### Fixed
- A space between the prefix and the command ("! clip") no longer turns
  the command's own name into its text: "! clip" made a clip titled
  "clip", and custom commands with {target} answered to their own name.

## 0.8.5 — 2026-12-26

Needs migration 112 (StreamOrg 0.21.6, released with it).

### Fixed
- The fixed message of a planned stream is pinned while the channel is
  live and none of its contents is; until now only contents had theirs
  pinned.

### Changed
- Follows, subscriptions, bits and the other channel events are kept for
  12 months, as raids were.

## 0.8.4 — 2026-12-23

Needs migration 102 (StreamOrg 0.20.2, released first).

### Added
- Watch streaks: the big reply also goes every "big alert again" streams
  after the highest big streak, as the overlay shows it.
- Automatic shoutouts use the chosen shoutout overlay's chat reply when
  the streamer picked one.

## 0.8.3 — 2026-12-21

Needs migration 097 (StreamOrg 0.19.3, released first).

### Added
- After a clip made with the bot's account, the viewer also gets the
  link to allow clips under their own name, unless the streamer turned
  it off.

## 0.8.2 — 2026-12-21

Needs migration 096 (StreamOrg 0.19.2, released first).

### Added
- !clip lasts the streamer's chosen seconds (5 to 60, 30 by default).
- !clip can clip with the bot's account for viewers who have not allowed
  clips, or whose permission Twitch no longer takes, when the streamer
  switches it on and the bot's account allows clips.

## 0.8.1 — 2026-12-21

Needs migration 095, like 0.8.0 (no new one).

### Changed
- Twitch's /shoutout tries the bot first and, when Twitch says it is not
  a moderator in the channel, sends it with the streamer's own permission
  (StreamOrg 0.19.1 asks streamers for it). "Wait for Twitch's /shoutout"
  counts on either.

## 0.8.0 — 2026-12-21

Needs migration 095 (StreamOrg 0.19.0, released first).

### Added
- Fixed messages: posts a content's fixed message and pins it while the
  content is live (as a moderator, or with the streamer's permission),
  unpins it when it is over; the site wakes it right after "Send to
  Twitch".
- Automatic shoutouts wait for the stream's minimum time and viewers, or
  the maximum wait, and only answer the channel's own chat message.
- "Wait for Twitch's /shoutout" for automatic shoutouts.
- Follows the /shoutouts given on Twitch (channel.shoutout.create) so an
  automatic shoutout never repeats one.
- Auto messages can post their first message when the stream starts.

### Changed
- Raids are shouted out every time, about 5 seconds after the raid alert
  ends; manual and raid shoutouts count as given for the automatic one.

## 0.7.6 — 2026-12-21

Needs migration 092 (StreamOrg 0.18.9, already released).

### Changed
- `!prizes` names custom prizes (prizes that are not keys) by their name,
  next to the games, in a giveaway's list of prizes.

## 0.7.5 — 2026-12-21

Needs migration 090 (StreamOrg 0.18.8 is released first).

### Added
- Streams are recorded minute by minute: Twitch's viewer count, the
  people in the chat, messages and people chatting, and the category,
  each minute; and for each person, the minutes they were in the chat
  and when they chatted.
- A raid is kept with the category the raider was streaming and the one
  the channel was streaming at that moment.

### Changed
- Raids are kept 12 months, like the statistics (other events still 90
  days).

## 0.7.4 — 2026-12-16

Needs migration 086 (StreamOrg 0.18.4 is released first).

### Added
- Commands answer to their aliases (the other words set on the site).
  A command's main word always wins over another command's alias.

### Changed
- `!prizes` (`!premios`) with several giveaways running lists each one
  as the command to type: `!premios natal (Natal de Chaves) · !premios
  niver (Aniversário)`.

## 0.7.3 — 2026-12-15

Needs migration 083 (StreamOrg 0.17.4 is released first).

### Added
- `!clip`, made as whoever typed it, with their own Twitch permission
  (given once on their StreamOrg clips page; a streamer's channel
  connection works too). The words after the command become the clip's
  title. The bot waits for Twitch to finish the clip and posts its link.
  Who has not allowed clips gets the link to their clips page; when Twitch
  says no (offline, the channel limits who can clip or has clips off, too
  many clips at once, a clip that never finished) the chat hears why. On
  in every channel; each streamer may turn it off or keep some viewers
  from using it.
- Automatic shoutouts, set by each streamer on the bot's Shoutouts tab:
  the channels on their list get a shoutout the first time they chat in
  each live (once per live, even across restarts), and anyone who raids
  when the streamer asks for it. They show on the shoutout overlay too.
- Twitch's own /shoutout along with the chat message, for automatic
  shoutouts and for the shoutout overlay's commands when asked. The bot
  must be a moderator in the channel and its account connected again with
  the new permission; Twitch's refusals are logged with the reason.

## 0.7.2 — 2026-12-15

Needs migration 081 (StreamOrg 0.17.3 is released first).

### Changed
- `!prizes` names the giveaway's games (the ones still to win first, three
  at most, then how many more) with `{games}`, and says the prizes are not
  announced yet when the giveaway has none, instead of linking an empty
  page.
- `!profile` asked by someone about themselves, without a public page,
  tells them where to turn it on (their /me/public page, on the
  streamer's language domain).

## 0.7.1 — 2026-11-30

No new migration (still needs 074; StreamOrg 0.15.1 is released first).

### Changed
- Shared chat (Twitch's "Shared Chat"): the bot's messages stay in its
  own streamer's chat, except the giveaways' (entries, the giveaway and
  prize commands, and the messages StreamOrg posts, like winners' links),
  which every channel of the shared chat sees.
- Viewers of the other channels of a shared chat may still enter the
  giveaways and ask for their prizes, and nothing else: their messages no
  longer run other commands, alerts or shoutouts, nor count for the
  statistics.

### Fixed
- Subs, gifts and other notices from another channel of a shared chat were
  recorded as this channel's events.

## 0.7.0 — 2026-11-26

Needs StreamOrg migration 074 (StreamOrg 0.14.0, released first).

### Added
- Follows reach StreamOrg's new events overlay: each follow the bot sees
  is sent to the channel's enabled events overlays (everything else they
  show, they read from chat themselves).

## 0.6.0 — 2026-11-22

Needs StreamOrg migration 070 (StreamOrg 0.13.0, released first).

- `!profile` (`!perfil` in Portuguese): the link to someone's public
  StreamOrg page, the sender's or the viewer named after the command
  (`!perfil @name`); when that viewer has not turned a public page on, the
  command's "none" message says so. Streamers rename or turn it off like
  the other built-ins.

## 0.5.3 — 2026-10-14
- `!today` and `!week` name each content by its games, in order ("Hades +
  Celeste"), or by its Twitch category when it has none; the title only
  when it has neither.

## 0.5.2 — 2026-10-14
- `!heartbeat` ends with the bot's version (" · v0.5.2") when the streamer
  or a moderator types it, added after the reply's own text so no wording
  can drop or change it. Viewers get the usual reply.

## 0.5.1 — 2026-10-14
- The join command (`!join` / `!participar`) is hidden for now: never
  answered, and the giveaway list no longer says how to enter by chat.

## 0.5.0 — 2026-10-14
- Speaks each streamer's language: the default commands are per language,
  English filling any gap. A custom command keeps its trigger when a new
  built-in comes with the same one.
- New commands: giveaways (`!giveaway`, `!join <keyword>` records chat
  entries, `!prizes <name>` links the public prize page), schedule
  (`!today`, `!week`) and `!watchtime`. Each has further messages for the
  other outcomes; an empty one says nothing.
- Everything it says goes through a queue per channel: at most one
  message a second and 20 per 30 seconds, a command typed many times at
  once answers once, and replies that waited over a minute are dropped.
  Long lists go in several messages.
- Posts what the site asks it to (the giveaway page's "Post in chat")
  within a second (NOTIFY streamorg_bot, 'outbox').
- Records the channel's events (subscriptions, gifts, bits, raids, watch
  streaks, charity, and follows where the streamer or the bot as a
  moderator may see them) for Stream tools → Events; chat notifications are
  now subscribed in every channel it reads.
- Once a day, for the channels an administrator chose, compares the
  follower list to notice unfollows.
- Needs the site's 047_bot_giveaways_events migration.

## 0.4.1 — 2026-10-12
- Lead Moderators count as moderators (Twitch gives them a
  lead_moderator badge instead of moderator), for commands, shoutouts
  and alerts.
- Shoutouts it does not answer are logged with the reason (not one of the
  overlay's roles, no channel with that name).

## 0.4.0 — 2026-10-09
- Answers custom alerts fired from chat (each alert overlay's command and
  roles, at most every 5 seconds per command) with the alert's reply.
- Answers shoutouts (the shoutout overlay's commands, by its roles) and
  watch streaks shared in chat with the replies set on the streamer's
  overlays; watch streaks come from chat notifications, subscribed to only
  in channels with such a reply. Needs the site's 045_overlays migration.
- Waits for the migration it needs (`requiresMigration`) before starting,
  and says which one, instead of running against an older database.

## 0.3.0 — 2026-10-06
- Runs on Twitch's chat API (EventSub conduit and the Send Chat Message
  endpoint) with the Chat Bot badge; in each channel the streamer either
  grants channel:bot or makes the bot a moderator.
- Built-in heartbeat command, per-streamer custom commands with
  cooldowns and permissions, and timed messages (an interval and a
  minimum number of chat messages between posts).
- Viewer statistics while a channel is live: chat messages and
  estimated watch time per viewer, kept for 12 months.
- Re-checks a channel after its owner reconnects Twitch; admins can add
  the bot to a channel.
