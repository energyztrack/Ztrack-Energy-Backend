<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Documentator Compliance Package — {{ $project->project_code }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #0f172a; margin: 18px; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
        .title { font-size: 15px; font-weight: bold; }
        .section { background-color: #0f172a; color: #fcd34d; padding: 5px 8px; font-weight: bold; font-size: 10.5px; margin: 12px 0 6px 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
        th { background-color: #f8fafc; }
    </style>
</head>
<body>
@php $brandLogoSrc = \App\Services\PdfDocumentService::brandLogoDataUri(); @endphp
    <div class="header">
        <table style="width: 100%; border-collapse: collapse; margin: 0;">
            <tr>
                @if($brandLogoSrc)
                    <td style="width: 46px; border: none; padding: 0 8px 0 0; vertical-align: middle;">
                        <img src="{{ $brandLogoSrc }}" alt="Ztrack Energy Logo" style="width: 38px; height: 38px; border-radius: 6px;">
                    </td>
                @endif
                <td style="border: none; padding: 0; vertical-align: middle;">
                    <div class="title">ZTRACK ENERGY — COMPILED COMPLIANCE PACKAGE</div>
                    <div>Project Code: {{ $project->project_code }} | Lead Ref: {{ $lead?->reference_no }} | Compiled By: {{ $documentator->name }} | {{ $generatedAt }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">1. Consumer &amp; System Summary</div>
    <table>
        <tr><th>Consumer Name</th><td>{{ $lead?->consumer_name }}</td><th>Phone</th><td>{{ $lead?->phone }}</td></tr>
        <tr><th>CA Number</th><td>{{ $project->siteAssessmentForm?->ca_number ?: ($lead?->ca_number ?? '-') }}</td><th>Capacity &amp; Payment</th><td>{{ $lead?->capacity_kw }} kW ({{ $lead?->payment_mode }})</td></tr>
        <tr><th>Address</th><td colspan="3">{{ $lead?->address }} ({{ $lead?->pincode }})</td></tr>
    </table>

    <div class="section">2. Installed Serialized Equipment ({{ $project->equipmentSerials->count() }})</div>
    <table>
        <thead><tr><th>Type</th><th>Serial Number</th><th>Capacity / Make</th><th>Qty</th></tr></thead>
        <tbody>
            @foreach($project->equipmentSerials as $serial)
                <tr>
                    <td>{{ $serial->equipment_type }}</td>
                    <td>{{ $serial->serial_number }}</td>
                    <td>{{ $serial->panel_capacity_wp ? $serial->panel_capacity_wp . ' Wp ' : '' }}{{ $serial->make_and_type ?? '-' }}</td>
                    <td>{{ $serial->quantity_used }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="section">3. Compliance &amp; Verification Notes</div>
    <p>{{ $remarks ?? 'All KYC files, 21-point geotagged installation proofs, security cheques, and equipment serials verified and compiled for Subsidy Processing.' }}</p>
</body>
</html>
