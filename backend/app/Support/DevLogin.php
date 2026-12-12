<?php

namespace App\Support;

/**
 * The one-click local sign-in, and the wall around it.
 *
 * Two conditions, both required: the application is running in `local` or
 * `testing`, and the area's own flag is on. Anything else answers 404, the same
 * answer a route that does not exist gives, so a production caller learns
 * nothing about what is here. A password-less sign-in on a live server is a hole
 * nobody would see, which is why the refusal is a test rather than a comment.
 */
final class DevLogin
{
    public static function enabled(string $area): bool
    {
        return app()->environment(['local', 'testing']) && config($area.'.dev_login') === true;
    }

    public static function assertEnabled(string $area): void
    {
        abort_unless(self::enabled($area), 404);
    }
}
