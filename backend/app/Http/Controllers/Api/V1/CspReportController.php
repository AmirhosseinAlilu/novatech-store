<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Ingests Content Security Policy (CSP) violation reports from user agents.
 *
 * Browsers send application/csp-report (or application/json) payloads when
 * resource loading or inline scripts violate the delivered CSP header.
 * Reports are limited to 8KB and logged to the dedicated security channel.
 */
final class CspReportController extends Controller
{
    private const MAX_BODY_BYTES = 8192; // 8 KB

    public function __invoke(Request $request): Response
    {
        $rawContent = $request->getContent();

        if (strlen($rawContent) > self::MAX_BODY_BYTES) {
            return response()->noContent();
        }

        $payload = json_decode($rawContent, true);
        if (! is_array($payload)) {
            return response()->noContent();
        }

        $report = $payload['csp-report'] ?? $payload;

        if (is_array($report)) {
            $summary = [
                'document_uri' => (string) ($report['document-uri'] ?? $report['documentURI'] ?? ''),
                'blocked_uri' => (string) ($report['blocked-uri'] ?? $report['blockedURI'] ?? ''),
                'violated_directive' => (string) ($report['violated-directive'] ?? $report['violatedDirective'] ?? ''),
                'effective_directive' => (string) ($report['effective-directive'] ?? ''),
                'disposition' => (string) ($report['disposition'] ?? ''),
                'status_code' => (int) ($report['status-code'] ?? 0),
                'client_ip_hash' => hash('sha256', (string) $request->ip().(string) config('app.key')),
            ];

            Log::channel('security')->info('CSP violation report', $summary);
        }

        return response()->noContent();
    }
}
