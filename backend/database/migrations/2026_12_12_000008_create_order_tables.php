<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The order (F03-API-008, F03-API-009): the contract the buyer accepted, the
 * address it goes to, its immutable lines, and the transfer screenshot.
 *
 * Every line carries the price the buyer assented to, and the order carries the
 * hash of that assent, so a price that moved between the quote and the placement
 * cannot be absorbed silently.
 *
 * `delivery_fee` stays null. DR-DLV-002 says shipping is unpriced and an order
 * placed while it is empty carries no shipping charge rather than a free one, so
 * the column records "not priced" instead of a zero that would claim a decision
 * the owner has not made.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['orders'], 'Order', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE orders (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              order_number VARCHAR(50) NOT NULL,
              public_id CHAR(26) NOT NULL,
              customer_id BIGINT UNSIGNED NOT NULL,
              cart_id BIGINT UNSIGNED NOT NULL,
              payment_method VARCHAR(40) NOT NULL,
              order_state VARCHAR(40) NOT NULL,
              payment_state VARCHAR(30) NOT NULL,
              delivery_state VARCHAR(30) NOT NULL,
              confirmed_at DATETIME(6) NULL DEFAULT NULL,
              self_cancel_until DATETIME(6) NULL DEFAULT NULL,
              subtotal DECIMAL(14,2) NOT NULL,
              discount_total DECIMAL(14,2) NOT NULL,
              tax_total DECIMAL(14,2) NULL DEFAULT NULL,
              delivery_fee DECIMAL(14,2) NULL DEFAULT NULL,
              grand_total DECIMAL(14,2) NOT NULL,
              currency CHAR(3) NOT NULL DEFAULT 'EGP',
              price_assent_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              price_assented_at DATETIME(6) NOT NULL,
              current_revision INT UNSIGNED NOT NULL DEFAULT 1,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              UNIQUE KEY orders_order_number_unique (order_number),
              UNIQUE KEY orders_public_id_unique (public_id),
              UNIQUE KEY orders_cart_unique (cart_id),
              KEY orders_customer_time (customer_id,created_at,id),
              KEY orders_state_time (order_state,created_at,id),
              FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
              FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE RESTRICT,
              CHECK (payment_method IN ('cod','online')),
              CHECK (order_state IN ('created','awaiting_payment','confirmed','picking','packed','handed_to_carrier',
                'delivered','cancelled','return_to_sender','return_in_progress','closed','exception')),
              CHECK (payment_state IN ('unpaid','pending','unknown','paid','failed','review_required')),
              CHECK (delivery_state IN ('not_dispatched','handed_over','in_delivery','delivered','rts_pending','rts_received','exception')),
              CHECK (subtotal >= 0 AND discount_total >= 0 AND grand_total >= 0),
              CHECK (tax_total IS NULL OR tax_total >= 0),
              CHECK (delivery_fee IS NULL OR delivery_fee >= 0),
              CHECK (currency = 'EGP'),
              CHECK (current_revision >= 1 AND version >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE order_addresses (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              order_id BIGINT UNSIGNED NOT NULL,
              revision INT UNSIGNED NOT NULL,
              recipient_name VARCHAR(180) NOT NULL,
              mobile VARCHAR(20) NOT NULL,
              street_details VARCHAR(500) NOT NULL,
              region_code VARCHAR(80) NOT NULL,
              region_label VARCHAR(180) NULL DEFAULT NULL,
              delivery_notes VARCHAR(500) NULL DEFAULT NULL,
              UNIQUE KEY order_addresses_revision_unique (order_id,revision),
              FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
              CHECK (revision > 0)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE order_lines (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              order_id BIGINT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              line_key CHAR(26) NOT NULL,
              revision INT UNSIGNED NOT NULL,
              sku_code_snapshot VARCHAR(80) NOT NULL,
              name_ar_snapshot VARCHAR(255) NOT NULL,
              name_en_snapshot VARCHAR(255) NOT NULL,
              pack_snapshot VARCHAR(180) NOT NULL,
              quantity INT UNSIGNED NOT NULL,
              unit_price DECIMAL(14,2) NOT NULL,
              discount_amount DECIMAL(14,2) NOT NULL,
              tax_amount DECIMAL(14,2) NULL DEFAULT NULL,
              line_total DECIMAL(14,2) NOT NULL,
              UNIQUE KEY order_lines_key_revision_unique (order_id,line_key,revision),
              KEY order_lines_order_revision (order_id,revision),
              FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              CHECK (quantity > 0 AND unit_price >= 0 AND discount_amount >= 0 AND line_total >= 0)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE order_payment_proofs (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              order_id BIGINT UNSIGNED NOT NULL,
              storage_key VARCHAR(500) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              mime_type VARCHAR(100) NOT NULL,
              byte_size BIGINT UNSIGNED NOT NULL,
              original_name VARCHAR(255) NULL DEFAULT NULL,
              uploaded_by_customer_id BIGINT UNSIGNED NOT NULL,
              UNIQUE KEY order_payment_proofs_order_unique (order_id),
              UNIQUE KEY order_payment_proofs_storage_unique (storage_key),
              FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (uploaded_by_customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
              CHECK (byte_size > 0),
              CHECK (mime_type IN ('image/jpeg','image/png','image/webp'))
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        abort_if(DB::table('orders')->exists(), 409, 'An order is a contract with a buyer, so rollback would erase it.');
        Schema::dropIfExists('order_payment_proofs');
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('order_addresses');
        Schema::dropIfExists('orders');
    }
};
