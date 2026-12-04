<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Consumer Detail Discrepancy Report — {{ $lead->reference_no }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #0f172a; margin: 20px; }
        .banner { background-color: #991b1b; color: #ffffff; padding: 10px 14px; border-radius: 4px; margin-bottom: 14px; }
        .banner h1 { margin: 0; font-size: 15px; }
        .banner p { margin: 3px 0 0 0; font-size: 10px; color: #fecaca; }
        .meta { margin-bottom: 12px; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
        th { background-color: #0f172a; color: #ffffff; font-size: 10px; }
        .mismatch { background-color: #fef2f2; color: #991b1b; font-weight: bold; }
        .match { background-color: #f0fdf4; color: #166534; }
        .note { margin-top: 14px; padding: 10px; background: #fffbeb; border: 1px solid #fcd34d; font-size: 9.5px; }
    </style>
</head>
<body>
@php $brandLogoSrc = \App\Services\PdfDocumentService::brandLogoDataUri(); @endphp
    <div class="banner">
        <table style="width: 100%; border-collapse: collapse; margin: 0;">
            <tr>
                @if($brandLogoSrc)
                    <td style="width: 46px; border: none; padding: 0 10px 0 0; vertical-align: middle;">
                        <img src="{{ $brandLogoSrc }}" alt="Ztrack Energy Logo" style="width: 38px; height: 38px; border-radius: 6px; background-color: #ffffff; padding: 2px;">
                    </td>
                @endif
                <td style="border: none; padding: 0; vertical-align: middle;">
                    <h1>CONSUMER DETAIL DISCREPANCY REPORT (FOR DOCUMENTATION TEAM)</h1>
                    <p>Lead Reference: {{ $lead->reference_no }} @if($project) | Project Code: {{ $project->project_code }} @endif</p>
                </td>
            </tr>
        </table>
    </div>

    <div class="meta">
        <strong>Reported By Sales Executive:</strong> {{ $executive->name }} ({{ $executive->custom_id }})<br>
        <strong>Generated At:</strong> {{ $generatedAt }}<br>
        <strong>Mismatched Fields Detected:</strong> {{ implode(', ', $mismatchedFields) }}
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 22%;">Field</th>
                <th style="width: 32%;">Tele-Sales Baseline (Preserved)</th>
                <th style="width: 32%;">On-Site Executive Verified</th>
                <th style="width: 14%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @php
                $labels = [
                    'consumer_name' => 'Consumer Name',
                    'phone' => 'Mobile / Phone',
                    'address' => 'Installation Address',
                    'connection_type' => 'Connection Type',
                ];
            @endphp
            @foreach($labels as $key => $label)
                @php $isMismatch = in_array($key, $mismatchedFields, true); @endphp
                <tr class="{{ $isMismatch ? 'mismatch' : 'match' }}">
                    <td>{{ $label }}</td>
                    <td>{{ $telesalesData[$key] ?? '-' }}</td>
                    <td>{{ $onsiteData[$key] ?? '-' }}</td>
                    <td>{{ $isMismatch ? 'MISMATCH' : 'MATCH' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="note">
        <strong>Audit Policy Notice:</strong> Original Tele-Sales baseline consumer details on <code>leads</code> have been preserved untouched for audit traceability. Documentation Team must review this discrepancy before final DISCOM / PM Surya Ghar filing.
    </div>
</body>
</html>
