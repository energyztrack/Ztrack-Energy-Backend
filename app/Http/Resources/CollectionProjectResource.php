<?php

namespace App\Http\Resources;

use App\Services\R2MediaService;
use App\Support\LocationLinkVisibility;
use Illuminate\Http\Resources\Json\JsonResource;

class CollectionProjectResource extends JsonResource
{
    public function toArray($request): array
    {
        $project = $this->resource;
        $user = $request?->user();
        $lead = $project->relationLoaded('lead') ? $project->lead : null;
        $sub = $project->relationLoaded('subsidyAndCollection') ? $project->subsidyAndCollection : null;
        $assessment = $project->relationLoaded('siteAssessmentForm') ? $project->siteAssessmentForm : null;
        $kyc = $project->relationLoaded('kycDocuments') ? $project->kycDocuments : null;

        $caNumber = $assessment?->ca_number ?: $lead?->ca_number;
        $fullAddress = implode(', ', array_filter([
            $lead?->address,
            $lead?->city,
            $lead?->state,
            $lead?->pincode ? 'PIN ' . $lead->pincode : null,
        ]));

        $centralDisbursed = $sub ? $sub->resolvedCentralDisbursedAmount() : 0.0;
        $stateDisbursed = $sub ? $sub->resolvedStateDisbursedAmount() : 0.0;
        $totalDisbursed = $sub ? $sub->totalDisbursedAmount() : 0.0;
        $centralPending = round((float) ($sub?->central_pending_amount ?? 0), 2);
        $statePending = round((float) ($sub?->state_pending_amount ?? 0), 2);
        $totalPending = round($centralPending + $statePending, 2);

        $canViewLocation = LocationLinkVisibility::canView($user, $lead, $project, false);
        $locationLink = ($canViewLocation && !empty($lead?->whatsapp_location_link))
            ? $lead->whatsapp_location_link
            : null;

        $summary = [
            'project_code' => $project->project_code,
            'project_name' => $project->project_code . ($lead?->consumer_name ? ' — ' . $lead->consumer_name : ''),
            'ca_number' => $caNumber,
            'consumer_name' => $lead?->consumer_name ?? '-',
            'phone' => $lead?->phone ?? '-',
            'address' => $fullAddress ?: '-',
            'pincode' => $lead?->pincode,
            'capacity_kw' => $lead?->capacity_kw,
            'central_subsidy_status' => $sub?->central_subsidy_status ?? 'not_processed',
            'state_subsidy_status' => $sub?->state_subsidy_status ?? 'not_processed',
            'central_disbursed_amount' => $centralDisbursed,
            'state_disbursed_amount' => $stateDisbursed,
            'total_disbursed_amount' => $totalDisbursed,
            'central_reimbursed_amount' => $centralDisbursed,
            'state_reimbursed_amount' => $stateDisbursed,
            'total_reimbursed_amount' => $totalDisbursed,
            'central_pending_amount' => $centralPending,
            'state_pending_amount' => $statePending,
            'total_pending_amount' => $totalPending,
        ];

        if ($locationLink !== null) {
            $summary['whatsapp_location_link'] = $locationLink;
        }

        $project->setAttribute('collection_alert_summary', $summary);

        $data = (new ProjectResource($project))->toArray($request);
        $data['ca_number'] = $caNumber;
        $data['collection_alert_summary'] = $summary;

        if ($locationLink !== null) {
            $data['whatsapp_location_link'] = $locationLink;
            if (isset($data['lead']) && is_array($data['lead'])) {
                $data['lead']['whatsapp_location_link'] = $locationLink;
            }
        } else {
            unset($data['whatsapp_location_link']);
            if (isset($data['lead']) && is_array($data['lead'])) {
                unset($data['lead']['whatsapp_location_link']);
            }
        }

        if ($kyc && !empty($kyc->documentator_compiled_pdf_r2_url)) {
            $r2 = app(R2MediaService::class);
            $data['compiled_pdf_download_url'] = $r2->signedDownloadUrl('documentator_compiled', $kyc->id);
        }

        return $data;
    }
}
