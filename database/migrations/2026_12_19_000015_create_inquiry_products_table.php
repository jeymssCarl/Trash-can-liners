<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiry_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('requested_quantity', 12, 3)->nullable();
            $table->string('quantity_unit', 50)->nullable();
            $table->text('additional_notes')->nullable();
            $table->timestamps();

            $table->unique(['inquiry_id', 'product_id']);
            $table->index('product_id');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE inquiry_products ADD CONSTRAINT inquiry_quantity_positive
                CHECK (requested_quantity IS NULL OR requested_quantity > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_products');
    }
};
