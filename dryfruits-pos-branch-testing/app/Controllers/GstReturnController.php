<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Services\GstReturnService;

final class GstReturnController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'reports.view');

        $period = $this->period($request);
        $data = (new GstReturnService($pdo))->build($period);

        $this->view('gst_returns/index', $this->pageData($pdo, 'GST Returns', 'gst-returns', [
            'period' => $data['period'],
            'data' => $data,
            'gstr1Json' => $this->encode($data['gstr1'], $data['gstin']),
            'gstr3bJson' => $this->encode($data['gstr3b'], $data['gstin']),
            'canExport' => Auth::hasPermission($pdo, 'reports.export'),
        ]));
    }

    public function downloadGstr1(Request $request): void
    {
        $this->download($request, 'GSTR1');
    }

    public function downloadGstr3b(Request $request): void
    {
        $this->download($request, 'GSTR3B');
    }

    private function download(Request $request, string $kind): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'reports.export');

        $period = $this->period($request);
        $data = (new GstReturnService($pdo))->build($period);
        $payload = $kind === 'GSTR1' ? $data['gstr1'] : $data['gstr3b'];
        $payload['gstin'] = $data['gstin'];

        AuditLog::log(
            $pdo,
            Auth::id(),
            'export',
            'gst_return',
            $kind,
            'Downloaded ' . $kind . ' JSON for ' . $data['fp']
        );

        $name = $kind . '_' . ($data['gstin'] !== '' ? $data['gstin'] : 'NA') . '_' . $data['fp'] . '.json';
        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $name) ?? ($kind . '.json');

        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo $this->encode($payload, $data['gstin']);
        exit;
    }

    private function encode(array $payload, string $gstin): string
    {
        if (isset($payload['gstin']) && $payload['gstin'] === '') {
            $payload['gstin'] = $gstin;
        }
        return json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        ) ?: '{}';
    }

    private function period(Request $request): string
    {
        $raw = trim((string) $request->input('period', ''));
        if (preg_match('/^\d{4}-\d{2}$/', $raw) === 1) {
            return $raw;
        }
        if (preg_match('/^(\d{2})(\d{4})$/', $raw, $m) === 1) {
            return $m[2] . '-' . $m[1];
        }
        return date('Y-m');
    }
}
