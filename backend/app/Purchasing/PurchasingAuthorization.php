<?php

namespace App\Purchasing;

use App\Identity\AdminIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PurchasingAuthorization
{
    public function __construct(private readonly AdminIdentity $identity) {}

    /** @return array{0:stdClass,1:stdClass} */
    public function authorize(Request $request, string $operation, ?array $sourcePermissions = null,
        array $requiredOperations = [], bool $ownerOnly = false, bool $forceFinance = false,
        bool $requireAllPermissions = false): array
    {
        $observed = $this->identity->session($request);
        abort_unless($observed, 401);
        $user = $this->identity->lockedCurrentUser($observed);
        abort_unless($user, 401);
        $session = $this->identity->session($request, true);
        abort_unless($session && $session->stage === 'active'
            && (string) $session->admin_user_id === (string) $user->id
            && (string) $session->auth_version === (string) $user->auth_version, 401);
        $finance = $forceFinance || in_array($operation, [
            'F14-API-034', 'F14-API-035', 'F14-API-036',
            'F07-API-006', 'F07-API-007', 'F07-API-008', 'F07-API-009',
            'F07-API-010', 'F07-API-011', 'F07-API-012', 'F07-API-013',
            'F07-API-014', 'F07-API-015', 'F07-API-016', 'F07-API-017',
            'F07-API-018', 'F07-API-019',
            'F10-API-008', 'F10-API-009', 'F10-API-010', 'F10-API-011',
            // The cost records carry the S02 F flag, the same as the landed
            // cost they sit beside: money the shop spent is a finance fact, so
            // the proof requirement comes from here and not from the account.
            'F11-API-005', 'F11-API-006', 'F11-API-007', 'F11-API-008',
        ], true)
            || in_array($operation, ['F14-API-016', 'F14-API-017'], true);
        if (($finance || $user->mfa_initialized_at !== null || $this->identity->owner($user))
            && ! $this->identity->proof($session, 'mfa')) {
            $this->identity->mfaRequired();
        }
        $this->identity->csrf($request, $session);
        if (str_starts_with($operation, 'F06-API-') && $this->identity->owner($user)) {
            $receivingOperations = array_values(array_filter(
                [...AdminIdentity::OWNER_RECEIPT_INTAKE, ...AdminIdentity::OWNER_QC_RELEASE,
                    ...AdminIdentity::OWNER_INVENTORY_READ, ...AdminIdentity::OWNER_LOT_UNBLOCK],
                static fn (string $code): bool => str_starts_with($code, 'F06-API-')));
            abort_unless(in_array($operation, $receivingOperations, true), 403);
            $ownerOnly = true;
        }
        abort_unless($this->identity->currentPurchasingGrant($user, $operation, $sourcePermissions,
            $requiredOperations, $ownerOnly, $requireAllPermissions), 403);
        $request->attributes->set('purchasingUser', $user);
        $request->attributes->set('purchasingSession', $session);
        $this->touch($session);

        return [$user, $session];
    }

    public function identity(): AdminIdentity
    {
        return $this->identity;
    }

    public function touch(stdClass $session): void
    {
        DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')
            ->update(['last_activity_at' => now()]);
    }
}
