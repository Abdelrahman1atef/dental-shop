<?php

use App\Identity\AdminIdentityController;
use App\Identity\AuditIdentityFailures;
use Illuminate\Support\Facades\Route;

if (app()->environment('testing') && config('admin_identity.enabled')) {
    Route::prefix('admin')->middleware(AuditIdentityFailures::class)->controller(AdminIdentityController::class)->group(function (): void {
        Route::post('auth/login', 'login');
        Route::post('auth/logout', 'logout');
        Route::get('me', 'me');
        Route::post('auth/mfa/challenges', 'challenge');
        Route::post('auth/mfa/challenges/{id}/verify', 'verify');
        Route::post('auth/mfa/enrollment/start', 'startEnrollment');
        Route::post('auth/mfa/enrollment', 'enrollment');
        Route::post('auth/activate', 'activate');
        Route::post('auth/recovery', 'recover');
        Route::post('auth/recovery-codes/rotate', 'rotateRecovery');
        Route::post('auth/password/change', 'changePassword');
        Route::get('users', 'staffList');
        Route::post('users', 'createStaff');
        Route::get('users/{id}', 'staffDetail');
        Route::post('users/{id}/disable', 'disable');
        Route::post('users/{id}/activation-code', 'issueActivation');
        Route::delete('users/{id}/activation-code', 'revokeActivation');
        Route::post('users/{id}/recovery-authorizations', 'issueRecovery');
        Route::delete('users/{id}/recovery-authorizations/current', 'revokeRecovery');
        Route::get('audit-events', 'auditList');
        Route::get('audit-events/{id}', 'auditDetail');
        // F14-API-013 remains gated for unresolved grant mappings.
    });
}
