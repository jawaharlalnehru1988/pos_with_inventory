<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Validators\Validator;
use PDOException;

final class AttendanceController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'attendance.view');
        $filters = $this->filters($request);
        $this->view('attendance/index', $this->pageData($pdo, 'Attendance', 'attendance', [
            'rows' => Attendance::all($pdo, $filters),
            'employees' => Employee::active($pdo),
            'filters' => $filters,
            'canCreate' => Auth::hasPermission($pdo, 'attendance.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'attendance.create');
        $this->renderForm($pdo, [
            'attendance_date' => date('Y-m-d'),
            'status' => 'present',
            'overtime_hours' => '0.00',
        ], [], false, Employee::active($pdo));
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'attendance.create');
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, false, Employee::active($pdo));
            return;
        }
        try {
            $id = Attendance::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'attendance', (string) $id, 'Attendance recorded for employee #' . $values['employee_id']);
            flash('Attendance saved.');
            $this->redirect('attendance');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['Attendance for this employee and date already exists.'], false, Employee::active($pdo));
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'attendance.create');
        $row = Attendance::find($pdo, (int) ($params['id'] ?? 0));
        if (!$row) {
            $this->redirect('attendance');
        }
        $this->renderForm($pdo, $row, [], true, Employee::active($pdo), (int) $row['id']);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'attendance.create');
        $id = (int) ($params['id'] ?? 0);
        if (!Attendance::find($pdo, $id)) {
            $this->redirect('attendance');
        }
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values, $id);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, true, Employee::active($pdo), $id);
            return;
        }
        try {
            Attendance::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'attendance', (string) $id, 'Attendance updated for employee #' . $values['employee_id']);
            flash('Attendance updated.');
            $this->redirect('attendance');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['Attendance for this employee and date already exists.'], true, Employee::active($pdo), $id);
        }
    }

    /** @return array<string,string> */
    private function filters(Request $request): array
    {
        return [
            'employee_id' => trim((string) $request->input('employee_id', '')),
            'status' => trim((string) $request->input('status', '')),
            'from' => trim((string) $request->input('from', '')),
            'to' => trim((string) $request->input('to', '')),
        ];
    }

    /** @return array<string,mixed> */
    private function values(Request $request): array
    {
        return [
            'employee_id' => (int) $request->input('employee_id', 0),
            'attendance_date' => trim((string) $request->input('attendance_date', '')),
            'status' => (string) $request->input('status', 'present'),
            'check_in' => trim((string) $request->input('check_in', '')),
            'check_out' => trim((string) $request->input('check_out', '')),
            'overtime_hours' => (float) $request->input('overtime_hours', 0),
            'notes' => trim((string) $request->input('notes', '')),
        ];
    }

    /** @param array<string,mixed> $values */
    private function validate(\PDO $pdo, array $values, int $excludeId = 0): array
    {
        $v = (new Validator())
            ->required($values, 'employee_id', 'Employee')
            ->date((string) $values['attendance_date'], 'Attendance date')
            ->inArray((string) $values['status'], ['present', 'absent', 'leave', 'half_day'], 'Status')
            ->regex((string) $values['check_in'], '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', 'Check in', 'Check in must be a valid time.')
            ->regex((string) $values['check_out'], '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', 'Check out', 'Check out must be a valid time.');
        $v->numeric((string) $values['overtime_hours'], 'Overtime hours', 0);

        if (!Employee::find($pdo, (int) $values['employee_id'])) {
            $v->add('Selected employee was not found.');
        }
        if (mb_strlen((string) $values['notes']) > 255) {
            $v->add('Notes must be 255 characters or fewer.');
        }
        $attendanceDate = (string) $values['attendance_date'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $attendanceDate) === 1 && $attendanceDate > date('Y-m-d')) {
            $v->add('Attendance date cannot be in the future.');
        }
        if (Attendance::exists($pdo, (int) $values['employee_id'], (string) $values['attendance_date'], $excludeId)) {
            $v->add('Attendance for this employee and date already exists.');
        }
        return $v->errors();
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,string> $errors
     * @param array<int,array<string,mixed>> $employees
     */
    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit, array $employees, int $id = 0): void
    {
        $this->view('attendance/form', $this->pageData($pdo, $isEdit ? 'Edit Attendance' : 'Record Attendance', 'attendance', [
            'row' => $row,
            'employees' => $employees,
            'errors' => $errors,
            'isEdit' => $isEdit,
            'formAction' => $isEdit ? 'attendance/' . $id . '/edit' : 'attendance',
        ]));
    }
}
