<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('role', 40)->default('builder');
            $table->string('name')->nullable();
            $table->string('company')->nullable();
            $table->string('phone', 40)->nullable()->index();
            $table->string('email')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['client_id', 'sort_order']);
        });

        Schema::create('client_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('context', 40)->default('general');
            $table->text('body');
            $table->timestamps();

            $table->index(['client_id', 'created_at']);
        });

        Schema::create('client_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 40)->default('site');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'category']);
        });

        Schema::create('client_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('client_contacts')->nullOnDelete();
            $table->string('direction', 20)->default('outbound');
            $table->boolean('answered')->default(false);
            $table->string('outcome', 60)->nullable();
            $table->string('phone_dialed', 40)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('called_at')->index();
            $table->timestamps();

            $table->index(['client_id', 'called_at']);
        });

        Schema::create('client_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 40)->default('entry');
            $table->timestamp('observed_at')->index();
            $table->string('predicted_stage', 40)->nullable();
            $table->unsignedTinyInteger('predicted_stage_completion')->nullable();
            $table->string('observed_stage', 40)->nullable();
            $table->unsignedTinyInteger('observed_stage_completion')->nullable();
            $table->integer('days_since_anchor')->nullable();
            $table->json('input_snapshot')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'observed_at']);
        });

        Schema::create('client_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_bucket', 40)->nullable();
            $table->string('to_bucket', 40);
            $table->string('source', 40)->default('manual');
            $table->string('reason')->nullable();
            $table->timestamp('transferred_at')->index();
            $table->timestamps();

            $table->index(['client_id', 'transferred_at']);
        });

        Schema::create('client_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('primary_client_id')->constrained('clients')->cascadeOnDelete();
            $table->foreignId('attached_client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('notes')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['primary_client_id', 'attached_client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_links');
        Schema::dropIfExists('client_transfers');
        Schema::dropIfExists('client_observations');
        Schema::dropIfExists('client_calls');
        Schema::dropIfExists('client_files');
        Schema::dropIfExists('client_notes');
        Schema::dropIfExists('client_contacts');
    }
};
