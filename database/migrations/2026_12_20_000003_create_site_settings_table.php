<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('singleton_key')->default(1)->unique();
            $table->string('company_name', 200)->nullable();
            $table->string('company_email', 254)->nullable();
            $table->string('contact_number', 40)->nullable();
            $table->text('business_address')->nullable();
            $table->string('business_hours', 255)->nullable();
            $table->string('short_description', 500)->nullable();
            $table->string('logo_path', 255)->nullable()->unique();
            $table->string('logo_alt_text', 255)->nullable();
            $table->string('facebook_url', 500)->nullable();
            $table->string('instagram_url', 500)->nullable();
            $table->string('linkedin_url', 500)->nullable();
            $table->timestamps();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE site_settings ADD CONSTRAINT site_settings_singleton_only CHECK (singleton_key = 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
    }
};
