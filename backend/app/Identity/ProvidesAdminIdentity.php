<?php

namespace App\Identity;

/**
 * The admin identity behind the request, for the controllers that hold the authorization service.
 *
 * The method is one line and it lived in nineteen controllers as nineteen copies, in two shapes: twelve under
 * `AdminReadBoundary` returning `$this->authorization->identity()`, seven outside it, and two of those reaching for
 * `app(AdminIdentity::class)`. The two are equivalent rather than identical - `AdminIdentity` declares no instance
 * state and every method reads the request or the database - so the only reason there were two shapes is that nothing
 * owned the method. `PickReadController` forgot its copy and both of its reads answered 500 to every caller until #273
 * (#274 has the log line).
 *
 * It lives here rather than in `AdminReadBoundary` alone because seven command controllers call it and have no business
 * pulling in the read boundary to get it; the read boundary composes this trait instead. `ArchitectureRules` refuses a
 * twentieth copy, so a controller that needs the identity asks this trait rather than writing the method again.
 */
trait ProvidesAdminIdentity
{
    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }
}
