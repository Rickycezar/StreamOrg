<?php
declare(strict_types=1);

/**
 * Renders a plain-PHP template from views/ inside views/layout.php.
 */
final class View
{
    public static function render(string $template, array $data = [], ?string $title = null): void
    {
        $content = self::capture($template, $data);
        $pageTitle = $title;

        require dirname(__DIR__) . '/views/layout.php';
    }

    /**
     * Renders a sign-in style page (sign in, sign up, choose or reset a
     * password, unsubscribe) in the app's look but never with its menu:
     * these are reached from e-mails, often in a browser where someone
     * else, or the same person, is already signed in.
     */
    public static function authPage(string $template, array $data = [], ?string $title = null): void
    {
        $content   = self::capture($template, $data);
        $pageTitle = $title;
        $bare      = true;

        require dirname(__DIR__) . '/views/layout.php';
    }

    /**
     * Renders a page for the general public (claim links, viewers' prizes,
     * the privacy policy) in the landing page's look, without the app's menu.
     */
    public static function publicPage(string $template, array $data = [], ?string $title = null): void
    {
        $content   = self::capture($template, $data);
        $pageTitle = $title;

        require dirname(__DIR__) . '/views/public_layout.php';
    }

    /** Renders without the surrounding layout — used for AJAX fragments. */
    public static function partial(string $template, array $data = []): string
    {
        return self::capture($template, $data);
    }

    /**
     * Runs a template with $data as its variables. The file's own variable
     * has a name no template uses: one called "path" once hid the value a
     * page passed, and printed the server's folders in the home page.
     */
    private static function capture(string $template, array $data): string
    {
        $__view = dirname(__DIR__) . '/views/' . $template . '.php';

        if (!is_file($__view)) {
            throw new RuntimeException("View not found: {$template}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $__view;

        return (string) ob_get_clean();
    }
}
