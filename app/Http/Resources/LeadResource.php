<?php

namespace App\Http\Resources;

use App\Models\Project;
use App\Support\LocationLinkVisibility;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadResource extends JsonResource
{
    private bool $allowTeleSalesInitial = false;
    private ?Project $projectContext = null;

    public function withTeleSalesInitial(bool $allow = true): self
    {
        $this->allowTeleSalesInitial = $allow;

        return $this;
    }

    public function withProject(?Project $project): self
    {
        $this->projectContext = $project;

        return $this;
    }

    public function toArray($request): array
    {
        $lead = $this->resource;
        $data = $lead->toArray();
        $user = $request?->user();
        $project = $this->projectContext ?? ($lead->relationLoaded('project') ? $lead->project : null);

        if (LocationLinkVisibility::canView($user, $lead, $project, $this->allowTeleSalesInitial)) {
            if (array_key_exists('whatsapp_location_link', $lead->getAttributes())) {
                $data['whatsapp_location_link'] = $lead->whatsapp_location_link;
            }
        } else {
            unset($data['whatsapp_location_link']);
        }

        return $data;
    }
}
