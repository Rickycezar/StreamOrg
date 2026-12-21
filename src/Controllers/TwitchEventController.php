<?php
declare(strict_types=1);

/**
 * The address Twitch delivers EventSub messages to. No session, no CSRF
 * token: the message signature is the authentication. When the live
 * routine started content, the answer goes out first and the work that
 * calls Twitch follows (LiveTracker::afterCommit).
 */
final class TwitchEventController
{
    /**
     * Sends the whole answer and closes it, so Twitch has it at once while
     * the work after it (sending a title, waking the bot) carries on.
     */
    private static function answerFirst(string $content): void
    {
        ignore_user_abort(true);
        header('Connection: close');
        header('Content-Length: ' . strlen($content));
        echo $content;

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        flush();
    }

    public static function receive(): void
    {
        $body   = (string) file_get_contents('php://input');
        $header = static fn (string $name): string => (string) ($_SERVER['HTTP_TWITCH_EVENTSUB_MESSAGE_' . $name] ?? '');

        $id        = $header('ID');
        $timestamp = $header('TIMESTAMP');

        if (!TwitchEventSub::verify($id, $timestamp, $header('SIGNATURE'), $body)) {
            http_response_code(403);
            exit;
        }

        $payload = json_decode($body, true);

        [$status, $type, $content] = TwitchEventSub::handle($id, $header('TYPE'), $timestamp, is_array($payload) ? $payload : []);

        http_response_code($status);
        header('Content-Type: ' . $type);

        if (LiveTracker::hasPending()) {
            self::answerFirst($content);

            try {
                LiveTracker::afterCommit();
            } catch (Throwable $e) {
                ErrorLog::note('Live tracker after commit: ' . $e->getMessage());
            }

            exit;
        }

        echo $content;
        exit;
    }
}
