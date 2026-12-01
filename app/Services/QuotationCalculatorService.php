<?php

namespace App\Services;

use App\Models\Quotation;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;

class QuotationCalculatorService
{
    public static function calculateSubsidies(array $data): array
    {
        $capacity = (float) $data['capacity'];
        $quoteFor = $data['quoteFor'];
        $systemType = $data['systemType'];
        $state = $data['state'];
        $stateSubsidy = $data['statesubsidy'] ?? 'No';
        $centralSubsidy = $data['centralsubsidy'] ?? 'No';
        $tataKit = $data['tataKit'] ?? 'No';
        $rate = (float) $data['rate'];
        $panelWp = (int) ($data['panel_capacity_wp'] ?? 550);
        $noOfModules = (int) ($data['no_of_modules'] ?? max(1, (int) ceil(($capacity * 1000) / max(1, $panelWp))));

        $totalPrice = round($capacity * $rate, 2);
        // 12% composite solar GST embedded/extracted cleanly for accounting transparency
        $baseAmount = round($totalPrice / 1.12, 2);
        $gstAmount = round($totalPrice - $baseAmount, 2);

        $energyGenerationPerMonth = $capacity * 120;
        $energyGenerationPerYear = $energyGenerationPerMonth * 12;

        $centralSubsidyAmount = 0;
        $stateSubsidyAmount = 0;
        $gbiAmount = 0;

        if ($quoteFor === 'RESIDENTIAL' && $systemType === 'On-Grid') {
            if ($state === 'Delhi') {
                $centralSubsidyAmount = ($centralSubsidy === 'Yes') ? 78000 : 0;
                $stateSubsidyAmount = ($stateSubsidy === 'Yes') ? 30000 : 0;

                if ($stateSubsidy === 'Yes' || $centralSubsidy === 'Yes') {
                    if ($capacity <= 3) {
                        $gbiAmount = $energyGenerationPerMonth * 3;
                    } elseif ($capacity <= 10) {
                        $gbiAmount = $energyGenerationPerMonth * 2;
                    }
                }
            } elseif ($state === 'UP') {
                $centralSubsidyAmount = ($centralSubsidy === 'Yes') ? 78000 : 0;
                $stateSubsidyAmount = ($stateSubsidy === 'Yes') ? 30000 : 0;
            } else {
                $centralSubsidyAmount = ($centralSubsidy === 'Yes')
                    ? ($capacity <= 2 ? $capacity * 30000 : ($capacity < 3 ? 60000 + (($capacity - 2) * 18000) : 78000))
                    : 0;
                $stateSubsidyAmount = ($stateSubsidy === 'Yes') ? 30000 : 0;
            }
        } elseif ($quoteFor === 'COMMERCIAL' && $systemType === 'On-Grid') {
            if ($capacity <= 200) {
                $gbiAmount = $energyGenerationPerMonth * 1;
            }
        } elseif ($quoteFor === 'RWA' && $systemType === 'On-Grid') {
            if ($state === 'Delhi') {
                $centralSubsidyAmount = ($centralSubsidy === 'Yes') ? ($capacity * 18000) : 0;
                $stateSubsidyAmount = ($stateSubsidy === 'Yes') ? ($capacity * 2000) : 0;

                if ($stateSubsidy === 'Yes' || $centralSubsidy === 'Yes') {
                    if ($capacity <= 3) {
                        $gbiAmount = $energyGenerationPerMonth * 3;
                    } elseif ($capacity <= 10) {
                        $gbiAmount = $energyGenerationPerMonth * 2;
                    }
                }
            }
        }

        $fiveYearsGBI = $gbiAmount * 60;
        $totalSubsidy = $centralSubsidyAmount + $stateSubsidyAmount;
        $effectiveCost = max(0, $totalPrice - $totalSubsidy);
        $unitRate = ($quoteFor === 'COMMERCIAL') ? 12 : 7;

        $yearlyEnergySavings = $energyGenerationPerYear * $unitRate;
        $yearlyGBI = $gbiAmount * 12;
        $totalYearlySavings = $yearlyEnergySavings + $yearlyGBI;
        $roiYears = $totalYearlySavings > 0 ? round($effectiveCost / $totalYearlySavings, 2) : 0;

        return [
            'base_amount' => $baseAmount,
            'gst_amount' => $gstAmount,
            'total_price' => $totalPrice,
            'central_subsidy_amount' => round($centralSubsidyAmount, 2),
            'state_subsidy_amount' => round($stateSubsidyAmount, 2),
            'total_subsidy' => round($totalSubsidy, 2),
            'effective_cost' => round($effectiveCost, 2),
            'net_payable' => round($effectiveCost, 2),
            'panel_capacity_wp' => $panelWp,
            'no_of_modules' => $noOfModules,
            'inverter_capacity' => $data['inverter_capacity'] ?? ($capacity . ' kW'),
            'monthly_energy_generation' => round($energyGenerationPerMonth, 2),
            'yearly_energy_generation' => round($energyGenerationPerYear, 2),
            'unit_rate' => $unitRate,
            'gbi_amount' => round($gbiAmount, 2),
            'five_years_gbi' => round($fiveYearsGBI, 2),
            'yearly_energy_savings' => round($yearlyEnergySavings, 2),
            'yearly_gbi_income' => round($yearlyGBI, 2),
            'total_yearly_savings' => round($totalYearlySavings, 2),
            'roi_years' => $roiYears,
            'tata_kit_selected' => $tataKit,
        ];
    }

    public static function generatePdfBinary(array $data, User $user, array $calculations): string
    {
        $images = self::loadImages();
        $systemImage = match ($data['systemType']) {
            'Off-Grid' => $images['offgrid'],
            'Hybrid' => $images['hybrid'],
            default => $images['solar'],
        };

        $html = view('quotations.template', [
            'data' => $data,
            'user' => $user,
            'calculations' => $calculations,
            'batteryDetails' => self::getBatteryDetails($data),
            'inverterDetails' => self::getInverterDetails($data),
            'panelDetails' => (($data['tataKit'] ?? 'No') === 'Yes') ? 'TATA' : 'Adani/Vikram/Waaree/Equivalent',
            'images' => $images,
            'systemImage' => $systemImage,
            'today' => date('Y-m-d'),
        ])->render();

        $pdf = Pdf::loadHTML($html);
        $pdf->setPaper('a4', 'portrait');
        $pdf->setOptions([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => true,
            'dpi' => 96,
            'defaultFont' => 'dejavu sans',
        ]);

        return $pdf->output();
    }

    public static function buildWhatsAppShareUrl(Quotation $quotation, ?string $pdfUrl = null): string
    {
        $lead = $quotation->lead;
        $rawPhone = $lead?->phone ?? '';
        $name = $lead?->consumer_name ?? 'Valued Consumer';

        $phone = preg_replace('/\D+/', '', (string) $rawPhone);
        if (strlen($phone) === 10) {
            $phone = '91' . $phone;
        }

        $paymentMode = ((float) $quotation->capacity_kw <= 3.00)
            ? 'Pay After Connection (<=3kW)'
            : 'Pre-Payment (>3kW)';

        $totalPrice = (float) $quotation->base_amount + (float) $quotation->gst_amount;
        $totalSubsidy = (float) $quotation->central_subsidy_est + (float) $quotation->state_subsidy_est;
        $yearlySavings = (float) ($quotation->calculations_json['total_yearly_savings'] ?? 0);

        $lines = [
            "Hello {$name},",
            "Thank you for choosing *Ztrack Energy*!",
            "",
            "*Quotation No:* {$quotation->quote_number}",
            "*System:* {$quotation->capacity_kw} kW {$quotation->system_type} ({$quotation->quote_for})",
            "*Total System Cost:* Rs. " . number_format($totalPrice, 2),
            "*Total Subsidy:* Rs. " . number_format($totalSubsidy, 2),
            "*Net Payable Cost:* Rs. " . number_format((float) $quotation->net_payable, 2),
            "*Payment Plan:* {$paymentMode}",
            "*Est. Yearly Savings:* Rs. " . number_format($yearlySavings, 2),
        ];

        $downloadUrl = $pdfUrl ?: $quotation->pdf_r2_url;
        if ($downloadUrl) {
            $lines[] = "*Download PDF:* {$downloadUrl}";
        }

        return 'https://wa.me/' . $phone . '?text=' . rawurlencode(implode("\n", $lines));
    }

    private static function getBatteryDetails(array $data): string
    {
        if (($data['systemType'] ?? '') === 'On-Grid') {
            return 'No battery required';
        }

        if (($data['battery'] ?? '') === 'VRLA' && isset($data['hour'])) {
            $count = round(($data['capacity'] * $data['hour'] * 1.5) / 2.4);
            return "12V 200AH {$count} Nos";
        }

        if (($data['battery'] ?? '') === 'Li-Ion' && isset($data['hour'])) {
            $count = round(($data['capacity'] * $data['hour'] * 1.5) / 9.6);
            return "48V 200AH {$count} Nos";
        }

        return 'Battery details not specified';
    }

    private static function getInverterDetails(array $data): string
    {
        if (($data['tataKit'] ?? 'No') === 'Yes') {
            return 'TATA';
        }

        return match ($data['systemType'] ?? 'On-Grid') {
            'Hybrid' => 'Deye/Cellcronics/Lux Powertech/Equivalent',
            'Off-Grid' => 'Luminous/UTL/Eastman/Equivalent',
            default => 'Sungrow/Luminous/Growatt/Equivalent',
        };
    }

    private static function loadImages(): array
    {
        $images = ['logo' => '', 'solar' => '', 'offgrid' => '', 'hybrid' => '', 'gbi' => ''];
        $imageDir = public_path('storage/images/');

        $map = [
            'logo' => ['logo.jpg', 'image/jpeg'],
            'solar' => ['solarimg.png', 'image/png'],
            'offgrid' => ['Offgridsolar.png', 'image/png'],
            'hybrid' => ['hybrid.png', 'image/png'],
            'gbi' => ['gbi.png', 'image/png'],
        ];

        try {
            foreach ($map as $key => [$file, $mime]) {
                $full = $imageDir . $file;
                if (file_exists($full)) {
                    $images[$key] = "data:{$mime};base64," . base64_encode(file_get_contents($full));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Error loading quotation template images: ' . $e->getMessage());
        }

        return $images;
    }
}
