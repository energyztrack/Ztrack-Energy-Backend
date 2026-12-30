<?php

namespace App\Support;

use App\Models\ConsumerDetailDiscrepancy;
use App\Models\CustomerComplaint;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectKycDocument;
use App\Models\Quotation;
use App\Models\SiteAssessmentForm;
use Illuminate\Support\Str;

final class DocumentFilenameHelper
{
    public const PROOF_LABEL_OVERRIDES = [
        'state_subsidy_security_cheque' => 'State_Security_Cheque',
        'central_subsidy_security_cheque' => 'Central_Security_Cheque',
    ];

    public const KYC_SLOT_LABELS = [
        'aadhaar_front' => 'Aadhaar_Front',
        'aadhaar_back' => 'Aadhaar_Back',
        'pan_front' => 'PAN_Card',
        'cancelled_cheque_image' => 'Cancelled_Cheque',
        'installation_site_image' => 'Installation_Site',
        'consumer_signature_image' => 'Consumer_Signature',
        'state_subsidy_security_cheque' => 'State_Security_Cheque',
        'central_subsidy_security_cheque' => 'Central_Security_Cheque',
    ];

    public static function sanitizeCode(?string $code, string $fallback = 'REF'): string
    {
        $ascii = Str::ascii(trim((string) $code));
        $cleaned = preg_replace('/[^A-Za-z0-9_-]+/', '_', $ascii) ?? '';
        $cleaned = preg_replace('/_+/', '_', $cleaned) ?? '';
        $cleaned = trim($cleaned, '_-');

        return $cleaned !== '' ? substr($cleaned, 0, 48) : $fallback;
    }

    public static function sanitizeSegment(?string $value, string $fallback = 'Document'): string
    {
        $ascii = Str::ascii(trim((string) $value));
        $cleaned = preg_replace('/[^A-Za-z0-9]+/', '_', $ascii) ?? '';
        $cleaned = preg_replace('/_+/', '_', $cleaned) ?? '';
        $cleaned = trim($cleaned, '_');

        if ($cleaned === '') {
            return $fallback;
        }

        if (strlen($cleaned) > 60) {
            $cleaned = trim(substr($cleaned, 0, 60), '_');
        }

        return $cleaned !== '' ? $cleaned : $fallback;
    }

    public static function normalizeExtension(?string $pathOrExt, string $default = 'pdf'): string
    {
        $raw = trim((string) $pathOrExt);
        if ($raw !== '') {
            if (str_contains($raw, '/') || str_contains($raw, '\\') || str_contains($raw, '.')) {
                $pathOnly = parse_url($raw, PHP_URL_PATH) ?: $raw;
                $raw = pathinfo($pathOnly, PATHINFO_EXTENSION);
            }
            $ext = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $raw) ?? '');
            if ($ext === 'jpeg') {
                return 'jpg';
            }
            if ($ext !== '') {
                return $ext;
            }
        }

        return strtolower($default);
    }

    public static function quotation(?string $refNo, ?string $consumerName, string $ext = 'pdf'): string
    {
        $code = self::sanitizeCode($refNo, 'QUOTE');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'pdf');

        return "Ztrack_Quotation_{$code}_{$name}.{$safeExt}";
    }

    public static function siteAssessment(?string $refNo, ?string $consumerName, string $ext = 'pdf'): string
    {
        $code = self::sanitizeCode($refNo, 'ASSESS');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'pdf');

        return "Ztrack_Site_Assessment_{$code}_{$name}.{$safeExt}";
    }

    public static function consumerDiscrepancy(?string $refNo, ?string $consumerName, string $ext = 'pdf'): string
    {
        $code = self::sanitizeCode($refNo, 'LEAD');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'pdf');

        return "Ztrack_Consumer_Discrepancy_{$code}_{$name}.{$safeExt}";
    }

    public static function vendorAgreement(?string $refNo, ?string $consumerName, string $ext = 'pdf'): string
    {
        $code = self::sanitizeCode($refNo, 'REF');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'pdf');

        return "Ztrack_Vendor_Agreement_{$code}_{$name}.{$safeExt}";
    }

    public static function electricityBill(?string $refNo, ?string $consumerName, string $ext = 'pdf'): string
    {
        $code = self::sanitizeCode($refNo, 'REF');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'pdf');

        return "Ztrack_Electricity_Bill_{$code}_{$name}.{$safeExt}";
    }

    public static function compliancePacket(?string $projectCode, ?string $consumerName, string $ext = 'pdf'): string
    {
        $code = self::sanitizeCode($projectCode, 'PRJ');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'pdf');

        return "Ztrack_Compliance_Packet_{$code}_{$name}.{$safeExt}";
    }

    public static function notaryDocument(?string $projectCode, ?string $consumerName, string $ext = 'pdf'): string
    {
        $code = self::sanitizeCode($projectCode, 'PRJ');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'pdf');

        return "Ztrack_Notary_Document_{$code}_{$name}.{$safeExt}";
    }

    public static function complaintAttachment(?string $complaintCode, ?string $consumerName, string $ext = 'pdf'): string
    {
        $code = self::sanitizeCode($complaintCode, 'ZTC');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'pdf');

        return "Ztrack_Complaint_Attachment_{$code}_{$name}.{$safeExt}";
    }

    public static function complaintRepairProof(?string $complaintCode, ?string $consumerName, string $ext = 'jpg'): string
    {
        $code = self::sanitizeCode($complaintCode, 'ZTC');
        $name = self::sanitizeSegment($consumerName, 'Consumer');
        $safeExt = self::normalizeExtension($ext, 'jpg');

        return "Ztrack_Repair_Proof_{$code}_{$name}.{$safeExt}";
    }

    public static function labeledDocument(string $documentLabel, ?string $refOrProjectCode, string $ext = 'jpg'): string
    {
        $label = self::sanitizeSegment($documentLabel, 'Document');
        $code = self::sanitizeCode($refOrProjectCode, 'REF');
        $safeExt = self::normalizeExtension($ext, 'jpg');

        return "Ztrack_{$label}_{$code}.{$safeExt}";
    }

    public static function proofLabelForCode(string $proofCode): string
    {
        if (isset(self::PROOF_LABEL_OVERRIDES[$proofCode])) {
            return self::PROOF_LABEL_OVERRIDES[$proofCode];
        }

        $englishLabel = ProjectInstallerProof::PROOF_DEFINITIONS[$proofCode]['en'] ?? $proofCode;

        return self::sanitizeSegment($englishLabel, 'Installer_Proof');
    }

    public static function installerProof(string $proofCode, ?string $projectCode, string $ext = 'jpg'): string
    {
        return self::labeledDocument(
            self::proofLabelForCode($proofCode),
            $projectCode,
            self::normalizeExtension($ext, 'jpg')
        );
    }

    public static function forKycSlot(string $slot, ?Lead $lead, ?Project $project, ?string $pathOrExt = null): string
    {
        $refOrCode = $lead?->reference_no ?: ($project?->project_code ?: 'REF');
        $projectCode = $project?->project_code ?: ($lead?->reference_no ?: 'PRJ');
        $consumerName = $lead?->consumer_name ?: 'Consumer';

        return match ($slot) {
            'electricity_bill_pdf' => self::electricityBill(
                $refOrCode,
                $consumerName,
                self::normalizeExtension($pathOrExt, 'pdf')
            ),
            'vendor_customer_agreement_pdf' => self::vendorAgreement(
                $refOrCode,
                $consumerName,
                self::normalizeExtension($pathOrExt, 'pdf')
            ),
            'notary_document_pdf' => self::notaryDocument(
                $projectCode,
                $consumerName,
                self::normalizeExtension($pathOrExt, 'pdf')
            ),
            'documentator_compiled_pdf' => self::compliancePacket(
                $projectCode,
                $consumerName,
                'pdf'
            ),
            default => self::labeledDocument(
                self::KYC_SLOT_LABELS[$slot] ?? self::sanitizeSegment($slot, 'KYC_Document'),
                $refOrCode,
                self::normalizeExtension($pathOrExt, 'jpg')
            ),
        };
    }

    public static function forMediaType(string $type, mixed $record, ?string $pathOrUrl = null): string
    {
        [$lead, $project] = self::extractLeadAndProject($record);

        $refNo = $lead?->reference_no ?: ($project?->project_code ?: 'REF');
        $projectCode = $project?->project_code ?: ($lead?->reference_no ?: 'PRJ');
        $consumerName = $lead?->consumer_name ?: 'Consumer';

        return match ($type) {
            'quotation' => self::quotation(
                $lead?->reference_no ?: ($record instanceof Quotation ? $record->quote_number : $refNo),
                $consumerName,
                'pdf'
            ),
            'site_assessment' => self::siteAssessment($refNo, $consumerName, 'pdf'),
            'assessment_dev_sign' => self::labeledDocument(
                'Dev_Done_Sign',
                $project?->project_code ?: $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'discrepancy' => self::consumerDiscrepancy($refNo, $consumerName, 'pdf'),
            'visit_selfie' => self::labeledDocument(
                'Site_Visit_Selfie',
                $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'kyc_aadhaar_front' => self::labeledDocument(
                'Aadhaar_Front',
                $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'kyc_aadhaar_back' => self::labeledDocument(
                'Aadhaar_Back',
                $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'kyc_pan_front' => self::labeledDocument(
                'PAN_Card',
                $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'kyc_cancelled_cheque' => self::labeledDocument(
                'Cancelled_Cheque',
                $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'kyc_electricity_bill' => self::electricityBill(
                $refNo,
                $consumerName,
                self::normalizeExtension($pathOrUrl, 'pdf')
            ),
            'kyc_agreement' => self::vendorAgreement(
                $refNo,
                $consumerName,
                self::normalizeExtension($pathOrUrl, 'pdf')
            ),
            'kyc_site_image' => self::labeledDocument(
                'Installation_Site',
                $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'kyc_signature' => self::labeledDocument(
                'Consumer_Signature',
                $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'kyc_state_security_cheque' => self::labeledDocument(
                'State_Security_Cheque',
                $project?->project_code ?: $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'kyc_central_security_cheque' => self::labeledDocument(
                'Central_Security_Cheque',
                $project?->project_code ?: $refNo,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'notary' => self::notaryDocument(
                $projectCode,
                $consumerName,
                self::normalizeExtension($pathOrUrl, 'pdf')
            ),
            'documentator_compiled' => self::compliancePacket(
                $projectCode,
                $consumerName,
                'pdf'
            ),
            'proof' => self::installerProof(
                $record instanceof ProjectInstallerProof ? (string) $record->proof_code : 'Proof',
                $projectCode,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'equipment_serial' => self::labeledDocument(
                'Equipment_Serial_' . self::sanitizeSegment(
                    $record instanceof ProjectEquipmentSerial ? (string) $record->equipment_type : 'Unit',
                    'Unit'
                ),
                $projectCode,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            'wiring_video' => self::labeledDocument(
                'Wiring_Video',
                $projectCode,
                self::normalizeExtension($pathOrUrl, 'mp4')
            ),
            'complaint_attachment' => self::complaintAttachment(
                $record instanceof CustomerComplaint ? (string) $record->complaint_code : $refNo,
                $record instanceof CustomerComplaint ? (string) $record->consumer_name : $consumerName,
                self::normalizeExtension($pathOrUrl, 'pdf')
            ),
            'complaint_repair_proof' => self::complaintRepairProof(
                $record instanceof CustomerComplaint ? (string) $record->complaint_code : $refNo,
                $record instanceof CustomerComplaint ? (string) $record->consumer_name : $consumerName,
                self::normalizeExtension($pathOrUrl, 'jpg')
            ),
            default => self::labeledDocument(
                self::sanitizeSegment($type, 'Document'),
                $project?->project_code ?: $refNo,
                self::normalizeExtension($pathOrUrl, 'pdf')
            ),
        };
    }

    /**
     * @return array{0: ?Lead, 1: ?Project}
     */
    private static function extractLeadAndProject(mixed $record): array
    {
        if ($record instanceof Lead) {
            return [$record, $record->project];
        }

        if ($record instanceof Project) {
            return [$record->lead, $record];
        }

        if ($record instanceof Quotation) {
            $lead = $record->lead;
            return [$lead, $lead?->project];
        }

        if ($record instanceof SiteAssessmentForm || $record instanceof ConsumerDetailDiscrepancy) {
            $lead = $record->lead;
            return [$lead, $record->project ?? $lead?->project];
        }

        if ($record instanceof ProjectKycDocument) {
            return [$record->lead ?? $record->project?->lead, $record->project ?? $record->lead?->project];
        }

        if ($record instanceof ProjectInstallerProof || $record instanceof ProjectEquipmentSerial) {
            $project = $record->project;
            return [$project?->lead, $project];
        }

        return [null, null];
    }
}
