<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('legacy_id')->nullable()->index();

            // Primary identity & site (all optional by design)
            $table->string('name')->nullable()->index();
            $table->string('site_address')->nullable();
            $table->string('site_address_fingerprint', 64)->nullable()->index();
            $table->string('building_type', 40)->nullable();
            $table->unsignedSmallInteger('number_of_units')->nullable()->default(1);

            // Section / bucket & canonical schedule
            $table->string('bucket', 40)->default('entries')->index();
            $table->string('previous_bucket', 40)->nullable();
            $table->date('due_date')->nullable()->index();
            $table->string('due_stage_trigger', 40)->nullable();
            $table->date('wait_until_date')->nullable();

            // Construction & CPE state
            $table->string('current_stage', 40)->nullable()->index();
            $table->unsignedTinyInteger('current_stage_completion')->nullable();
            $table->string('work_activity_level', 40)->nullable();
            $table->string('materials_status', 60)->nullable();
            $table->string('builder_type', 60)->nullable();
            $table->json('visible_bottlenecks')->nullable();
            $table->string('stories', 40)->nullable();
            $table->string('square_footage', 40)->nullable();
            $table->string('lot_type', 60)->nullable();
            $table->string('neighborhood_type', 60)->nullable();
            $table->string('architectural_complexity', 60)->nullable();

            // CPE calculated & progression state
            $table->string('cpe_sync_status', 30)->default('not_required');
            $table->timestamp('cpe_last_synced_at')->nullable();
            $table->decimal('cpe_overall_percent', 5, 4)->nullable();
            $table->timestamp('cpe_progression_anchor_at')->nullable();
            $table->decimal('cpe_progression_anchor_overall', 5, 4)->nullable();
            $table->date('cpe_project_start_date')->nullable();
            $table->date('projected_flooring_date')->nullable()->index();
            $table->date('assigned_flooring_date')->nullable();
            $table->json('cpe_timeline')->nullable();
            $table->timestamp('cpe_auto_progressed_at')->nullable();
            $table->timestamp('last_observed_at')->nullable();

            // Direct Sales Pipeline fields (no separate Opportunity table)
            $table->string('sales_stage', 40)->nullable()->default('met_owner');
            $table->boolean('met_with_owner')->nullable();
            $table->decimal('project_value', 12, 2)->nullable();
            $table->json('sales_stage_notes')->nullable();

            // Calling summary fields
            $table->unsignedInteger('call_count')->default(0);
            $table->unsignedInteger('missed_call_count')->default(0);
            $table->unsignedTinyInteger('call_urgency')->nullable();
            $table->timestamp('last_called_at')->nullable();
            $table->timestamp('calling_cycle_started_at')->nullable();

            // Ownership
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['bucket', 'due_date']);
            $table->index(['bucket', 'assigned_user_id']);
            $table->index(['bucket', 'projected_flooring_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
