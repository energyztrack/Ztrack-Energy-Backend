<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TelemetryController extends Controller
{
    /**
     * POST /api/telemetry/vitals
     * Lightweight Web Vitals Real-User Monitoring (RUM) beacon (LCP, INP, CLS).
     * Intentionally stores zero PII.
     */
    public function storeVitals(Request $request)
    {
        $validated = $request->validate([
            'path' => 'required|string|max:255',
            'lcp_ms' => 'nullable|numeric|min:0|max:120000',
            'inp_ms' => 'nullable|numeric|min:0|max:60000',
            'cls' => 'nullable|numeric|min:0|max:20',
            'effective_type' => 'nullable|string|max:20',
            'device_memory' => 'nullable|numeric|min:0|max:128',
        ]);

        try {
            Log::channel('telemetry')->info('rum.web_vitals', [
                'path' => $validated['path'],
                'lcp_ms' => $validated['lcp_ms'] ?? null,
                'inp_ms' => $validated['inp_ms'] ?? null,
                'cls' => $validated['cls'] ?? null,
                'effective_type' => $validated['effective_type'] ?? null,
                'device_memory' => $validated['device_memory'] ?? null,
            ]);
        } catch (\Throwable) {
            // Never fail user-facing RUM beacons
        }

        return response()->json(['status' => true], 202);
    }
}
