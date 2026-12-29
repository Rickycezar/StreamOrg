# Changelog

Every release of StreamOrg, newest first. Versions follow
[semantic versioning](https://semver.org/): `major.minor.patch`. The running
version is in the `VERSION` file, shown in the account menu and in
Administration, and each release is tagged in git as `v<version>`.

## 0.23.7 — 2026-12-29

### Changed
- Clips made with !clip are 60 seconds long unless the streamer sets
  another length on the bot's page (it was 30).

## 0.23.6 — 2026-12-27

### Added
- `bin/restart_notice.php`: before a server restart, the chat bot warns the
  channels live at that moment, in the streamer's language, and tells them
  when it is back or when the restart was called off. It has little faith
  in the admin.

## 0.23.5 — 2026-12-27

### Fixed
- The home page and the battle draw's page tell search engines and link
  previews their own address; since 0.14.0 they gave a folder of the
  server instead.

## 0.23.4 — 2026-12-26

### Fixed
- The dashboard no longer ends in a large empty space in Chrome when many
  contents have no date. Similar scrolling lists got the same protection.

## 0.23.3 — 2026-12-26

### Fixed
- On phones, pop-ups fit the visible part of the screen: with the
  browser's address bar showing, their title and buttons were cut off.
  The notifications list and the collab chat got the same fix.

## 0.23.2 — 2026-12-26

### Fixed
- Signing in with a password: a form sent twice (a double tap on a phone)
  no longer covers the dashboard with "the page expired", and a sign-in
  page left open for long still works.
- Reload on the "page expired" screen goes back to the page the form was
  on; for some forms it opened an address that does not exist.

## 0.23.1 — 2026-12-26

### Fixed
- A hosted game opens again at its folder address (/games/boss-draw/),
  which answered "not found" since 0.21.1. Battles in giveaways were not
  affected.

## 0.23.0 — 2026-12-26

### Added
- Twitch's own numbers next to yours: every hour StreamOrg adds up the
  live streams of the categories its streamers use (how many, their
  viewers and the median), in all languages and in Portuguese, and keeps
  the sums for 12 months. No channel is stored.
- A stream's page compares each category with Twitch at the same hours;
  Global and Categories show the average of the hours collected. Where
  nothing was collected at the time, the closest hour is used, with its
  date. Portuguese shows for channels that stream in it.

### Changed
- Global statistics no longer show how many channels are counted.

### Upgrade notes
- Run the migrations (113). The container collects by itself; elsewhere,
  run `php bin/twitch_hours.php` every minute.

## 0.22.0 — 2026-12-26

### Added
- Statistics → Global, for streamers: the average and the median of every
  channel on StreamOrg next to your own numbers (stream length, streams a
  week, viewers, people, chat), when channels are live, and how the
  audience of each category compares. It covers 90 days, is updated every
  Monday and names no channel.

### Changed
- The privacy page says that the numbers of all channels are combined into
  these statistics.

## 0.21.6 — 2026-12-26

### Fixed
- A stream's own fixed message is pinned in chat while the channel is live
  and no content is on stage; a content's message takes its place, and it
  comes back when the content finishes (with bot 0.8.5).
- When a category change ends a content and starts no other, the channel
  gets its stream's title and tags back. The category stays, and a title
  typed by hand is never replaced.
- With the same game planned more than once, the content planned in the
  stream on air starts first.
- Statistics: every raid, supporter, event, giveaway and stream of the
  period is listed; the lists used to stop at the first few.

### Changed
- Follows, subscriptions and bits are kept for 12 months instead of 90
  days, like raids and the rest of the statistics.

### Upgrade notes
- Run the migrations (112), then release bot 0.8.5.

## 0.21.5 — 2026-12-26

### Added
- Chat bot → Commands: a button on each of your own commands turns it on or
  off, without opening its form.

## 0.21.4 — 2026-12-26

### Added
- The styles Material, Solid, Glass and Bold also come in Classic, Ember,
  Coral and Blossom, light and dark: seven colours in every style.

### Changed
- Picking a style starts on the colour in use, when the style has it.

## 0.21.3 — 2026-12-26

### Added
- Chat bot → Timed messages: a button on each message turns it on or off,
  without opening its form.

## 0.21.2 — 2026-12-26

### Added
- Four new styles in Profile → Appearance: Material, Solid, Glass and Bold,
  each with its own colours, light and dark. The themes there were are now
  the style Essential. The picker asks for a style, then its colours.
- A Cancel button in the pop-ups that add content, keys, collabs, embargoes
  and streamers, and their buttons stay in sight while scrolling.

### Fixed
- The button bar of the edit pop-ups fills the whole width and no longer
  jumps at the end.
- In card view, only the column being sorted looks selected.
- Phones: key bundles, new stream and title prefixes no longer run off the
  screen, the notification panel is not cut off, and tabs that scroll start
  with the current one in sight.
- "Report a bug" no longer shows an empty screenshot box.
- The Columns button is a small button on lists without a header.

## 0.21.1 — 2026-12-25

### Added
- Administration → Usage → Security: suspicious addresses (several
  different names, or many tries on the same one), names that are real
  accounts, and what scanners look for.
- `robots.txt`, keeping personal links and overlays out of search engines.
- A link to the source code in the landing page's footer.

### Changed
- A name typed in a failed sign-in that is no account's is encrypted and
  erased after a day, unless its address proves suspicious.

### Fixed
- Requests for missing `.php` files reach the security log.
- Two tables of the security screen ran off the screen on phones.

## 0.21.0 — 2026-12-25

### Added
- Administration → Usage: how StreamOrg is used, by section (overview,
  planning, chat bot, vault, giveaways, game, access, security), with
  charts that open a day's detail and a switch to include administrators.
- Page visits are counted per area and day, on StreamOrg's own server.
- Sign-ins and failed sign-ins are kept for 90 days, to protect accounts.

### Changed
- The privacy policy is clearer and more complete, and the text shown
  before deleting a viewer profile says which histories remain.
- Overlay fonts are served by StreamOrg instead of Google Fonts.

## 0.20.2 — 2026-12-23

### Fixed
- The stream form dims while it saves, and the calendar dims while it
  loads or saves, so nothing is clicked twice meanwhile.
- Watch streak overlay: big streaks are picked from the numbers Twitch
  announces (3, 7, 10, then every 5); other numbers never showed.

### Added
- Watch streak overlay: "Big alert again" repeats the big alert every
  5 to 50 streams after the highest big streak.
- Automatic shoutouts: the message can be a shoutout overlay's chat
  reply instead of its own text.
- Twitch tags and the big streak picker share the same chip look.

## 0.20.1 — 2026-12-23

### Fixed
- "Give a key": the viewer field comes first, above the list of keys,
  so it is never scrolled out of sight.
- Custom prizes: the gap between a prize's status and its buttons in the
  table is gone.

## 0.20.0 — 2026-12-23

### Added
- Streams group contents: every dated content belongs to a stream on the
  calendar. Streams planned by hand keep their title, category, tags and
  fixed message; the others are made around their contents and go away
  when empty. Two streams never overlap.
- When a change would make two streams overlap, a window shows four ways
  out (move one earlier, move the other later, or join them keeping
  either one's details), each with a picture of the result.
- The calendar's Streams view: reorder a stream's contents, drag them
  between streams, to a free day or back to the undated list. On phones
  an undated item drags after a long press, so swiping still scrolls.
- The stream form: Twitch category (Just Chatting by default), a tag
  picker with suggestions from the channel, past streams and the
  category, and one-click buttons to reuse the last title and fixed
  message. Profile → Defaults has a "New streams" card for these.
- Home panel: choose which of today's streams a content goes into, and
  send any stream to Twitch. A stream that ran past its planned end
  stays listed while it still has planned content.
- Going over time on Twitch: while a content is still live past its
  planned end, it grows, and what comes after it moves later, pushing
  the next streams as far as needed. When it ends, it is cut back to its
  real end.
- Game details: synopsis, Steam news, developers, publishers and price.
- Content page: an Archived tab with its own search; the "Date
  conflicts" and "Next 7 days" tiles now filter the list.

### Changed
- The content list no longer has Cancelled and Finished filters; those
  contents are in the Archived tab.
- Counters can count per stream, and finished contents keep their
  numbers.

## 0.19.3 — 2026-12-21

### Changed
- !clip's settings (clip length, clipping with the bot's account, who
  can't use it) now sit inside the !clip command's own card, saved with
  it. Changing only these settings keeps the command's default texts.

### Added
- "Also send them the link to allow clips under their own name": when
  the bot's account clips for a viewer, the bot posts the clip and then
  the link to allow clips (on by default).

## 0.19.2 — 2026-12-21

### Added
- !clip settings on the Commands tab: the clip's length (5 to 60
  seconds, 30 by default), and an option to clip with the bot's account
  for viewers who have not allowed clips (Twitch then shows the bot as
  the clipper). The bot account must be connected again on the admin
  page for it.
- The home page's missing-permissions notice also comes up as a popup,
  once per version; "Later" keeps it away until the next one, while the
  notice stays on the page until the permissions are given.

## 0.19.1 — 2026-12-21

### Added
- Twitch's /shoutout no longer needs the bot to be a moderator: when it
  is not one, the bot sends it with the streamer's own permission (a new
  one StreamOrg asks for at sign-in). "Wait for Twitch's /shoutout" works
  that way too.
- The home page asks streamers to update their Twitch permissions when a
  new feature needs one they have not given yet, listing what does not
  work until they do, with a button to approve them.

## 0.19.0 — 2026-12-21

### Added
- Fixed message on content: tick "Pin a message in chat while this
  content is live" and write it. The chat bot posts it and pins it when
  the content starts (right after "Send to Twitch", or when the category
  starts it), and unpins it when the content is over. It pins as a
  moderator, or with the streamer's own permission when the bot is not
  one.
- A content started by its category, never sent through StreamOrg, now
  gets its title and tags sent to Twitch too (the category is kept).
- Automatic shoutouts wait for the stream: a minimum time into it with a
  minimum number of viewers (30 minutes and 10 viewers to start with), or
  a maximum wait after which the viewer count no longer matters (60
  minutes). A sentence under the numbers says what they mean.
- Automatic shoutouts are given once per stream, and skipped for a
  channel already shouted out in it by a !sh, !s2 or !so, a raid, or a
  /shoutout given on Twitch by the streamer or a moderator.
- "Wait for Twitch's /shoutout" (off to start with): an automatic
  shoutout shows only once Twitch accepts its /shoutout, else it tries
  again with the channel's next message. The page warns that it can look
  as if the bot were failing.
- Raids are always shouted out, about 5 seconds after the raid alert
  leaves the screen.
- The Shoutouts tab is locked until there is a shoutout overlay switched
  on and the Twitch connection has every permission StreamOrg asks for,
  with a button for each.
- Auto messages can post their first message as soon as the stream
  starts ("Post the first one when the stream starts").

### Changed
- Twitch asks streamers once more for their permission at their next
  sign-in (pinning messages in chat), and the bot's account must be
  connected again on the admin page.
- Giveaways: "Winner picks a prize" names the mode better, and the prize
  texts and the `!prizes` description mention the custom prizes.

## 0.18.10 — 2026-12-21

### Changed
- A custom prize's answer is sent once and can no longer be changed:
  the winner is asked to confirm before sending, then sees the answer
  as sent, with its date. The Giveaways guide says so.

## 0.18.9 — 2026-12-21

### Added
- Custom prizes: prizes that are not keys, in a new Custom prizes tab of
  the vault. Each has a name, an optional description and a picture (one
  of 24 icons or an uploaded image), and gives the winner a secret (a
  gift card code, a link), instructions, or a question to answer (an
  address for shipping, say). Templates to reuse them; a template of a
  secret never keeps the secret.
- Custom prizes in giveaways: "New custom prize" on a giveaway, or "Add
  prizes". Winners see their picture and kind on the claim page, then
  the secret, the instructions or the question with a box to answer, and
  keep them in "My prizes". The public prize page shows the picture,
  kind and description, never the text.
- Answers come back to the streamer, kept encrypted: on the giveaway
  page and in Given keys, with a copy button, blurred in streamer mode.
  The bell tells when one arrives; the answer itself never goes into a
  notification or an e-mail.
- Give sends a custom prize to one person too, without a giveaway.
- A Delisted badge on Steam keys whose game the Steam store no longer
  lists. StreamOrg never swaps the game for another.
- Administration → Games: an Actions menu, and a game picked for a key
  or content is quietly refreshed in the background.

### Changed
- The key pickers (giveaway prizes, Give, transfers, bundles) have tabs
  for game keys, StreamOrg looks and custom prizes, and quick filters
  for games with more than one key and for sealed keys. Custom prizes
  are never offered for transfers.
- The Give form uses the same picker; the vault's Give button opens it
  with that key chosen.
- In dialogs, the submit buttons stay at the bottom while the form
  scrolls.
- Given keys → By person counts custom prizes apart from keys.
- The Keys and Giveaways guides explain custom prizes, the picker tabs
  and filters, the Delisted badge and answers.

## 0.18.8 — 2026-12-21

### Added
- A page for each stream (from "Streams in detail" on the statistics):
  what stood out (against the 10 streams before it, how each category
  did, how many of each raid's people stayed and followed, newcomers and
  who came back, regulars who missed it, how long the chat took to fill,
  the biggest drop, the ending, giveaways), the numbers with comparison
  arrows, the chat through the stream, categories and content, events,
  giveaways and everyone in the chat. Previous and next stream links.
- Streams are recorded minute by minute (with bot 0.7.5): the chat, its
  messages and how each category did, minute by minute. Twitch's viewer
  count and each person's own timeline are recorded too, to be shown
  later.
- Auto shoutouts: suggestions from the shoutouts given in the channel in
  the last two weeks that are not on the list, to add one by one or all
  at once.
- Profile → Appearance → Text size: Normal, Large, Larger or Huge, on
  every device. Overlays, games and the viewer area are not affected.
- Given keys: a search by person, Twitch account or game, and a "By
  person" view adding up the keys each one took, as direct gifts and as
  giveaway prizes, with the links still waiting.
- boss-draw 1.6.1: the winner screen's confirm button always takes a
  click, the title is never under the prize ribbon, and a new font.

### Changed
- Key vault: StreamOrg looks are listed apart from game keys.
- Raids are kept 12 months (other channel events still 90 days), so the
  raids whose people stay can be compared over time.

### Fixed
- A key that left your vault (sent or given away) can come back to it,
  won as a prize or sent back, instead of being refused as a duplicate.

## 0.18.7 — 2026-12-17

### Changed
- Followers and viewers: lists loaded today are marked "today", and a
  second button loads only the raiders' lists that are missing or were
  not loaded today.

## 0.18.6 — 2026-12-17

### Added
- Administration → Channels → a channel → Followers and viewers: loads,
  on demand and with a progress bar, the channel's follower list and
  those of the StreamOrg channels that raided it in the last 30 days,
  then crosses them with the viewers of that time: who follows and who
  does not, who chatted or only watched, time watched, days and streams,
  who followed after coming, and the raids people came with (confirmed
  in the raider's chat, following the raider). A new load keeps the last
  complete list until it finishes.

## 0.18.5 — 2026-12-17

### Fixed
- The page no longer stays dimmed and locked after a button that works
  in the background: "Today" in the content form and on the dashboard,
  sending a plan-together chat message, and refreshing a game or a
  streamer.

## 0.18.4 — 2026-12-16

### Added
- Chat bot commands can answer to other words too ("Also answers to",
  up to five per command, built-in or custom). None are added by
  default; a word another command or an overlay answers to is refused.
- Giveaways: finished and canceled giveaways move to an Archived tab.
- The giveaway keyword fills in from the name (change it if you like),
  and the field explains what viewers type in chat.

### Changed
- An archived giveaway frees its keyword for a new one.
- "!prizes" (!premios) with several giveaways running lists each as the
  command to type with its keyword and name.
- Battle: "Apply to the game" sits at the top of the options and stays
  in view while scrolling them.

### Database
- 086_bot_command_aliases: extra words for bot commands.
- 087_giveaway_keyword_active_only: keywords unique among active
  giveaways only.
- 088_prizes_list_keywords: the default !prizes question fits the new
  list.

## 0.18.3 — 2026-12-16

### Changed
- Administration → Users: the keys count only game keys (not look codes
  or keys passed on), says how many were typed in, came from other
  streamers or from StreamOrg, and opens into their statuses.
- A user's details split their keys by where they came from (prizes
  apart) and list look codes on their own.

## 0.18.2 — 2026-12-16

### Changed
- Statistics: average viewers and peak are drawn through the days that
  had a stream, not dropping to zero on days off, in the day-by-day chart
  and the small trend lines.
- Statistics: viewer hours, messages, follows, subs and bits also show
  how much each stream brought, with its own change against the period
  before, so fewer streams no longer reads as a worse channel.
- English texts say "streams" instead of "lives".
- Administration → Users: administrators are left out of the accounts
  on the same networks.

## 0.18.1 — 2026-12-16

### Added
- Administration → Users can be sorted by any column and shows each
  account's content, keys, giveaways, chat bot and sign-in networks.
  Email, language and created start hidden (Columns brings them back).
- Each user has a details page: sign-ins and the networks they came
  from, the chat bot (setup, what it answered in the last 14 days, its
  log), content, vault and giveaways, and chat participation in their
  own channel and others.
- Accounts that signed in from the same network (an IPv4 address or an
  IPv6 /64) are flagged and grouped, with viewer profiles seen there, to
  spot one person behind several accounts. Private addresses never count.

### Changed
- Privacy policy: sign-in and e-mail confirmation addresses are also
  used to spot one person behind several accounts.

## 0.18.0 — 2026-12-16

### Added
- Won a prize and you stream on StreamOrg too? "Send to my StreamOrg
  vault" on the claim page puts the key in your vault sealed: nobody sees
  the code on the way, not even you, until you reveal or activate it.
- "Activate on Steam" (and GOG) in the vault opens the store's redeem
  page with the key filled in, then asks whether it worked and marks the
  key used. Sealed keys warn first, since activating reads the code.
- Administration → Games → Missing hashtags offers the hashtags creators
  already used for each game in Keymailer content, one click to use.

### Changed
- Very long game names are cut with "…" (whole name on hover) on the
  dashboard, content, collabs, embargoes, statistics, claim pages, lists
  and pickers.
- Every "How it works" guide brought up to date with today's screens and
  features.
- Privacy policy updated: who sees channel statistics (moderators you
  let in), what !clip keeps, what a viewer area holds, and how long each
  thing is kept.

### Database
- Migration 085: prizes sent to a vault, and keys that came from a prize.

## 0.17.6 — 2026-12-16

### Fixed
- Forms in pop-up windows (new content, giveaways, keys to give, winners,
  embargoes, streamers, collabs, bot commands…) no longer lose what was
  typed when they are refused: they are sent in the background, the
  window stays open with everything in it and says why, and a form that
  was taken goes on as before.
- While a page or a form loads, the page is dimmed with a loader and
  can't be clicked or typed into, so nothing is clicked twice or by
  accident. Pages show once their fields are set up (no more bare search
  boxes), and no longer wait for every picture before that.
- Searching a list while typing waits for a pause, never reloads for
  the same words, and keeps the letters typed while the list reloads.
- Administration → Games opens much faster: one form of each kind
  instead of three per game, and search boxes made only when used.

### Added
- Administration → Games: "Missing hashtags" fills in the hashtags of
  the games with keys from a site that asks for them (Keymailer), several
  at once; only the ticked ones are saved.

## 0.17.5 — 2026-12-15

### Fixed
- The clips page and the statistics moderators see named streamers by
  their account name; they show the Twitch channel only.
- A look given to many viewers at a set date and time went only to who
  fit the criteria when it was set. It now waits as a scheduled gift and
  goes to whoever fits them when the moment comes (given the first time
  anything reads looks after it, no timer needed). Administration →
  Looks → Everybody lists the scheduled gifts, with how they went, and
  can cancel the ones still waiting.

## 0.17.4 — 2026-12-15

### Added
- `!clip`, made as whoever typed it: viewers allow it once on their clips
  page (now open; the permission can be taken back there, and Twitch is
  told), streamers with their channel connection. The words after the
  command become the clip's title; the bot posts the clip's link and says
  why when Twitch refuses. On in every channel with the bot; streamers
  can limit it like any command or keep some viewers from it
  (Chat bot → Commands). Needs bot 0.7.3.
- Automatic shoutouts (Chat bot → Shoutouts): the channels on the list
  the first time they chat in each live, and anyone who raids when asked,
  with the shoutout overlay's card and, optionally, Twitch's /shoutout.
  The shoutout overlay can send Twitch's /shoutout with `!so` too.
- Administration → Ignored accounts: the accounts the viewer statistics
  leave out, editable, starting with the chat bots left out before.

### Changed
- Streamers' Twitch connection asks for the clip permission too: older
  connections are asked to connect again. The bot's account asks for
  Twitch's /shoutout permission: an administrator connects it again.
- The privacy policy explains the clip permission.

## 0.17.3 — 2026-12-15

### Added
- Two more kinds of key: demo and playtest. Playtest keys for games not
  out yet are marked as playable early, like pre-release ones.
- Looks given to many viewers at once can wait for a date and time: they
  are given right away but only count as owned from that moment, with
  nothing to run then. A viewer's admin page shows what is still waiting.

### Changed
- Review keys are now called pre-release keys.
- The vault opens on the last search, or on the available keys the first
  time; Clear shows everything, and is remembered too.
- The chat bot's default `!prizes` names the giveaway's games and says when
  a giveaway has no prizes yet; `!profile` tells someone without a public
  page where to turn it on (needs bot 0.7.2).

## 0.17.2 — 2026-12-15

### Changed
- Signing in looks like the streamer sign-in again: one light card that
  turns over between the viewer's side and the streamer's (the sign-in
  form itself), from its corner. The link that brought someone decides
  which side faces up, so streamers' pages open straight on the form.
- The viewer pages' "Sign in" button goes straight to Twitch and comes
  back to the same page.

## 0.17.1 — 2026-12-15

### Added
- "Who's signing in?": /login is one card that flips between the viewer's
  side (prizes, the battle, their look, signing in with Twitch) and the
  streamer's, so viewers stop making streamer accounts by mistake.
  /login?as=viewer and /login?as=streamer open each side directly.
- A viewer's way in on every viewer page: a sign-in button in the header,
  "See my prizes" on giveaway pages, a viewer-area button on the home
  page (also on phones), and a pointer on the streamer sign-up form. A
  signed-in viewer is greeted by name on the home and battle pages.
- Viewer profile picture: upload one, copy the Twitch one, or remove it.
- Administration → Users: streamer accounts that look like viewers, with
  "Viewer only" to switch the streamer side off and keep the viewer side.
- Administration → Maintenance: lock the site (only the home page, and
  the viewer area if left open), with addresses that are never locked,
  a message, an administrators' way in, and `bin/maintenance.php`.
  Games, overlays and Twitch notifications keep working.

### Changed
- One vocabulary: every streamer action says "streamer"; the Twitch link
  screen leads with "Continue as a viewer".
- Signing in as a streamer drops another person's viewer session in the
  same browser.

## 0.16.0 — 2026-12-15

### Added
- Statistics for streamers (menu → Statistics): their own channel's
  overview, audience, a page per viewer, and categories, compared only
  with the channel's own normal. Nothing from other channels shows.
- Moderator access: a streamer can let moderators see their channel's
  statistics by Twitch name. Moderators sign in with Twitch in the viewer
  area and get a Statistics tab for those channels only.
- Battle draw 1.6.1 rebuilt: Santa's own finale, "Entrega Explosiva"
  (gifts), with its sound and a Christmas theme. Like the healer's,
  owning Santa includes his finale.

### Changed
- The administrators' channel, audience and category pages share the same
  scoping as the streamers' pages; a few channel filters were tightened so
  a category only counts lives of the same channel.

## 0.15.6 — 2026-12-15

### Changed
- Runs on PHP 8.5 (8.2 stops getting security fixes at the end of the
  year). Image handles and connections are now released the PHP 8.5 way,
  and one list filter no longer uses an empty value as a key.

## 0.15.5 — 2026-12-08

### Added
- Administration → Viewers: everyone in the channels' chats, searchable
  and filtered by channel and category, and a page for each viewer with
  their participation channel by channel (lives, time in chat, messages,
  follows, support, giveaways), day by day, when they are in the chats,
  their categories, lives and history.
- Administration → Categories: the Twitch categories on every channel or
  one, with how each did against each channel's own level (people in chat
  at once, new people per hour, how many came back, follows per hour), a
  growth map of categories × channels, and a page for each category.
- Channels: each channel's whole audience, by segment (talked, only
  watched, new, returning, regulars, supporters), category and name;
  viewers and categories on a channel's page open their own pages.

## 0.15.4 — 2026-12-08

### Added
- Administration → Channels: statistics for every connected channel, with
  totals, a day-by-day chart, rankings and a sortable table, plus a page for
  each channel (switch between them from the page) with insights, charts
  day by day and live by live, a week heat map, categories, audience and
  loyalty, every live in detail, top viewers, support, raids, giveaways and
  the account's tools. Periods of 7, 30 or 90 days or 12 months, compared
  with the period before while that one is still kept.

## 0.15.3 — 2026-12-02

### Fixed
- Overlays: chat messages from viewers without badges showed nowhere (the
  chat widget dropped them, along with their cheers, subs and watch
  streaks) and filled the browser console with errors.

## 0.15.2 — 2026-12-01

### Fixed
- A giveaway's prize page shows the prizes in the order the streamer put
  them in (it sorted them by name), so the first prize in that order is the
  featured one; several keys of the same game no longer jump ahead.
- StreamOrg's voice: when a reading cannot be saved on the server, the
  overlay uses the computer's voice instead of getting a broken answer.

## 0.15.1 — 2026-11-30

This release has database migrations (075: fairer draws; 076: the events
overlays use StreamOrg's voice) and a new app to deploy, the voice service
(see the server setup).

### Added
- Content list: "Duplicate" opens a new content form filled with that
  content's title, platform, game, category, key, embargo, length and
  notes; its start, deadline and status start fresh.
- StreamOrg's voice: the events overlay reads bits and subs aloud with a
  natural voice made on StreamOrg's server (Piper, the new `tts/` app),
  which OBS always captures; the computer's voice remains as a choice and
  as the fallback. Voices: Faber, Cadu and Jeff (Portuguese), Linda and
  John (English), Dave and Ald (Spanish). Saved events overlays switch to
  it (migration 076).
- Events overlay: reading aloud can announce what happened first ("… cheered
  500 bits and said: …", "… has been subscribed for 12 months and said:
  …"), with sentences the creator can change.
- Each drawn winner keeps how many people were in that draw, so draws can
  be checked for fairness later.

### Changed
- The game catalog (and Administration's games) no longer lists the entries
  StreamOrg keeps for game looks given as prizes, nor offers them when
  searching for a game.
- Events overlay: a message is read aloud after the alert's sound ends, and
  the alert stays on screen until it has been read.
- Shared chat (Twitch's "Shared Chat"): the overlays no longer react to
  subs, gifts, bits, raids or commands from the other channels. The chat
  overlay still shows their messages, unless "Show messages from other
  channels in a shared chat" is turned off. Giveaways and the battle draw
  still take their viewers.
- Draws: who already won a giveaway is left out of its later draws by
  default, for every creator ("Leave out who already won" can still be
  turned off), and a winner who renamed on Twitch stays out too.
- Game looks administration: a finale that comes with a hero (the
  Priestess's Angel Choir) is no longer offered to give, put in codes or
  give to everybody; the looks list says which hero it comes with.
- Battle draw 1.6.1 rebuilt: the Healer is now the Priestess; which winner
  gets which prize is drawn at random (no longer by who joined first), and a
  seed typed under Advanced replays that draw.

### Fixed
- A battle draw's result can no longer be recorded twice (a second
  "confirm" while the first was still saving).

## 0.15.0 — 2026-11-30

### Added
- A hero can bring a victory finale of their own (the game's manifest
  says so): it always plays for that hero, the game profile shows it in
  place of the finale choice for that side, and owning the hero includes
  owning it.

### Fixed
- Checking a code for a finale tied to a hero of one side only (like a
  ranged-only hero) previews it on that side, with that hero.

### Changed
- Battle draw 1.6.1 rebuilt: new heroes Healer (ranged, with her own
  finale, Angel Choir) and Succubus, a new finale (Dark Pact, with its
  own music), and the Adventuress free for everyone. New heroes and
  finales are not free: given, redeemed or bought.
- A giveaway's public prize page shows the prizes as big cards of the
  game's own art: its background, logo and box art, the platform, the
  developer and year, and a few words about the game; several keys of
  the same game are one card ("3 keys"), a bundle shows the games it
  includes, and the first prize still in play is featured. The page
  opens on a banner of the prizes' art with how many games are to win;
  the prizes already won follow, quieter, with the winner's name.

## 0.14.2 — 2026-11-27

### Fixed
- Viewers saw a streamer's own name (the one typed when signing up, often
  their real name) on public giveaway pages, the claim page and their
  prizes; they now see the streamer's Twitch channel (the account
  connected to StreamOrg, else the channel set in the profile, else the
  StreamOrg username), as key transfers already did.

## 0.14.1 — 2026-11-26

### Changed
- Viewer count overlay: two more themes, "Plain" (the dark pill with no
  border) and "Fluid" (no pill: the whole counter is one morphing blob,
  the eye, the number and the label stacked inside, the blob pulsing
  while live); "Clean" loses its
  side stripe. Its suggested size is now 560 × 320, so the preview and
  OBS show it whole.
- Events overlay: "Clean" loses its side stripe.

## 0.14.0 — 2026-11-26

This release has database migrations (073: chatters' Twitch pictures for
the chat overlay; 074: the events overlay's signals and the viewer
count). Release the chat bot after it (it sends follows to the events
overlay and needs 074).

### Added
- Chat overlay, new themes "Pastel" (a pastel-night look: names in a
  cyan-to-pink gradient above dark bubbles, badges in a floating chip,
  gradient bubbles for highlights, sparkles) and "Pastel compact" (the
  name in a dark chip, the message as plain text). The alert, shoutout
  and watch-streak overlays get "Pastel" too.
- Chat overlay options, all off by default (existing chats look as
  before): text direction (right-to-left for Hebrew, Arabic…; each
  message also keeps its own direction), newest messages at the top,
  chatters' Twitch pictures (served by StreamOrg, kept a day: migration
  073; in "Speech bubbles" the picture sits beside the bubble), the line a message replies to, big emotes when a message is only
  emotes, marking a chatter's first message in the channel, highlighting
  messages from chosen roles, entry effects (the name typed letter by
  letter, emotes popping in), boxes with the last emote and its combo
  (×N), "… is typing" a moment before each message, and the largest GIF
  size. New test buttons: bits, first message, reply, emotes only.
- Events overlay (1200 × 500, placed anywhere in OBS): a card for each
  follow, sub and resub, gifted sub, cheer and raid, in five themes
  (classic, clean, neon, pastel, and "fluid": the picture and the number
  in morphing colour blobs, like the shoutout's), each
  kind with its own moment: a beating heart for a follow, a badge with
  the months and the tier for subs, a gift box that pops open with the
  count, a gem in the colour of the amount, a raid charging in with the
  viewers; the chatter's Twitch picture (or their initial), a tag, a
  sound per kind, its own line of text and the sub's or cheer's message.
  Bigger amounts make a bigger celebration. Everything is read from the channel's chat
  by the overlay itself, except follows, which StreamOrg's chat bot sends
  (Twitch never puts them in chat). Gifts are grouped: a community gift
  is one card, and single gifts from the same person a moment apart
  become one. Minimum bits and raid size; a queue with a pause between
  cards; test buttons for each kind.
- Text-to-speech, first version: the events overlay can read a cheer's
  (from a minimum of bits) or a sub's message aloud with the computer's
  own voice (in OBS, the voices of the computer it runs on), in a chosen
  language, volume and speed, without emotes, cheer words and links, cut
  at a length, and not at all when it has a blocked word. Other voices
  can be added later without changing the overlay.
- Viewer count overlay: the channel's live viewer count with an icon and
  a label, in four themes, counting up or down to each new number;
  StreamOrg asks Twitch at most once a minute per channel, whatever the
  number of overlays. Offline it hides, shows 0 or shows a text.
- A page for the battle draw (/sorteio-batalha, also /battle-draw): what
  it is in three steps, a live finale, the free public game (no account)
  and what a StreamOrg account adds.
- The home shows the battle draw (a card with the game playing) and a
  section for viewers (prizes, game profile, codes, public page, password
  sign-in), with links to the viewer area and to redeeming a code.

### Changed
- The home no longer says "private preview": its badge leads to the
  battle draw, creating a streamer account is the main button (with
  "Sign in" next to it, and both in the top bar), and its texts cover
  giveaways, bundles, the bot's !join and !profile, Streamer mode and
  Twitch sign-in. While sign-up is closed it offers "Contact us" instead
  of asking for early access.
- Link previews of the home (Discord, WhatsApp, Twitter) show its
  picture and full details.
- The contact address (home, footers, error pages) falls back to the
  e-mails' reply-to address when none is set in Administration →
  Settings.
- English texts use American spelling throughout.

- Chat overlay: messages a moderator deletes disappear, and so do all of
  a chatter's when they are banned or timed out; "/me" messages are in
  italics and @mentions in bold; a message never shows twice; FFZ and
  7TV emotes show (with BTTV's); a cheer's "Cheer100" shows as a gem and
  100; a GIF shows inside its message, with its text.
- Overlays saved before a setting existed get that setting's default
  (in the overlay and in its settings form).

### Fixed
- A signed-in streamer opening the home was offered "request preview
  access" and the e-mail to ask for it; now only "Open StreamOrg".
- The home's sample calendar marks the real today, with the real dates
  around it.

## 0.13.5 — 2026-11-25

This release has a database migration (072: accounts created from
"Sign in with Twitch").

### Fixed
- "Sign in with Twitch" on the streamers' side with a Twitch account
  linked to no streamer account no longer sends people back to the
  sign-in page in a loop.

### Added
- Linking Twitch the first time, one plain question per screen: the
  StreamOrg username (the Twitch login written in); if it exists, its
  password once and then Twitch's screen to connect the channel; if it
  does not, "this account doesn't exist" with "try another username" or
  a deliberate CREATE NEW ACCOUNT button, then only e-mail and password
  (the e-mail is confirmed as for any sign-up, and the next Twitch
  sign-in enters the new account and connects the channel). "I'm only a
  viewer" goes to the viewer area from any of these screens.
- Signing in with Twitch reconnects the channel when its connection
  lacks permissions StreamOrg asks for now.

### Changed
- On the Twitch sign-in screens, "forgot my password" only shows when
  the account has a confirmed e-mail; otherwise they say only an
  administrator can help.

## 0.13.4 — 2026-11-22

### Changed
- Battle draw 1.6.1 rebuilt: players' looks are asked again on every
  join (at most every 10 seconds per player), so a look changed on
  StreamOrg shows on the next !join without reloading the overlay; a
  player keeps their last look if StreamOrg does not answer.

## 0.13.3 — 2026-11-22

This release has a database migration (071: the looks history). Streamers
are asked once to reconnect Twitch (Profile), so StreamOrg can read their
channel's subscribers.

### Added
- Administration → Game looks: a page per viewer (search by login on the
  "Give to a viewer" tab) with the looks they were given in each game, to
  give more or take some back, and their history: every look given, taken
  back, redeemed with a code, given to many at once or sent as a prize
  link, with who did it and the code.
- "For everybody": give looks to everybody who fits some criteria at
  this moment (a streamer on StreamOrg, a viewer with a confirmed e-mail,
  public page turned on, subscribed to a channel), all or any of them,
  after checking how many fit.
- Codes can be given as prize links to a Twitch login, the way a key is
  given: each look becomes a key of the chosen vault given straight to
  them; it shows in their prizes, and the links are shown once to send.
- Login, account and channel fields there suggest as they are typed.

### Changed
- Free looks are no longer offered to give or put in codes (everybody
  has them).
- The user menu's link to the viewer side reads "My viewer area".
- A streamer signing in with Twitch from the viewer area stays in the
  viewer area (as their viewer side when Twitch sign-in is off for
  them) instead of going to the dashboard.

## 0.13.2 — 2026-11-22

### Added
- Battle draw 1.6.1 rebuilt with a new hero, Santa (melee and ranged),
  not free: given, redeemed or bought.
- Pictures in notifications: the composer's image button uploads one
  (kept as JPEG, or PNG when it has see-through parts, at most 1200
  pixels wide) and puts it in the text on a line of its own;
  `![words](address)` also takes any https picture.

### Changed
- Long notifications (and any with pictures) open from the bell in a
  window to be read whole, with their link as a button there; short ones
  still follow their link.

### Fixed
- E-mail copies of notifications keep their formatting (headings, lists,
  bold, links, quotes, pictures) instead of one long paragraph, and
  their plain-text part keeps the same shape.

## 0.13.1 — 2026-11-22

### Changed
- Finales show the game's icon (Classic: an arcane orb; Spectral Sword:
  the sword) on the game profile and the public page.
- Redeeming a code has its own tab in the viewer area ("Redeem a code");
  the game profile no longer repeats it nor the public page switch, which
  stays in the "Public page" tab. The game profile's save bar is part of
  its block, fading in at the bottom of the screen while there are
  changes to save.

## 0.13.0 — 2026-11-22

This release has database migrations (064: key bundles; 065: viewer
accounts and Twitch sign-in; 066: game profiles; 067: owning game looks;
068: game looks as keys; 069: scenes and backgrounds; 070: the bot's
!profile). Release the chat bot 0.6.0 after it.

### Added
- Key bundles (Sponsorships → Bundles): group keys already in the vault
  (a game and its DLCs, the games of a pack, any platforms) to hand them
  out as one item. A bundle is one prize in a giveaway or one gift (its
  winner gets every code, each with its copy and redeem buttons, also
  from a private vault), travels whole in a transfer and arrives as the
  same bundle, and a status set on one of its keys is set on all. Prize
  lists show it as "Game + N"; the vault marks its keys.
- Viewer area: a profile (/me) with a name of their own, an e-mail
  confirmed through a link (a few confirmation e-mails an hour per viewer
  and per network; an address someone only typed does not block its
  owner, who takes it by confirming it) and, once it is confirmed, a
  username and password to sign in without Twitch ("Sign in with a
  password" on the viewer login; the first sign-in is always with
  Twitch). Deleting the viewer profile moved there. A creator's viewer
  side points to their creator profile.
- Game profile (/me/game): how the viewer looks in the battle draw. A
  stage shows their melee and ranged heroes, each in its own square of
  their scene, and tabs pick the heroes, each side's victory finale, the
  effect and the scene, every option animated; changes show at once and
  are kept with "Save" (or go back to the default).
- Owning game looks: only the game's free looks are everybody's (the 7
  original heroes, the "Classic" finale and the battle scenes); the other
  heroes, effects (Sparkles) and finales (Spectral Sword) are only seen
  and used by viewers who were given them. Each look's "free" follows the
  game unless an administrator decides otherwise. Administration → Game
  looks sets that and how to get each look (Portuguese and English),
  gives looks to a viewer or takes them back, and creates redeemable
  codes (several looks per code, uses per code, optional end date; shown
  once). Viewers redeem codes on their game profile.
- Game looks as keys: Administration → Game looks can deliver single-use
  codes as keys into an account's vault (e.g. the streamorg account), each
  for one look, with its own catalog entry and card art drawn from the
  game's sprites. They are transferred, gifted, given away and bundled
  like any key; "Use" redeems one for the creator's own viewer side. In a
  vault their code is never shown: they only go on through StreamOrg
  (gift, giveaway, transfer, bundle, "Use"); a winner gets the code. Once
  redeemed, by anyone, the key stays only as a record ("Redeemed"); who
  redeemed it, and the whole path of the code, is in an administrators'
  history per code. A code's end date also ends its key.
- Redeeming a code always goes through a check page first: whether it is
  valid (or already redeemed, expired, disabled) and what it gives, with
  art, descriptions and finale previews, before "Confirm and redeem".
  Anyone can check a code; redeeming needs a viewer profile made with
  Twitch. "Activate on StreamOrg" on prize pages opens it.
- A victory finale per side (melee and ranged); a finale tied to some
  heroes is only offered with them. Finales can be previewed with the
  game's own scene (in the dungeon).
- Scenes are looks too: the battle's scenes (royal arena, volcano,
  graveyard, dungeon, swamp) are free; new ones are given, bought or
  unlocked.
- Public page (/player?u=login, off until the viewer turns it on), a
  player card: their name, highlights, each hero in its own square of
  their scene (with their effect, and the finale of that side to
  preview), and the characters they own with how each is had. Viewers set
  it up in their area's "Public page" tab: on or off with a link to copy,
  and a background image of their own, dragged and zoomed into place
  before saving and shown faded behind the page. Administrators can take
  a background down.
- Games can read players' looks from /games/<name>/profiles?logins=…
  (every login answered, defaults included, cached for a minute).
- Creators can sign in with the Twitch account connected to their
  profile, once they turned it on: the first time they try, a plain screen
  asks for their username and password this once, and Twitch sign-in is
  on from then (Profile → Security turns it on or off; turned off, Twitch
  only points to the password). A private vault still asks for the
  password before showing any code. A Twitch account can be connected to
  one creator only.

### Changed
- My prizes: prizes and prizes still waiting to be claimed as cards of
  the same size with the games' art (a bundle shows a slice of each
  game's art), a search, "claimed / pending" and a chip per channel
  (the channels won from most, the rest in a searchable list). A claimed
  card opens its codes in a window, each as a ticket with the game's art,
  hidden but for its first and last characters until the eye is clicked,
  with copy and the store's activate button.
- Choosing keys for giveaway prizes, transfers and bundles uses one
  picker: search that ignores accents and case (game, platform, source,
  bundle name), filters by status, platform, source, type and content,
  keys grouped by game with its picture and "all", how many are chosen,
  "only chosen" and "clear".
- Keys close to their "redeem by" date say so ("Expires in 3 days",
  "Expired") in the vault and on winners' prize cards.
- Changing a creator's e-mail asks for the current password.
- In English, dates are written month first (11/21/2026) and numbers with
  English separators (1,234.5); Portuguese keeps 21/11/2026 and 1.234,5.
- Battle draw 1.6.1: 31 new heroes (not free: given, redeemed or
  bought), players join already wearing their StreamOrg look (the
  Adventurer when they have none), a "scene" option picks where the
  battle happens (royal arena, volcano, graveyard, dungeon, swamp or
  random), sending the options again after a draw keeps the players, and
  numbers follow the game's language.

## 0.12.4 — 2026-11-18

This release has a database migration (063: counters that count days).

### Added
- Keys → Add in batch → "Paste a list": paste lines of "Game name
  CODE", with "origin:" headers (and "OBS:" notes) for the lines below
  them. The page builds one row per game: names already in the catalog
  are picked, names found on Twitch or Steam are suggested (added to the
  catalog only when you save), and the rest are flagged to choose. You
  review every row before saving; codes stay in the browser until then.

### Changed
- Title counters count days by default: every content on the same day
  (in your time zone) gets the same number, and the next day with
  content gets the next one. A "One per day" switch on each counter, in
  Profile → Defaults, turns it off to number each content separately.
  Existing counters switch to counting days.

## 0.12.3 — 2026-11-08

### Fixed
- The pages reached from e-mails and the sign-in pages (choose or reset a
  password, forgot password, unsubscribe, sign in, sign up) never show
  the app's menu, even in a browser that is signed in, and their
  background fills the screen. Opening a password link while signed in
  to another account says whose password it sets.

## 0.12.2 — 2026-11-08

### Changed
- The Docker image starts the e-mail worker by itself (every minute, as
  the web server's user): nothing to schedule in production. It sends
  nothing until e-mail is set to Live.

## 0.12.1 — 2026-11-06

### Changed
- E-mail goes only to confirmed addresses. The only exceptions are the
  two messages that confirm one: "confirm your e-mail" and the welcome
  link for accounts an administrator creates. Password resets, security
  notices ("your password changed", and "your e-mail changed" to the old
  address only if it was confirmed), sign-up answers and notification
  copies wait for a confirmed address. The "forgot your password" page
  says so. Accounts that exist when e-mail goes live confirm their
  address from the profile.

## 0.12.0 — 2026-11-05

This release has database migrations (060: e-mail; 061: key transfers; 062: game name limit).

### Added
- Keys → Add in batch: many games at once, one row per game with its
  codes, platform, source, type, status and dates; each new row starts
  with the previous row's choices. Saved together, with any problem
  shown on its row and nothing saved until all rows are right.
- The game field searches the catalog, Twitch and Steam at once: new
  games come in their own group and picking one adds it to the catalog
  (replaces the separate "new game" search on the key and content forms).
- Key transfers (Sponsorships → Transfers): send keys to another
  creator's vault by their Twitch channel or StreamOrg login, without
  anyone seeing the code. The code travels sealed; the sender's keys are
  locked until the receiver accepts (then the code leaves the sender's
  vault for good) or declines, cancels or lets it expire (14 days; then
  they come back). The receiver can pass a key on the same way.
- Received keys arrive sealed: turning off streamer mode never
  shows them; only Reveal does, after a warning, and each reveal is
  recorded for good in the key's history (who passed it on and who has
  seen the code, by handle). Only their status can change. The vault has
  a "Received from" column (another creator, or StreamOrg later on).
- Streamer mode (the old "Keys hidden" switch in the account menu):
  besides key codes, it now blurs real names and e-mails wherever they
  appear outside Administration (the dashboard greeting, the profile,
  IP addresses of your sessions, joint plans and their chat, support,
  contacts' e-mails and notes). The menu bar shows your Twitch handle
  (or login) and avatar initials come from it. Transfers show people by
  handle only; notifications about joint plans, bug reports and feedback
  name people by handle, and error notifications give only the entry's
  number.
- E-mail, ready to be plugged in but off (its screens stay hidden until it is live): Administration → E-mails has
  the system messages in each language (edit them, preview them as they
  would arrive, send yourself a test), the outbox, and the settings. In
  "Preview" everything is prepared and kept in the outbox and nothing is
  sent; "Live" needs a provider (Postmark) and a worker.
- The messages: welcome (choose your password), confirm your e-mail,
  your e-mail changed (to the old address), reset your password, your
  password changed, and e-mail copies of notifications (only to
  confirmed addresses, with a one-click way out). "Forgot your password"
  appears on the sign-in page while e-mail is on; over a private vault it
  works like an administrator's reset.
- The profile shows whether the e-mail is confirmed and has a switch for
  notification e-mails.
- Streamers can create their own account (only while e-mail is live):
  they confirm the address and an administrator approves or declines it
  in Administration → Users, with an e-mail either way. A switch there
  turns on auto-approval, so confirming the address is enough.
- The contact and privacy e-mails shown on the landing page, the privacy
  page and error pages are set in Administration → Settings.
- While e-mail is live, the landing page offers "Create a streamer
  account" and the sign-in page links to the sign-up.

### Changed
- Long game names no longer push tables and forms sideways: lists,
  cards and tables show at most two lines with "…" (the whole name on
  hover), pickers and fields one line, and modal titles two. Names are
  capped at 200 characters (real titles pass 130); a longer one from a
  provider is cut with "…", and typing one is refused.
- The battle draw (boss-draw 1.5.0): extra lives show as blue shields
  above the hearts, lost first, right over each hero's head; a personal
  setting hides fallen players; the entry hint moved to the top; draws
  without a showdown end with a short finisher scene. The game is ready
  for player looks chosen on StreamOrg (not offered yet: everyone keeps
  the usual heroes).

## 0.11.6 — 2026-11-01

This release has a database migration (059: a cache of Twitch's chat
badges).

### Added
- Two new looks for every overlay type, chosen in "Theme": the chat gets
  "Speech bubbles" and "Neon"; alerts, shoutouts and watch streaks get
  "Clean" (flat, rounded panels) and "Neon" (glowing outlines), besides
  their classic look. The shoutout's are layouts of their own: a profile
  card over the blurred box art, with the whole box art floating in front
  of it, and a slanted neon banner with the
  picture in a hexagon and a glitching name. The colours already set
  still apply.
- With "Show badges" on, the chat overlay shows each chatter's real
  Twitch badges (the channel's own, such as subscriber months and
  campaign badges, and Twitch's global ones), in OBS and in the preview.

## 0.11.5 — 2026-10-31

This release has a database migration (058: who may enter a
badge-gated giveaway without a badge).

### Added
- Badge-gated giveaways can let the channel's subscribers, VIPs or
  moderators in without the badge ("Can also enter without a badge"),
  judged by their status in chat rather than by the badge they show
  (boss-draw 1.3.1).

## 0.11.4 — 2026-10-31

This release has a database migration (057: badge-gated giveaways).

### Added
- Badge-gated giveaways: "Prizes only for badge holders" in the giveaway
  form lists the campaign badges of the streamer's Twitch channel, by
  name and icon, to choose one or more. Only viewers showing one of them
  can enter the giveaway's battle draws (boss-draw 1.3.0); the giveaway
  page shows them, with a link to change them.

## 0.11.3 — 2026-10-31

This release has a database migration (056: the order of a giveaway's
prizes).

### Added
- A giveaway's prizes have an order, changed by dragging them (or with
  the arrow keys): with a prize set per winner, winners get them in that
  order. Until now it was the order they were added in, which is where
  the order starts.
- Rounds for the battle draw, in giveaways with a prize set per winner:
  tick the prizes of the round on the giveaway page; the battle draws one
  winner per ticked prize and gives them in the list's order. The battle
  page lists the round's prizes, which can be dragged into another order
  for that battle. With none ticked, a confirmation says the prizes follow
  the list.

### Changed
- The cards view of a giveaway's prizes: each card opens with the game's
  art, its place in the order and the round checkbox on top, and the
  remove button beside the status.

## 0.11.2 — 2026-10-30

This release has a database migration (055: the battle draw's
StreamOrg rules).

### Changed
- The battle draw (boss-draw 1.1.7) starts at 1 winner, and you raise it
  in the game up to the prizes left (at most 10); "Start with one winner
  per prize left" brings back the old start. Recording a result no
  longer resets the winners, prize or options you set in the game.
- Battle winners are recorded in the order they entered the draw, so
  whoever entered first gets the first prize (before, the most hearts
  kept came first).
- Who already won a giveaway may enter its later battle draws and win
  another prize; "Leave out who already won this giveaway" keeps them
  out, as before. Both rules are on the battle page, off by default.

## 0.11.1 — 2026-10-30

This release has a database migration (054: posting winners' links in
chat).

### Added
- The chat bot can post each new winner's claim link in the chat,
  tagging them, as soon as the winner is recorded (confirmed in the
  battle, drawn, or added by hand). It is a switch on each giveaway, on
  for new ones, and the words are the giveaway command's new "winner"
  message. Several winners share a message, and a link only opens for
  its winner's Twitch account.
- The battle draw (boss-draw 1.1.5): a custom boss name, entrant lists
  where repeated names can count as extra hearts (with a minimum and a
  maximum), three new bosses, buttons on the game screen, quick music
  and effects toggles, a charged finishing blow in the showdown, and a
  confirmation before removing a player. A new rule decides whether
  extra hearts come back when a boss falls; it is off by default, so
  extra hearts once lost now stay lost. Inside a giveaway the result is
  confirmed from the winner screen; the public page only shows it. The
  giveaway's battle page has a "Reopen entries" button that keeps who
  already entered.

## 0.11.0 — 2026-10-30

This release has database migrations (051: the overlays' stop signal;
052: the texts edited in Administration → Languages; 053: the hosted
games' texts, options and draws).

### Added
- Giveaways can be drawn with a battle: "Draw with a battle" opens the
  boss battle game inside the giveaway. Viewers enter through the chat,
  the battle's options start from the creator's last draw, and the
  confirmed winners are recorded in the battle's order (with a prize set
  per winner, the first gets the first prize). Every result is kept so
  the draw can be replayed. The game also has a public page, with no
  sign-in, at /games/boss-draw/, which only shows the winners. Both can
  go full screen.
- Administration → Game texts: the hosted games' texts, apart from
  StreamOrg's own, changeable in any language (or in a new one) without
  a new build of the game; a text that drops or invents a {placeholder}
  is refused.
- Overlay tests can be interrupted: "Interrupt" stops what the preview
  and the overlay open in OBS are showing, what waits in their queue and
  their sound, for every overlay type.
- Shoutout and watch-streak overlays take an optional name above the test
  buttons (the channel or viewer the test shows), in the preview and in
  OBS, and each viewer's row in the per-viewer tab has a Test button that
  shows their own alert in the preview.

### Changed
- Administration → Languages keeps edits in the database, over the texts
  that ship with the code: each edited text shows its default, a blank (or
  the default) brings it back, a counter shows how many are edited, and
  "Download edits" gives them as JSON for bin/lang_overrides.php to make
  them the defaults in the code.

### Fixed
- The Play buttons beside the overlay sounds did nothing.
- Texts edited in Administration → Languages were written into the files
  and lost on the next deploy.

## 0.10.1 — 2026-10-26

### Changed
- The content length is one joined control (−60, −30, the minutes, +30,
  +60), with the length in hours under it, and "Today" is joined to the
  start field.

### Fixed
- Clicking the minutes of the length (or its label) also took an hour
  off it.

## 0.10.0 — 2026-10-26

This release has database migrations (048: game hashtags, the sponsor's
game-hashtag flag and the title order; 049: the joint plans' chat; 050:
draft joint plans).

### Added
- The content form is split into sections (content, sponsor and collab,
  game and key, when, notes), in the new form and the edit forms alike.
- Sponsor and key fill each other: a new key starts with the content's
  sponsor as its source, and choosing or saving a key from a sponsor
  makes it the content's sponsor (and swaps the title's tag).
- The order of a title's parts (prefix, your text, suffix, collab
  credit, game hashtag, developer/publisher tags, sponsor tag) can be
  changed by dragging the coloured chips under the title, which rewrites
  it; the default order is set under Profile → Defaults. Tags added by
  choosing a game, sponsor or collab go where the order says.
- Games have their own hashtag (#CastlevaniaBC), set by administrators.
  Admin → Games shows a guess (the name in CamelCase, only its first words
  when long) to confirm with one click or change; titles only use a saved
  one;
  key sites marked "adds the game's hashtag" (Keymailer) put it in the
  title of the content they sponsor.
- "Today" next to the start puts content in today's first free spot, and
  a length field (with −1 h, −30, +30 and +1 h) and an end time follow
  each other; the length is saved with the content.
- The title helper now works in the edit forms too.
- A new look for the content calendar: a rounded grid with softer lines,
  weekday headers and a highlighted today, segmented view buttons, a light
  shade on off-hours, and events as plain chips led by a dot in the colour
  of their status (month chips show the time and the game; on phones they
  become slim bars). The "Sem data" list matches the dashboard's: game
  art, game and title on a line each, and the deadline.
- Editing content can now add or change its game and key, and its embargo
  date, like the create form. The embargo is filled in with the game's most
  recent embargo.
- The content details window shows the game pictures, and has an Edit
  button that opens the edit form in place, from the calendar, the list and
  the dashboard.
- The key vault's add form has the Region field the edit form already had.

### Changed
- The plan-together page was redone: a header with the shared time (as a
  range, with "in 3 days"), the game art and where things stand (agreed,
  waiting for answers, invitation, no time yet, cancelled); a "needs your
  answer" box only when something waits for you, showing the old and the
  new time and who agreed; one card per participant with their game and
  title (your own with Edit); and the time changed in a small window
  with the content form's start, length and end.
- "Plan together" now opens the plan as a draft only the host sees: they
  set the date and time and can write a first message, and the
  invitations go out only when they send them, saying when. A draft can
  be discarded without telling anyone.
- Each joint plan has a chat for the people taking part, beside the
  plans, updated every few seconds while the page is open.
- Joint plans keep their notifications down to one unread per plan and
  person: further news (messages, proposals, answers) folds into "News in
  …" until the plan is opened, which marks it read.
- Content, the game catalog and Streamers are split into tabs: content
  starts on the calendar with the list in the second tab; the catalog and
  Streamers keep adding (from the APIs or Twitch) in a tab of their own.
  The content counters that filter the list sit in the List tab.
- The card views of the game catalog and of the content list show each game's picture.
- Filter bars apply themselves: results follow as you type (the box keeps
  its focus) and as soon as a choice changes. Status, platform, type and
  source filters in content, the key vault and the admin bug tracker and
  error log take several values at once, shown as chips.
- Long lists show 50 rows at a time and load more as you scroll (or with
  "Show more"); sorting still covers the whole list.
- The dashboard's "Needs attention" card became "Content without a date":
  each plan with its game art, game and title on a line each, and a button
  that puts it in today's first free spot (from your usual start time, or
  from now, after what is already planned and in a gap long enough).
- Cleaner tables: taller rows set apart from each other, row buttons as
  icons (coloured where it helps) with tooltips that show the label and its
  hint, and a fade at the edge that hints a table scrolls sideways. Rows of
  a game (content, keys, given keys, embargoes, the catalog, giveaway prizes
  and the admin games) show the game's art faded in behind the start of the
  row; games without art show a "no picture" image, also in card view.
- Collabs: streamers are picked by searching, with their pictures, and only
  the chosen ones are listed, on both the create and the edit forms.
- Content without a key is ordinary: no "no key" badge in the content list,
  the calendar or the dashboard, no "missing key" tile, reminder or filter,
  and the guides no longer suggest it needs attention. Choosing a key for
  content still leaves the key's status as it is.

### Fixed
- Saving linked content without changing its time (a new title, games
  or key) no longer starts a new round of answers in its joint plan.
- Times typed in the content forms were read in the server's time zone
  (UTC in production) instead of yours, so content started hours off on
  the calendar while the form still showed the typed time. The database
  now reads and shows times in the signed-in user's time zone.
- A giveaway's winner mode (winner picks, or a key set for each winner) can
  no longer be changed once it has winners, which left their claims
  inconsistent; the form shows it fixed.

## 0.9.7 — 2026-10-25

### Fixed
- Shoutout overlays could not look up channels ("404" on /overlay/lookup):
  the Twitch app token kept for overlays had stopped working, and a refused
  token was only forgotten in the visitor's session, so the dead one kept
  being reused. Now a token Twitch refuses is dropped everywhere and the
  call is made once more with a new one; saving the Twitch settings also
  drops it.

## 0.9.6 — 2026-10-23

### Security
- PHP updated to 8.2.35, which fixes two critical vulnerabilities that
  could allow remote code execution without signing in. The image is now
  pinned to that exact PHP release.

## 0.9.5 — 2026-10-21

### Added
- Searching for a game shows Twitch categories and Steam games together,
  each marked with where it comes from.
- Administration → Games: games added by hand can be converted to Steam —
  all the certain matches at once, or one by one from a Steam search —
  getting their publisher, developer, release date, description and
  artwork while keeping their keys, content and embargoes.
- Content and the key vault have an "Added" column (when each was added),
  to sort by; like the other columns it can be hidden or moved.

### Fixed
- Adding a game from its Twitch category no longer ends up "by hand", with
  no publisher or developer: a Twitch token that had stopped working is
  replaced instead of IGDB's answer being taken as "nothing found", and when
  IGDB has no Steam link the Steam game with exactly that name is used.
  Adding a game that was already added by hand fills it in.

### Changed
- The privacy policy says that winners' Twitch display names appear on the
  giveaway's public prize page, and that a viewer's watch time in a channel
  can be shown in its chat to anyone who asks the bot.

## 0.9.4 — 2026-10-14

### Changed
- The chat bot's `!today` and `!week` list each content's games (or its
  Twitch category when it has none) instead of its title (bot 0.5.3).
- In card view, the cards have a slightly different background from the
  page around them, so they stand out.

## 0.9.3 — 2026-10-14

### Changed
- `!heartbeat` tells the streamer and moderators which version of the chat
  bot answered (bot 0.5.2); its description and the bot guide say so.

## 0.9.2 — 2026-10-14

### Changed
- Entering a giveaway by chat (the chat bot's `!join` / `!participar`) is
  hidden until the giveaway page gets a name picker: the command is never
  answered nor listed, and the giveaway pages, the bot's announcement, the
  giveaway form (entering by chat, the entries, drawing from them) and the
  guides no longer mention it. Giveaways set to chat read as picked by
  hand.

## 0.9.1 — 2026-10-14

### Fixed
- Games without a portrait picture showed an empty frame on the public
  prize page, My prizes and claim pages; they now show their wide picture
  whole, over a blurred copy of it.

## 0.9.0 — 2026-10-14

### Added
- Give a key straight to someone, without a giveaway: from the vault (Give)
  or from Given keys. They get a claim link like a giveaway winner; the
  gift never shows among the giveaways.
  The key is picked by searching for the game, then choosing one of its
  keys.
- Sponsorships → Given keys: everyone a key was given or promised to, by
  giveaway or as a gift — the key, how they won, when the link was sent
  and when they took it — with links to copy or withdraw, and shortcuts
  to give a key or create a giveaway.
- The vault shows each key's winner (or the giveaway it is a prize in).
- Lists can be shown as cards: account menu → List view → Table / Cards.
  It switches at once, without reloading, and is remembered for the
  account. Each row becomes a card with its fields labelled, its actions
  at the bottom, and the column headings as sort buttons; in the vault the
  cards show the game's cover.
- Chat bot commands for giveaways: `!giveaway` lists the open ones and how
  to enter, `!join <keyword>` enters one that takes entries by chat (the
  entries the giveaway page already listed now actually come in), and
  `!prizes <name>` answers with the link to the giveaway's new public prize
  page — the keys still to win and the ones already won, never a code;
  without a name it asks which giveaway, naming the ones not closed.
- Chat bot commands for the schedule and watch time: `!today` and `!week`
  (the next 7 days, in the streamer's timezone, in more than one message
  when long) and `!watchtime` (yours, or someone's by name).
- "Post in chat" on a giveaway's page: the bot announces it in the
  streamer's chat, with how to enter and the prize page link.
- Commands and their messages follow the streamer's language: the
  administrators set the defaults per language (Administration → Chat bot),
  and each streamer can still make every command and message their own.
  An empty message means the bot says nothing in that case.
- Stream tools → Events: follows, subscriptions, resubs and gifts, bits,
  raids, watch streaks and charity in the channel, recorded by the bot,
  filtered by kind, refreshing by itself; kept 90 days. Follows need
  Twitch's permission (reconnect Twitch, or the bot as a moderator).
- Stream tools → Unfollows, for the channels an administrator switches it
  on for (Administration → Chat bot, off by default): the bot compares the
  follower list once a day and lists who is gone.

### Changed
- The landing page shows what StreamOrg does now: new cards for the chat
  bot, overlays and channel events, and giveaways with chat entries, the
  public prize page and direct gifts.
- The calendar no longer marks content without a key in red; it still
  says so when hovered. The red mark is kept for content scheduled before
  its embargo lifts or after its key expires.
- Connecting Twitch (and the bot account) also asks to read followers,
  for the Events and Unfollows pages; connections made before keep
  working without them.
- Available keys can be added to giveaways too (they become "for
  giveaway"); keys already marked for giveaway are listed first and
  highlighted.
- Adding a giveaway winner is a Twitch search (picture, name and login):
  the account picked is stored by its Twitch id, so it is exactly that
  person. Typing an exact login still finds viewers who never stream.

### Fixed
- Live tracking no longer starts content on its own when the stream
  switches to Just Chatting just because one of its games is not listed on
  Twitch (those games use Just Chatting as a stand-in); they are matched
  by their title instead. Started content is locked in the calendar, which
  is why it could not be dragged anymore.

## 0.8.2 — 2026-10-12

### Fixed
- The chat bot follows overlay changes at once (it used to take up to a
  minute), so a shoutout or alert right after saving gets its reply.

## 0.8.1 — 2026-10-10

### Fixed
- Editing a collab with several people (for example, to mark it scheduled)
  kept only one of them; every person now stays, with their role,
  confirmation and notes.
- Lives still planned from a collab follow its cast: their collaborators
  and the "ft." credit in their title change with it.

## 0.8.0 — 2026-10-09

Administration by subject, user data screens, and guides for the stream tools.

### Administration
- The administration menu is grouped by subject, and the overview shows
  what needs attention, how StreamOrg is used, the newest accounts and the
  latest additions.
- User data: every account's content, key vaults (never the codes or the
  keys' notes), collabs and streamers, read-only, with filters.

### Stream tools
- "How it works" guides for overlays, the media library and the chat bot.

## 0.7.0 — 2026-10-09

Overlays for OBS, and a new Stream tools section. Needs bot 0.4.0 for the
chat replies (release the site first).

### Overlays
- Stream tools in the account menu: overlays, media library and the chat
  bot (moved from the profile; old addresses redirect).
- Overlays: browser sources for OBS, set up beside a live preview, with
  secret links and test buttons. Types: custom alert, shoutout,
  watch-streak alert and chat, each with the size to give it in OBS.
- The chat bot answers custom alerts, shoutouts and watch streaks with
  messages set on those overlays (bot 0.4.0).
- Sounds per viewer for shoutouts and watch streaks, in a tab of their own.
- Advanced mode: the settings as text (key = value, comments, blocks for
  sounds and rules per streak or viewer) with skipped lines listed, and
  custom CSS.
- Media library for sounds and images, with sound sprites (parts marked
  while listening); a shared library managed by administrators.
- Administration → Overlays: switches, types, limits, link address and live
  connection, for administrators only.

## 0.6.0 — 2026-10-08

The first numbered release, covering everything built so far.

### Planning
- Dashboard with today's plans, shortcuts, what needs attention and the week.
- Content calendar and list: drag to schedule, resize to change the length,
  smart drops at the usual time or after the day's last item, and sending
  the schedule to Twitch.
- Title editor that colours prefixes, suffixes, counters, collab credits,
  studio and sponsor tags; counters numbered in calendar order; Twitch's
  140-character limit kept.
- Live tracking through Twitch EventSub.
- Collabs, and planning a collab together with other StreamOrg users: one
  shared, agreed time, each with their own content.

### Keys, sponsors and giveaways
- Key vault (recoverable or private), embargoes, coverage and deadlines.
- Giveaways with claim links, viewer profiles, and taking a key back from
  a winner.
- Twitch-first game catalogue filled from Steam or IGDB.

### Chat bot
- Node service on Twitch's chat API: custom commands, timed messages and
  viewer statistics, with per-channel permissions.

### Support
- Report a bug (screenshots with pins, steps, impact) and follow it until
  it is fixed; send messages to the team; answer questionnaires.
- Administration: bug tracker, feedback inbox, and a multilingual
  questionnaire builder with results and CSV export.
- Friendly error pages that open a pre-filled bug report.

### Everywhere
- Portuguese and English, with a fixed language per domain where chosen.
- Notifications with formatting, "How it works" guides, seven themes with
  light and dark versions.
- Tables with pinned actions, sorting, and columns you choose and reorder.
- Error log for administrators, with notifications for new problems.
