<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_sizes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('width', 8, 2)->unsigned();
            $table->decimal('length', 8, 2)->unsigned();
            $table->enum('unit', ['in', 'cm'])->default('in');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'width', 'length', 'unit'], 'product_sizes_unique_dimensions');
            $table->index(['product_id', 'sort_order']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE product_sizes ADD CONSTRAINT product_sizes_positive_dimensions CHECK (width > 0 AND length > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_sizes');
    }
};
