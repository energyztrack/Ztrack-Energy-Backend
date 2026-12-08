<?php

namespace App\Providers;

use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\SiteAssessmentForm;
use App\Policies\LeadPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\QuotationPolicy;
use App\Policies\SiteAssessmentFormPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Explicit model => policy mappings (row-level IDOR guards).
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Lead::class => LeadPolicy::class,
        Project::class => ProjectPolicy::class,
        Quotation::class => QuotationPolicy::class,
        SiteAssessmentForm::class => SiteAssessmentFormPolicy::class,
    ];

    public function boot()
    {
        $this->registerPolicies();
    }
}
