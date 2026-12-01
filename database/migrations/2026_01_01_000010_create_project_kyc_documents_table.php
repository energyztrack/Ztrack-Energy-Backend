<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_kyc_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            // Sales Executive Collected Files on Cloudflare R2
            $table->string('aadhaar_front_r2_url', 512)->nullable();
            $table->string('aadhaar_back_r2_url', 512)->nullable();
            $table->string('pan_front_r2_url', 512)->nullable();
            $table->string('cancelled_cheque_image_r2_url', 512)->nullable();
            $table->string('electricity_bill_pdf_r2_url', 512)->nullable();
            $table->string('vendor_customer_agreement_pdf_r2_url', 512)->nullable();
            $table->string('installation_site_image_r2_url', 512)->nullable();
            $table->string('consumer_signature_image_r2_url', 512)->nullable();

            // Documentator Submitted Compliance Package on Cloudflare R2
            $table->string('documentator_compiled_pdf_r2_url', 512)->nullable();
            $table->string('notary_document_pdf_r2_url', 512)->nullable();

            // Verification metadata
            $table->enum('verification_status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->unique('lead_id', 'kyc_docs_lead_uq');
            $table->index(['project_id', 'verification_status'], 'kyc_docs_proj_verify_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_kyc_documents');
    }
};
