<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->char('key_digest', 64)->unique();
            $table->foreignId('created_by')->constrained('admin_users')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('supplier_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('supplier_accounts')->restrictOnDelete();
            $table->uuid('request_key');
            $table->unique(['supplier_id', 'request_key']);
            $table->index(['supplier_id', 'id']);
            $table->string('sku_code', 80);
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('brand', 120);
            $table->string('pack_variant', 180);
            $table->enum('status', ['pending', 'accepted', 'declined'])->default('pending');
            $table->index(['status', 'id']);
            $table->foreignId('sku_id')->nullable()->unique()->constrained('skus')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_submissions');
        Schema::dropIfExists('supplier_accounts');
    }
};
