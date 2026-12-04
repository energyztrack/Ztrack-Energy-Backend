<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Ztrack Site Assessment Form — {{ $lead->reference_no }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #0f172a; margin: 18px; }
        .header { border-bottom: 2px solid #f59e0b; padding-bottom: 8px; margin-bottom: 14px; }
        .title { font-size: 16px; font-weight: bold; color: #0f172a; }
        .sub { font-size: 10px; color: #475569; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; vertical-align: top; }
        th { background-color: #f8fafc; font-weight: bold; width: 28%; color: #1e293b; }
        .section { background-color: #0f172a; color: #fcd34d; padding: 5px 8px; font-weight: bold; font-size: 11px; margin: 12px 0 6px 0; }
        .footer { margin-top: 18px; font-size: 9px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 6px; }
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
                    <div class="title">ZTRACK ENERGY — SITE ASSESSMENT &amp; TECHNICAL SURVEY FORM</div>
                    <div class="sub">Lead Ref: {{ $lead->reference_no }} | CA Number: {{ $form->ca_number ?: ($lead->ca_number ?? '-') }} | Surveyed By: {{ $executive->name }} | Generated: {{ $generatedAt }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">1. Client &amp; System Specification</div>
    <table>
        <tr><th>CA Number (Consumer Account No.)</th><td style="font-weight:bold; color:#0f172a;">{{ $form->ca_number ?: ($lead->ca_number ?? '-') }}</td><th>Date of Dev Done</th><td>{{ optional($form->date_of_dev_done)->format('Y-m-d') }}</td></tr>
        <tr><th>Client Name</th><td>{{ $form->client_name }}</td><th>Phone</th><td>{{ $lead->phone ?? '-' }}</td></tr>
        <tr><th>State Name</th><td>{{ $form->state_name ?? '-' }}</td><th>Location</th><td>{{ $form->location ?? '-' }}</td></tr>
        <tr><th>No. of Floors</th><td>{{ $form->no_of_floors ?? '-' }}</td><th>Project Capacity</th><td>{{ $form->project_capacity }} kW</td></tr>
        <tr><th>No. of Modules</th><td>{{ $form->no_of_modules ?? '-' }}</td><th>Module Wp (Panel Capacity)</th><td>{{ $form->module_wp ?? '-' }} Wp</td></tr>
        <tr><th>Module Make</th><td>{{ $form->module_make ?? '-' }}</td><th>Inverter Capacity &amp; Make</th><td>{{ $form->inverter_capacity ?? '-' }} / {{ $form->inverter_make ?? '-' }}</td></tr>
    </table>

    <div class="section">2. Structural, Civil &amp; Roof Details</div>
    <table>
        <tr><th>Roof Type</th><td>{{ $form->roof_type ?? '-' }}</td><th>RCC Slab Thickness</th><td>{{ $form->rcc_slab_thickness ?? '-' }}</td></tr>
        <tr><th>Structure Type (RCC)</th><td>{{ $form->structure_type_rcc ?? '-' }}</td><th>Structure Height</th><td>{{ $form->structure_height ?? '-' }}</td></tr>
        <tr><th>Metallic Shed Tilt</th><td>{{ $form->metallic_shed_tilt ?? '-' }}</td><th>Shed Structure Type</th><td>{{ $form->shed_structure_type ?? '-' }}</td></tr>
        <tr><th>Shed Tilt Direction</th><td>{{ $form->shed_tilt_direction ?? '-' }}</td><th>Overhang Possibility</th><td>{{ $form->overhang_possibility ?? '-' }}</td></tr>
    </table>

    <div class="section">3. Cabling, Earthing &amp; Existing Backup</div>
    <table>
        <tr><th>AC Cable Length</th><td>{{ $form->ac_cable_length ?? '-' }}</td><th>DC Cable Length</th><td>{{ $form->dc_cable_length ?? '-' }}</td></tr>
        <tr><th>Conduit Length</th><td>{{ $form->conduit_length ?? '-' }}</td><th>Earthing Cable Length</th><td>{{ $form->earthing_cable_length ?? '-' }}</td></tr>
        <tr><th>LA Cable Length</th><td>{{ $form->la_cable_length ?? '-' }}</td><th>Existing Battery / DG</th><td>{{ $form->existing_battery_dg ?? '-' }}</td></tr>
    </table>

    <div class="section">4. Sign-Off &amp; Remarks</div>
    <table>
        <tr><th>Solar Consultant</th><td>{{ $form->solar_consultant ?? '-' }}</td><th>Project Coordinator</th><td>{{ $form->project_coordinator ?? '-' }}</td></tr>
        <tr><th>Remarks</th><td colspan="3">{{ $form->remark_details ?? '-' }}</td></tr>
    </table>

    @if(!empty($form->custom_fields_json))
        <div class="section">5. Dynamic Additional Fields</div>
        <table>
            @foreach($form->custom_fields_json as $key => $val)
                <tr><th>{{ ucwords(str_replace('_', ' ', (string) $key)) }}</th><td>{{ is_array($val) ? json_encode($val) : $val }}</td></tr>
            @endforeach
        </table>
    @endif

    <div class="footer">
        Ztrack Energy Solar Operations Platform &bull; Cloud-verified Site Assessment Document
    </div>
</body>
</html>
