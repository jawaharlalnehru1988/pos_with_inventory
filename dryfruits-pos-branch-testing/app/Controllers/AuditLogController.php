<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;

final class AuditLogController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'audit.view');
        $filters = [
            'user_id' => trim((string) $request->input('user_id', '')),
            'action' => trim((string) $request->input('action', '')),
            'module' => trim((string) $request->input('module', '')),
            'from' => trim((string) $request->input('from', '')),
            'to' => trim((string) $request->input('to', '')),
        ];
        $this->view('audit_logs/index', $this->pageData($pdo, 'Audit Logs', 'audit-logs', [
            'rows' => AuditLog::search($pdo, $filters),
            'users' => AuditLog::users($pdo),
            'actions' => AuditLog::distinct($pdo, 'action'),
            'modules' => AuditLog::distinct($pdo, 'module'),
            'filters' => $filters,
        ]));
    }
}
