<?php
declare(strict_types=1);

/**
 * Viewers making clips with !clip, as themselves: still being prepared,
 * so the viewer area keeps it hidden until app.viewer_clips is turned on
 * in the configuration.
 *
 * The plan: a viewer authorizes StreamOrg on Twitch once (the clips:edit
 * scope, their own token), each streamer chooses whether their chat may
 * use !clip, and the bot then creates the clip with the caller's token so
 * Twitch credits them as its author. Until the authorization exists the
 * page only explains it, and no channel lists the viewer.
 */
final class ViewerClips
{
    /** Whether the viewer area shows the clips page. */
    public static function enabled(): bool
    {
        return (bool) Config::get('app.viewer_clips', false);
    }

    /**
     * The viewer's authorization to create clips: never given yet, as
     * there is no way to give it.
     *
     * @return array{authorized: bool, since: ?string}
     */
    public static function authorization(array $viewer): array
    {
        return ['authorized' => false, 'since' => null];
    }

    /**
     * The channels where the viewer may use !clip.
     *
     * @return list<array{login: string, name: string}>
     */
    public static function channels(array $viewer): array
    {
        return [];
    }
}
