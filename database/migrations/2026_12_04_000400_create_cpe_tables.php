<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cpe_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('label');
            $table->decimal('value', 10, 4);
            $table->string('help_text')->nullable();
            $table->timestamps();
        });

        Schema::create('cpe_stages', function (Blueprint $table) {
            $table->id();
            $table->string('stage_key', 40)->unique();
            $table->string('label', 80);
            $table->unsignedSmallInteger('sequence')->index();
            $table->decimal('start_percent', 5, 4);
            $table->decimal('end_percent', 5, 4);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('cpe_multiplier_categories', function (Blueprint $table) {
            $table->id();
            $table->string('category_key', 60)->unique();
            $table->string('label', 80);
            $table->string('input_field', 60);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('cpe_multiplier_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('cpe_multiplier_categories')->cascadeOnDelete();
            $table->string('option_key', 60);
            $table->string('label', 120);
            $table->decimal('multiplier', 6, 3)->default(1.000);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['category_id', 'option_key']);
        });

        Schema::create('cpe_prediction_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('observation_id')->nullable()->constrained('client_observations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 40)->default('cpe_sync');
            $table->json('input_snapshot');
            $table->json('settings_snapshot');
            $table->json('multiplier_breakdown');
            $table->decimal('total_multiplier', 8, 4);
            $table->decimal('current_overall_percent', 5, 4);
            $table->integer('projected_days');
            $table->integer('total_scaled_days');
            $table->date('projected_flooring_date');
            $table->json('timeline')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpe_prediction_runs');
        Schema::dropIfExists('cpe_multiplier_options');
        Schema::dropIfExists('cpe_multiplier_categories');
        Schema::dropIfExists('cpe_stages');
        Schema::dropIfExists('cpe_settings');
    }
};
