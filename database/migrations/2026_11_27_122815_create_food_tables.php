<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('food_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_category_id')->constrained('food_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price');
            $table->string('photo_path')->nullable();
            $table->boolean('is_available')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['food_category_id', 'is_available']);
        });

        Schema::create('food_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('station_id')->constrained('stations')->restrictOnDelete();
            $table->string('station_name', 80); // snapshot
            $table->foreignId('rental_session_id')->nullable()->constrained('rental_sessions')->nullOnDelete();
            $table->string('status', 20)->default('awaiting_payment');
            $table->unsignedBigInteger('total_amount');
            $table->unsignedInteger('item_count'); // total porsi
            $table->string('note', 255)->nullable();
            $table->string('customer_ip', 45)->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'paid_at']);
            $table->index(['station_id', 'status']);
            $table->index(['status', 'expires_at']);
            $table->index('created_at');
        });

        Schema::create('food_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_order_id')->constrained('food_orders')->restrictOnDelete();
            $table->foreignId('food_product_id')->constrained('food_products')->restrictOnDelete();
            $table->string('product_name', 120);        // snapshot
            $table->unsignedBigInteger('unit_price');   // snapshot
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('subtotal');
            $table->timestamps();

            $table->index('food_order_id');
        });

        Schema::create('food_order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('food_order_id')->constrained('food_orders')->restrictOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('note', 255)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['food_order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_order_status_histories');
        Schema::dropIfExists('food_order_items');
        Schema::dropIfExists('food_orders');
        Schema::dropIfExists('food_products');
        Schema::dropIfExists('food_categories');
    }
};