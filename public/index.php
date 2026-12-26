<?php
declare(strict_types=1);

/**
 * Front controller. Every request enters here.
 */

$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

if (PHP_SAPI === 'cli-server') {
    $devPath = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

    if (GameFiles::serveDev($devPath)) {
        return true;
    }
    if (preg_match('#^/assets/vendor/fonts/overlays/[a-z0-9-]+\.woff2$#', $devPath) && is_file(__DIR__ . $devPath)) {
        header('Content-Type: font/woff2');
        header('Access-Control-Allow-Origin: *');
        readfile(__DIR__ . $devPath);
        return true;
    }
    if ($devPath !== '/' && is_file(__DIR__ . $devPath)) {
        return false;
    }
}

$config = Config::load();

$debug = !empty($config['app']['debug']) && ($config['app']['env'] ?? 'production') !== 'production';

if ($debug) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED);
    ini_set('display_errors', '0');
}

date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));

ErrorLog::install();

send_security_headers();

$requestHost = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));

if (str_starts_with($requestHost, 'www.') && in_array(substr($requestHost, 4), app_hosts(), true)) {
    header('Location: https://' . substr($requestHost, 4) . ($_SERVER['REQUEST_URI'] ?? '/'), true, 308);
    exit;
}

$requestPath = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$hasSession  = isset($_COOKIE[session_name()]);

if (str_starts_with($requestPath, '/games/') && GameFiles::handle($requestPath)) {
    exit;
}

if ($requestPath === '/healthz') {
    HealthController::index();
}

if ($requestPath === '/twitch/eventsub' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    TwitchEventController::receive();
}

if (str_starts_with($requestPath . '/', '/overlay/')) {
    Lang::setLocale((string) Config::get('app.locale', 'en'));
    OverlayController::dispatch($requestPath, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

if ($hasSession || !in_array($requestPath, ['/', '/language'], true)) {
    Auth::start();
}

Lang::setLocale(Lang::resolve(
    Auth::user()['locale'] ?? null,
    isset($_COOKIE[Lang::COOKIE]) ? (string) $_COOKIE[Lang::COOKIE] : null,
    (string) ($_SERVER['HTTP_HOST'] ?? ''),
    (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''),
    (array) Config::get('app.domain_locales', []),
    (string) Config::get('app.locale', 'en'),
    fixed_locale_domains(),
));
Lang::setSwitchable(Lang::fixedFor((string) ($_SERVER['HTTP_HOST'] ?? ''), (array) Config::get('app.domain_locales', []), fixed_locale_domains()) === null);

if (($user = Auth::user()) !== null) {
    date_default_timezone_set((string) ($user['timezone'] ?: Config::get('app.timezone', 'UTC')));
    Database::useTimezone(date_default_timezone_get());
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = rtrim((string) Config::get('app.base_path', ''), '/');

if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}

$path   = '/' . trim($path, '/');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$routes = [
    'GET' => [
        '/'                  => [LandingController::class, 'index'],
        '/sorteio-batalha'   => [LandingController::class, 'battle'],
        '/battle-draw'       => [LandingController::class, 'battle'],
        '/healthz'           => [HealthController::class, 'index'],
        '/language'          => [LocaleController::class, 'switch'],
        '/collabs/session/messages' => [CollabController::class, 'messages'],
        '/collabs/session/busy' => [CollabController::class, 'busy'],
        '/content/today-slot' => [ContentController::class, 'todaySlot'],
        '/content/game-info' => [ContentController::class, 'gameInfo'],
        '/dashboard'         => [DashboardController::class, 'index'],
        '/login'             => [AuthController::class, 'showLogin'],
        '/signup'            => [SignupController::class, 'form'],
        '/password/forgot'   => [EmailController::class, 'forgot'],
        '/password/reset'    => [EmailController::class, 'resetForm'],
        '/email/verify'      => [EmailController::class, 'verify'],
        '/email/unsubscribe' => [EmailController::class, 'unsubscribe'],
        '/keys'              => [KeysController::class, 'index'],
        '/vault/security'    => [VaultInfoController::class, 'security'],
        '/help/dashboard'    => [HelpController::class, 'dashboard'],
        '/help/keys'         => [HelpController::class, 'keys'],
        '/help/content'      => [HelpController::class, 'content'],
        '/help/defaults'     => [HelpController::class, 'defaults'],
        '/help/giveaways'    => [HelpController::class, 'giveaways'],
        '/help/embargoes'    => [HelpController::class, 'embargoes'],
        '/help/collabs'      => [HelpController::class, 'collabs'],
        '/help/together'     => [HelpController::class, 'together'],
        '/help/overlays'     => [HelpController::class, 'overlays'],
        '/help/media'        => [HelpController::class, 'media'],
        '/help/bot'          => [HelpController::class, 'bot'],
        '/collabs/session'   => [CollabController::class, 'session'],
        '/giveaways'         => [GiveawayController::class, 'index'],
        '/claim'             => [ViewerController::class, 'claim'],
        '/viewer/login'      => [ViewerController::class, 'login'],
        '/me'                => [ViewerAccountController::class, 'profile'],
        '/me/game'           => [ViewerAccountController::class, 'game'],
        '/me/game/redeem'    => [ViewerAccountController::class, 'check'],
        '/me/public'         => [ViewerAccountController::class, 'publicEditor'],
        '/me/clips'          => [ViewerAccountController::class, 'clips'],
        '/me/clips/authorize' => [ViewerAccountController::class, 'clipsAuthorize'],
        '/viewer/email/verify' => [ViewerAccountController::class, 'verify'],
        '/login/twitch'      => [AuthController::class, 'twitchFirst'],
        '/login/twitch/link' => [TwitchLinkController::class, 'show'],
        '/player'            => [ViewerAccountController::class, 'player'],
        '/prizes'            => [ViewerController::class, 'prizes'],
        '/giveaway'          => [ViewerController::class, 'giveaway'],
        '/privacy'           => [ViewerController::class, 'privacy'],
        '/giveaways/show'    => [GiveawayController::class, 'show'],
        '/giveaways/battle'  => [GameDrawController::class, 'show'],
        '/giveaways/winners/search' => [GiveawayController::class, 'searchWinner'],
        '/giveaways/badges'  => [GiveawayController::class, 'badges'],
        '/negotiations'      => [NegotiationController::class, 'index'],
        '/content'           => [ContentController::class, 'index'],
        '/catalog'           => [CatalogController::class, 'index'],
        '/profile'           => [ProfileController::class, 'index'],
        '/profile/password'  => [ProfileController::class, 'passwordPage'],
        '/profile/appearance' => [ProfileController::class, 'appearance'],
        '/profile/defaults'  => [ProfileController::class, 'defaults'],
        '/bot'               => [BotController::class, 'profile'],
        '/bot/commands'      => [BotController::class, 'commands'],
        '/bot/timers'        => [BotController::class, 'timers'],
        '/bot/logs'          => [BotController::class, 'logs'],
        '/bot/shoutouts'     => [BotController::class, 'shoutouts'],
        '/events'            => [EventsController::class, 'index'],
        '/unfollows'         => [EventsController::class, 'unfollows'],
        '/profile/bot'       => [BotController::class, 'moved'],
        '/profile/bot/commands' => [BotController::class, 'moved'],
        '/profile/bot/timers' => [BotController::class, 'moved'],
        '/profile/bot/logs'  => [BotController::class, 'moved'],
        '/admin/bot'         => [BotController::class, 'admin'],
        '/admin/bot/connect' => [BotController::class, 'connect'],
        '/profile/security'  => [ProfileController::class, 'security'],
        '/profile/twitch/connect'  => [ProfileController::class, 'twitchConnect'],
        '/profile/twitch/callback' => [ProfileController::class, 'twitchCallback'],
        '/content/twitch'    => [ContentController::class, 'twitchPreview'],
        '/catalog/search'    => [CatalogController::class, 'search'],
        '/pickers/games'     => [PickerController::class, 'games'],
        '/pickers/companies' => [PickerController::class, 'companies'],
        '/pickers/twitch-categories' => [PickerController::class, 'twitchCategories'],
        '/pickers/twitch-tags' => [PickerController::class, 'twitchTags'],
        '/pickers/users'     => [PickerController::class, 'users'],
        '/notifications'     => [NotificationController::class, 'index'],
        '/notifications/panel' => [NotificationController::class, 'panel'],
        '/notifications/open' => [NotificationController::class, 'open'],
        '/notifications/read' => [NotificationController::class, 'read'],
        '/admin/notifications' => [NotificationController::class, 'admin'],
        '/admin/winners'     => [PrizeRemovalController::class, 'index'],
        '/admin/cosmetics'   => [CosmeticsAdminController::class, 'index'],
        '/admin/cosmetics/code' => [CosmeticsAdminController::class, 'code'],
        '/admin/cosmetics/viewer' => [CosmeticsAdminController::class, 'viewer'],
        '/admin/cosmetics/lookup' => [CosmeticsAdminController::class, 'lookup'],
        '/admin/errors'      => [ErrorLogController::class, 'index'],
        '/admin/bugs'        => [SupportAdminController::class, 'bugs'],
        '/admin/bugs/view'   => [SupportAdminController::class, 'bug'],
        '/admin/feedback'    => [SupportAdminController::class, 'feedback'],
        '/admin/surveys'     => [SupportAdminController::class, 'surveys'],
        '/admin/surveys/edit' => [SupportAdminController::class, 'surveyEdit'],
        '/admin/surveys/results' => [SupportAdminController::class, 'surveyResults'],
        '/admin/surveys/export' => [SupportAdminController::class, 'surveyExport'],
        '/support'           => [SupportController::class, 'index'],
        '/support/bug'       => [SupportController::class, 'bugForm'],
        '/support/bug/view'  => [SupportController::class, 'bugShow'],
        '/support/image'     => [SupportController::class, 'image'],
        '/support/feedback'  => [SupportController::class, 'feedbackForm'],
        '/support/message'   => [SupportController::class, 'thread'],
        '/support/survey'    => [SupportController::class, 'survey'],
        '/embargoes'         => [EmbargoController::class, 'index'],
        '/overlays'          => [OverlayStudioController::class, 'index'],
        '/overlays/media'    => [OverlayStudioController::class, 'media'],
        '/overlays/edit'     => [OverlayStudioController::class, 'edit'],
        '/overlays/lookup'   => [OverlayStudioController::class, 'lookup'],
        '/overlays/badges'   => [OverlayStudioController::class, 'badges'],
        '/overlays/speech'   => [OverlayStudioController::class, 'speech'],
        '/admin/overlays'    => [OverlayStudioController::class, 'admin'],
        '/admin/usage'       => [UsageController::class, 'overview'],
        '/admin/usage/planning' => [UsageController::class, 'planning'],
        '/admin/usage/bot'   => [UsageController::class, 'bot'],
        '/admin/usage/vault' => [UsageController::class, 'vault'],
        '/admin/usage/giveaways' => [UsageController::class, 'giveaways'],
        '/admin/usage/game'  => [UsageController::class, 'game'],
        '/admin/usage/access' => [UsageController::class, 'access'],
        '/admin/usage/security' => [UsageController::class, 'security'],
        '/admin/usage/day'   => [UsageController::class, 'day'],
        '/admin/data'        => [AdminDataController::class, 'index'],
        '/admin/data/content' => [AdminDataController::class, 'content'],
        '/admin/data/keys'   => [AdminDataController::class, 'keys'],
        '/admin/data/collabs' => [AdminDataController::class, 'collabs'],
        '/admin/data/streamers' => [AdminDataController::class, 'streamers'],
        '/admin/channels'    => [ChannelStatsController::class, 'index'],
        '/admin/channels/view' => [ChannelStatsController::class, 'view'],
        '/admin/channels/audience' => [AudienceController::class, 'channel'],
        '/admin/channels/followers' => [ChannelStatsController::class, 'followers'],
        '/admin/channels/stream' => [ChannelStatsController::class, 'stream'],
        '/stats'             => [StatsController::class, 'index'],
        '/stats/audience'    => [StatsController::class, 'audience'],
        '/stats/viewer'      => [StatsController::class, 'viewer'],
        '/stats/stream'      => [StatsController::class, 'stream'],
        '/stats/categories'  => [StatsController::class, 'categories'],
        '/stats/category'    => [StatsController::class, 'category'],
        '/stats/global'      => [StatsController::class, 'global'],
        '/stats/access'      => [StatsController::class, 'access'],
        '/admin/viewers'     => [AudienceController::class, 'index'],
        '/admin/viewers/view' => [AudienceController::class, 'view'],
        '/admin/categories'  => [CategoryStatsController::class, 'index'],
        '/admin/categories/view' => [CategoryStatsController::class, 'view'],
        '/streamers'         => [StreamerController::class, 'index'],
        '/streamers/search'  => [StreamerController::class, 'search'],
        '/collabs'           => [CollabController::class, 'index'],
        '/admin'             => [AdminController::class, 'index'],
        '/admin/games'       => [AdminController::class, 'games'],
        '/admin/games/steam-search' => [AdminController::class, 'steamSearch'],
        '/admin/publishers'  => [AdminController::class, 'publishers'],
        '/admin/developers'  => [AdminController::class, 'developers'],
        '/admin/key-sites'   => [AdminController::class, 'keySites'],
        '/admin/api'         => [AdminController::class, 'apiSettings'],
        '/admin/settings'    => [AdminController::class, 'settings'],
        '/admin/maintenance' => [MaintenanceController::class, 'show'],
        '/admin/stats-ignored' => [StatsIgnoredController::class, 'show'],
        '/admin/testimonials' => [AdminController::class, 'testimonials'],
        '/admin/users'       => [UserAdminController::class, 'index'],
        '/admin/users/view'  => [UserAdminController::class, 'view'],
        '/admin/testimonials/download' => [AdminController::class, 'downloadTestimonials'],
        '/admin/lang'        => [LangController::class, 'index'],
        '/admin/lang/edits'  => [LangController::class, 'exportEdits'],
        '/admin/game-texts'  => [GameTextsController::class, 'index'],
        '/admin/emails'      => [EmailAdminController::class, 'index'],
        '/admin/emails/edit' => [EmailAdminController::class, 'edit'],
        '/admin/emails/outbox' => [EmailAdminController::class, 'outbox'],
        '/admin/emails/message' => [EmailAdminController::class, 'message'],
        '/admin/emails/settings' => [EmailAdminController::class, 'settings'],
        '/admin/import'      => [ImportController::class, 'index'],
        '/admin/import/search' => [ImportController::class, 'search'],
        '/content/show'      => [ContentController::class, 'show'],
        '/content/calendar'  => [ContentController::class, 'calendar'],
        '/content/streams'   => [PlannedStreamController::class, 'events'],
        '/content/stream/form' => [PlannedStreamController::class, 'form'],
        '/keys/show'         => [KeysController::class, 'show'],
        '/keys/given'        => [KeysController::class, 'given'],
        '/keys/transfers'    => [KeyTransfersController::class, 'index'],
        '/keys/batch'        => [KeysController::class, 'batchForm'],
        '/keys/bundles'      => [KeyBundlesController::class, 'index'],
        '/keys/transfers/search' => [KeyTransfersController::class, 'search'],
        '/keys/edit'         => [KeysController::class, 'editForm'],
    ],
    'POST' => [
        '/login'             => [AuthController::class, 'login'],
        '/login/twitch/link/username' => [TwitchLinkController::class, 'username'],
        '/login/twitch/link/password' => [TwitchLinkController::class, 'password'],
        '/login/twitch/link/step' => [TwitchLinkController::class, 'step'],
        '/login/twitch/link/create' => [TwitchLinkController::class, 'create'],
        '/login/twitch/viewer' => [TwitchLinkController::class, 'viewer'],
        '/signup'            => [SignupController::class, 'store'],
        '/password/forgot'   => [EmailController::class, 'sendReset'],
        '/password/reset'    => [EmailController::class, 'reset'],
        '/email/unsubscribe' => [EmailController::class, 'unsubscribe'],
        '/profile/email/verify' => [EmailController::class, 'resendVerification'],
        '/logout'            => [AuthController::class, 'logout'],
        '/keys'              => [KeysController::class, 'store'],
        '/keys/reveal'       => [KeysController::class, 'reveal'],
        '/keys/custom'       => [CustomPrizesController::class, 'save'],
        '/keys/custom/delete' => [CustomPrizesController::class, 'delete'],
        '/keys/custom/text'  => [CustomPrizesController::class, 'text'],
        '/keys/give'         => [KeysController::class, 'give'],
        '/keys/given/cancel' => [KeysController::class, 'cancelGiven'],
        '/keys/transfers'    => [KeyTransfersController::class, 'send'],
        '/keys/batch'        => [KeysController::class, 'batchStore'],
        '/keys/bundles'      => [KeyBundlesController::class, 'create'],
        '/keys/bundles/rename'   => [KeyBundlesController::class, 'rename'],
        '/keys/bundles/dissolve' => [KeyBundlesController::class, 'dissolve'],
        '/keys/transfers/accept'  => [KeyTransfersController::class, 'accept'],
        '/keys/transfers/decline' => [KeyTransfersController::class, 'decline'],
        '/keys/transfers/cancel'  => [KeyTransfersController::class, 'cancel'],
        '/giveaways'         => [GiveawayController::class, 'store'],
        '/claim'             => [ViewerController::class, 'redeem'],
        '/claim/vault'       => [ViewerController::class, 'toVault'],
        '/claim/answer'      => [ViewerController::class, 'answer'],
        '/viewer/logout'     => [ViewerController::class, 'logout'],
        '/viewer/signin'     => [ViewerAccountController::class, 'signIn'],
        '/me/name'           => [ViewerAccountController::class, 'name'],
        '/me/avatar'         => [ViewerAccountController::class, 'avatar'],
        '/me/avatar/twitch'  => [ViewerAccountController::class, 'avatarFromTwitch'],
        '/me/avatar/remove'  => [ViewerAccountController::class, 'avatarRemove'],
        '/me/email'          => [ViewerAccountController::class, 'email'],
        '/me/email/resend'   => [ViewerAccountController::class, 'resend'],
        '/me/login'          => [ViewerAccountController::class, 'login'],
        '/me/game'           => [ViewerAccountController::class, 'gameSave'],
        '/me/game/redeem'    => [ViewerAccountController::class, 'redeem'],
        '/me/game/public'    => [ViewerAccountController::class, 'publicProfile'],
        '/me/public/background' => [ViewerAccountController::class, 'background'],
        '/me/clips/revoke'   => [ViewerAccountController::class, 'clipsRevoke'],
        '/admin/cosmetics/item' => [CosmeticsAdminController::class, 'item'],
        '/admin/cosmetics/grant' => [CosmeticsAdminController::class, 'grant'],
        '/admin/cosmetics/revoke' => [CosmeticsAdminController::class, 'revoke'],
        '/admin/cosmetics/codes' => [CosmeticsAdminController::class, 'createCodes'],
        '/admin/cosmetics/codes/disable' => [CosmeticsAdminController::class, 'disableCode'],
        '/admin/cosmetics/background-remove' => [CosmeticsAdminController::class, 'removeBackground'],
        '/admin/cosmetics/audience' => [CosmeticsAdminController::class, 'audience'],
        '/admin/cosmetics/bulk' => [CosmeticsAdminController::class, 'bulk'],
        '/admin/cosmetics/schedule/cancel' => [CosmeticsAdminController::class, 'cancelScheduled'],
        '/viewer/delete'     => [ViewerController::class, 'delete'],
        '/giveaways/update'  => [GiveawayController::class, 'update'],
        '/giveaways/status'  => [GiveawayController::class, 'status'],
        '/giveaways/delete'  => [GiveawayController::class, 'delete'],
        '/giveaways/prizes'  => [GiveawayController::class, 'addPrizes'],
        '/giveaways/announce' => [GiveawayController::class, 'announce'],
        '/giveaways/prizes/remove' => [GiveawayController::class, 'removePrize'],
        '/giveaways/prizes/order' => [GiveawayController::class, 'orderPrizes'],
        '/giveaways/claimable' => [GiveawayController::class, 'makeClaimable'],
        '/giveaways/take-back' => [GiveawayController::class, 'takeBack'],
        '/giveaways/nudge-later' => [GiveawayController::class, 'nudgeLater'],
        '/giveaways/keep-open' => [GiveawayController::class, 'keepOpen'],
        '/giveaways/winners' => [GiveawayController::class, 'addWinner'],
        '/giveaways/winners/draw' => [GiveawayController::class, 'draw'],
        '/giveaways/winners/cancel' => [GiveawayController::class, 'cancelWinner'],
        '/giveaways/winners/extend' => [GiveawayController::class, 'extendWinner'],
        '/giveaways/battle/options' => [GameDrawController::class, 'options'],
        '/giveaways/battle/settings' => [GameDrawController::class, 'settings'],
        '/giveaways/battle/result' => [GameDrawController::class, 'result'],
        '/keys/status'       => [KeysController::class, 'updateStatus'],
        '/keys/quick'        => [KeysController::class, 'quickStore'],
        '/content'           => [ContentController::class, 'store'],
        '/content/status'    => [ContentController::class, 'updateStatus'],
        '/content/schedule'  => [ContentController::class, 'schedule'],
        '/content/game-price' => [ContentController::class, 'gamePrice'],
        '/content/reopen'     => [ContentController::class, 'reopen'],
        '/content/stream'    => [PlannedStreamController::class, 'save'],
        '/content/stream/move' => [PlannedStreamController::class, 'move'],
        '/content/stream/resize' => [PlannedStreamController::class, 'resize'],
        '/content/stream/delete' => [PlannedStreamController::class, 'delete'],
        '/content/stream/order'  => [PlannedStreamController::class, 'order'],
        '/content/stream/place'  => [PlannedStreamController::class, 'place'],
        '/content/stream/twitch' => [PlannedStreamController::class, 'twitch'],
        '/content/finish'    => [PlannedStreamController::class, 'finish'],
        '/collabs/session/message' => [CollabController::class, 'message'],
        '/collabs/session/send' => [CollabController::class, 'sendInvites'],
        '/content/twitch-schedule' => [ContentController::class, 'twitchSchedule'],
        '/content/update'    => [ContentController::class, 'update'],
        '/keys/update'       => [KeysController::class, 'update'],
        '/keys/reveal-bulk'  => [KeysController::class, 'revealBulk'],
        '/keys/delete'       => [KeysController::class, 'delete'],
        '/content/delete'    => [ContentController::class, 'delete'],
        '/admin/catalogue/delete' => [AdminController::class, 'deleteCatalogue'],
        '/admin/key-sites/update' => [AdminController::class, 'updateKeySite'],
        '/catalog/import'    => [CatalogController::class, 'import'],
        '/catalog/refresh'   => [CatalogController::class, 'refresh'],
        '/catalog/touch'     => [CatalogController::class, 'touch'],
        '/embargoes'         => [EmbargoController::class, 'store'],
        '/embargoes/update'  => [EmbargoController::class, 'update'],
        '/embargoes/delete'  => [EmbargoController::class, 'delete'],
        '/overlays'          => [OverlayStudioController::class, 'store'],
        '/overlays/update'   => [OverlayStudioController::class, 'update'],
        '/overlays/new-link' => [OverlayStudioController::class, 'newLink'],
        '/overlays/delete'   => [OverlayStudioController::class, 'delete'],
        '/overlays/test'     => [OverlayStudioController::class, 'test'],
        '/overlays/stop'     => [OverlayStudioController::class, 'stop'],
        '/overlays/preview'  => [OverlayStudioController::class, 'preview'],
        '/admin/overlays'    => [OverlayStudioController::class, 'saveAdmin'],
        '/media-library'     => [MediaController::class, 'upload'],
        '/media-library/update' => [MediaController::class, 'update'],
        '/media-library/delete' => [MediaController::class, 'delete'],
        '/preferences'       => [PreferenceController::class, 'save'],
        '/profile'           => [ProfileController::class, 'update'],
        '/profile/password'  => [ProfileController::class, 'password'],
        '/profile/vault'     => [ProfileController::class, 'vault'],
        '/profile/appearance' => [ProfileController::class, 'theme'],
        '/profile/theme-mode' => [ProfileController::class, 'themeMode'],
        '/profile/avatar'    => [ProfileController::class, 'avatar'],
        '/profile/avatar/twitch' => [ProfileController::class, 'avatarFromTwitch'],
        '/profile/avatar/remove' => [ProfileController::class, 'avatarRemove'],
        '/profile/defaults'  => [ProfileController::class, 'saveDefaults'],
        '/profile/defaults/content' => [ProfileController::class, 'saveContentDefaults'],
        '/profile/defaults/lives' => [ProfileController::class, 'saveLiveDefaults'],
        '/bot'       => [BotController::class, 'toggleChannel'],
        '/stats/access'      => [StatsController::class, 'grant'],
        '/stats/access/revoke' => [StatsController::class, 'revoke'],
        '/bot/command' => [BotController::class, 'personalCommand'],
        '/bot/recheck' => [BotController::class, 'recheck'],
        '/bot/custom' => [BotController::class, 'saveCustom'],
        '/bot/custom/switch' => [BotController::class, 'switchCustom'],
        '/bot/custom/delete' => [BotController::class, 'deleteCustom'],
        '/bot/timer' => [BotController::class, 'saveTimer'],
        '/bot/shoutouts' => [BotController::class, 'saveShoutouts'],
        '/bot/timer/switch' => [BotController::class, 'switchTimer'],
        '/bot/timer/delete' => [BotController::class, 'deleteTimer'],
        '/admin/bot/settings' => [BotController::class, 'settings'],
        '/admin/bot/command' => [BotController::class, 'defaultCommand'],
        '/admin/bot/channel' => [BotController::class, 'block'],
        '/admin/bot/add'     => [BotController::class, 'adminChannel'],
        '/admin/bot/unfollows' => [EventsController::class, 'adminSwitch'],
        '/admin/bot/unfollows/user' => [EventsController::class, 'adminUser'],
        '/admin/channels/followers/load' => [ChannelStatsController::class, 'followersLoad'],
        '/notifications/read-all' => [NotificationController::class, 'readAll'],
        '/collabs/together'  => [CollabController::class, 'together'],
        '/collabs/session/respond' => [CollabController::class, 'respond'],
        '/collabs/session/propose' => [CollabController::class, 'propose'],
        '/collabs/session/answer' => [CollabController::class, 'answer'],
        '/collabs/session/leave' => [CollabController::class, 'leave'],
        '/admin/notifications' => [NotificationController::class, 'send'],
        '/admin/notifications/delete' => [NotificationController::class, 'delete'],
        '/admin/winners/remove' => [PrizeRemovalController::class, 'remove'],
        '/admin/errors/resolve' => [ErrorLogController::class, 'resolve'],
        '/admin/errors/clear' => [ErrorLogController::class, 'clear'],
        '/admin/bugs/update' => [SupportAdminController::class, 'bugUpdate'],
        '/admin/feedback/reply' => [SupportAdminController::class, 'feedbackReply'],
        '/admin/feedback/flag' => [SupportAdminController::class, 'feedbackFlag'],
        '/admin/surveys/save' => [SupportAdminController::class, 'surveySave'],
        '/admin/surveys/status' => [SupportAdminController::class, 'surveyStatus'],
        '/support/bug'       => [SupportController::class, 'bugCreate'],
        '/support/bug/comment' => [SupportController::class, 'bugComment'],
        '/support/bug/fix'   => [SupportController::class, 'bugAnswerFix'],
        '/support/images'    => [SupportController::class, 'imageUpload'],
        '/support/feedback'  => [SupportController::class, 'feedbackCreate'],
        '/support/message/reply' => [SupportController::class, 'threadReply'],
        '/support/survey'    => [SupportController::class, 'surveySubmit'],
        '/admin/notifications/preview' => [NotificationController::class, 'preview'],
        '/admin/notifications/image' => [NotificationController::class, 'image'],
        '/admin/bot/disconnect' => [BotController::class, 'disconnect'],
        '/profile/sessions/revoke'        => [ProfileController::class, 'revokeSession'],
        '/profile/sessions/revoke-others' => [ProfileController::class, 'revokeOtherSessions'],
        '/profile/twitch/disconnect'      => [ProfileController::class, 'twitchDisconnect'],
        '/profile/twitch/tracking'        => [ProfileController::class, 'twitchTracking'],
        '/profile/twitch-signin'          => [ProfileController::class, 'twitchSignin'],
        '/content/twitch'    => [ContentController::class, 'twitchPush'],
        '/vault/unlock'      => [ProfileController::class, 'unlockVault'],
        '/streamers'         => [StreamerController::class, 'store'],
        '/streamers/update'  => [StreamerController::class, 'update'],
        '/streamers/delete'  => [StreamerController::class, 'delete'],
        '/streamers/import'  => [StreamerController::class, 'import'],
        '/collabs'           => [CollabController::class, 'store'],
        '/collabs/update'    => [CollabController::class, 'update'],
        '/collabs/delete'    => [CollabController::class, 'delete'],
        '/collabs/plan'      => [CollabController::class, 'plan'],
        '/admin/games'       => [AdminController::class, 'storeGame'],
        '/admin/games/category' => [AdminController::class, 'gameCategory'],
        '/admin/games/hashtag' => [AdminController::class, 'gameHashtag'],
        '/admin/games/hashtags' => [AdminController::class, 'gameHashtags'],
        '/admin/games/steam' => [AdminController::class, 'attachSteam'],
        '/admin/games/actions/step' => [AdminController::class, 'gameActionStep'],
        '/admin/publishers'  => [AdminController::class, 'storePublisher'],
        '/admin/developers'  => [AdminController::class, 'storeDeveloper'],
        '/admin/key-sites'   => [AdminController::class, 'storeKeySite'],
        '/admin/api'         => [AdminController::class, 'saveApiSettings'],
        '/admin/settings'    => [AdminController::class, 'saveSettings'],
        '/admin/maintenance' => [MaintenanceController::class, 'save'],
        '/admin/stats-ignored' => [StatsIgnoredController::class, 'add'],
        '/admin/stats-ignored/remove' => [StatsIgnoredController::class, 'remove'],
        '/admin/settings/domains' => [AdminController::class, 'saveDomains'],
        '/admin/settings/contact' => [AdminController::class, 'saveContact'],
        '/admin/testimonials' => [AdminController::class, 'saveTestimonials'],
        '/admin/testimonials/toggle' => [AdminController::class, 'toggleTestimonial'],
        '/admin/testimonials/section' => [AdminController::class, 'toggleTestimonialsSection'],
        '/admin/users'       => [UserAdminController::class, 'store'],
        '/admin/users/update' => [UserAdminController::class, 'update'],
        '/admin/users/password' => [UserAdminController::class, 'resetPassword'],
        '/admin/users/delete' => [UserAdminController::class, 'delete'],
        '/admin/users/to-viewer' => [UserAdminController::class, 'toViewer'],
        '/admin/users/signup' => [UserAdminController::class, 'signup'],
        '/admin/users/auto-approve' => [UserAdminController::class, 'autoApprove'],
        '/admin/api/test'    => [AdminController::class, 'testProvider'],
        '/admin/lang'        => [LangController::class, 'save'],
        '/admin/lang/labels' => [LangController::class, 'saveCodeLabels'],
        '/admin/game-texts'  => [GameTextsController::class, 'save'],
        '/admin/emails/save' => [EmailAdminController::class, 'save'],
        '/admin/emails/preview' => [EmailAdminController::class, 'livePreview'],
        '/admin/emails/test' => [EmailAdminController::class, 'test'],
        '/admin/emails/discard' => [EmailAdminController::class, 'discard'],
        '/admin/emails/settings' => [EmailAdminController::class, 'saveSettings'],
        '/admin/emails/suppressions' => [EmailAdminController::class, 'suppression'],
        '/admin/import/game' => [ImportController::class, 'import'],
    ],
];

register_shutdown_function([SecurityLog::class, 'recordRequest'], $method, $path, $hasSession);

Maintenance::guard($method, $path);

$handler = $routes[$method][$path] ?? null;

if ($handler === null) {
    error_page(404);
}

if ($hasSession) {
    register_shutdown_function([UsageLog::class, 'recordPage'], $method, $path);
}

try {
    $handler();
} catch (Throwable $e) {
    if ($debug) {
        throw $e;
    }

    error_page(500, ErrorLog::exception($e));
}
