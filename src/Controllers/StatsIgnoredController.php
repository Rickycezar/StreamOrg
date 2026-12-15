<?php
declare(strict_types=1);

/**
 * Administration → Ignored accounts: the Twitch accounts every channel's
 * viewer statistics leave out (see StatsIgnored).
 */
final class StatsIgnoredController
{
    /** GET /admin/stats-ignored */
    public static function show(): void
    {
        Auth::requireAdmin();

        View::render('admin/stats_ignored', ['accounts' => StatsIgnored::all()], __('ui.stats_ignored.title'));
    }

    /** POST /admin/stats-ignored — adds accounts. */
    public static function add(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        try {
            $added = StatsIgnored::add((string) ($_POST['logins'] ?? ''), (string) ($_POST['note'] ?? ''), (int) Auth::id());
            flash('success', sprintf(__('ui.stats_ignored.added'), $added));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
        }

        redirect('/admin/stats-ignored');
    }

    /** POST /admin/stats-ignored/remove — counts an account again. */
    public static function remove(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        StatsIgnored::remove((string) ($_POST['login'] ?? ''));
        flash('success', __('ui.stats_ignored.removed'));
        redirect('/admin/stats-ignored');
    }
}
