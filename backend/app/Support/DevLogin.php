<?php

namespace App\Support;

use Illuminate\Http\Request;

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

    /**
     * The origin check these endpoints can carry, and why it is not the strict
     * one the rest of the admin surface uses.
     *
     * The admin app calls the admin API through its own Vite proxy, so `Origin`
     * there is the app's origin and equality is right. The sign-in page is served
     * by the API itself, so its same-origin POST carries the API's own origin.
     * Both are allowed; anything else, and any cross-site request, is refused.
     */
    public static function assertSameOrigin(Request $request, string $area): void
    {
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $origin = $request->headers->get('Origin');
        if ($origin === null) {
            return;
        }
        $allowed = array_values(array_filter([$request->getSchemeAndHttpHost(), rtrim((string) config('app.url'), '/'),
            (string) config($area.'.origin'), (string) config($area.'.web_origin')], static fn (string $value): bool => $value !== ''));
        abort_unless(in_array($origin, $allowed, true), 403);
    }
}
