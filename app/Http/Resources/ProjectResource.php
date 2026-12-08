<?php

namespace App\Http\Resources;

use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use App\Support\LocationLinkVisibility;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    public function toArray($request): array
    {
        $project = $this->resource;
        $data = $project->toArray();
        $user = $request?->user();
        $assessmentCa = $project->relationLoaded('siteAssessmentForm') ? $project->siteAssessmentForm?->ca_number : null;
        $caNumber = $assessmentCa ?: $project->lead?->ca_number;
        $data['ca_number'] = $caNumber;

        if ($project->relationLoaded('lead') && $project->lead) {
            $data['lead'] = (new LeadResource($project->lead))
                ->withProject($project)
                ->withTeleSalesInitial(false)
                ->toArray($request);
            if ($caNumber !== null && $caNumber !== '') {
                $data['lead']['ca_number'] = $caNumber;
            }
        }

        if (isset($data['collection_alert_summary']) && is_array($data['collection_alert_summary'])) {
            $canView = LocationLinkVisibility::canView($user, $project->lead, $project, false);
            if ($canView) {
                if (!empty($project->lead?->whatsapp_location_link)) {
                    $data['collection_alert_summary']['whatsapp_location_link'] = $project->lead->whatsapp_location_link;
                }
            } else {
                unset($data['collection_alert_summary']['whatsapp_location_link']);
            }
        }

        if ($project->relationLoaded('equipmentSerials')) {
            $serials = $project->equipmentSerials ?? collect();
            $data['panel_serials'] = $serials->where('equipment_type', 'solar_panel')->values()->toArray();
            $data['inverter_serials'] = $serials->where('equipment_type', 'solar_inverter')->values()->toArray();
            $data['data_logger_serials'] = $serials->where('equipment_type', 'data_logger')->values()->toArray();
        }

        $r2 = app(R2MediaService::class);

        if (isset($data['kyc_documents']) && is_array($data['kyc_documents'])) {
            $data['kyc_documents'] = $r2->signPayloadColumns($data['kyc_documents'], R2MediaService::KYC_URL_COLUMNS);
        }
        if (isset($data['site_assessment_form']) && is_array($data['site_assessment_form'])) {
            $data['site_assessment_form'] = $r2->signPayloadColumns($data['site_assessment_form'], [
                'assessment_pdf_r2_url',
                'dev_done_by_sign_url',
                'client_signature_url',
            ]);
        }
        if (isset($data['approved_quote']) && is_array($data['approved_quote'])) {
            $data['approved_quote'] = $r2->signPayloadColumns($data['approved_quote'], ['pdf_r2_url']);
        }
        if (isset($data['discrepancies']) && is_array($data['discrepancies'])) {
            $data['discrepancies'] = array_map(
                fn ($d) => is_array($d) ? $r2->signPayloadColumns($d, ['discrepancy_pdf_r2_url']) : $d,
                $data['discrepancies']
            );
        }
        if (isset($data['installer_proofs']) && is_array($data['installer_proofs'])) {
            $data['installer_proofs'] = array_map(
                fn ($p) => is_array($p) ? $r2->signPayloadColumns($p, ['photo_r2_url']) : $p,
                $data['installer_proofs']
            );
        }
        if (isset($data['equipment_serials']) && is_array($data['equipment_serials'])) {
            $data['equipment_serials'] = array_map(
                fn ($s) => is_array($s) ? $r2->signPayloadColumns($s, ['equipment_photo_r2_url']) : $s,
                $data['equipment_serials']
            );
        }
        if (isset($data['lead']['quotations']) && is_array($data['lead']['quotations'])) {
            $data['lead']['quotations'] = array_map(
                fn ($q) => is_array($q) ? $r2->signPayloadColumns($q, ['pdf_r2_url']) : $q,
                $data['lead']['quotations']
            );
        }
        if (isset($data['lead']['site_visits']) && is_array($data['lead']['site_visits'])) {
            $data['lead']['site_visits'] = array_map(
                fn ($v) => is_array($v) ? $r2->signPayloadColumns($v, ['executive_selfie_r2_url']) : $v,
                $data['lead']['site_visits']
            );
        }

        $data['has_wiring_video'] = $project->hasWiringVideo();
        $data['wiring_video_r2_url'] = !empty($project->wiring_video_r2_url)
            ? $r2->getSignedUrl((string) $project->wiring_video_r2_url)
            : null;
        $data['wiring_video_download_url'] = $project->hasWiringVideo()
            ? $r2->signedDownloadUrl('wiring_video', $project->id)
            : null;
        $data['wiring_video_download_filename'] = $project->hasWiringVideo()
            ? DocumentFilenameHelper::labeledDocument(
                'Wiring_Video',
                $project->project_code,
                DocumentFilenameHelper::normalizeExtension($project->wiring_video_r2_url, 'mp4')
            )
            : null;
        $data['wiring_video_location_map_url'] = $r2->buildGoogleMapsUrl(
            $project->wiring_video_lat !== null ? (float) $project->wiring_video_lat : null,
            $project->wiring_video_lng !== null ? (float) $project->wiring_video_lng : null
        );
        $data['wiring_video_watermark_text'] = $project->wiring_video_watermark_text;
        $data['installer_checklist'] = $project->installerChecklistSummary();

        return $data;
    }
}
