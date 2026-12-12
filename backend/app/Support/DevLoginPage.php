<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The local sign-in page: two buttons, no password.
 *
 * It is served by the API on the same host as the two web apps, so the cookies
 * it sets are sent to them (cookies ignore the port). Outside local and testing
 * it answers 404 like the endpoints behind it.
 */
final class DevLoginPage
{
    public function __invoke(Request $request): Response
    {
        DevLogin::assertEnabled('admin_identity');
        $admin = e((string) config('admin_identity.origin'));
        $customer = e((string) config('customer_identity.web_origin'));

        return response(<<<HTML
            <!doctype html>
            <html lang="ar" dir="rtl"><head><meta charset="utf-8">
            <title>Local sign-in</title>
            <style>
              body{font-family:system-ui,sans-serif;margin:4rem auto;max-width:34rem;line-height:1.7}
              button{font-size:1rem;padding:.6rem 1.2rem;margin:.4rem .4rem 1.2rem 0;cursor:pointer}
              p{color:#444}code{background:#f2f2f2;padding:.1rem .3rem}
            </style></head><body>
            <h1>Local sign-in</h1>
            <p>This page exists only when the application runs locally. It signs you in without a password.</p>
            <button id="admin">Sign in to the admin</button>
            <button id="customer">Sign in to the storefront</button>
            <p id="message"></p>
            <script>
              const message = document.getElementById('message');
              async function signIn(path, check, target) {
                message.textContent = 'Signing in...';
                const response = await fetch(path, {method: 'POST', credentials: 'include',
                  headers: {'Accept': 'application/json', 'Content-Type': 'application/json'}, body: '{}'});
                if (!response.ok) {
                  message.textContent = 'Refused (' + response.status + '). Is the flag on for this area?';
                  return;
                }
                // The session cookie is HttpOnly, so the only way to know the browser
                // kept it is to ask the API who it thinks we are. Without this a
                // dropped cookie lands the next page signed out with nothing to show.
                message.textContent = 'Confirming the session...';
                const session = await fetch(check, {credentials: 'include', cache: 'no-store',
                  headers: {'Accept': 'application/json'}});
                if (session.status === 401) {
                  message.textContent = 'The API signed you in, but the browser did not keep the session cookie, so the next page would show you signed out. Tell me this line and which browser you are using.';
                  return;
                }
                message.textContent = session.ok ? 'Signed in. Opening the app...'
                  : 'Signed in, but the session check answered ' + session.status + '. Opening the app anyway.';
                window.location.assign(target);
              }
              document.getElementById('admin').onclick = () => signIn('/api/v1/admin/auth/dev-login', '/api/v1/admin/me', '{$admin}');
              document.getElementById('customer').onclick = () => signIn('/api/v1/auth/dev-login', '/api/v1/me', '{$customer}');
            </script></body></html>
            HTML, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
