<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('member_code', 20)->nullable()->unique();
            $table->string('name', 100);
            $table->string('whatsapp', 20)->unique(); // format ternormalisasi: 62...
            $table->string('email', 120)->nullable();
            $table->date('birth_date')->nullable();
            $table->unsignedBigInteger('total_points')->default(0); // cache dari ledger
            $table->boolean('is_active')->default(true);
            $table->string('source', 20)->default('cashier'); // cashier | guest
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('member_point_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playstation_type_id')->unique()->constrained('playstation_types')->restrictOnDelete();
            $table->unsignedInteger('points_per_hour')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('reward_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedInteger('points_required');
            $table->unsignedInteger('duration_minutes');
            // Null = berlaku untuk semua jenis PlayStation.
            $table->foreignId('playstation_type_id')->nullable()->constrained('playstation_types')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('reward_redemptions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->foreignId('reward_setting_id')->constrained('reward_settings')->restrictOnDelete();
            $table->string('reward_name', 100);          // snapshot
            $table->unsignedInteger('points_spent');     // snapshot
            $table->unsignedInteger('duration_minutes'); // snapshot
            $table->foreignId('station_id')->constrained('stations')->restrictOnDelete();
            $table->string('station_name', 80);          // snapshot
            $table->foreignId('rental_session_id')->unique()->constrained('rental_sessions')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['member_id', 'created_at']);
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('members')->restrictOnDelete();
            $table->string('type', 20); // earn | redeem | adjust
            $table->integer('points');  // bertanda: earn +, redeem -, adjust +/-
            $table->unsignedBigInteger('balance_after');
            $table->string('ref_type', 40)->nullable(); // rental_session | reward_redemption
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            // Satu sumber hanya boleh mencatat satu kali per tipe. NULL (adjust) tidak dibatasi.
            $table->unique(['type', 'ref_type', 'ref_id']);
            $table->index(['member_id', 'id']);
        });

        // Foreign key yang ditunda sejak langkah 3.
        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->foreign('member_id')->references('id')->on('members')->restrictOnDelete();
        });

        Schema::table('rental_sessions', function (Blueprint $table) {
            $table->foreign('member_id')->references('id')->on('members')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rental_sessions', function (Blueprint $table) {
            $table->dropForeign(['member_id']);
        });

        Schema::table('rental_transactions', function (Blueprint $table) {
            $table->dropForeign(['member_id']);
        });

        Schema::dropIfExists('point_transactions');
        Schema::dropIfExists('reward_redemptions');
        Schema::dropIfExists('reward_settings');
        Schema::dropIfExists('member_point_settings');
        Schema::dropIfExists('members');
    }
};