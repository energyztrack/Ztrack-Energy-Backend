<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Solar Radian Quotation</title>
    <style>
        @page {
            margin: 15mm 25mm 20mm 25mm;
            size: A4 portrait;
        }
        
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 10px;
            line-height: 1.3;
            color: #000;
            margin: 0;
            padding: 0;
        }
        
        .page {
        page-break-after: always;
        position: relative;
        min-height: auto; /* Remove fixed height */
        height: auto;
        }

        /* Ensure content fits on one page */
        .compact-table {
        margin: 1mm 0 2mm 0;
        }

        .compact-section {
       margin: 2mm 0 1mm 0;
       }
        
        .header {
            border-bottom: 0.1mm solid #ccc;
            padding-bottom: 3mm;
            margin-bottom: 5mm;
            position: relative;
            height: 15mm;
        }
        
        .content {
            margin: 0;
            padding: 0;
            margin-bottom: 15mm; /* Space for footer */
        }
        
        /* FIXED FOOTER - This will work with DomPDF */
        .footer {
            position: fixed;
            bottom: -10mm;
            left: 0;
            right: 0;
            text-align: center;
            border-top: 0.1mm solid #ccc;
            padding: 2mm 0;
            background: white;
        }
        
        .logo {
            position: absolute;
            top: 0;
            right: 0;
            max-width: 40mm;
            max-height: 13mm;
        }
        
        .customer-info {
            margin-bottom: 8mm;
        }
        
        .section-title {
            color: #a61c00;
            font-size: 12px;
            font-weight: bold;
            margin: 6mm 0 3mm 0;
            border-bottom: 0.2mm solid #a61c00;
            padding-bottom: 1mm;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
            margin: 3mm 0 5mm 0;
            page-break-inside: avoid;
        }
        
        .table th {
            background-color: #16a085;
            color: white;
            font-weight: bold;
            padding: 2mm;
            text-align: left;
            border: 0.1mm solid #ddd;
        }
        
        .table td {
            padding: 2mm;
            border: 0.1mm solid #ddd;
            vertical-align: top;
        }
        
        .cost-highlight {
            color: #a61c00;
            font-weight: bold;
        }
        
        .subsidy-highlight {
            color: #008000;
            font-weight: bold;
        }
        
        .roi-highlight {
            color: #0066cc;
            font-weight: bold;
        }
        
        .note-box {
            border: 0.1mm solid #000;
            padding: 3mm;
            margin: 3mm 0;
            background-color: #f9f9f9;
            font-size: 9px;
        }
        
        .text-right {
            text-align: right;
        }
        
        .text-center {
            text-align: center;
        }
        
        .text-bold {
            font-weight: bold;
        }
        
        .system-image {
            max-width: 150mm;
            max-height: 70mm;
            margin: 3mm auto;
            display: block;
        }
        
        .page-number {
            position: absolute;
            bottom: 2mm;
            right: 0;
            font-size: 9px;
        }
        
        /* Ensure content doesn't break awkwardly */
        .keep-together {
            page-break-inside: avoid;
        }
        
        .avoid-break {
            page-break-inside: avoid;
        }
        
        /* Compact styles for better page utilization */
        .compact-table {
            margin: 2mm 0 3mm 0;
        }
        
        .compact-table td,
        .compact-table th {
            padding: 1.5mm;
        }
        
        .compact-section {
            margin: 4mm 0 2mm 0;
        }
        
        /* Footer text styling */
        .footer-text {
            font-size: 9px;
            margin: 0;
            padding: 0;
        }
    </style>
</head>
<body>

<?php
// Image handling within the Blade template
$images = $images ?? [
    'logo' => '',
    'solar' => '',
    'offgrid' => '',
    'hybrid' => '',
    'gbi' => ''
];

$systemImage = $systemImage ?? '';
$batteryDetails = $batteryDetails ?? 'Not specified';
$inverterDetails = $inverterDetails ?? 'Not specified';
$panelDetails = $panelDetails ?? 'Not specified';
$calculations = $calculations ?? [];
$user = $user ?? (object)['name' => 'System', 'email' => ''];
$today = $today ?? date('Y-m-d');

// Safe number formatting function
if (!function_exists('formatNumber')) {
    function formatNumber($value, $decimals = 2) {
        return number_format(floatval($value ?? 0), $decimals);
    }
}

// Determine unit rate
$unitRate = ($data['quoteFor'] ?? '') === 'COMMERCIAL' ? 12 : 7;

// Check if commercial to conditionally show subsidies
$isCommercial = ($data['quoteFor'] ?? '') === 'COMMERCIAL';
$isDelhi = ($data['state'] ?? '') === 'Delhi';

// Calculate ROI
$effectiveCostAfterGBI = $isDelhi ? 
    ($calculations['effective_cost'] ?? 0) - ($calculations['five_years_gbi'] ?? 0) : 
    ($calculations['effective_cost'] ?? 0);
$yearlySavings = ($calculations['yearly_energy_generation'] ?? 0) * $unitRate;
$roiYears = $yearlySavings > 0 ? $effectiveCostAfterGBI / $yearlySavings : 0;
?>

<!-- Page 1: Cover Page -->
<div class="page">
    <div class="header">
        @if(!empty($images['logo']))
            <img src="{{ $images['logo'] }}" class="logo" alt="Solar Radian Logo">
        @endif
    </div>
    
    <div class="content">
        <!-- Customer Details -->
        <div class="customer-info">
            <p class="text-bold">Name: {{ $data['name'] ?? 'N/A' }}</p>
            <p class="text-bold">Mobile: {{ $data['mobile'] ?? 'N/A' }}</p>
            <p class="text-bold">State: {{ $data['state'] ?? 'N/A' }}</p>
            <p class="text-bold">Capacity: {{ formatNumber($data['capacity'] ?? 0) }} KW</p>
            <p class="text-bold">Quotation created by: {{ $user->name }} </p>
            <p class="text-bold">Subject: Quotation of {{ $data['capacity'] ?? 0 }} KW, {{ $data['systemType'] ?? 'N/A' }} Solar System</p>
            <p class="text-bold text-right">Date: {{ $today }}</p>
        </div>
        
        <!-- Introduction Message -->
        <div style="margin: 8mm 0 6mm 0;">
            <p class="text-bold">Respected Sir/Mam,</p>
            <p>At Solar Radian, a unit of SM Enterprises, we specialize in providing premium solar solutions backed by seamless maintenance services and advanced remote monitoring systems that ensure optimal performance and peace of mind. With our expertise, you invest in quality, reliability, and long-term savings.</p>
            <p>Choosing solar energy is not just an investment in sustainability; it is the smartest financial decision. By significantly reducing energy bills, protecting against rising electricity costs, and unlocking tax incentives, solar power offers unmatched monetary benefits. Our solutions deliver consistent energy savings year after year, transforming your operational expenses into long-term profitability.</p>
        </div>
        
        <!-- System Image -->
        @if(!empty($systemImage))
            <img src="{{ $systemImage }}" class="system-image" alt="{{ $data['systemType'] ?? '' }} Solar System">
        @endif
    </div>
    
    <!-- FIXED FOOTER -->
    <div class="footer">
        <p class="footer-text text-bold">WhatsApp: +91-9220337642</p>
        <p class="footer-text text-bold">E-mail: contact@solarradian.com</p>
        <p class="footer-text text-bold">Address: S.N 4, 2nd Floor, Ashirwad Complex, Sector 53, Noida</p>
    </div>
</div>

<!-- Page 2: Technical Details -->
<div class="page">
    <div class="header">
        @if(!empty($images['logo']))
            <img src="{{ $images['logo'] }}" class="logo" alt="Solar Radian Logo">
        @endif
    </div>
    
    <div class="content">
        <h2 class="section-title">TECHNICAL DETAILS FOR {{ $data['capacity'] ?? 0 }} KW SOLAR SYSTEM</h2>
        
        <table class="table compact-table keep-together">
            <thead>
                <tr>
                    <th style="width: 45mm;">PACKAGE</th>
                    <th style="width: 115mm;">PREMIUM</th>
                </tr>
            </thead>
            <tbody>
                <tr class="avoid-break">
                    <td class="text-bold">PV MODULES (Solar panels and their specifications)</td>
                    <td>{{ $panelDetails }}, Wattage–520W-6400W (N-Type) Bi-Facial (25-year efficiency warranty)</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">
                        @if(($data['systemType'] ?? '') === 'Hybrid')
                            HYBRID INVERTER
                        @elseif(($data['systemType'] ?? '') === 'Off-Grid')
                            OFF-GRID INVERTER
                        @else
                            INVERTER (DC to AC converter)
                        @endif
                    </td>
                    <td>{{ $inverterDetails }}, Type-String Inverter IEC Approved</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">
                        @if(($data['systemType'] ?? '') === 'On-Grid')
                            INVERTER QUANTITY
                        @else
                            BATTERY CAPACITY & QTY
                        @endif
                    </td>
                    <td>
                        @if(($data['systemType'] ?? '') === 'On-Grid')
                            {{ $data['capacity'] ?? 0 }} KW * 1 Nos
                        @else
                            {{ $batteryDetails }}
                        @endif
                    </td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">MAINTENANCE (Plant Checkup)</td>
                    <td>{{ $data['maintenance'] ?? 'N/A' }}</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">MOUNTING STRUCTURE (Metal Structure for Solar Panels)</td>
                    <td>The mounting structure for the solar system with wind stability of 150 km/hr. Structural Type: A galvanized structure will be used. Specification: Installation over RCC roof. Structure: Solar Radian</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">ACDB / DCDB</td>
                    <td>IP 65 protected JB with SPD, Fuses, Breakers, Isolators, MCB, Phase indicator, MCCB's, etc.</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">EARTHING KIT</td>
                    <td>As per IEEE Standards Copper Bonded Heavy Chemical Earthing. It will be made sure that the earthing resistance is below the permissible level. There are total 3 earthing AC/DC/LA</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">LIGHTNING ARRESTOR</td>
                    <td>Reputed ESE made with 108-meter protection radius x 1Nos. arrestors will be used to provide advanced lightning protection for the complete solar system.</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">AC & DC CABLES</td>
                    <td>Solar and AC Cables with proper coating and standards. DC /AC wire: Make of Polycab / KEI / Havells. AC for interconnections: 2/4 core, Pure AL/Cu, Armourd / flexible wires with proper protections.</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">REMOTE MONITORING</td>
                    <td>LIVE GENERATION VISUALS ON the INTERNET (LAPTOP / MOBILE, ETC) Note: Providing internet connectivity to the inverter via LAN/ Wi-Fi / GPRS, etc. (as per the monitoring device) is under client's scope. Included in the offer</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">METER</td>
                    <td>Net meter as per specification. It would be single phase or Three phase. Solar meter will also be provided by discom</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">LIAISONING</td>
                    <td>DISCOM Approval - Included in the offer</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">TRANSPORTATION</td>
                    <td>Transportation of the material to the site of installation - Included in the offer</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">INSTALLATION</td>
                    <td>Unloading, Lifting, Installation, etc. - Included in the offer</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">CMC WARRANTY</td>
                    <td>Complete warranty of material designed, used, and installed at the site (by Solar Radian) - 1 Year</td>
                </tr>
            </tbody>
        </table>
    </div>
    
    <!-- FIXED FOOTER -->
    <div class="footer">
        <p class="footer-text text-bold">WhatsApp: +91-9220337642</p>
        <p class="footer-text text-bold">E-mail: contact@solarradian.com</p>
    </div>
</div>

<!-- Page 3: RESIDENTIAL OFFER + Delhi Solar Policy + GBI -->
<div class="page">
    <div class="header">
        @if(!empty($images['logo']))
            <img src="{{ $images['logo'] }}" class="logo" alt="Solar Radian Logo">
        @endif
    </div>
    
    <div class="content">
        <h2 class="section-title">{{ $data['quoteFor'] ?? 'N/A' }} OFFER :</h2>
        
        <table class="table compact-table keep-together">
            <thead>
                <tr>
                    <th>PACKAGE</th>
                    <th>PREMIUM</th>
                </tr>
            </thead>
            <tbody>
                <tr class="avoid-break">
                    <td class="text-bold">COST (including GST)</td>
                    <td class="cost-highlight">INR {{ formatNumber($calculations['total_price'] ?? 0) }}</td>
                </tr>
                
                @if(!$isCommercial)
                    <tr class="avoid-break">
                        <td class="text-bold">CENTRAL SUBSIDY</td>
                        <td class="subsidy-highlight">INR {{ formatNumber($calculations['central_subsidy_amount'] ?? 0) }}</td>
                    </tr>
                    <tr class="avoid-break">
                        <td class="text-bold">STATE SUBSIDY</td>
                        <td class="subsidy-highlight">INR {{ formatNumber($calculations['state_subsidy_amount'] ?? 0) }}</td>
                    </tr>
                    <tr class="avoid-break">
                        <td class="text-bold">TOTAL SUBSIDY</td>
                        <td class="subsidy-highlight">INR {{ formatNumber($calculations['total_subsidy'] ?? 0) }}</td>
                    </tr>
                    <tr class="avoid-break">
                        <td class="text-bold">EFFECTIVE COST</td>
                        <td class="cost-highlight">INR {{ formatNumber($calculations['effective_cost'] ?? 0) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
        
        <!-- Delhi Solar Policy Section -->
        @if($isDelhi)
            <div class="keep-together compact-section">
                <h2 class="section-title">Delhi Solar policy of generation Based Incentive GBI - for five years</h2>
                
                <table class="table compact-table">
                    <thead>
                        <tr>
                            <th>TYPE OF CONSUMER</th>
                            <th>MONTHLY GBI (INR / KWh)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="avoid-break">
                            <td>Residential: Maximum up to 3kW</td>
                            <td>3</td>
                        </tr>
                        <tr class="avoid-break">
                            <td>Residential: Above 3 kW, and up to 10kW</td>
                            <td>2</td>
                        </tr>
                        <tr class="avoid-break">
                            <td>Group housing societies/ RWAs: Above 3 kW, and up to 10kW</td>
                            <td>2</td>
                        </tr>
                        <tr class="avoid-break">
                            <td>Commercial and Industrial (for the first 200 MW deployed)</td>
                            <td>1</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h2 class="section-title compact-section">GBI for {{ $data['capacity'] ?? 0 }} KW {{ $data['systemType'] ?? 'N/A' }} Solar System</h2>
            
            <table class="table compact-table keep-together">
                <thead>
                    <tr>
                        <th>DESCRIPTION</th>
                        <th>BENEFITS</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="avoid-break">
                        <td class="text-bold">Solar Capacity</td>
                        <td class="text-bold">{{ formatNumber($data['capacity'] ?? 0) }} KW</td>
                    </tr>
                    <tr class="avoid-break">
                        <td class="text-bold">Energy Generation / Month</td>
                        <td class="subsidy-highlight">{{ formatNumber($calculations['monthly_energy_generation'] ?? 0) }} UNITS</td>
                    </tr>
                    <tr class="avoid-break">
                        <td class="text-bold">Every month, GBI Amount will credit into customer account</td>
                        <td class="subsidy-highlight">INR {{ formatNumber($calculations['gbi_amount'] ?? 0) }}</td>
                    </tr>
                    <tr class="avoid-break">
                        <td class="text-bold">Total Five Years GBI Amount</td>
                        <td class="subsidy-highlight">INR {{ formatNumber($calculations['five_years_gbi'] ?? 0) }}</td>
                    </tr>
                </tbody>
            </table>
        @endif
    </div>
    
    <!-- FIXED FOOTER -->
    <div class="footer">
        <p class="footer-text text-bold">WhatsApp: +91-9220337642</p>
        <p class="footer-text text-bold">E-mail: contact@solarradian.com</p>
    </div>
</div>

<!-- Page 4: ROI + Payment Schedules + Customer Scope -->
<div class="page">
    <div class="header">
        @if(!empty($images['logo']))
            <img src="{{ $images['logo'] }}" class="logo" alt="Solar Radian Logo">
        @endif
    </div>
    
    <div class="content">
        <h2 class="section-title compact-section">Return of Investment - R.O.I</h2>
        
        <?php
        // Calculate ROI values
        $monthlyGeneration = $calculations['monthly_energy_generation'] ?? 0;
        $yearlyGeneration = $calculations['yearly_energy_generation'] ?? 0;
        $yearlySavings = $yearlyGeneration * $unitRate;
        $yearlyGbiIncome = $isDelhi ? ($calculations['gbi_amount'] ?? 0) * 12 : 0;
        $totalYearlySavings = $yearlySavings + $yearlyGbiIncome;
        $effectiveCost = $calculations['effective_cost'] ?? 0;
        
        // Calculate ROI years
        if ($totalYearlySavings > 0) {
            $roiYears = $effectiveCost / $totalYearlySavings;
        } else {
            $roiYears = 0;
        }
        ?>
        
        <table class="table compact-table keep-together">
            <thead>
                <tr>
                    <th style="width: 70mm;">DESCRIPTION</th>
                    <th style="width: 90mm;">BENEFITS</th>
                </tr>
            </thead>
            <tbody>
                <tr class="avoid-break">
                    <td class="text-bold">Energy Generation / Month</td>
                    <td class="subsidy-highlight">{{ formatNumber($monthlyGeneration) }} UNITS</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">Energy Generation / Year</td>
                    <td class="subsidy-highlight">{{ formatNumber($yearlyGeneration) }} UNITS</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">Electricity Rate / Unit</td>
                    <td class="text-bold">INR {{ formatNumber($unitRate) }}</td>
                </tr>
                <tr class="avoid-break">
                    <td class="text-bold">Yearly Energy Bill Savings</td>
                    <td class="subsidy-highlight">INR {{ formatNumber($yearlySavings) }}</td>
                </tr>
                
                @if($isDelhi && ($calculations['gbi_amount'] ?? 0) > 0)
                    <tr class="avoid-break">
                        <td class="text-bold">Yearly GBI Income</td>
                        <td class="subsidy-highlight">INR {{ formatNumber($yearlyGbiIncome) }}</td>
                    </tr>
                    <tr class="avoid-break">
                        <td class="text-bold">Total Yearly Savings + GBI</td>
                        <td class="subsidy-highlight">INR {{ formatNumber($totalYearlySavings) }}</td>
                    </tr>
                @endif
                
                <tr class="avoid-break">
                    <td class="text-bold">EFFECTIVE COST</td>
                    <td class="cost-highlight">INR {{ formatNumber($effectiveCost) }}</td>
                </tr>
                
                <tr class="avoid-break">
                    <td class="text-bold">R.O.I (Payback Period)</td>
                    <td class="roi-highlight">{{ formatNumber($roiYears, 1) }} YEARS</td>
                </tr>
            </tbody>
        </table>

        <!-- Payment Schedules - Made more compact -->
        <h2 class="section-title compact-section" style="margin-top: 4mm;">Schedule of Payment - In case of Full Payment</h2>
        
        <table class="table compact-table keep-together" style="font-size: 9px;">
            <thead>
                <tr>
                    <th style="width: 10mm;">SN</th>
                    <th style="width: 140mm;">PAYMENT TERMS</th>
                </tr>
            </thead>
            <tbody>
                @if(!$isCommercial)
                    <tr class="avoid-break">
                        <td>1</td>
                        <td>15% of advance at the time of Purchase Order (PO).</td>
                    </tr>
                    <tr class="avoid-break">
                        <td>2</td>
                        <td>80% of supply & installation price before material dispatch.</td>
                    </tr>
                    <tr class="avoid-break">
                        <td>3</td>
                        <td>5% after completion of installation.</td>
                    </tr>
                @else
                    <tr class="avoid-break">
                        <td>1</td>
                        <td>15% advance.</td>
                    </tr>
                    <tr class="avoid-break">
                        <td>2</td>
                        <td>35% structure delivery.</td>
                    </tr>
                    <tr class="avoid-break">
                        <td>3</td>
                        <td>40% installation start (inverter & module).</td>
                    </tr>
                    <tr class="avoid-break">
                        <td>4</td>
                        <td>10% after final commissioning.</td>
                    </tr>
                @endif
            </tbody>
        </table>
        
        <h2 class="section-title compact-section" style="margin-top: 4mm;">Schedule of Payment - In case of Finance (20% Advance, 80% Loan)</h2>
        
        <table class="table compact-table keep-together" style="font-size: 9px;">
            <thead>
                <tr>
                    <th style="width: 10mm;">SN</th>
                    <th style="width: 140mm;">PAYMENT TERMS</th>
                </tr>
            </thead>
            <tbody>
                <tr class="avoid-break">
                    <td>1</td>
                    <td>20% Advance for Order Booking after getting the Feasibility letter, Subsidy Letter & Digital Bank Approval Letter</td>
                </tr>
            </tbody>
        </table>
        
        <!-- Customer Scope made more compact -->
        <div class="keep-together compact-section" style="margin-top: 4mm;">
            <h2 class="section-title">PLEASE NOTE:</h2>
            <div class="note-box" style="font-size: 8px; padding: 2mm; margin: 2mm 0;">
                <p class="text-bold" style="font-size: 8px; margin-bottom: 1mm;">CUSTOMER SCOPE:</p>
                <p style="margin: 0.5mm 0; line-height: 1.2;">a) WiFi Internet connectivity.</p>
                <p style="margin: 0.5mm 0; line-height: 1.2;">b) Water and power during construction.</p>
                <p style="margin: 0.5mm 0; line-height: 1.2;">c) Customers shall provide necessary storage space and material security.</p>
                <p style="margin: 0.5mm 0; line-height: 1.2;">e) Net Meter charges</p>
                <p style="margin: 0.5mm 0; line-height: 1.2;">f) Staircase/Lift/Ladder for rooftop access has to be provided.</p>
                <p style="margin: 0.5mm 0; line-height: 1.2;">g) If required: Water tank & pressure pump for module cleaning.</p>
                <p style="margin: 0.5mm 0; line-height: 1.2;">h) Sand, Cement, and Stone chips for any civil work in Structure</p>
            </div>
        </div>
    </div>
    
    <!-- FIXED FOOTER -->
    <div class="footer">
        <p class="text-bold">WhatsApp: +91-9220337642 | E-mail: contact@solarradian.com</p>
    </div>
</div>

<!-- Page 5: Terms & Conditions + Bank Details -->
<div class="page">
    <div class="header">
        @if(!empty($images['logo']))
            <img src="{{ $images['logo'] }}" class="logo" alt="Solar Radian Logo">
        @endif
    </div>
    
    <div class="content">
        <h2 class="section-title">STANDARD TERMS & CONDITIONS</h2>
        
        <table class="table compact-table">
            <thead>
                <tr>
                    <th style="width: 10mm;">SN</th>
                    <th style="width: 25mm;">APPLICABLE HEADS</th>
                    <th style="width: 105mm;">TERMS</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>1</td>
                    <td class="text-bold">Taxes & Duties</td>
                    <td>(a) GST: 12.0% on Solar products and 18.0% on services<br>(b) Entry Tax, Octroi: Excluded<br>(c) Other Taxes: Excluded</td>
                </tr>
                <tr>
                    <td>2</td>
                    <td class="text-bold">Freight & Transit</td>
                    <td>Included</td>
                </tr>
                <tr>
                    <td>3</td>
                    <td class="text-bold">Interest</td>
                    <td>18% per annum on overdue payments</td>
                </tr>
                <tr>
                    <td>4</td>
                    <td class="text-bold">Delivery Period</td>
                    <td>Discom Approval: 14 Days | Material: 10 Days | Installation: 45 Days Max</td>
                </tr>
                <tr>
                    <td>5</td>
                    <td class="text-bold">Packing</td>
                    <td>As per Solar Radian</td>
                </tr>
                <tr>
                    <td>6</td>
                    <td class="text-bold">Warranty</td>
                    <td>As Per Manufacturer</td>
                </tr>
                <tr>
                    <td>7</td>
                    <td class="text-bold">Property Rights</td>
                    <td>We retain rights until full payment</td>
                </tr>
                <tr>
                    <td>8</td>
                    <td class="text-bold">Acceptance</td>
                    <td>Final Acceptance Certificate required</td>
                </tr>
                <tr>
                    <td>9</td>
                    <td class="text-bold">Publicity Rights</td>
                    <td>We may use project data for marketing</td>
                </tr>
            </tbody>
        </table>
        
        <!-- Bank Details - Keep together -->
        <div class="keep-together">
            <h2 class="section-title compact-section">Bank Details - SM ENTERPRISES</h2>
            
            <table class="table compact-table">
                <tbody>
                    <tr>
                        <td class="text-bold" style="width: 25mm;">A/C Name</td>
                        <td>SM Enterprises</td>
                    </tr>
                    <tr>
                        <td class="text-bold">A/C Number</td>
                        <td>00131132000248</td>
                    </tr>
                    <tr>
                        <td class="text-bold">Bank</td>
                        <td>Punjab National Bank</td>
                    </tr>
                    <tr>
                        <td class="text-bold">Bank IFSC</td>
                        <td>PUNB0001310</td>
                    </tr>
                </tbody>
            </table>
        </div>
        
        <!-- Closing message -->
        <div class="compact-section">
            <p>We are honored to present this proposal and are confident that our premium solar solutions will deliver substantial financial benefits while advancing your sustainability goals.</p>
            <p>Should you have any questions, our team is ready to assist you at every step.</p>
            <p>We look forward to working together.</p>
            <p><strong>Regards,</strong><br>
            Solar Radian - a unit of SM Enterprises<br>
            Empowering India with Solar Energy Solutions<br>
            Phone: +91-9220337642</p>
        </div>
    </div>
    
    <!-- FIXED FOOTER -->
    <div class="footer">
        <p class="text-bold">WhatsApp: +91-9220337642 | E-mail: contact@solarradian.com</p>
    </div>
</div>

</body>
</html>