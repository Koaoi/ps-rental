<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('type', 20); // new | extension
            $table->foreignId('station_id')->constrained('stations')->restrictOnDelete();
            $table->unsignedBigInteger('rental_session_id')->nullable()->index(); // FK ditambahkan di bawah
            $table->unsignedBigInteger('member_id')->nullable()->index();         // FK ditambahkan di langkah 5

            // Snapshot agar riwayat tidak berubah ketika harga/station diubah atau dihapus.
            $table->string('station_name', 80);
            $table->string('ps_type_name', 50);
            $table->unsignedBigInteger('hourly_price');

            $table->unsignedInteger('duration_minutes');
            $table->unsignedBigInteger('total_amount');
            $table->string('status', 20)->default('pending');
            $table->dateTime('hold_expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Maksimal satu rental baru yang menunggu bayar per station (hold), dijamin database.
            $table->unsignedBigInteger('hold_station_id')->nullable()
                ->virtualAs("IF(type = 'new' AND status = 'pending', station_id, NULL)")->unique();

            $table->index(['status', 'hold_expires_at']);
            $table->index(['station_id', 'status']);
            $table->index('created_at');
        });

        Schema::create('rental_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained('stations')->restrictOnDelete();
            $table->foreignId('rental_transaction_id')->nullable()->unique()
                ->constrained('rental_transactions')->restrictOnDelete();
            $table->unsignedBigInteger('member_id')->nullable()->index(); // FK ditambahkan di langkah 5

            $table->string('station_name', 80);
            $table->string('ps_type_name', 50);
            $table->unsignedBigInteger('hourly_price');

            $table->boolean('is_reward')->default(false);
            $table->string('status', 20)->default('active');
            $table->dateTime('started_at');
            $table->dateTime('ends_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->unsignedInteger('total_minutes');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Maksimal satu sesi aktif per station, dijamin database.
            $table->unsignedBigInteger('active_station_id')->nullable()
                ->virtualAs("IF(status = 'active', station_id, NULL)")->unique();

            $table->index(['status', 'ends_at']);
            $table->index(['station_id', 'started_at']);
        });

        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->foreign('rental_session_id')->references('id')->on('rental_sessions')->restrictOnDelete();
        });

        Schema::create('rental_session_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_session_id')->constrained('rental_sessions')->restrictOnDelete();
            // unique: satu transaksi perpanjangan hanya bisa diterapkan satu kali.
            $table->foreignId('rental_transaction_id')->unique()->constrained('rental_transactions')->restrictOnDelete();
            $table->unsignedInteger('minutes_added');
            $table->dateTime('previous_ends_at');
            $table->dateTime('new_ends_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('order_id', 50)->unique();
            $table->morphs('payable'); // rental_transactions sekarang, food_orders di langkah 7
            $table->string('method', 20);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('cash_received')->nullable();
            $table->unsignedBigInteger('cash_change')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'method']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('rental_session_extensions');

        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->dropForeign(['rental_session_id']);
        });

        Schema::dropIfExists('rental_sessions');
        Schema::dropIfExists('rental_transactions');
    }
};