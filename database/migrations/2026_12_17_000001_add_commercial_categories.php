<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('commercial_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
        });
        Schema::table('products', fn (Blueprint $table) => $table->foreignId('commercial_category_id')->nullable()->constrained());
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropConstrainedForeignId('commercial_category_id'));
        Schema::drop('commercial_categories');
    }
};
