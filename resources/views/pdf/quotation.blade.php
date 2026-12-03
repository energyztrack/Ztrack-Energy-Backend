<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Ztrack Energy Quotation {{ $quote_number ?? '' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 6mm 8mm 6mm 8mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 8.2px;
            line-height: 1.22;
            color: #0f172a;
            margin: 0;
            padding: 0;
        }
        .sheet {
            width: 100%;
            border: 1.2px solid #0f172a;
            padding: 5px 6px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .top-meta-table td {
            border: none;
            vertical-align: middle;
            padding: 1px 2px;
        }
        .gst-text {
            font-size: 8px;
            font-weight: bold;
            color: #0f172a;
            text-align: left;
        }
        .vendor-wrap {
            text-align: right;
            font-size: 8px;
            font-weight: bold;
            color: #0f172a;
        }
        .company-title {
            text-align: center;
            font-size: 13.5px;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #0f294a;
            margin: 2px 0 1px 0;
        }
        .contact-line {
            text-align: center;
            font-size: 7.7px;
            font-weight: bold;
            color: #1e293b;
            margin: 0 0 4px 0;
        }
        .banner-title {
            background-color: #0f294a;
            color: #ffffff;
            text-align: center;
            font-size: 9.8px;
            font-weight: bold;
            padding: 3.5px 6px;
            border: 1px solid #0f294a;
            letter-spacing: 0.2px;
        }
        .meta-bar {
            width: 100%;
            border: 1px solid #334155;
            border-top: none;
            background-color: #f8fafc;
            margin-bottom: 4px;
        }
        .meta-bar td {
            padding: 2.5px 6px;
            font-size: 8.3px;
            font-weight: bold;
            border: none;
        }
        .client-table {
            margin-bottom: 4px;
        }
        .client-table td {
            border: 1px solid #334155;
            padding: 2.5px 6px;
            vertical-align: middle;
        }
        .client-label {
            width: 20%;
            background-color: #f1f5f9;
            font-weight: bold;
            font-size: 8.5px;
            text-align: center;
        }
        .client-name-row {
            font-weight: bold;
            font-size: 9px;
            text-transform: uppercase;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 2px;
            margin-bottom: 2px;
        }
        .client-name-table {
            width: 100%;
            border-collapse: collapse;
        }
        .client-name-table td {
            border: none !important;
            padding: 0 !important;
            vertical-align: middle;
        }
        .client-addr-row {
            font-size: 8.1px;
            color: #1e293b;
        }
        .ca-badge {
            display: inline-block;
            font-size: 7.8px;
            font-weight: bold;
            background-color: #fef3c7;
            color: #78350f;
            border: 0.8px solid #f59e0b;
            padding: 1px 5px;
            text-transform: none;
        }
        .bom-table {
            margin-bottom: 4px;
        }
        .bom-table th {
            background-color: #1e3a8a;
            color: #ffffff;
            font-size: 7.9px;
            font-weight: bold;
            padding: 2.4px 4px;
            border: 1px solid #334155;
            text-align: left;
        }
        .bom-table td {
            font-size: 7.6px;
            padding: 1.9px 4px;
            border: 1px solid #475569;
            vertical-align: middle;
        }
        .bom-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .pricing-table {
            margin-bottom: 4px;
        }
        .pricing-table th {
            background-color: #fef08a;
            color: #0f172a;
            font-size: 8px;
            font-weight: bold;
            padding: 2.5px 5px;
            border: 1px solid #334155;
            text-align: left;
        }
        .pricing-table td {
            font-size: 8px;
            padding: 2.2px 5px;
            border: 1px solid #334155;
            vertical-align: middle;
        }
        .total-label-bar {
            background-color: #fef08a;
            font-weight: bold;
            font-size: 7.8px;
            padding: 1.5px 5px;
            border: 1px solid #334155;
            border-bottom: none;
            text-align: left;
        }
        .words-cell {
            background-color: #dcfce7;
            color: #14532d;
            font-weight: bold;
            font-size: 8.4px;
            border: 1px solid #334155;
            padding: 3px 6px;
        }
        .total-amount-cell {
            background-color: #ffe4e6;
            color: #881337;
            font-weight: bold;
            font-size: 9.2px;
            text-align: right;
            border: 1px solid #334155;
            padding: 2.5px 6px;
        }
        .gst-incl {
            display: block;
            font-size: 7px;
            font-weight: bold;
            color: #9f1239;
        }
        .terms-grid {
            margin-bottom: 4px;
        }
        .terms-grid td {
            border: 1px solid #334155;
            padding: 3px 5px;
            vertical-align: top;
            font-size: 7.7px;
        }
        .block-heading {
            font-weight: bold;
            font-size: 8px;
            color: #0f294a;
            border-bottom: 0.8px solid #cbd5e1;
            padding-bottom: 1.5px;
            margin-bottom: 2px;
        }
        .dcr-box {
            background-color: #fef9c3;
            border: 1px solid #ca8a04;
            padding: 3px 6px;
            font-size: 7.5px;
            font-weight: bold;
            color: #713f12;
            margin-bottom: 4px;
            line-height: 1.22;
        }
        .tc-list {
            margin: 1px 0 0 13px;
            padding: 0;
            font-size: 7.5px;
            line-height: 1.2;
        }
        .tc-list li {
            margin-bottom: 1px;
        }
        .sign-table {
            margin-bottom: 3px;
        }
        .sign-table td {
            border: none;
            vertical-align: bottom;
            padding: 2px 4px;
        }
        .stamp-box {
            display: inline-block;
            width: 155px;
            border: 1px dashed #64748b;
            text-align: center;
            padding: 7px 6px;
            line-height: 1.2;
            font-size: 7px;
            color: #64748b;
            margin: 2px 0;
        }
        .footer-strip {
            background-color: #0f294a;
            color: #ffffff;
            text-align: center;
            font-size: 7.4px;
            font-weight: bold;
            padding: 3px 5px;
            letter-spacing: 0.15px;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-bold { font-weight: bold; }
    </style>
</head>
<body>
<?php
$logoSvg = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="120" height="34" viewBox="0 0 120 34"><rect x="1" y="1" width="118" height="32" rx="4" fill="#0f294a" stroke="#f59e0b" stroke-width="1.5"/><circle cx="19" cy="17" r="9" fill="#f59e0b"/><path d="M19 10 L15 18 H19 L17 24 L24 15 H20 Z" fill="#0f294a"/><text x="34" y="16" font-family="DejaVu Sans, sans-serif" font-size="11" font-weight="bold" fill="#ffffff">ZTRACK</text><text x="34" y="26" font-family="DejaVu Sans, sans-serif" font-size="6.5" font-weight="bold" fill="#fbbf24">ENERGY PVT. LTD.</text></svg>');
$isoSvg = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="24" viewBox="0 0 64 24"><rect x="1" y="1" width="62" height="22" rx="3" fill="#ecfdf5" stroke="#047857" stroke-width="1.2"/><text x="32" y="10.5" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="6.8" font-weight="bold" fill="#065f46">ISO 9001:2015</text><text x="32" y="18.5" text-anchor="middle" font-family="DejaVu Sans, sans-serif" font-size="5.6" font-weight="bold" fill="#047857">CERTIFIED CO.</text></svg>');
$logoSrc = !empty($images['logo']) ? $images['logo'] : ('data:image/svg+xml;base64,' . $logoSvg);
$isoSrc = !empty($images['iso']) ? $images['iso'] : ('data:image/svg+xml;base64,' . $isoSvg);

$bomRows = [
    ['1', 'Solar Module', 'ATAMNIRBHAR /Available', 'Bifacial (With will Install DCR Panel)*', ($no_of_modules ?? 6) . ' PANEL'],
    ['2', 'Solar Inverter', 'SELEC AVAILABLE', ($capacity_kw ?? '3') . ' Kw(5 years Warranty)', '1 NOS'],
    ['3', 'Structure', 'AVAILABLE', 'Gi Structure', 'According To Usage'],
    ['4', 'AC Distribution Box', 'AVAILABLE', '1 year Warranty', '1 Nos'],
    ['5', 'DC Distribution Box', 'AVAILABLE', '1 year Warranty', '1 Nos'],
    ['6', 'MCEV 4', 'AVAILABLE', '32 amp With MCB In-Closer (Isolator)', '1 Nos'],
    ['7', 'Soler DC Cable', 'AVAILABLE', 'Single Core 4sr mm TUV Type', 'According To Usage'],
    ['8', 'AC Cable', 'AVAILABLE', '2 Core 2.5 sqmm Copper Flexible Cable (Without Copper)', '—'],
    ['9', 'Earthing Cable', 'AVAILABLE', 'Single Core 4sq mm Copper Flexible Cable (Without Copper)', 'According To Usage'],
    ['10', 'Cable Tray', 'AVAILABLE', 'Self Locking Nylon Cable Tray', 'According To Usage'],
    ['11', 'Upvc Conduict pipe', 'AVAILABLE', '25 mm thickness 1.8 mm (MMS Type)', 'According To Usage'],
    ['12', 'Earthing Rod', 'AVAILABLE', '1.5 meter L * 10mm Dia (Without Copper)', '3 Nos'],
    ['13', 'Upvc Bend', 'AVAILABLE', '25 mm thickness 1.8 mm (MMS Type)', '10 Nos'],
    ['14', 'Lighting Arrestor', 'AVAILABLE', '1 meter L * 14 mm Dia (Without Copper)', '1 Nos'],
];
?>
<div class="sheet">
    <!-- 1. Top Company Letterhead Header -->
    <table class="top-meta-table">
        <tr>
            <td style="width: 34%;" class="gst-text">GSTNO.09AACCZ6168K1ZN</td>
            <td style="width: 32%; text-align: center;">
                <img src="{{ $logoSrc }}" alt="Ztrack Energy Logo" style="height: 28px; width: auto;">
            </td>
            <td style="width: 34%;" class="vendor-wrap">
                <div>VENDOR CODE -SMB25052726</div>
                <div style="margin-top: 2px;">
                    <img src="{{ $isoSrc }}" alt="ISO Certified" style="height: 18px; width: auto;">
                </div>
            </td>
        </tr>
    </table>

    <div class="company-title">ZTRACK ENERGY PRIVATE LIMITED</div>
    <div class="contact-line">MO. +91-9411226000 Gmail- mohdusman54321@gmail.com WEB-WWW.ZTRACKENERGY.COM</div>

    <div class="banner-title">
        {{ $quote_for_title ?? 'Residential' }} Rooftop Quotation {{ $capacity_kw }} KW {{ $system_type_label ?? 'ONGRID' }} Solar Power Plant
    </div>

    <table class="meta-bar">
        <tr>
            <td style="width: 60%; text-align: left;">No:-ZPL/{{ $financial_year ?? '2026-27' }}/Proposal/ {{ $quote_sequence_no }}</td>
            <td style="width: 40%; text-align: right;">Date: {{ $quote_date }}</td>
        </tr>
    </table>

    <!-- 2. Client Details Block -->
    <table class="client-table">
        <tr>
            <td class="client-label">Client Details</td>
            <td style="width: 80%;">
                <div class="client-name-row">
                    <table class="client-name-table">
                        <tr>
                            <td style="text-align: left; font-weight: bold; font-size: 9px; text-transform: uppercase;">{{ $consumer_name }}</td>
                            @if(!empty($ca_number))
                                <td style="text-align: right; white-space: nowrap;"><span class="ca-badge">CA No: {{ $ca_number }}</span></td>
                            @endif
                        </tr>
                    </table>
                </div>
                <div class="client-addr-row">
                    {{ $consumer_address }}
                    @if(!empty($data['mobile']))
                        &nbsp;|&nbsp;<strong>Mob:</strong> {{ $data['mobile'] }}
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <!-- 3. Bill of Materials (BOM) 14-Row Specification Table -->
    <table class="bom-table">
        <thead>
            <tr>
                <th style="width: 6%;" class="text-center">Sr.No</th>
                <th style="width: 21%;">Component</th>
                <th style="width: 19%;">Manufacturer</th>
                <th style="width: 38%;">Description</th>
                <th style="width: 16%;" class="text-center">Quantity</th>
            </tr>
        </thead>
        <tbody>
            @foreach($bomRows as $row)
                <tr>
                    <td class="text-center text-bold">{{ $row[0] }}</td>
                    <td class="text-bold">{{ $row[1] }}</td>
                    <td>{{ $row[2] }}</td>
                    <td>{{ $row[3] }}</td>
                    <td class="text-center text-bold">{{ $row[4] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- 4. Work Charge & Pricing Summary Table -->
    <table class="pricing-table">
        <thead>
            <tr>
                <th style="width: 7%;" class="text-center">Sr.No</th>
                <th style="width: 41%;">Work</th>
                <th style="width: 12%;" class="text-center">KWp</th>
                <th style="width: 20%;" class="text-right">Rate Per Kwp Rs.</th>
                <th style="width: 20%;" class="text-right">Total Rs.</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center text-bold">1</td>
                <td class="text-bold">Soler Photovoltaic</td>
                <td class="text-center text-bold">{{ $capacity_kw }}</td>
                <td class="text-right">₹ {{ $rate_per_kwp }}</td>
                <td class="text-right text-bold">₹ {{ $solar_work_amount }}</td>
            </tr>
            <tr>
                <td class="text-center">2</td>
                <td>Installation</td>
                <td class="text-center">—</td>
                <td class="text-right">—</td>
                <td class="text-right">₹ {{ $installation_charge }}</td>
            </tr>
            <tr>
                <td class="text-center">3</td>
                <td>Other</td>
                <td class="text-center">—</td>
                <td class="text-right">—</td>
                <td class="text-right">₹ {{ $other_charge }}</td>
            </tr>
            <tr>
                <td colspan="5" class="total-label-bar">TOTAL PAYABLE SUMMARY</td>
            </tr>
            <tr>
                <td colspan="4" class="words-cell">Rupees {{ $amount_in_words }} Only</td>
                <td class="total-amount-cell">
                    ₹ {{ $total_payable }}
                    <span class="gst-incl">Inclusive of GST</span>
                </td>
            </tr>
        </tbody>
    </table>

    <!-- 5. Payment Terms, Bank Details & Statutory DCR Terms Block -->
    <table class="terms-grid">
        <tr>
            <td style="width: 50%;">
                <div class="block-heading">Payment Terms</div>
                <div style="font-weight: bold; color: #0f294a; margin-bottom: 3px;">{{ $payment_terms }}</div>
                <div class="block-heading" style="margin-top: 3px;">Terms and Conditions</div>
                <ol class="tc-list">
                    <li>This quotation validity is <strong>15 days</strong> from the date of issue.</li>
                    <li>Equipment warranty strictly as per manufacturer terms (Inverter: 5 Years; Panels: 25 Years performance warranty).</li>
                    <li>All disputes are subject to <strong>Lucknow jurisdiction</strong> only.</li>
                </ol>
            </td>
            <td style="width: 50%;">
                <div class="block-heading">BankDetail:-</div>
                <div><strong>Account Name:</strong> ZTRACK ENERGY PRIVATE LIMITED</div>
                <div><strong>Account No:-</strong> 44030555620</div>
                <div><strong>Bank:-</strong> STATE BANK OF INDIA</div>
                <div><strong>Branch:-</strong> SAMBHAL</div>
                <div><strong>IFSC:-</strong> SBIN0000711</div>
            </td>
        </tr>
    </table>

    <div class="dcr-box">
        DCR Declaration: "I, ZTRACK ENERGY PRIVATE LIMITED, hereby declare and confirm that all solar loan applications submitted through Bank for the customers will strictly utilize DCR (Domestic Content Requirement) panels, in full compliance with the updated government guidelines effective from June 1, 2026."
    </div>

    <!-- Signatory & Footer -->
    <table class="sign-table">
        <tr>
            <td style="width: 60%; font-size: 7.4px; color: #475569;">
                Prepared By: <strong>{{ $user->name ?? 'Ztrack Sales Team' }}</strong>
            </td>
            <td style="width: 40%; text-align: right;">
                <div style="font-size: 8px; font-weight: bold;">Yours Faithfully</div>
                <div class="stamp-box">Company Stamp / Authorized Signatory</div>
                <div style="font-size: 7.8px; font-weight: bold; color: #0f294a;">For ZTRACK ENERGY PRIVATE LIMITED</div>
            </td>
        </tr>
    </table>

    <div class="footer-strip">
        MOHD USMAN DIRECTOR Turtipur Ilha, Near Aara Machine SAMBHAL, Moradabad- 244302 | +91-9411226000
    </div>
</div>
</body>
</html>
