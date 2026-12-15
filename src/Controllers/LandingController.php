<?php
declare(strict_types=1);

/**
 * The public home page: what StreamOrg is, a way in for people who have an
 * account, and a way to join: signing up while e-mail is live (Signups),
 * otherwise an address to write to. Signed-in people are only offered the
 * way back into the app. Also the battle draw's page (/sorteio-batalha),
 * which explains the game and opens its public version. Both are rendered
 * without the app's layout: visitors have no menu to show.
 */
final class LandingController
{
    public static function index(): void
    {
        $email  = contact_email();
        $signup = !Auth::check() && Mailer::ready();

        $subject = __('ui.landing.mail_subject');
        $body    = __('ui.landing.mail_body');

        echo View::partial('landing', [
            'signedIn' => Auth::check(),
            'viewer'   => Auth::check() ? null : Viewers::current(),
            'signup'   => $signup,
            'autoApprove' => Signups::autoApprove(),
            'email'    => $email,
            'art'      => self::art(),
            'testimonials' => Testimonials::forLocale(Lang::locale()),
            'mailto'   => $email === '' || $signup || Auth::check() ? null
                : 'mailto:' . $email . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($body),
        ]);
    }

    /** GET /sorteio-batalha (also /battle-draw): the battle draw explained, with its public game a click away. */
    public static function battle(): void
    {
        echo View::partial('battle', [
            'signedIn' => Auth::check(),
            'viewer'   => Auth::check() ? null : Viewers::current(),
            'signup'   => !Auth::check() && Mailer::ready(),
            'game'     => url('/games/boss-draw/?' . http_build_query(['lang' => Lang::locale()])),
            'path'     => (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/sorteio-batalha'), PHP_URL_PATH),
        ]);
    }

    /**
     * Box art from the catalogue for the page's illustrations, newest
     * releases first. Empty on a fresh install: the page draws placeholders.
     *
     * @return list<array{title:string, url:string}>
     */
    private static function art(): array
    {
        try {
            $rows = Database::connection()->query(
                "SELECT g.title, i.path, i.updated_at
                   FROM game_images i JOIN games g ON g.id = i.game_id
                  WHERE i.kind = 'portrait'
               ORDER BY g.release_date DESC NULLS LAST, g.id DESC
                  LIMIT 5"
            )->fetchAll();
        } catch (PDOException) {
            return [];
        }

        return array_map(static fn (array $r): array => [
            'title' => (string) $r['title'],
            'url'   => GameImages::publicUrl($r['path'], (string) $r['updated_at']),
        ], $rows);
    }
}
