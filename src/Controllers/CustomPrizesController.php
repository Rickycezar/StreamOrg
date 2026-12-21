<?php
declare(strict_types=1);

/**
 * The vault's "Custom prizes" tab (/keys?kind=custom) and the custom prize
 * form, which the tab and a giveaway's page share: creating or editing a
 * prize or template (a template fills the form), deleting, and checking a
 * prize's text. Writing a text needs the vault open (it is
 * encrypted like a key code).
 */
final class CustomPrizesController
{
    /** The tab: the prizes, where each stands, and the templates. */
    public static function index(): void
    {
        Auth::requireLogin();

        $userId = (int) Auth::id();
        $stmt   = Database::connection()->prepare(
            "SELECT id, title FROM giveaways WHERE user_id = ? AND NOT is_direct AND status NOT IN ('finished', 'cancelled') ORDER BY created_at DESC"
        );
        $stmt->execute([$userId]);

        View::render('keys/custom', [
            'prizes'      => CustomPrizes::forUser($userId),
            'templates'   => CustomPrizes::templates($userId),
            'giveaways'   => $stmt->fetchAll(),
            'kind'        => 'custom',
            'kinds'       => KeysController::kinds($userId),
            'vaultLocked' => !Vault::isUnlocked($userId),
        ], __('ui.label.vault_kind_custom'));
    }

    /**
     * POST /keys/custom — saves the form: a new prize or template, or an
     * edit; with giveaway_id, the new prize joins that giveaway.
     */
    public static function save(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $userId     = (int) Auth::id();
        $giveawayId = (int) ($_POST['giveaway_id'] ?? 0);
        $back       = $giveawayId > 0 ? '/giveaways/show?id=' . $giveawayId : '/keys?kind=custom';

        try {
            $image = self::upload();
            $id    = CustomPrizes::save($userId, [
                'id'          => (int) ($_POST['id'] ?? 0),
                'title'       => (string) ($_POST['title'] ?? ''),
                'description' => (string) ($_POST['description'] ?? ''),
                'kind'        => (string) ($_POST['kind'] ?? ''),
                'icon'        => (string) ($_POST['icon'] ?? ''),
                'payload'     => (string) ($_POST['payload'] ?? ''),
                'template'    => ($_POST['template'] ?? '') === '1',
                'from'        => (int) ($_POST['from_template'] ?? 0),
            ], $image, ($_POST['save_template'] ?? '') === '1');

            if ($giveawayId > 0 && (int) ($_POST['id'] ?? 0) === 0) {
                Giveaways::addCustomPrizes($userId, $giveawayId, [$id]);
            }
        } catch (VaultLocked) {
            flash('error', __('ui.message.vault_locked'));
            redirect($back);
        } catch (UserError $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }

        flash('success', __($giveawayId > 0 ? 'ui.custom_prize.added_to_giveaway' : 'ui.custom_prize.saved'));
        redirect($back);
    }

    /** POST /keys/custom/delete — a prize or template in no giveaway and never given. */
    public static function delete(): void
    {
        Auth::requireLogin();
        Csrf::verify();

        $done = CustomPrizes::delete((int) Auth::id(), (int) ($_POST['id'] ?? 0));
        flash($done ? 'success' : 'error', __($done ? 'ui.message.deleted' : 'ui.custom_prize.error_in_use'));
        redirect('/keys?kind=custom');
    }

    /** POST /keys/custom/text — a prize's text for its owner, as JSON (the vault must be open). */
    public static function text(): void
    {
        Auth::requireLogin();
        Csrf::verify(json: true);

        try {
            $text = CustomPrizes::text((int) Auth::id(), (int) ($_POST['id'] ?? 0));
        } catch (VaultLocked) {
            json_response(['ok' => false, 'locked' => true, 'error' => __('ui.message.vault_locked')], 423);
        }

        if ($text === null) {
            json_response(['ok' => false, 'error' => __('ui.message.not_found')], 404);
        }

        json_response(['ok' => true, 'code' => $text]);
    }

    /**
     * The uploaded picture's bytes, if one was sent.
     *
     * @throws UserError when the upload failed or was too big
     */
    private static function upload(): ?string
    {
        $file = $_FILES['image'] ?? null;

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new UserError(sprintf(__('ui.custom_prize.error_image_big'), intdiv(CustomPrizeImages::MAX_BYTES, 1024 * 1024)));
        }

        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new UserError(__('ui.custom_prize.error_image'));
        }

        return (string) file_get_contents((string) $file['tmp_name']);
    }
}
