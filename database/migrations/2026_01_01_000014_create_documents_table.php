<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->enum('doc_type', [
                'agreement',
                'notary',
                'compliance',
                'net_metering',
                'commissioning_certificate',
                'other',
            ]);
            $table->string('title', 150)->nullable();
            $table->string('file_path');
            $table->string('mime_type', 80)->nullable();
            $table->unsignedInteger('file_size_kb')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'doc_type'], 'documents_proj_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
