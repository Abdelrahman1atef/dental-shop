<?php

namespace App\Identity;

use JsonException;

/**
 * F14-API-012: an admin role as a reader sees it.
 *
 * Moved out of `AdminIdentityController` so the read inventory can pin the body. The permission codes are stored as a
 * JSON array and answered as one, which is the field a client branches on, so a change here is a change to what the
 * panel can see rather than only to how it looks.
 */
final class RoleProjection
{
    /** @throws JsonException when the stored codes are not the array the column is written as */
    public static function detail(object $role): array
    {
        return [
            'id' => (string) $role->id,
            'code' => $role->code,
            'name' => $role->name,
            'permission_codes' => array_values(json_decode((string) $role->permission_codes, true, flags: JSON_THROW_ON_ERROR)),
            'version' => (int) $role->version,
        ];
    }
}
