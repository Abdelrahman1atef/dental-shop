<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A cart can belong to a visitor, not only to a customer.
 *
 * `customer_id` becomes nullable and a guest cart carries the hash of the token
 * in its cookie instead. The check keeps exactly one owner on every row: a cart
 * with both, or with neither, is not a cart anyone can be shown. The unique key
 * on (guest_token_hash, active_marker) is what makes one active cart per guest
 * true even when two requests open one at the same moment.
 *
 * The existing one_active_cart key stays and still holds for customers, because
 * MySQL treats NULLs in a unique key as distinct.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        abort_if(Schema::hasColumn('carts', 'guest_token_hash'), 409, 'The guest cart owner already exists.');

        DB::statement('ALTER TABLE carts MODIFY COLUMN customer_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE carts ADD COLUMN guest_token_hash CHAR(64) NULL DEFAULT NULL AFTER customer_id');
        DB::statement('ALTER TABLE carts ADD CONSTRAINT carts_one_owner
            CHECK ((customer_id IS NULL) <> (guest_token_hash IS NULL))');
        DB::statement('ALTER TABLE carts ADD UNIQUE KEY one_active_guest_cart (guest_token_hash, active_marker)');
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        // A guest cart is a visitor's cart, not a customer's, and there is no
        // customer to move it to. Refuse rather than delete somebody's cart.
        abort_if(DB::table('carts')->whereNotNull('guest_token_hash')->exists(), 409,
            'Guest carts exist, so rollback would delete a visitor\'s cart.');

        DB::statement('ALTER TABLE carts DROP KEY one_active_guest_cart');
        DB::statement('ALTER TABLE carts DROP CHECK carts_one_owner');
        DB::statement('ALTER TABLE carts DROP COLUMN guest_token_hash');
        DB::statement('ALTER TABLE carts MODIFY COLUMN customer_id BIGINT UNSIGNED NOT NULL');
    }
};
