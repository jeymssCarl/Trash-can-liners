<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->ulid('inquiry_reference')->unique();
            $table->enum('inquiry_type', ['general', 'quote']);
            $table->string('customer_name', 150);
            $table->string('email', 254);
            $table->string('phone', 40)->nullable();
            $table->string('company_name', 200)->nullable();
            $table->text('message');
            $table->enum('status', ['new', 'under_review', 'responded', 'closed'])->default('new');
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['inquiry_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
