<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->integer('unlotted_warehouse')->default(0));
        Schema::table('stock_receipts', fn (Blueprint $t) => $t->integer('warehouse_quantity')->default(0));
        DB::statement('ALTER TABLE products ADD CHECK (unlotted_warehouse BETWEEN 0 AND stock)');
        DB::statement('ALTER TABLE stock_receipts ADD CHECK (warehouse_quantity BETWEEN 0 AND COALESCE(remaining_quantity,0))');
        Schema::create('location_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('receipt_id')->nullable()->constrained('stock_receipts');
            $t->foreignId('user_id')->constrained();
            $t->string('origin', 12);
            $t->string('destination', 12);
            $t->integer('quantity');
            $t->string('reason')->nullable();
            $t->uuid('operation')->nullable()->unique();
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::drop('location_events');
        Schema::table('stock_receipts', fn (Blueprint $t) => $t->dropColumn('warehouse_quantity'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('unlotted_warehouse'));
    }
};
