<?php
declare(strict_types=1);

/**
 * Keys → Bundles: grouping keys already in the vault into bundles that
 * are handed out as one item (see KeyBundles), naming them and undoing
 * them.
 */
final class KeyBundlesController
{
    /** GET /keys/bundles */
    public static function index(): void
    {
        Auth::requireLogin();
        $userId = (int) Auth::id();

        View::render('keys/bundles', [
            'bundles' => KeyBundles::forUser($userId),
            'rows'    => KeyPicker::rows($userId, 'bundle'),
            'picked'  => array_map('intval', (array) ($_GET['key'] ?? [])),
        ], __('ui.bundle.title'));
    }

    /** POST /keys/bundles — a new bundle from the chosen keys. */
    public static function create(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        try {
            $id = KeyBundles::create((int) Auth::id(), array_map('intval', (array) ($_POST['key_ids'] ?? [])), (string) ($_POST['title'] ?? ''));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect('/keys/bundles');
        }

        flash('success', __('ui.bundle.created'));
        redirect('/keys/bundles#bundle-' . $id);
    }

    /** POST /keys/bundles/rename */
    public static function rename(): void
    {
        Auth::requireLogin();
        Csrf::verify();
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;

        try {
            $ok = KeyBundles::rename((int) Auth::id(), $id, (string) ($_POST['title'] ?? ''));
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect('/keys/bundles#bundle-' . $id);
        }

        flash($ok ? 'success' : 'error', __($ok ? 'ui.message.saved' : 'ui.message.not_found'));
        redirect('/keys/bundles#bundle-' . $id);
    }

    /** POST /keys/bundles/dissolve — the keys become single keys again. */
    public static function dissolve(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        try {
            $ok = KeyBundles::dissolve((int) Auth::id(), filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect('/keys/bundles');
        }

        flash($ok ? 'success' : 'error', __($ok ? 'ui.bundle.dissolved' : 'ui.message.not_found'));
        redirect('/keys/bundles');
    }
}
