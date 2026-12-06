<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Models\Attendance;
use App\Models\Backup;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Salary;
use App\Models\WhatsAppMessage;

final class SystemExtrasApiController extends ApiController
{
    public function hr(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'employees' => Auth::hasPermission($pdo, 'employees.view') ? Employee::all($pdo) : [],
                'attendance' => Auth::hasPermission($pdo, 'attendance.view') ? Attendance::all($pdo, []) : [],
                'salaries' => Auth::hasPermission($pdo, 'salary.view') ? Salary::all($pdo, []) : [],
                'roles' => Auth::hasPermission($pdo, 'roles.view') ? Role::all($pdo) : [],
            ],
        ]);
    }

    public function system(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'whatsapp_logs' => Auth::hasPermission($pdo, 'whatsapp.logs') ? WhatsAppMessage::all($pdo, '', '', 100) : [],
                'backups' => Auth::hasPermission($pdo, 'backup.view') ? Backup::all($pdo) : [],
            ],
        ]);
    }
}
