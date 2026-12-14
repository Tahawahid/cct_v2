<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entry_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_filename');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->string('status', 30)->default('active')->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('entry_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_import_id')->constrained('entry_imports')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('status', 30)->default('pending')->index();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->json('raw_data')->nullable();
            $table->json('normalized_data');
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->timestamps();

            $table->index(['entry_import_id', 'status', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_import_rows');
        Schema::dropIfExists('entry_imports');
    }
};
