<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Request;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Salary;
use App\Models\User;
use App\Services\LoginSessionService;
use App\Validators\Validator;
use PDOException;
use RuntimeException;

final class StaffApiController extends ApiController
{
    // -------------------------------------------------------------------------
    // 1. EMPLOYEES
    // -------------------------------------------------------------------------

    public function employees(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'employees.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Employee::all($pdo),
                'users' => User::all($pdo),
                'next_code' => Employee::nextCode($pdo),
                'can_create' => Auth::hasPermission($pdo, 'employees.create'),
                'can_edit' => Auth::hasPermission($pdo, 'employees.edit'),
            ],
        ]);
    }

    public function saveEmployee(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $isEdit = $id > 0;
        $this->requireApiPermission($pdo, $isEdit ? 'employees.edit' : 'employees.create');

        if ($isEdit && !Employee::find($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Employee not found.'], 404);
        }

        $body = $this->jsonBody();
        $values = [
            'employee_code' => strtoupper(trim((string) ($body['employee_code'] ?? ''))),
            'user_id' => (int) ($body['user_id'] ?? 0),
            'name' => trim((string) ($body['name'] ?? '')),
            'phone' => trim((string) ($body['phone'] ?? '')),
            'email' => trim((string) ($body['email'] ?? '')),
            'address' => trim((string) ($body['address'] ?? '')),
            'designation' => trim((string) ($body['designation'] ?? '')),
            'department' => trim((string) ($body['department'] ?? '')),
            'joining_date' => trim((string) ($body['joining_date'] ?? '')),
            'salary_monthly' => (float) ($body['salary_monthly'] ?? 0),
            'status' => (string) ($body['status'] ?? 'active'),
        ];

        $v = (new Validator())
            ->required($values, 'employee_code', 'Employee code')
            ->required($values, 'name', 'Employee name')
            ->email((string) $values['email'], 'Email')
            ->regex((string) $values['phone'], '/^[0-9+\-\s]{7,20}$/', 'Phone', 'Phone number is invalid.')
            ->regex((string) $values['employee_code'], '/^[A-Za-z0-9-]{2,50}$/', 'Employee code', 'Employee code may contain only letters, numbers and hyphens.')
            ->inArray((string) $values['status'], ['active', 'inactive'], 'Status');
        $v->numeric((string) $values['salary_monthly'], 'Monthly salary', 0);
        $v->date((string) $values['joining_date'], 'Joining date', false);

        if (Employee::codeExists($pdo, (string) $values['employee_code'], $id)) {
            $v->add('Employee code is already in use.');
        }
        if (!empty($values['user_id']) && Employee::userExists($pdo, (int) $values['user_id'], $id)) {
            $v->add('That user account is already linked to another employee.');
        }

        $errors = $v->errors();
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            if ($isEdit) {
                Employee::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'employees', (string) $id, 'Employee updated: ' . $values['name']);
                $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => 'Employee updated.']);
            } else {
                $newId = Employee::create($pdo, $values);
                AuditLog::log($pdo, Auth::id(), 'create', 'employees', (string) $newId, 'Employee created: ' . $values['name']);
                $this->jsonResponse(['ok' => true, 'id' => $newId, 'message' => 'Employee saved.']);
            }
        } catch (PDOException $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'The employee code or linked user is already in use.'], 422);
        }
    }

    public function toggleEmployeeStatus(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'employees.edit');

        $id = (int) ($params['id'] ?? 0);
        $row = Employee::find($pdo, $id);
        if (!$row) {
            $this->jsonResponse(['ok' => false, 'message' => 'Employee not found.'], 404);
        }
        $body = $this->jsonBody();
        $status = (string) ($body['status'] ?? (($row['status'] ?? 'active') === 'active' ? 'inactive' : 'active'));
        if (!in_array($status, ['active', 'inactive'], true)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Invalid employee status.'], 422);
        }
        Employee::setStatus($pdo, $id, $status);
        AuditLog::log($pdo, Auth::id(), 'update', 'employees', (string) $id, 'Employee status set to ' . $status);
        $this->jsonResponse(['ok' => true, 'status' => $status, 'message' => 'Employee status updated.']);
    }

    // -------------------------------------------------------------------------
    // 2. ATTENDANCE
    // -------------------------------------------------------------------------

    public function attendance(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'attendance.view');

        $filters = [
            'employee_id' => trim((string) $request->input('employee_id', '')),
            'status' => trim((string) $request->input('status', '')),
            'from' => trim((string) $request->input('from', '')),
            'to' => trim((string) $request->input('to', '')),
        ];

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Attendance::all($pdo, $filters),
                'employees' => Employee::active($pdo),
                'filters' => $filters,
                'can_create' => Auth::hasPermission($pdo, 'attendance.create'),
            ],
        ]);
    }

    public function saveAttendance(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'attendance.create');

        $id = (int) ($params['id'] ?? 0);
        $isEdit = $id > 0;
        if ($isEdit && !Attendance::find($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Attendance record not found.'], 404);
        }

        $body = $this->jsonBody();
        $values = [
            'employee_id' => (int) ($body['employee_id'] ?? 0),
            'attendance_date' => trim((string) ($body['attendance_date'] ?? '')),
            'status' => (string) ($body['status'] ?? 'present'),
            'check_in' => trim((string) ($body['check_in'] ?? '')),
            'check_out' => trim((string) ($body['check_out'] ?? '')),
            'overtime_hours' => (float) ($body['overtime_hours'] ?? 0),
            'notes' => trim((string) ($body['notes'] ?? '')),
        ];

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
        if (Attendance::exists($pdo, (int) $values['employee_id'], $attendanceDate, $id)) {
            $v->add('Attendance for this employee and date already exists.');
        }

        $errors = $v->errors();
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            if ($isEdit) {
                Attendance::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'attendance', (string) $id, 'Attendance updated for employee #' . $values['employee_id']);
                $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => 'Attendance updated.']);
            } else {
                $newId = Attendance::create($pdo, $values, Auth::id());
                AuditLog::log($pdo, Auth::id(), 'create', 'attendance', (string) $newId, 'Attendance recorded for employee #' . $values['employee_id']);
                $this->jsonResponse(['ok' => true, 'id' => $newId, 'message' => 'Attendance saved.']);
            }
        } catch (PDOException $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Attendance for this employee and date already exists.'], 422);
        }
    }

    public function deleteAttendance(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'attendance.create');

        $id = (int) ($params['id'] ?? 0);
        $record = Attendance::find($pdo, $id);
        if (!$record) {
            $this->jsonResponse(['ok' => false, 'message' => 'Attendance record not found.'], 404);
        }

        $stmt = $pdo->prepare('DELETE FROM attendance WHERE id = ?');
        $stmt->execute([$id]);
        AuditLog::log(
            $pdo,
            Auth::id(),
            'delete',
            'attendance',
            (string) $id,
            'Attendance deleted for employee #' . ($record['employee_id'] ?? '') . ' on ' . ($record['attendance_date'] ?? '')
        );
        $this->jsonResponse(['ok' => true, 'message' => 'Attendance record deleted.']);
    }

    // -------------------------------------------------------------------------
    // 3. SALARY
    // -------------------------------------------------------------------------

    public function salaries(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'salary.view');

        $filters = [
            'employee_id' => trim((string) $request->input('employee_id', '')),
            'status' => trim((string) $request->input('status', '')),
            'from' => trim((string) $request->input('from', '')),
            'to' => trim((string) $request->input('to', '')),
        ];

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Salary::all($pdo, $filters),
                'employees' => Employee::active($pdo),
                'filters' => $filters,
                'can_create' => Auth::hasPermission($pdo, 'salary.create'),
            ],
        ]);
    }

    public function saveSalary(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'salary.create');

        $id = (int) ($params['id'] ?? 0);
        $isEdit = $id > 0;
        if ($isEdit && !Salary::find($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Salary record not found.'], 404);
        }

        $body = $this->jsonBody();
        $month = substr(trim((string) ($body['month_year'] ?? date('Y-m'))), 0, 7);
        $values = [
            'employee_id' => (int) ($body['employee_id'] ?? 0),
            'month_year' => $month . '-01',
            'month_label' => $month,
            'basic' => (float) ($body['basic'] ?? 0),
            'allowance' => (float) ($body['allowance'] ?? 0),
            'deduction' => (float) ($body['deduction'] ?? 0),
            'payment_date' => trim((string) ($body['payment_date'] ?? '')),
            'payment_method' => trim((string) ($body['payment_method'] ?? '')),
            'status' => (string) ($body['status'] ?? 'pending'),
        ];

        $v = (new Validator())
            ->required($values, 'employee_id', 'Employee')
            ->inArray((string) $values['status'], ['pending', 'paid'], 'Status')
            ->regex((string) $values['month_label'], '/^\d{4}-(0[1-9]|1[0-2])$/', 'Salary month', 'Salary month must be in YYYY-MM format.');
        $v->numeric((string) $values['basic'], 'Basic salary', 0);
        $v->numeric((string) $values['allowance'], 'Allowance', 0);
        $v->numeric((string) $values['deduction'], 'Deduction', 0);
        $v->date((string) $values['payment_date'], 'Payment date', false);

        if (!Employee::find($pdo, (int) $values['employee_id'])) {
            $v->add('Selected employee was not found.');
        }
        if (mb_strlen((string) $values['payment_method']) > 30) {
            $v->add('Payment method must be 30 characters or fewer.');
        }
        if ((string) $values['status'] === 'paid' && (string) $values['payment_date'] === '') {
            $v->add('Payment date is required for a paid salary record.');
        }
        if (Salary::exists($pdo, (int) $values['employee_id'], (string) $values['month_year'], $id)) {
            $v->add('A salary record for this employee and month already exists.');
        }

        $errors = $v->errors();
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            if ($isEdit) {
                Salary::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'salaries', (string) $id, 'Salary record updated for employee #' . $values['employee_id']);
                $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => 'Salary record updated.']);
            } else {
                $newId = Salary::create($pdo, $values, Auth::id());
                AuditLog::log($pdo, Auth::id(), 'create', 'salaries', (string) $newId, 'Salary record created for employee #' . $values['employee_id']);
                $this->jsonResponse(['ok' => true, 'id' => $newId, 'message' => 'Salary record saved.']);
            }
        } catch (PDOException $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'A salary record for this employee and month already exists.'], 422);
        }
    }

    public function markSalaryPaid(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'salary.create');

        $id = (int) ($params['id'] ?? 0);
        if (!Salary::find($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Salary record not found.'], 404);
        }
        $body = $this->jsonBody();
        $paymentDate = trim((string) ($body['payment_date'] ?? date('Y-m-d')));
        $method = trim((string) ($body['payment_method'] ?? 'Cash'));
        $v = (new Validator())->date($paymentDate, 'Payment date')->required(['method' => $method], 'method', 'Payment method');
        if ($v->errors() !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $v->first(), 'errors' => $v->errors()], 422);
        }
        Salary::markPaid($pdo, $id, $paymentDate, $method);
        AuditLog::log($pdo, Auth::id(), 'update', 'salaries', (string) $id, 'Salary marked as paid');
        $this->jsonResponse(['ok' => true, 'message' => 'Salary marked as paid.']);
    }

    // -------------------------------------------------------------------------
    // 4. USER MANAGEMENT
    // -------------------------------------------------------------------------

    public function users(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'users.view');

        $locationId = BranchContext::isHub($pdo) ? null : BranchContext::locationId($pdo);
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => User::all($pdo, $locationId),
                'roles' => $this->allowedRoles($pdo),
                'locations' => Location::all($pdo),
                'active_counts' => LoginSessionService::activeCounts($pdo),
                'current_user_id' => Auth::id(),
                'current_location_id' => BranchContext::locationId($pdo),
                'can_create' => Auth::hasPermission($pdo, 'users.create'),
                'can_edit' => Auth::hasPermission($pdo, 'users.edit'),
                'can_choose_location' => BranchContext::isHub($pdo),
                'can_approve_multi_login' => $this->canApproveMultiLogin($pdo),
            ],
        ]);
    }

    public function saveUser(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $id = (int) ($params['id'] ?? 0);
        $isEdit = $id > 0;
        $this->requireApiPermission($pdo, $isEdit ? 'users.edit' : 'users.create');

        $existing = null;
        if ($isEdit) {
            $existing = User::find($pdo, $id);
            if (!$existing) {
                $this->jsonResponse(['ok' => false, 'message' => 'User not found.'], 404);
            }
            $this->assertUserManageable($pdo, $existing);
        }

        $body = $this->jsonBody();
        $values = [
            'name' => trim((string) ($body['name'] ?? '')),
            'username' => trim((string) ($body['username'] ?? '')),
            'email' => trim((string) ($body['email'] ?? '')),
            'phone' => trim((string) ($body['phone'] ?? '')),
            'password' => (string) ($body['password'] ?? ''),
            'role_id' => (int) ($body['role_id'] ?? 0),
            'location_id' => (int) ($body['location_id'] ?? 0),
            'status' => (int) ($body['status'] ?? 1) === 1 ? 1 : 0,
            '_require_password' => !$isEdit,
        ];

        if ($isEdit && $id === Auth::id() && $existing !== null) {
            $values['role_id'] = (int) $existing['role_id'];
            $values['status'] = 1;
            $values['location_id'] = $existing['location_id'] !== null ? (int) $existing['location_id'] : 0;
        }

        $canApprove = $this->canApproveMultiLogin($pdo);
        if (!$canApprove || ($isEdit && $id === Auth::id())) {
            $values['allow_multiple_logins'] = (int) ($existing['allow_multiple_logins'] ?? 0);
        } else {
            $values['allow_multiple_logins'] = !empty($body['allow_multiple_logins']) ? 1 : 0;
        }

        $v = (new Validator())
            ->required($values, 'name', 'Name')
            ->required($values, 'username', 'Username')
            ->required($values, 'role_id', 'Role')
            ->email((string) $values['email'], 'Email')
            ->regex((string) $values['username'], '/^[A-Za-z0-9_.-]{3,50}$/', 'Username', 'Username must be 3-50 letters, numbers, dots, hyphens or underscores.')
            ->regex((string) $values['phone'], '/^[0-9+\-\s]{7,20}$/', 'Phone', 'Phone number is invalid.');

        if (!$isEdit || (string) $values['password'] !== '') {
            if (mb_strlen((string) $values['password']) < 6) {
                $v->add('Password must be at least 6 characters.');
            }
        }

        $role = Role::find($pdo, (int) $values['role_id']);
        if (!$role) {
            $v->add('Selected role was not found.');
        } elseif (!$this->isRoleAllowed($pdo, (string) $role['name'])) {
            $v->add('You are not allowed to assign this role.');
        }

        $locationId = (int) $values['location_id'];
        if (!BranchContext::isHub($pdo)) {
            $currentId = BranchContext::locationId($pdo);
            if ($currentId === null || ($locationId !== 0 && $locationId !== $currentId)) {
                $v->add('Users can only be assigned to your own branch.');
            }
        } elseif ($locationId > 0 && !Location::find($pdo, $locationId)) {
            $v->add('Selected branch was not found.');
        }

        if (User::usernameExists($pdo, (string) $values['username'], $id)) {
            $v->add('Username is already in use.');
        }
        if (User::emailExists($pdo, (string) $values['email'], $id)) {
            $v->add('Email is already in use.');
        }

        $errors = $v->errors();
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            if ($isEdit) {
                User::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'users', (string) $id, 'User account updated: ' . $values['username']);
                $before = (int) ($existing['allow_multiple_logins'] ?? 0);
                $after = (int) ($values['allow_multiple_logins'] ?? 0);
                if ($before !== $after) {
                    AuditLog::log(
                        $pdo,
                        Auth::id(),
                        $after === 1 ? 'multilogin.approve' : 'multilogin.revoke',
                        'users',
                        (string) $id,
                        ($after === 1 ? 'Multiple logins approved for ' : 'Multiple logins revoked for ') . $values['username']
                    );
                }
                $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => 'User account updated.']);
            } else {
                $newId = User::create($pdo, $values);
                AuditLog::log($pdo, Auth::id(), 'create', 'users', (string) $newId, 'User account created: ' . $values['username']);
                if ((int) $values['allow_multiple_logins'] === 1) {
                    AuditLog::log($pdo, Auth::id(), 'multilogin.approve', 'users', (string) $newId, 'Multiple logins approved for ' . $values['username']);
                }
                $this->jsonResponse(['ok' => true, 'id' => $newId, 'message' => 'User account created.']);
            }
        } catch (PDOException $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Username or email is already in use.'], 422);
        }
    }

    public function toggleUserStatus(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'users.edit');

        $id = (int) ($params['id'] ?? 0);
        $row = User::find($pdo, $id);
        if (!$row) {
            $this->jsonResponse(['ok' => false, 'message' => 'User not found.'], 404);
        }
        $this->assertUserManageable($pdo, $row);
        if ($id === Auth::id()) {
            $this->jsonResponse(['ok' => false, 'message' => 'You cannot disable your own account.'], 422);
        }
        $body = $this->jsonBody();
        $status = isset($body['status']) ? ((int) $body['status'] === 1 ? 1 : 0) : ((int) $row['status'] === 1 ? 0 : 1);
        User::setStatus($pdo, $id, $status);
        AuditLog::log($pdo, Auth::id(), 'update', 'users', (string) $id, 'User status set to ' . ($status ? 'active' : 'inactive'));
        $this->jsonResponse(['ok' => true, 'status' => $status, 'message' => 'User status updated.']);
    }

    // -------------------------------------------------------------------------
    // 5. ROLES & PERMISSIONS
    // -------------------------------------------------------------------------

    public function roles(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'roles.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Role::all($pdo),
                'can_edit' => Auth::hasPermission($pdo, 'roles.edit'),
            ],
        ]);
    }

    public function saveRole(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'roles.edit');

        $id = (int) ($params['id'] ?? 0);
        $isEdit = $id > 0;
        $existing = null;
        if ($isEdit) {
            $existing = Role::find($pdo, $id);
            if (!$existing) {
                $this->jsonResponse(['ok' => false, 'message' => 'Role not found.'], 404);
            }
        }

        $body = $this->jsonBody();
        $values = [
            'name' => trim((string) ($body['name'] ?? '')),
            'description' => trim((string) ($body['description'] ?? '')),
        ];
        if ($isEdit && $existing !== null && strcasecmp((string) $existing['name'], 'Administrator') === 0) {
            $values['name'] = (string) $existing['name'];
        }

        $v = (new Validator())
            ->required($values, 'name', 'Role name')
            ->regex((string) $values['name'], '/^[A-Za-z][A-Za-z0-9 _-]{2,49}$/', 'Role name', 'Role name must be 3-50 letters, numbers, spaces, hyphens or underscores.');
        if (Role::nameExists($pdo, (string) $values['name'], $id)) {
            $v->add('Role name is already in use.');
        }

        $errors = $v->errors();
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            if ($isEdit) {
                Role::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'roles', (string) $id, 'Role updated: ' . $values['name']);
                $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => 'Role updated.']);
            } else {
                $newId = Role::create($pdo, $values);
                AuditLog::log($pdo, Auth::id(), 'create', 'roles', (string) $newId, 'Role created: ' . $values['name']);
                $this->jsonResponse(['ok' => true, 'id' => $newId, 'message' => 'Role created. Assign permissions next.']);
            }
        } catch (PDOException $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Role name is already in use.'], 422);
        }
    }

    public function rolePermissions(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'roles.view');

        $id = (int) ($params['id'] ?? 0);
        $role = Role::find($pdo, $id);
        if (!$role) {
            $this->jsonResponse(['ok' => false, 'message' => 'Role not found.'], 404);
        }
        $isAdministrator = strcasecmp((string) $role['name'], 'Administrator') === 0;
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'role' => $role,
                'groups' => Permission::grouped($pdo),
                'assigned' => array_map('intval', Role::permissionIds($pdo, $id)),
                'can_edit' => Auth::hasPermission($pdo, 'roles.edit') && !$isAdministrator,
                'is_administrator' => $isAdministrator,
            ],
        ]);
    }

    public function updateRolePermissions(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'roles.edit');

        $id = (int) ($params['id'] ?? 0);
        $role = Role::find($pdo, $id);
        if (!$role) {
            $this->jsonResponse(['ok' => false, 'message' => 'Role not found.'], 404);
        }
        $body = $this->jsonBody();
        $raw = $body['permissions'] ?? [];
        $ids = is_array($raw) ? array_values(array_unique(array_map('intval', $raw))) : [];
        try {
            Role::replacePermissions($pdo, $id, $ids);
            AuditLog::log($pdo, Auth::id(), 'update', 'roles', (string) $id, 'Role permissions updated: ' . $role['name']);
            $this->jsonResponse(['ok' => true, 'message' => 'Role permissions saved.']);
        } catch (RuntimeException $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    // -------------------------------------------------------------------------
    // HELPERS
    // -------------------------------------------------------------------------

    /** @return array<int,array<string,mixed>> */
    private function allowedRoles(\PDO $pdo): array
    {
        $roles = Role::all($pdo);
        if (Auth::role() === 'Administrator' && BranchContext::isHub($pdo)) {
            return $roles;
        }
        return array_values(array_filter($roles, static function (array $role): bool {
            return in_array((string) $role['name'], [
                'Branch Billing', 'Branch Inventory', 'Branch Accountant',
                'Billing Staff', 'Inventory Staff', 'Accountant',
            ], true);
        }));
    }

    private function isRoleAllowed(\PDO $pdo, string $roleName): bool
    {
        foreach ($this->allowedRoles($pdo) as $role) {
            if ((string) $role['name'] === $roleName) {
                return true;
            }
        }
        return false;
    }

    private function canApproveMultiLogin(\PDO $pdo): bool
    {
        $user = Auth::user();
        return $user !== null
            && Auth::hasPermission($pdo, 'users.multilogin.approve')
            && LoginSessionService::isMainOwner($user);
    }

    /** @param array<string,mixed> $row */
    private function assertUserManageable(\PDO $pdo, array $row): void
    {
        if (!BranchContext::isHub($pdo)) {
            $currentId = BranchContext::locationId($pdo);
            if ($currentId === null || (int) ($row['location_id'] ?? 0) !== $currentId) {
                $this->jsonResponse(['ok' => false, 'message' => 'This user belongs to another branch.'], 403);
            }
        }
        if ((string) ($row['role_name'] ?? '') === 'Administrator'
            && !(Auth::role() === 'Administrator' && BranchContext::isHub($pdo))) {
            $this->jsonResponse(['ok' => false, 'message' => 'Administrator accounts are managed at the hub.'], 403);
        }
    }
}
