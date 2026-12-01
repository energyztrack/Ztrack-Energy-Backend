<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_installer_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('installer_id')->constrained('users')->cascadeOnDelete();
            $table->enum('proof_code', [
                'clamp_tightness',
                'mc4_connector_panel',
                'inverter_mc4_tightness',
                'inverter_make_type',
                'inverter_serial_photo',
                'inverter_with_acdb_dcdb',
                'inverter_earthing',
                'structure_earthing',
                'panel_to_panel_earthing',
                'earthing_pit_photo',
                'earthing_pit_connection',
                'la_earthing_connection',
                'la_with_solar_modules',
                'wire_to_earthing_pit',
                'acdb_termination',
                'acdb_spd_earthing',
                'dcdb_spd_earthing',
                'data_logger_photo',
                'data_logger_serial_photo',
                'state_subsidy_security_cheque',
                'central_subsidy_security_cheque',
            ]);
            $table->string('photo_r2_url', 512);
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->timestamp('captured_at');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'proof_code'], 'proj_installer_proofs_uq');
            $table->index(['project_id', 'installer_id'], 'proj_installer_proofs_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_installer_proofs');
    }
};
