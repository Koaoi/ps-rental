<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider_transaction_id', 64)->nullable()->index();
            $table->string('provider_status', 30)->nullable();
            $table->text('qr_string')->nullable();
            $table->text('qr_image_url')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->boolean('needs_review')->default(false);
            $table->string('review_note', 255)->nullable();

            // Maksimal satu pembayaran pending per transaksi, dijamin database.
            $table->string('pending_key', 120)->nullable()
                ->virtualAs("IF(status = 'pending', CONCAT(payable_type, ':', payable_id), NULL)")
                ->unique();

            $table->index(['method', 'status', 'expires_at']);
            $table->index('needs_review');
        });

        Schema::create('webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30);
            $table->string('order_id', 80)->nullable()->index();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('handled')->default(false);
            $table->string('result', 200)->nullable();
            $table->json('payload')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['provider', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_logs');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['pending_key']);
            $table->dropIndex(['provider_transaction_id']);
            $table->dropIndex(['method', 'status', 'expires_at']);
            $table->dropIndex(['needs_review']);
            $table->dropColumn([
                'provider_transaction_id', 'provider_status', 'qr_string', 'qr_image_url',
                'last_checked_at', 'needs_review', 'review_note', 'pending_key',
            ]);
        });
    }
};