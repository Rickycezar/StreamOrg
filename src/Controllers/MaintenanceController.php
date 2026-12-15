<?php
declare(strict_types=1);

/**
 * Administration → Maintenance: locking the site (see Maintenance), with
 * the viewer area open or not, the addresses that are never locked out,
 * an optional message, and the way-in address.
 */
final class MaintenanceController
{
    /** GET /admin/maintenance */
    public static function show(): void
    {
        Auth::requireAdmin();

        View::render('admin/maintenance', [
            'on'      => Maintenance::on(),
            'viewers' => Maintenance::viewersOpen(),
            'ips'     => Maintenance::allowed(),
            'message' => Maintenance::message(),
            'wayIn'   => Maintenance::wayInUrl(),
            'myIp'    => client_ip(),
            'mine'    => Maintenance::fromAllowedAddress(),
        ], __('ui.maintenance.title'));
    }

    /** POST /admin/maintenance */
    public static function save(): void
    {
        Auth::requireAdmin();
        Csrf::verify();

        $on  = ($_POST['on'] ?? '') === '1';
        $ips = (string) ($_POST['ips'] ?? '');

        if (($_POST['add_mine'] ?? '') === '1' && ($mine = client_ip()) !== null) {
            $ips .= "\n" . $mine;
        }

        $bad = Maintenance::save(
            $on,
            ($_POST['viewers'] ?? '') === '1',
            $ips,
            (string) ($_POST['message'] ?? ''),
            (int) Auth::id(),
        );

        if ($bad !== []) {
            flash('error', sprintf(__('ui.maintenance.bad_ips'), implode(', ', $bad)));
        }

        flash('success', __($on ? 'ui.maintenance.saved_on' : 'ui.maintenance.saved_off'));
        redirect('/admin/maintenance');
    }
}
