<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('severity', 10)->default('info'); // info | success | warning | error
            $table->string('title', 150);
            $table->string('body', 500)->nullable();
            $table->json('data')->nullable();
            $table->string('dedupe_key', 120)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index('created_at');
            $table->index(['type', 'created_at']);
        });

        Schema::create('staff_notification_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_id')->constrained('staff_notifications')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();

            $table->unique(['notification_id', 'user_id'], 'staff_reads_unique');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_notification_reads');
        Schema::dropIfExists('staff_notifications');
    }
};