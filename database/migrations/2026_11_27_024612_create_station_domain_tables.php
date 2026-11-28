<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('playstation_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('rental_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playstation_type_id')->constrained('playstation_types')->restrictOnDelete();
            $table->unsignedBigInteger('price_per_hour');
            $table->timestamp('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['playstation_type_id', 'effective_from']);
        });

        Schema::create('stations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playstation_type_id')->constrained('playstation_types')->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedBigInteger('hourly_price_override')->nullable();
            $table->string('status', 20)->default('available');
            $table->timestamps();
            $table->softDeletes();
            // Nama unik hanya di antara station yang belum dihapus.
            $table->string('active_name', 80)->nullable()
                ->virtualAs('IF(deleted_at IS NULL, name, NULL)')->unique();
            $table->index(['status', 'playstation_type_id']);
        });

        Schema::create('station_qr_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('station_id')->constrained('stations')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            // Maksimal satu token aktif per station, dijamin oleh database.
            $table->unsignedBigInteger('active_station_id')->nullable()
                ->virtualAs('IF(revoked_at IS NULL, station_id, NULL)')->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('station_qr_tokens');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('rental_prices');
        Schema::dropIfExists('playstation_types');
    }
};