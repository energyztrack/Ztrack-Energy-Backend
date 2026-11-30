<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kyc_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->enum('doc_type', [
                'electricity_bill',
                'cancelled_cheque_1',
                'cancelled_cheque_2',
                'aadhaar_card',
                'pan_card',
                'consumer_signature',
                'other',
            ]);
            $table->string('document_number', 80)->nullable();
            $table->string('file_path');
            $table->string('mime_type', 80)->nullable();
            $table->unsignedInteger('file_size_kb')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->enum('verification_status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'doc_type'], 'kyc_docs_proj_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kyc_documents');
    }
};
