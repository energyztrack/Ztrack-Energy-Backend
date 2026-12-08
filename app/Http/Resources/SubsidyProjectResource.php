<?php

namespace App\Http\Resources;

use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use App\Support\EditPermissions;
use Illuminate\Http\Resources\Json\JsonResource;

class SubsidyProjectResource extends JsonResource
{
    public function toArray($request): array
    {
        $project = $this->resource;
        $lead = $project->relationLoaded('lead') ? $project->lead : null;
        $assessment = $project->relationLoaded('siteAssessmentForm') ? $project->siteAssessmentForm : null;
        $caNumber = $assessment?->ca_number ?: $lead?->ca_number;
        $kyc = $project->relationLoaded('kycDocuments') ? $project->kycDocuments : null;
        $r2 = app(R2MediaService::class);
        $compiledUrl = !empty($kyc?->documentator_compiled_pdf_r2_url)
            ? $r2->getSignedUrl((string) $kyc->documentator_compiled_pdf_r2_url)
            : null;
        $notaryUrl = !empty($kyc?->notary_document_pdf_r2_url)
            ? $r2->getSignedUrl((string) $kyc->notary_document_pdf_r2_url)
            : null;
        $consumerName = $lead?->consumer_name ?? 'Consumer';

        $leadPayload = $lead ? [
            'id' => $lead->id,
            'reference_no' => $lead->reference_no,
            'custom_id' => $lead->custom_id,
            'consumer_name' => $lead->consumer_name,
            'phone' => $lead->phone,
            'ca_number' => $caNumber,
            'address' => $lead->address,
            'city' => $lead->city,
            'pincode' => $lead->pincode,
            'state' => $lead->state,
            'capacity_kw' => $lead->capacity_kw,
            'payment_mode' => $lead->payment_mode,
        ] : null;

        return [
            'id' => $project->id,
            'project_code' => $project->project_code,
            'custom_id' => $project->custom_id,
            'ca_number' => $caNumber,
            'lead_id' => $project->lead_id,
            'subsidy_team_id' => $project->subsidy_team_id,
            'collection_team_id' => $project->collection_team_id,
            'current_stage' => $project->current_stage,
            'active_team' => $project->active_team,
            'status' => $project->status,
            'created_at' => optional($project->created_at)->toIso8601String(),
            'updated_at' => optional($project->updated_at)->toIso8601String(),
            'lead' => $leadPayload,
            'kyc_documents' => $kyc ? [
                'id' => $kyc->id,
                'project_id' => $kyc->project_id,
                'lead_id' => $kyc->lead_id,
                'documentator_compiled_pdf_r2_url' => $compiledUrl,
                'notary_document_pdf_r2_url' => $notaryUrl,
            ] : null,
            'subsidy_and_collection' => $project->relationLoaded('subsidyAndCollection') ? $project->subsidyAndCollection : null,
            'installer_proofs' => $project->relationLoaded('installerProofs')
                ? $project->installerProofs->map(function ($p) use ($r2, $project) {
                    $photoUrl = !empty($p->photo_r2_url) ? $r2->getSignedUrl((string) $p->photo_r2_url) : null;

                    return [
                        'id' => $p->id,
                        'project_id' => $p->project_id,
                        'proof_code' => $p->proof_code,
                        'photo_r2_url' => $photoUrl,
                        'download_url' => $photoUrl ? $r2->signedDownloadUrl('proof', $p->id) : null,
                        'download_filename' => DocumentFilenameHelper::installerProof((string) $p->proof_code, $project->project_code),
                        'latitude' => $p->latitude,
                        'longitude' => $p->longitude,
                        'stamped_at' => optional($p->stamped_at)->toIso8601String(),
                        'captured_at' => optional($p->captured_at)->toIso8601String(),
                    ];
                })->values()->all()
                : [],
            'collection_team' => $project->relationLoaded('collectionTeam') ? $project->collectionTeam : null,
            'subsidy_team' => $project->relationLoaded('subsidyTeam') ? $project->subsidyTeam : null,
            'tagged_compliance_pdf' => $compiledUrl ? [
                'project_code' => $project->project_code,
                'consumer_name' => $consumerName,
                'label' => "[{$project->project_code}] {$consumerName} — Compliance Document.pdf",
                'filename' => DocumentFilenameHelper::compliancePacket($project->project_code, $consumerName),
                'url' => $compiledUrl,
                'download_url' => $r2->signedDownloadUrl('documentator_compiled', $kyc->id),
                'download_filename' => DocumentFilenameHelper::compliancePacket($project->project_code, $consumerName),
            ] : null,
            'edit_permissions' => [
                'subsidy_fields' => $request->user()
                    ? EditPermissions::editableSubsidyFields($request->user(), $project)
                    : [],
            ],
        ];
    }
}
