<?php

namespace App\Http\Resources;

use App\Services\R2MediaService;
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
        $data['has_wiring_video'] = $project->hasWiringVideo();
        $data['wiring_video_r2_url'] = !empty($project->wiring_video_r2_url)
            ? $r2->resolveReachableUrl((string) $project->wiring_video_r2_url)
            : null;
        $data['wiring_video_download_url'] = $project->hasWiringVideo()
            ? $r2->signedDownloadUrl('wiring_video', $project->id)
            : null;
        $data['wiring_video_location_map_url'] = $r2->buildGoogleMapsUrl(
            $project->wiring_video_lat !== null ? (float) $project->wiring_video_lat : null,
            $project->wiring_video_lng !== null ? (float) $project->wiring_video_lng : null
        );
        $data['installer_checklist'] = $project->installerChecklistSummary();

        return $data;
    }
}
