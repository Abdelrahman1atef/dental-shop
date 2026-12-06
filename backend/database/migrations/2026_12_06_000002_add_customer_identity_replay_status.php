<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_identity_idempotency')
            && ! Schema::hasColumn('customer_identity_idempotency', 'response_status')) {
            Schema::table('customer_identity_idempotency', function (Blueprint $table): void {
                $table->unsignedSmallInteger('response_status')->default(201)->after('request_hash');
            });
        }
    }

    public function down(): void
    {
        // Preserve the operation receipts; rolling back their safe response
        // metadata must never remove customer identity or idempotency history.
    }
};
