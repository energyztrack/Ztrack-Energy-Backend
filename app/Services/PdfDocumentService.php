<?php

namespace App\Services;

use App\Models\ConsumerDetailDiscrepancy;
use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteAssessmentForm;
use App\Models\User;
use App\Support\DocumentFilenameHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

class PdfDocumentService
{
    public function __construct(
        private R2MediaService $r2
    ) {}

    /**
     * Generate Quotation PDF and store on Cloudflare R2 at quotations/{quote_number}.pdf.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string, filename: string, calculations: array}
     */
    public function generateQuotationPdf(array $payload, User $creator, ?string $quoteNumber = null, ?Lead $lead = null): array
    {
        if ($lead === null && !empty($payload['lead_id'])) {
            $lead = Lead::with('siteAssessmentForm:id,lead_id,ca_number')->find($payload['lead_id']);
        }
        if ($lead) {
            $payload['address'] = $payload['address'] ?? $lead->address;
            $payload['ca_number'] = $payload['ca_number'] ?? ($lead->siteAssessmentForm?->ca_number ?: $lead->ca_number);
        }

        $calculations = QuotationCalculatorService::calculateSubsidies($payload);
        $binary = QuotationCalculatorService::generatePdfBinary($payload, $creator, $calculations, $quoteNumber);

        $safeQuote = $quoteNumber
            ? preg_replace('/[^A-Za-z0-9_-]/', '_', $quoteNumber)
            : ('quotation_' . now()->format('Ymd_His') . '_' . Str::random(6));
        $path = "quotations/{$safeQuote}.pdf";
        $cleanFilename = DocumentFilenameHelper::quotation(
            $lead?->reference_no ?: $quoteNumber,
            $lead?->consumer_name ?: ($payload['name'] ?? null)
        );
        $stored = $this->r2->storeBinary($binary, $path, $cleanFilename);

        return array_merge($stored, ['calculations' => $calculations]);
    }

    /**
     * Generate Ztrack Site Assessment Form PDF and upload to Cloudflare R2.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string, filename: string}
     */
    public function generateSiteAssessmentPdf(SiteAssessmentForm $form, Lead $lead, User $executive): array
    {
        $html = view('pdfs.site_assessment', [
            'form' => $form,
            'lead' => $lead,
            'executive' => $executive,
            'generatedAt' => now('Asia/Kolkata')->format('d-M-Y h:i:s A') . ' IST',
        ])->render();

        $binary = $this->renderPdf($html);
        $cleanFilename = DocumentFilenameHelper::siteAssessment($lead->reference_no, $lead->consumer_name);
        $path = "leads/{$lead->id}/assessments/" . Str::random(10) . "/{$cleanFilename}";

        return $this->r2->storeBinary($binary, $path, $cleanFilename);
    }

    /**
     * Generate Consumer Detail Discrepancy PDF (Tele-Sales vs On-Site) for Documentation Team and store on R2.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string, filename: string}
     */
    public function generateConsumerDiscrepancyPdf(
        Lead $lead,
        array $telesalesData,
        array $onsiteData,
        array $mismatchedFields,
        User $executive,
        ?Project $project = null
    ): array {
        $html = view('pdfs.consumer_discrepancy', [
            'lead' => $lead,
            'project' => $project,
            'telesalesData' => $telesalesData,
            'onsiteData' => $onsiteData,
            'mismatchedFields' => $mismatchedFields,
            'executive' => $executive,
            'generatedAt' => now('Asia/Kolkata')->format('d-M-Y h:i:s A') . ' IST',
        ])->render();

        $binary = $this->renderPdf($html);
        $cleanFilename = DocumentFilenameHelper::consumerDiscrepancy($lead->reference_no, $lead->consumer_name);
        $path = "leads/{$lead->id}/discrepancies/" . Str::random(10) . "/{$cleanFilename}";

        return $this->r2->storeBinary($binary, $path, $cleanFilename);
    }

    /**
     * Generate Documentator Compiled Compliance Package PDF and upload to Cloudflare R2.
     *
     * @return array{path: string, url: string, size_kb: int, disk: string, filename: string}
     */
    public function generateDocumentatorCompiledPdf(Project $project, User $documentator, ?string $remarks = null): array
    {
        $project->load([
            'lead',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies',
            'equipmentSerials',
            'installerProofs',
        ]);

        $html = view('pdfs.documentator_compiled', [
            'project' => $project,
            'lead' => $project->lead,
            'documentator' => $documentator,
            'remarks' => $remarks,
            'generatedAt' => now('Asia/Kolkata')->format('d-M-Y h:i:s A') . ' IST',
        ])->render();

        $binary = $this->renderPdf($html);
        $cleanFilename = DocumentFilenameHelper::compliancePacket(
            $project->project_code,
            $project->lead?->consumer_name
        );
        $path = "projects/{$project->id}/documents/" . Str::random(10) . "/{$cleanFilename}";

        return $this->r2->storeBinary($binary, $path, $cleanFilename);
    }

    /**
     * Return a GD-safe base64 data URI for the exact Ztrack brand logo PNG when DomPDF can embed PNGs.
     */
    public static function brandLogoDataUri(): ?string
    {
        $brandLogoPath = public_path('images/ztrack_logo.png');
        if (!file_exists($brandLogoPath) || !function_exists('imagecreatefrompng')) {
            return null;
        }

        $bytes = @file_get_contents($brandLogoPath);
        if ($bytes === false) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode($bytes);
    }

    private function renderPdf(string $html): string
    {
        $pdf = Pdf::loadHTML($html);
        $pdf->setPaper('a4', 'portrait');
        $pdf->setOptions([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => false,
            'dpi' => 96,
            'defaultFont' => 'dejavu sans',
        ]);

        return $pdf->output();
    }
}
