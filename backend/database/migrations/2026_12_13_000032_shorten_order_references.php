<?php

use App\Orders\OrderReference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Short order references, and the old value kept so a reader holding one still finds the order.
 *
 * `order_number` used to be `ORD-` and a ULID. It is now the six-character reference the owner asked for.
 * The previous value moves to `legacy_order_number` rather than being discarded, because a customer or the
 * owner may be holding it in a message, and the admin search reads all three of the short reference, the
 * legacy value and the ULID in `public_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'legacy_order_number')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->string('legacy_order_number', 50)->nullable()->after('order_number');
                $table->unique('legacy_order_number', 'orders_legacy_order_number_unique');
            });
        }
        DB::table('orders')->whereNull('legacy_order_number')->orderBy('id')->chunkById(200,
            function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('orders')->where('id', $order->id)->update([
                        'legacy_order_number' => $order->order_number,
                        'order_number' => OrderReference::next(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('orders', 'legacy_order_number')) {
            return;
        }
        DB::table('orders')->whereNotNull('legacy_order_number')->orderBy('id')->chunkById(200,
            function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('orders')->where('id', $order->id)->update(['order_number' => $order->legacy_order_number]);
                }
            });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_legacy_order_number_unique');
            $table->dropColumn('legacy_order_number');
        });
    }
};
