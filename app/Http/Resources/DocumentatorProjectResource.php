<?php

namespace App\Http\Resources;

use App\Models\ProjectInstallerProof;
use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentatorProjectResource extends JsonResource
{
    public function toArray($request): array
    {
        $r2 = app(R2MediaService::class);
        $lead = $this->lead;
        $kyc = $this->kycDocuments;
        if ($kyc) {
            if (!$kyc->relationLoaded('project')) {
                $kyc->setRelation('project', $this->resource);
            }
            if (!$kyc->relationLoaded('lead') && $lead) {
                $kyc->setRelation('lead', $lead);
            }
        }
        $assessment = $this->siteAssessmentForm;
        $latestDiscrepancy = $this->discrepancies->first();
        $serials = $this->equipmentSerials ?? collect();
        $proofs = $this->installerProofs ?? collect();
        $quotations = $this->relationLoaded('quotations') ? ($this->quotations ?? collect()) : collect();

        $resolveUrl = static fn (?string $url): ?string => !empty($url)
            ? $r2->getSignedUrl($url)
            : null;

        $formatSerial = function ($s) use ($r2, $lead, $resolveUrl): array {
            $photoUrl = $resolveUrl($s->equipment_photo_r2_url);

            return [
                'id' => $s->id,
                'equipment_type' => $s->equipment_type,
                'serial_number' => $s->serial_number,
                'panel_capacity_wp' => $s->panel_capacity_wp,
                'make_and_type' => $s->make_and_type,
                'quantity_used' => $s->quantity_used,
                'equipment_photo_r2_url' => $photoUrl,
                'location_map_url' => $s->location_map_url,
                'stamped_at' => optional($s->stamped_at)->toIso8601String(),
                'download_url' => $photoUrl ? $r2->signedDownloadUrl('equipment_serial', $s->id) : null,
                'download_filename' => $photoUrl ? DocumentFilenameHelper::labeledDocument(
                    'Equipment_Serial_' . DocumentFilenameHelper::sanitizeSegment((string) $s->equipment_type, 'Unit'),
                    $this->project_code ?: $lead?->reference_no,
                    DocumentFilenameHelper::normalizeExtension($photoUrl, 'jpg')
                ) : null,
                'scanned_at' => optional($s->scanned_at)->toIso8601String(),
            ];
        };

        $panelSerials = $serials->where('equipment_type', 'solar_panel')->values()->map($formatSerial);
        $inverterSerials = $serials->where('equipment_type', 'solar_inverter')->values()->map($formatSerial);
        $dataLoggerSerials = $serials->where('equipment_type', 'data_logger')->values()->map($formatSerial);

        $earthingCodes = [
            'earthing_pit_photo',
            'earthing_pit_connection',
            'wire_to_earthing_pit',
            'inverter_earthing',
            'structure_earthing',
            'panel_to_panel_earthing',
            'la_earthing_connection',
            'acdb_spd_earthing',
            'dcdb_spd_earthing',
        ];
        $chequeCodes = [
            'state_subsidy_security_cheque',
            'central_subsidy_security_cheque',
        ];

        $formatProof = function ($p) use ($r2, $resolveUrl): array {
            $photoUrl = $resolveUrl($p->photo_r2_url);
            $code = (string) $p->proof_code;

            return [
                'id' => $p->id,
                'proof_code' => $code,
                'label' => ProjectInstallerProof::PROOF_DEFINITIONS[$code]['en'] ?? ucwords(str_replace('_', ' ', $code)),
                'photo_r2_url' => $photoUrl,
                'url' => $photoUrl,
                'location_map_url' => $p->location_map_url,
                'stamped_at' => optional($p->stamped_at)->toIso8601String(),
                'download_url' => $r2->signedDownloadUrl('proof', $p->id),
                'download_filename' => DocumentFilenameHelper::installerProof($code, $this->project_code),
                'latitude' => $p->latitude,
                'longitude' => $p->longitude,
                'captured_at' => optional($p->captured_at)->toIso8601String(),
            ];
        };

        $earthingPhotos = $proofs->whereIn('proof_code', $earthingCodes)->values()->map($formatProof);
        $allInstallationProofPhotos = $proofs
            ->reject(fn ($p) => in_array((string) $p->proof_code, $chequeCodes, true))
            ->sortBy(fn ($p) => in_array((string) $p->proof_code, $earthingCodes, true) ? 0 : 1)
            ->values()
            ->map($formatProof);

        $artifactLocations = is_array($kyc?->artifact_locations_json) ? $kyc->artifact_locations_json : [];
        $resolveKycMapUrl = static function (string $field) use ($artifactLocations, $kyc): ?string {
            if (R2MediaService::isCleanDocumentSlot($field)) {
                return null;
            }
            $item = $artifactLocations[$field] ?? null;
            if (is_array($item) && ($item['geotagged'] ?? null) === false) {
                return null;
            }
            return is_array($item) ? ($item['location_map_url'] ?? $kyc?->location_map_url) : $kyc?->location_map_url;
        };
        $resolveKycStampedAt = static function (string $field) use ($artifactLocations, $kyc): ?string {
            if (R2MediaService::isCleanDocumentSlot($field)) {
                return null;
            }
            $item = $artifactLocations[$field] ?? null;
            if (is_array($item) && ($item['geotagged'] ?? null) === false) {
                return null;
            }
            return is_array($item) ? ($item['stamped_at'] ?? optional($kyc?->stamped_at)->toIso8601String()) : optional($kyc?->stamped_at)->toIso8601String();
        };

        $legacyStateCheque = $proofs->firstWhere('proof_code', 'state_subsidy_security_cheque');
        $legacyCentralCheque = $proofs->firstWhere('proof_code', 'central_subsidy_security_cheque');
        $formatCheque = function (?string $kycRawUrl, string $mediaType, $legacyCheque, string $code) use ($r2, $resolveUrl, $kyc, $resolveKycMapUrl, $resolveKycStampedAt): ?array {
            if (!empty($kycRawUrl) && $kyc) {
                $photoUrl = $resolveUrl($kycRawUrl);
                $stampedAt = $resolveKycStampedAt($code);

                return [
                    'id' => $kyc->id,
                    'source' => 'sales_executive_kyc',
                    'proof_code' => $code,
                    'photo_r2_url' => $photoUrl,
                    'url' => $photoUrl,
                    'location_map_url' => $resolveKycMapUrl($code),
                    'stamped_at' => $stampedAt,
                    'download_url' => $r2->signedDownloadUrl($mediaType, $kyc->id),
                    'download_filename' => DocumentFilenameHelper::forMediaType($mediaType, $kyc, $kycRawUrl),
                    'captured_at' => $stampedAt,
                ];
            }

            if (!$legacyCheque) {
                return null;
            }
            $photoUrl = $resolveUrl($legacyCheque->photo_r2_url);

            return [
                'id' => $legacyCheque->id,
                'source' => 'legacy_installer_proof',
                'proof_code' => $code,
                'photo_r2_url' => $photoUrl,
                'url' => $photoUrl,
                'location_map_url' => $legacyCheque->location_map_url,
                'stamped_at' => optional($legacyCheque->stamped_at)->toIso8601String(),
                'download_url' => $r2->signedDownloadUrl('proof', $legacyCheque->id),
                'download_filename' => DocumentFilenameHelper::installerProof($code, $this->project_code),
                'captured_at' => optional($legacyCheque->captured_at)->toIso8601String(),
            ];
        };

        $formattedStateCheque = $formatCheque(
            $kyc?->state_subsidy_security_cheque_r2_url,
            'kyc_state_security_cheque',
            $legacyStateCheque,
            'state_subsidy_security_cheque'
        );
        $formattedCentralCheque = $formatCheque(
            $kyc?->central_subsidy_security_cheque_r2_url,
            'kyc_central_security_cheque',
            $legacyCentralCheque,
            'central_subsidy_security_cheque'
        );

        $caNumber = $assessment?->ca_number ?: $lead?->ca_number;
        $wiringVideoUrl = $resolveUrl($this->wiring_video_r2_url);
        $wiringVideoDownloadUrl = !empty($this->wiring_video_r2_url)
            ? $r2->signedDownloadUrl('wiring_video', $this->id)
            : null;
        $wiringVideoMapUrl = $r2->buildGoogleMapsUrl(
            $this->wiring_video_lat !== null ? (float) $this->wiring_video_lat : null,
            $this->wiring_video_lng !== null ? (float) $this->wiring_video_lng : null
        );

        $siteAssessmentPayload = $assessment ? [
            'id' => $assessment->id,
            'ca_number' => $assessment->ca_number ?: $caNumber,
            'date_of_dev_done' => optional($assessment->date_of_dev_done)->toDateString(),
            'client_name' => $assessment->client_name,
            'state_name' => $assessment->state_name,
            'location' => $assessment->location,
            'no_of_floors' => $assessment->no_of_floors,
            'project_capacity' => $assessment->project_capacity,
            'no_of_modules' => $assessment->no_of_modules,
            'module_wp' => $assessment->module_wp,
            'inverter_capacity' => $assessment->inverter_capacity,
            'inverter_make' => $assessment->inverter_make,
            'module_make' => $assessment->module_make,
            'rcc_slab_thickness' => $assessment->rcc_slab_thickness,
            'ac_cable_length' => $assessment->ac_cable_length,
            'dc_cable_length' => $assessment->dc_cable_length,
            'conduit_length' => $assessment->conduit_length,
            'earthing_cable_length' => $assessment->earthing_cable_length,
            'la_cable_length' => $assessment->la_cable_length,
            'existing_battery_dg' => $assessment->existing_battery_dg,
            'metallic_shed_tilt' => $assessment->metallic_shed_tilt,
            'shed_structure_type' => $assessment->shed_structure_type,
            'roof_type' => $assessment->roof_type,
            'shed_tilt_direction' => $assessment->shed_tilt_direction,
            'structure_type_rcc' => $assessment->structure_type_rcc,
            'overhang_possibility' => $assessment->overhang_possibility,
            'structure_height' => $assessment->structure_height,
            'remark_details' => $assessment->remark_details,
            'solar_consultant' => $assessment->solar_consultant,
            'project_coordinator' => $assessment->project_coordinator,
            'custom_fields_json' => $assessment->custom_fields_json,
            'assessment_pdf_r2_url' => $resolveUrl($assessment->assessment_pdf_r2_url),
            'dev_done_by_sign_url' => $resolveUrl($assessment->dev_done_by_sign_url),
        ] : null;

        $kycAndAssessmentFiles = [
            'ca_number' => $caNumber,
            'site_visit_id' => $lead?->latestSiteVisit?->id,
            'site_assessment_id' => $assessment?->id,
            'kyc_document_id' => $kyc?->id,
            'executive_selfie_r2_url' => $resolveUrl($lead?->latestSiteVisit?->executive_selfie_r2_url),
            'executive_selfie_download_url' => ($lead?->latestSiteVisit && $lead->latestSiteVisit->executive_selfie_r2_url)
                ? $r2->signedDownloadUrl('visit_selfie', $lead->latestSiteVisit->id)
                : null,
            'aadhaar_front_r2_url' => $resolveUrl($kyc?->aadhaar_front_r2_url),
            'aadhaar_front_download_url' => $kyc?->aadhaar_front_r2_url ? $r2->signedDownloadUrl('kyc_aadhaar_front', $kyc->id) : null,
            'aadhaar_back_r2_url' => $resolveUrl($kyc?->aadhaar_back_r2_url),
            'aadhaar_back_download_url' => $kyc?->aadhaar_back_r2_url ? $r2->signedDownloadUrl('kyc_aadhaar_back', $kyc->id) : null,
            'pan_front_r2_url' => $resolveUrl($kyc?->pan_front_r2_url),
            'pan_front_download_url' => $kyc?->pan_front_r2_url ? $r2->signedDownloadUrl('kyc_pan_front', $kyc->id) : null,
            'cancelled_cheque_image_r2_url' => $resolveUrl($kyc?->cancelled_cheque_image_r2_url),
            'cancelled_cheque_download_url' => $kyc?->cancelled_cheque_image_r2_url ? $r2->signedDownloadUrl('kyc_cancelled_cheque', $kyc->id) : null,
            'electricity_bill_pdf_r2_url' => $resolveUrl($kyc?->electricity_bill_pdf_r2_url),
            'electricity_bill_download_url' => $kyc?->electricity_bill_pdf_r2_url ? $r2->signedDownloadUrl('kyc_electricity_bill', $kyc->id) : null,
            'vendor_customer_agreement_pdf_r2_url' => $resolveUrl($kyc?->vendor_customer_agreement_pdf_r2_url),
            'agreement_download_url' => $kyc?->vendor_customer_agreement_pdf_r2_url ? $r2->signedDownloadUrl('kyc_agreement', $kyc->id) : null,
            'installation_site_image_r2_url' => $resolveUrl($kyc?->installation_site_image_r2_url),
            'installation_site_download_url' => $kyc?->installation_site_image_r2_url ? $r2->signedDownloadUrl('kyc_site_image', $kyc->id) : null,
            'consumer_signature_image_r2_url' => $resolveUrl($kyc?->consumer_signature_image_r2_url),
            'consumer_signature_download_url' => $kyc?->consumer_signature_image_r2_url ? $r2->signedDownloadUrl('kyc_signature', $kyc->id) : null,
            'state_subsidy_security_cheque_r2_url' => $formattedStateCheque['photo_r2_url'] ?? null,
            'state_subsidy_security_cheque_download_url' => $formattedStateCheque['download_url'] ?? null,
            'central_subsidy_security_cheque_r2_url' => $formattedCentralCheque['photo_r2_url'] ?? null,
            'central_subsidy_security_cheque_download_url' => $formattedCentralCheque['download_url'] ?? null,
            'dev_done_by_sign_url' => $resolveUrl($assessment?->dev_done_by_sign_url),
            'dev_done_by_sign_download_url' => ($assessment && $assessment->dev_done_by_sign_url) ? $r2->signedDownloadUrl('assessment_dev_sign', $assessment->id) : null,
            'assessment_pdf_r2_url' => $resolveUrl($assessment?->assessment_pdf_r2_url),
            'site_assessment_download_url' => ($assessment && $assessment->assessment_pdf_r2_url) ? $r2->signedDownloadUrl('site_assessment', $assessment->id) : null,
            'discrepancy_pdf_r2_url' => $resolveUrl($latestDiscrepancy?->discrepancy_pdf_r2_url),
            'discrepancy_download_url' => ($latestDiscrepancy && $latestDiscrepancy->discrepancy_pdf_r2_url) ? $r2->signedDownloadUrl('discrepancy', $latestDiscrepancy->id) : null,
            'site_assessment' => $siteAssessmentPayload,
        ];

        return [
            'id' => $this->id,
            'project_code' => $this->project_code,
            'ca_number' => $caNumber,
            'documentator_id' => $this->documentator_id,
            'documentator' => $this->relationLoaded('documentator') && $this->documentator ? [
                'id' => $this->documentator->id,
                'custom_id' => $this->documentator->custom_id,
                'name' => $this->documentator->name,
            ] : null,
            'current_stage' => $this->current_stage,
            'active_team' => $this->active_team,
            'status' => $this->status,
            'installation_completed_at' => optional($this->installation_completed_at)->toIso8601String(),
            'installer_checklist' => $this->installerChecklistSummary(),
            'wiring_video_r2_url' => $wiringVideoUrl,
            'wiring_video_download_url' => $wiringVideoDownloadUrl,
            'wiring_video_filename' => !empty($this->wiring_video_r2_url)
                ? DocumentFilenameHelper::labeledDocument(
                    'Wiring_Video',
                    $this->project_code,
                    DocumentFilenameHelper::normalizeExtension($this->wiring_video_r2_url, 'mp4')
                )
                : null,
            'wiring_video_lat' => $this->wiring_video_lat !== null ? (float) $this->wiring_video_lat : null,
            'wiring_video_lng' => $this->wiring_video_lng !== null ? (float) $this->wiring_video_lng : null,
            'wiring_video_location_map_url' => $wiringVideoMapUrl,
            'wiring_video_captured_at' => optional($this->wiring_video_captured_at)->toIso8601String(),
            'wiring_video_watermark_text' => $this->wiring_video_watermark_text,
            'wiring_video' => !empty($this->wiring_video_r2_url) ? [
                'video_r2_url' => $wiringVideoUrl,
                'download_url' => $wiringVideoDownloadUrl,
                'download_filename' => DocumentFilenameHelper::labeledDocument(
                    'Wiring_Video',
                    $this->project_code,
                    DocumentFilenameHelper::normalizeExtension($this->wiring_video_r2_url, 'mp4')
                ),
                'lat' => $this->wiring_video_lat !== null ? (float) $this->wiring_video_lat : null,
                'lng' => $this->wiring_video_lng !== null ? (float) $this->wiring_video_lng : null,
                'location_map_url' => $wiringVideoMapUrl,
                'captured_at' => optional($this->wiring_video_captured_at)->toIso8601String(),
                'watermark_text' => $this->wiring_video_watermark_text,
            ] : null,

            'consumer_details' => $lead ? [
                'lead_id' => $lead->id,
                'reference_no' => $lead->reference_no,
                'consumer_name' => $lead->consumer_name,
                'phone' => $lead->phone,
                'ca_number' => $caNumber,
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
                'discrepancy_pdf_r2_url' => $resolveUrl($latestDiscrepancy?->discrepancy_pdf_r2_url),
                'download_url' => $latestDiscrepancy ? $r2->signedDownloadUrl('discrepancy', $latestDiscrepancy->id) : null,
                'download_filename' => $latestDiscrepancy ? DocumentFilenameHelper::consumerDiscrepancy($lead?->reference_no, $lead?->consumer_name) : null,
            ],

            'panel_serials' => $panelSerials,
            'inverter_serials' => $inverterSerials,
            'data_logger_serials' => $dataLoggerSerials,
            'equipment_serials' => [
                'solar_panel' => $panelSerials,
                'solar_inverter' => $inverterSerials,
                'data_logger' => $dataLoggerSerials,
            ],
            'scanned_equipment_serials' => [
                'solar_panel' => $panelSerials,
                'solar_inverter' => $inverterSerials,
                'data_logger' => $dataLoggerSerials,
            ],
            'earthing_pit_photos' => $allInstallationProofPhotos,
            'earthing_pit_connection_photos' => $earthingPhotos,

            'security_cheques' => [
                'state_subsidy_security_cheque' => $formattedStateCheque,
                'central_subsidy_security_cheque' => $formattedCentralCheque,
            ],

            'kyc_and_assessment_files' => $kycAndAssessmentFiles,

            'sales_executive_files' => ($kyc || $assessment || $lead?->latestSiteVisit) ? [
                'site_visit_id' => $kycAndAssessmentFiles['site_visit_id'],
                'site_assessment_id' => $kycAndAssessmentFiles['site_assessment_id'],
                'kyc_document_id' => $kycAndAssessmentFiles['kyc_document_id'],
                'executive_selfie_r2_url' => $kycAndAssessmentFiles['executive_selfie_r2_url'],
                'executive_selfie_map_url' => $lead?->latestSiteVisit?->location_map_url,
                'executive_selfie_download_url' => $kycAndAssessmentFiles['executive_selfie_download_url'],
                'location_map_url' => $kyc?->location_map_url ?? $lead?->latestSiteVisit?->location_map_url,
                'aadhaar_front_r2_url' => $kycAndAssessmentFiles['aadhaar_front_r2_url'],
                'aadhaar_front_map_url' => $kyc?->aadhaar_front_r2_url ? $resolveKycMapUrl('aadhaar_front') : null,
                'aadhaar_front_download_url' => $kycAndAssessmentFiles['aadhaar_front_download_url'],
                'aadhaar_back_r2_url' => $kycAndAssessmentFiles['aadhaar_back_r2_url'],
                'aadhaar_back_map_url' => $kyc?->aadhaar_back_r2_url ? $resolveKycMapUrl('aadhaar_back') : null,
                'aadhaar_back_download_url' => $kycAndAssessmentFiles['aadhaar_back_download_url'],
                'pan_front_r2_url' => $kycAndAssessmentFiles['pan_front_r2_url'],
                'pan_front_map_url' => $kyc?->pan_front_r2_url ? $resolveKycMapUrl('pan_front') : null,
                'pan_front_download_url' => $kycAndAssessmentFiles['pan_front_download_url'],
                'cancelled_cheque_image_r2_url' => $kycAndAssessmentFiles['cancelled_cheque_image_r2_url'],
                'cancelled_cheque_map_url' => $kyc?->cancelled_cheque_image_r2_url ? $resolveKycMapUrl('cancelled_cheque_image') : null,
                'cancelled_cheque_download_url' => $kycAndAssessmentFiles['cancelled_cheque_download_url'],
                'electricity_bill_pdf_r2_url' => $kycAndAssessmentFiles['electricity_bill_pdf_r2_url'],
                'electricity_bill_download_url' => $kycAndAssessmentFiles['electricity_bill_download_url'],
                'vendor_customer_agreement_pdf_r2_url' => $kycAndAssessmentFiles['vendor_customer_agreement_pdf_r2_url'],
                'agreement_download_url' => $kycAndAssessmentFiles['agreement_download_url'],
                'installation_site_image_r2_url' => $kycAndAssessmentFiles['installation_site_image_r2_url'],
                'installation_site_map_url' => $kyc?->installation_site_image_r2_url ? $resolveKycMapUrl('installation_site_image') : null,
                'installation_site_download_url' => $kycAndAssessmentFiles['installation_site_download_url'],
                'consumer_signature_image_r2_url' => $kycAndAssessmentFiles['consumer_signature_image_r2_url'],
                'consumer_signature_map_url' => $kyc?->consumer_signature_image_r2_url ? $resolveKycMapUrl('consumer_signature_image') : null,
                'consumer_signature_download_url' => $kycAndAssessmentFiles['consumer_signature_download_url'],
                'dev_done_by_sign_r2_url' => $kycAndAssessmentFiles['dev_done_by_sign_url'],
                'dev_done_by_sign_map_url' => ($assessment && $assessment->dev_done_by_sign_url) ? $assessment->location_map_url : null,
                'dev_done_by_sign_download_url' => $kycAndAssessmentFiles['dev_done_by_sign_download_url'],
                'site_assessment_pdf_r2_url' => $kycAndAssessmentFiles['assessment_pdf_r2_url'],
                'site_assessment_download_url' => $kycAndAssessmentFiles['site_assessment_download_url'],
            ] : null,

            'documentator_files' => $kyc ? [
                'documentator_compiled_pdf_r2_url' => $resolveUrl($kyc->documentator_compiled_pdf_r2_url),
                'documentator_compiled_pdf_filename' => $kyc->documentator_compiled_pdf_r2_url
                    ? DocumentFilenameHelper::compliancePacket($this->project_code, $lead?->consumer_name)
                    : null,
                'notary_document_pdf_r2_url' => $resolveUrl($kyc->notary_document_pdf_r2_url),
                'notary_document_pdf_filename' => $kyc->notary_document_pdf_r2_url
                    ? DocumentFilenameHelper::notaryDocument(
                        $this->project_code,
                        $lead?->consumer_name,
                        DocumentFilenameHelper::normalizeExtension($kyc->notary_document_pdf_r2_url, 'pdf')
                    )
                    : null,
                'compiled_download_url' => ($kyc->documentator_compiled_pdf_r2_url)
                    ? $r2->signedDownloadUrl('documentator_compiled', $kyc->id)
                    : null,
                'notary_download_url' => ($kyc->notary_document_pdf_r2_url)
                    ? $r2->signedDownloadUrl('notary', $kyc->id)
                    : null,
            ] : null,

            'quotations' => $quotations->map(fn ($q) => [
                'id' => $q->id,
                'quote_number' => $q->quote_number,
                'capacity_kw' => $q->capacity_kw,
                'net_payable' => $q->net_payable,
                'pdf_r2_url' => $resolveUrl($q->pdf_r2_url),
                'download_url' => $q->pdf_r2_url ? $r2->signedDownloadUrl('quotation', $q->id) : null,
            ])->values(),

            'all_equipment_serials' => $serials->values(),
            'all_installer_proofs' => $proofs->values()->map($formatProof),
        ];
    }
}
