<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Validators\Validator;
use PDOException;

final class EmployeeController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'employees.view');
        $this->view('employees/index', $this->pageData($pdo, 'Employees', 'employees', [
            'rows' => Employee::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'employees.create'),
            'canEdit' => Auth::hasPermission($pdo, 'employees.edit'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'employees.create');
        $this->renderForm($pdo, [
            'employee_code' => Employee::nextCode($pdo),
            'status' => 'active',
            'joining_date' => date('Y-m-d'),
            'salary_monthly' => '0.00',
        ], [], false, User::all($pdo));
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'employees.create');
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, false, User::all($pdo));
            return;
        }
        try {
            $id = Employee::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'employees', (string) $id, 'Employee created: ' . $values['name']);
            flash('Employee saved.');
            $this->redirect('employees');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['The employee code or linked user is already in use.'], false, User::all($pdo));
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'employees.edit');
        $row = Employee::find($pdo, (int) ($params['id'] ?? 0));
        if (!$row) {
            $this->redirect('employees');
        }
        $this->renderForm($pdo, $row, [], true, User::all($pdo), (int) $row['id']);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'employees.edit');
        $id = (int) ($params['id'] ?? 0);
        if (!Employee::find($pdo, $id)) {
            $this->redirect('employees');
        }
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values, $id);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, true, User::all($pdo), $id);
            return;
        }
        try {
            Employee::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'employees', (string) $id, 'Employee updated: ' . $values['name']);
            flash('Employee updated.');
            $this->redirect('employees');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['The employee code or linked user is already in use.'], true, User::all($pdo), $id);
        }
    }

    public function toggleStatus(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'employees.edit');
        $id = (int) ($params['id'] ?? 0);
        $row = Employee::find($pdo, $id);
        if (!$row) {
            $this->redirect('employees');
        }
        $status = (string) $request->input('status', ($row['status'] ?? 'active') === 'active' ? 'inactive' : 'active');
        if (!in_array($status, ['active', 'inactive'], true)) {
            flash('Invalid employee status.', 'error');
            $this->redirect('employees');
        }
        Employee::setStatus($pdo, $id, $status);
        AuditLog::log($pdo, Auth::id(), 'update', 'employees', (string) $id, 'Employee status set to ' . $status);
        flash('Employee status updated.');
        $this->redirect('employees');
    }

    /** @return array<string,mixed> */
    private function values(Request $request): array
    {
        return [
            'employee_code' => strtoupper(trim((string) $request->input('employee_code', ''))),
            'user_id' => (int) $request->input('user_id', 0),
            'name' => trim((string) $request->input('name', '')),
            'phone' => trim((string) $request->input('phone', '')),
            'email' => trim((string) $request->input('email', '')),
            'address' => trim((string) $request->input('address', '')),
            'designation' => trim((string) $request->input('designation', '')),
            'department' => trim((string) $request->input('department', '')),
            'joining_date' => trim((string) $request->input('joining_date', '')),
            'salary_monthly' => (float) $request->input('salary_monthly', 0),
            'status' => (string) $request->input('status', 'active'),
        ];
    }

    /** @param array<string,mixed> $values */
    private function validate(\PDO $pdo, array $values, int $excludeId = 0): array
    {
        $v = (new Validator())
            ->required($values, 'employee_code', 'Employee code')
            ->required($values, 'name', 'Employee name')
            ->email((string) $values['email'], 'Email')
            ->regex((string) $values['phone'], '/^[0-9+\-\s]{7,20}$/', 'Phone', 'Phone number is invalid.')
            ->regex((string) $values['employee_code'], '/^[A-Za-z0-9-]{2,50}$/', 'Employee code', 'Employee code may contain only letters, numbers and hyphens.')
            ->inArray((string) $values['status'], ['active', 'inactive'], 'Status');
        $v->numeric((string) $values['salary_monthly'], 'Monthly salary', 0);
        $v->date((string) $values['joining_date'], 'Joining date', false);

        if (Employee::codeExists($pdo, (string) $values['employee_code'], $excludeId)) {
            $v->add('Employee code is already in use.');
        }
        if (!empty($values['user_id']) && Employee::userExists($pdo, (int) $values['user_id'], $excludeId)) {
            $v->add('That user account is already linked to another employee.');
        }
        return $v->errors();
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,string> $errors
     * @param array<int,array<string,mixed>> $users
     */
    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit, array $users, int $id = 0): void
    {
        $this->view('employees/form', $this->pageData($pdo, $isEdit ? 'Edit Employee' : 'New Employee', 'employees', [
            'row' => $row,
            'users' => $users,
            'errors' => $errors,
            'isEdit' => $isEdit,
            'formAction' => $isEdit ? 'employees/' . $id . '/edit' : 'employees',
        ]));
    }
}
