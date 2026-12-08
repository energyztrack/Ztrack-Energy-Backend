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
        $state = $data['state'] ?? 'Delhi';
        $stateSubsidy = $data['statesubsidy'] ?? 'No';
        $centralSubsidy = $data['centralsubsidy'] ?? 'No';
        $tataKit = $data['tataKit'] ?? 'No';
        $rate = (float) $data['rate'];
        $installationCharge = round(max(0.0, (float) ($data['installation_charge'] ?? 0)), 2);
        $otherCharge = round(max(0.0, (float) ($data['other_charge'] ?? 0)), 2);
        $panelWp = (int) ($data['panel_capacity_wp'] ?? 550);
        $noOfModules = (int) ($data['no_of_modules'] ?? max(1, (int) ceil(($capacity * 1000) / max(1, $panelWp))));

        $solarWorkAmount = round($capacity * $rate, 2);
        $totalPrice = round($solarWorkAmount + $installationCharge + $otherCharge, 2);
        // 12% composite solar GST embedded/extracted cleanly for accounting transparency
        $baseAmount = round($totalPrice / 1.12, 2);
        $gstAmount = round($totalPrice - $baseAmount, 2);

        $energyGenerationPerMonth = $capacity * 120;
        $energyGenerationPerYear = $energyGenerationPerMonth * 12;

        $centralSubsidyAmount = 0;
        $stateSubsidyAmount = 0;
        $gbiAmount = 0;
        $normalizedState = strtolower(trim((string) $state));
        $isDelhi = in_array($normalizedState, ['delhi', 'new delhi', 'dl', 'delhi ncr', 'nct of delhi'], true);

        if ($quoteFor === 'RESIDENTIAL' && $systemType === 'On-Grid') {
            $centralSubsidyAmount = ($centralSubsidy === 'Yes')
                ? ($capacity <= 2 ? round($capacity * 30000, 2) : ($capacity < 3 ? round(60000 + (($capacity - 2) * 18000), 2) : 78000))
                : 0;

            if ($isDelhi) {
                $stateSubsidyAmount = ($stateSubsidy === 'Yes')
                    ? min(78000, round($capacity * 26000, 2))
                    : 0;

                if ($stateSubsidy === 'Yes' || $centralSubsidy === 'Yes') {
                    if ($capacity <= 3) {
                        $gbiAmount = $energyGenerationPerMonth * 3;
                    } elseif ($capacity <= 10) {
                        $gbiAmount = $energyGenerationPerMonth * 2;
                    }
                }
            } else {
                $stateSubsidyAmount = ($stateSubsidy === 'Yes')
                    ? min(30000, round($capacity * 15000, 2))
                    : 0;
            }
        } elseif ($quoteFor === 'COMMERCIAL' && $systemType === 'On-Grid') {
            if ($capacity <= 200) {
                $gbiAmount = $energyGenerationPerMonth * 1;
            }
        } elseif ($quoteFor === 'RWA' && $systemType === 'On-Grid') {
            if ($isDelhi) {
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
            'solar_work_amount' => $solarWorkAmount,
            'installation_charge' => $installationCharge,
            'other_charge' => $otherCharge,
            'base_amount' => $baseAmount,
            'gst_amount' => $gstAmount,
            'total_price' => $totalPrice,
            'amount_in_words' => self::numberToIndianRupeesWords($totalPrice),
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
            'statesubsidy' => $stateSubsidy,
            'centralsubsidy' => $centralSubsidy,
            'tataKit' => $tataKit,
            'maintenance' => $data['maintenance'] ?? '5 Years',
            'address' => $data['address'] ?? null,
            'ca_number' => $data['ca_number'] ?? null,
        ];
    }

    public static function generatePdfBinary(
        array $data,
        User $user,
        array $calculations,
        ?string $quoteNumber = null
    ): string {
        $capacity = (float) ($data['capacity'] ?? 0);
        $capacityDisplay = fmod($capacity, 1.0) === 0.0
            ? number_format($capacity, 0, '.', '')
            : rtrim(rtrim(number_format($capacity, 2, '.', ''), '0'), '.');

        $totalPayable = (float) ($calculations['total_price'] ?? 0);
        $solarWorkAmount = (float) ($calculations['solar_work_amount'] ?? round($capacity * (float) ($data['rate'] ?? 0), 2));
        $installationCharge = (float) ($calculations['installation_charge'] ?? 0);
        $otherCharge = (float) ($calculations['other_charge'] ?? 0);
        $amountInWords = $calculations['amount_in_words'] ?? self::numberToIndianRupeesWords($totalPayable);

        $sequenceNo = self::extractQuoteSequenceNo($quoteNumber);
        $financialYear = self::financialYearLabel();
        $quoteDate = now('Asia/Kolkata')->format('d M Y');
        $paymentTerms = $capacity <= 3.00
            ? 'Pay After Connection (Up to 3 kW)'
            : '100% On-order confirmation';

        $quoteFor = strtoupper((string) ($data['quoteFor'] ?? 'RESIDENTIAL'));
        $quoteForTitle = match ($quoteFor) {
            'COMMERCIAL' => 'Commercial',
            'RWA' => 'RWA / Group Housing',
            default => 'Residential',
        };
        $systemTypeRaw = (string) ($data['systemType'] ?? 'On-Grid');
        $systemTypeUpper = match (strtolower(str_replace(['-', ' '], '', $systemTypeRaw))) {
            'offgrid' => 'OFFGRID',
            'hybrid' => 'HYBRID',
            default => 'ONGRID',
        };

        $images = self::loadImages();

        $html = view('pdf.quotation', [
            'data' => $data,
            'user' => $user,
            'calculations' => $calculations,
            'images' => $images,
            'quote_number' => $quoteNumber,
            'quote_sequence_no' => $sequenceNo,
            'financial_year' => $financialYear,
            'quote_date' => $quoteDate,
            'consumer_name' => strtoupper(trim((string) ($data['name'] ?? 'VALUED CONSUMER'))),
            'consumer_address' => trim((string) ($data['address'] ?? ($data['state'] ?? 'N/A'))),
            'ca_number' => !empty($data['ca_number']) ? trim((string) $data['ca_number']) : null,
            'capacity_kw' => $capacityDisplay,
            'no_of_modules' => (int) ($calculations['no_of_modules'] ?? 1),
            'rate_per_kwp' => self::formatIndianNumber((float) ($data['rate'] ?? 0)),
            'solar_work_amount' => self::formatIndianNumber($solarWorkAmount),
            'installation_charge' => self::formatIndianNumber($installationCharge),
            'other_charge' => self::formatIndianNumber($otherCharge),
            'total_payable' => self::formatIndianNumber($totalPayable),
            'amount_in_words' => $amountInWords,
            'payment_terms' => $paymentTerms,
            'quote_for_title' => $quoteForTitle,
            'system_type_label' => $systemTypeUpper,
            'today' => date('Y-m-d'),
        ])->render();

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

    public static function extractQuoteSequenceNo(?string $quoteNumber): string
    {
        if (!$quoteNumber) {
            return '0001';
        }
        $base = preg_replace('/_r\d+$/', '', $quoteNumber);
        if (preg_match('/(\d+)\s*$/', (string) $base, $matches)) {
            return $matches[1];
        }

        return $base ?: '0001';
    }

    public static function financialYearLabel(): string
    {
        $now = now('Asia/Kolkata');
        $year = (int) $now->format('Y');
        $month = (int) $now->format('n');
        $startYear = $month >= 4 ? $year : ($year - 1);
        $endShort = substr((string) ($startYear + 1), -2);

        return "{$startYear}-{$endShort}";
    }

    public static function formatIndianNumber(float|int $amount, bool $allowDecimals = true): string
    {
        $rounded = round((float) $amount, 2);
        $negative = $rounded < 0;
        $abs = abs($rounded);

        $whole = (int) floor($abs + 0.00001);
        $paise = (int) round(($abs - $whole) * 100);
        if ($paise >= 100) {
            $whole += 1;
            $paise = 0;
        }

        $numStr = (string) $whole;
        if (strlen($numStr) > 3) {
            $lastThree = substr($numStr, -3);
            $rest = substr($numStr, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $formatted = $rest . ',' . $lastThree;
        } else {
            $formatted = $numStr;
        }

        if ($allowDecimals && $paise > 0) {
            $formatted .= '.' . str_pad((string) $paise, 2, '0', STR_PAD_LEFT);
        }

        return ($negative ? '-' : '') . $formatted;
    }

    /**
     * Convert numeric INR amount into Indian numbering words (e.g. 200000 => "Two Lakh").
     */
    public static function numberToIndianRupeesWords(float|int $amount): string
    {
        $amount = round(max(0, (float) $amount), 2);
        $whole = (int) floor($amount + 0.00001);
        $paise = (int) round(($amount - $whole) * 100);
        if ($paise >= 100) {
            $whole += 1;
            $paise = 0;
        }

        $words = $whole === 0 ? 'Zero' : self::convertWholeNumberToIndianWords($whole);

        if ($paise > 0) {
            $words .= ' and ' . self::convertWholeNumberToIndianWords($paise) . ' Paise';
        }

        return trim($words);
    }

    private static function convertWholeNumberToIndianWords(int $num): string
    {
        $ones = [
            0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
            6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
            11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen',
            16 => 'Sixteen', 17 => 'SevenTeen', 18 => 'Eighteen', 19 => 'Nineteen',
        ];
        $ones[17] = 'Seventeen';
        $tens = [
            2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
            6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety',
        ];

        $twoDigit = static function (int $n) use ($ones, $tens): string {
            if ($n === 0) {
                return '';
            }
            if ($n < 20) {
                return $ones[$n];
            }
            $t = intdiv($n, 10);
            $o = $n % 10;

            return trim($tens[$t] . ($o > 0 ? ' ' . $ones[$o] : ''));
        };

        $parts = [];
        $crores = intdiv($num, 10000000);
        $num %= 10000000;
        if ($crores > 0) {
            $parts[] = ($crores > 99 ? self::convertWholeNumberToIndianWords($crores) : $twoDigit($crores)) . ' Crore';
        }

        $lakhs = intdiv($num, 100000);
        $num %= 100000;
        if ($lakhs > 0) {
            $parts[] = $twoDigit($lakhs) . ' Lakh';
        }

        $thousands = intdiv($num, 1000);
        $num %= 1000;
        if ($thousands > 0) {
            $parts[] = $twoDigit($thousands) . ' Thousand';
        }

        $hundreds = intdiv($num, 100);
        $num %= 100;
        if ($hundreds > 0) {
            $parts[] = $ones[$hundreds] . ' Hundred';
        }

        if ($num > 0) {
            $parts[] = $twoDigit($num);
        }

        return implode(' ', $parts);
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

    private static function loadImages(): array
    {
        $images = ['logo' => PdfDocumentService::brandLogoDataUri() ?? '', 'iso' => ''];

        $imageDir = public_path('storage/images/');

        $map = [
            'logo' => ['logo.jpg', 'image/jpeg'],
            'iso' => ['iso.png', 'image/png'],
        ];

        try {
            foreach ($map as $key => [$file, $mime]) {
                if (!empty($images[$key])) {
                    continue;
                }
                if ($mime === 'image/png' && !function_exists('imagecreatefrompng')) {
                    continue;
                }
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
