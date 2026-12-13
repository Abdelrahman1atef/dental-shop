<?php

namespace App\Identity\Customer;

/**
 * A token for the one-click local sign-in, and nothing else.
 *
 * This is a port of its own rather than a method on `CustomerFirebaseAuth` on
 * purpose. The verifier interface is the production boundary, and every double that
 * implements it would have had to carry a dev-only operation it has no business
 * knowing about: adding one there broke the whole identity suite the first time it was
 * tried. Only the local sign-in resolves this, and it is bound only when that sign-in
 * is enabled.
 */
interface DevSignIn
{
    /**
     * A token a verifier will accept, for the named account.
     *
     * A configuration that names no provider is a mistake and answers as one; a
     * provider that is configured and does not answer is an outage and answers as one.
     * Collapsing both into one status is how a typo looks like an outage.
     */
    public function token(string $email, string $password): string;
}
