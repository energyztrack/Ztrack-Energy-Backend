<?php

namespace App\Http\Resources;

use App\Services\R2MediaService;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentatorProjectResource extends JsonResource
{
    public function toArray($request): array
    {
        $r2 = app(R2MediaService::class);
        $lead = $this->lead;
        $kyc = $this->kycDocuments;
        $assessment = $this->siteAssessmentForm;
        $latestDiscrepancy = $this->discrepancies->first();
        $serials = $this->equipmentSerials ?? collect();
        $proofs = $this->installerProofs ?? collect();

        $panelSerials = $serials->where('equipment_type', 'solar_panel')->values()->map(fn ($s) => [
            'id' => $s->id,
            'serial_number' => $s->serial_number,
            'panel_capacity_wp' => $s->panel_capacity_wp,
            'make_and_type' => $s->make_and_type,
            'quantity_used' => $s->quantity_used,
            'equipment_photo_r2_url' => $s->equipment_photo_r2_url,
            'download_url' => $r2->signedDownloadUrl('equipment_serial', $s->id),
            'scanned_at' => optional($s->scanned_at)->toIso8601String(),
        ]);

        $inverterSerials = $serials->where('equipment_type', 'solar_inverter')->values()->map(fn ($s) => [
            'id' => $s->id,
            'serial_number' => $s->serial_number,
            'make_and_type' => $s->make_and_type,
            'quantity_used' => $s->quantity_used,
            'equipment_photo_r2_url' => $s->equipment_photo_r2_url,
            'download_url' => $r2->signedDownloadUrl('equipment_serial', $s->id),
            'scanned_at' => optional($s->scanned_at)->toIso8601String(),
        ]);

        $earthingCodes = [
            'earthing_pit_photo',
            'earthing_pit_connection',
            'wire_to_earthing_pit',
            'inverter_earthing',
            'structure_earthing',
            'panel_to_panel_earthing',
            'la_earthing_connection',
        ];
        $earthingPhotos = $proofs->whereIn('proof_code', $earthingCodes)->values()->map(fn ($p) => [
            'id' => $p->id,
            'proof_code' => $p->proof_code,
            'photo_r2_url' => $p->photo_r2_url,
            'download_url' => $r2->signedDownloadUrl('proof', $p->id),
            'latitude' => $p->latitude,
            'longitude' => $p->longitude,
            'captured_at' => optional($p->captured_at)->toIso8601String(),
        ]);

        $stateCheque = $proofs->firstWhere('proof_code', 'state_subsidy_security_cheque');
        $centralCheque = $proofs->firstWhere('proof_code', 'central_subsidy_security_cheque');

        return [
            'id' => $this->id,
            'project_code' => $this->project_code,
            'current_stage' => $this->current_stage,
            'active_team' => $this->active_team,
            'status' => $this->status,
            'installation_completed_at' => optional($this->installation_completed_at)->toIso8601String(),

            'consumer_details' => $lead ? [
                'lead_id' => $lead->id,
                'reference_no' => $lead->reference_no,
                'consumer_name' => $lead->consumer_name,
                'phone' => $lead->phone,
                'email' => $lead->email,
                'address' => $lead->address,
                'pincode' => $lead->pincode,
                'state' => $lead->state,
                'capacity_kw' => $lead->capacity_kw,
                'panel_capacity_wp' => $lead->panel_capacity_wp,
                'connection_type' => $lead->connection_type,
                'payment_mode' => $lead->payment_mode,
            ] : null,

            'discrepancy' => [
                'has_mismatch' => $latestDiscrepancy !== null,
                'mismatched_fields' => $latestDiscrepancy?->mismatched_fields ?? [],
                'telesales_data' => $latestDiscrepancy?->telesales_data_json,
                'onsite_data' => $latestDiscrepancy?->onsite_data_json,
                'discrepancy_pdf_r2_url' => $latestDiscrepancy?->discrepancy_pdf_r2_url,
                'download_url' => $latestDiscrepancy ? $r2->signedDownloadUrl('discrepancy', $latestDiscrepancy->id) : null,
            ],

            'panel_serials' => $panelSerials,
            'inverter_serials' => $inverterSerials,
            'earthing_pit_connection_photos' => $earthingPhotos,

            'security_cheques' => [
                'state_subsidy_security_cheque' => $stateCheque ? [
                    'id' => $stateCheque->id,
                    'photo_r2_url' => $stateCheque->photo_r2_url,
                    'download_url' => $r2->signedDownloadUrl('proof', $stateCheque->id),
                    'captured_at' => optional($stateCheque->captured_at)->toIso8601String(),
                ] : null,
                'central_subsidy_security_cheque' => $centralCheque ? [
                    'id' => $centralCheque->id,
                    'photo_r2_url' => $centralCheque->photo_r2_url,
                    'download_url' => $r2->signedDownloadUrl('proof', $centralCheque->id),
                    'captured_at' => optional($centralCheque->captured_at)->toIso8601String(),
                ] : null,
            ],

            'sales_executive_files' => ($kyc || $assessment || $lead?->latestSiteVisit) ? [
                'executive_selfie_r2_url' => $lead?->latestSiteVisit?->executive_selfie_r2_url,
                'executive_selfie_download_url' => $lead?->latestSiteVisit ? $r2->signedDownloadUrl('visit_selfie', $lead->latestSiteVisit->id) : null,
                'aadhaar_front_r2_url' => $kyc?->aadhaar_front_r2_url,
                'aadhaar_front_download_url' => $kyc?->aadhaar_front_r2_url ? $r2->signedDownloadUrl('kyc_aadhaar_front', $kyc->id) : null,
                'aadhaar_back_r2_url' => $kyc?->aadhaar_back_r2_url,
                'aadhaar_back_download_url' => $kyc?->aadhaar_back_r2_url ? $r2->signedDownloadUrl('kyc_aadhaar_back', $kyc->id) : null,
                'pan_front_r2_url' => $kyc?->pan_front_r2_url,
                'pan_front_download_url' => $kyc?->pan_front_r2_url ? $r2->signedDownloadUrl('kyc_pan_front', $kyc->id) : null,
                'cancelled_cheque_image_r2_url' => $kyc?->cancelled_cheque_image_r2_url,
                'cancelled_cheque_download_url' => $kyc?->cancelled_cheque_image_r2_url ? $r2->signedDownloadUrl('kyc_cancelled_cheque', $kyc->id) : null,
                'electricity_bill_pdf_r2_url' => $kyc?->electricity_bill_pdf_r2_url,
                'electricity_bill_download_url' => $kyc?->electricity_bill_pdf_r2_url ? $r2->signedDownloadUrl('kyc_electricity_bill', $kyc->id) : null,
                'vendor_customer_agreement_pdf_r2_url' => $kyc?->vendor_customer_agreement_pdf_r2_url,
                'agreement_download_url' => $kyc?->vendor_customer_agreement_pdf_r2_url ? $r2->signedDownloadUrl('kyc_agreement', $kyc->id) : null,
                'installation_site_image_r2_url' => $kyc?->installation_site_image_r2_url,
                'installation_site_download_url' => $kyc?->installation_site_image_r2_url ? $r2->signedDownloadUrl('kyc_site_image', $kyc->id) : null,
                'consumer_signature_image_r2_url' => $kyc?->consumer_signature_image_r2_url,
                'consumer_signature_download_url' => $kyc?->consumer_signature_image_r2_url ? $r2->signedDownloadUrl('kyc_signature', $kyc->id) : null,
                'dev_done_by_sign_r2_url' => $assessment?->dev_done_by_sign_url,
                'dev_done_by_sign_download_url' => ($assessment && $assessment->dev_done_by_sign_url) ? $r2->signedDownloadUrl('assessment_dev_sign', $assessment->id) : null,
                'site_assessment_pdf_r2_url' => $assessment?->assessment_pdf_r2_url,
                'site_assessment_download_url' => $assessment ? $r2->signedDownloadUrl('site_assessment', $assessment->id) : null,
            ] : null,

            'documentator_files' => $kyc ? [
                'documentator_compiled_pdf_r2_url' => $kyc->documentator_compiled_pdf_r2_url,
                'notary_document_pdf_r2_url' => $kyc->notary_document_pdf_r2_url,
                'compiled_download_url' => ($kyc->documentator_compiled_pdf_r2_url)
                    ? $r2->signedDownloadUrl('documentator_compiled', $kyc->id)
                    : null,
                'notary_download_url' => ($kyc->notary_document_pdf_r2_url)
                    ? $r2->signedDownloadUrl('notary', $kyc->id)
                    : null,
            ] : null,

            'all_equipment_serials' => $serials->values(),
            'all_installer_proofs' => $proofs->values(),
        ];
    }
}
