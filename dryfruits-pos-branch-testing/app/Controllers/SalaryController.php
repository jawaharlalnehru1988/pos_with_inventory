<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Salary;
use App\Validators\Validator;
use PDOException;

final class SalaryController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'salary.view');
        $filters = $this->filters($request);
        $this->view('salaries/index', $this->pageData($pdo, 'Salary', 'salary', [
            'rows' => Salary::all($pdo, $filters),
            'employees' => Employee::active($pdo),
            'filters' => $filters,
            'canCreate' => Auth::hasPermission($pdo, 'salary.create'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'salary.create');
        $row = [
            'employee_id' => (int) $request->input('employee_id', 0),
            'month_label' => date('Y-m'),
            'basic' => '0.00',
            'allowance' => '0.00',
            'deduction' => '0.00',
            'status' => 'pending',
            'payment_date' => date('Y-m-d'),
            'payment_method' => 'Cash',
        ];
        if ($row['employee_id'] > 0) {
            $employee = Employee::find($pdo, $row['employee_id']);
            if ($employee) {
                $row['basic'] = $employee['salary_monthly'];
            }
        }
        $this->renderForm($pdo, $row, [], false, Employee::active($pdo));
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'salary.create');
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, false, Employee::active($pdo));
            return;
        }
        try {
            $id = Salary::create($pdo, $values, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'create', 'salaries', (string) $id, 'Salary record created for employee #' . $values['employee_id']);
            flash('Salary record saved.');
            $this->redirect('salary');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['A salary record for this employee and month already exists.'], false, Employee::active($pdo));
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'salary.create');
        $row = Salary::find($pdo, (int) ($params['id'] ?? 0));
        if (!$row) {
            $this->redirect('salary');
        }
        $this->renderForm($pdo, $row, [], true, Employee::active($pdo), (int) $row['id']);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'salary.create');
        $id = (int) ($params['id'] ?? 0);
        if (!Salary::find($pdo, $id)) {
            $this->redirect('salary');
        }
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values, $id);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, true, Employee::active($pdo), $id);
            return;
        }
        try {
            Salary::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'salaries', (string) $id, 'Salary record updated for employee #' . $values['employee_id']);
            flash('Salary record updated.');
            $this->redirect('salary');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['A salary record for this employee and month already exists.'], true, Employee::active($pdo), $id);
        }
    }

    public function markPaid(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'salary.create');
        $id = (int) ($params['id'] ?? 0);
        if (!Salary::find($pdo, $id)) {
            $this->redirect('salary');
        }
        $paymentDate = trim((string) $request->input('payment_date', date('Y-m-d')));
        $method = trim((string) $request->input('payment_method', 'Cash'));
        $v = (new Validator())->date($paymentDate, 'Payment date')->required(['method' => $method], 'method', 'Payment method');
        if ($v->errors() !== []) {
            flash($v->first(), 'error');
            $this->redirect('salary');
        }
        Salary::markPaid($pdo, $id, $paymentDate, $method);
        AuditLog::log($pdo, Auth::id(), 'update', 'salaries', (string) $id, 'Salary marked as paid');
        flash('Salary marked as paid.');
        $this->redirect('salary');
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
        $month = substr(trim((string) $request->input('month_year', date('Y-m'))), 0, 7);
        return [
            'employee_id' => (int) $request->input('employee_id', 0),
            'month_year' => $month . '-01',
            'month_label' => $month,
            'basic' => (float) $request->input('basic', 0),
            'allowance' => (float) $request->input('allowance', 0),
            'deduction' => (float) $request->input('deduction', 0),
            'payment_date' => trim((string) $request->input('payment_date', '')),
            'payment_method' => trim((string) $request->input('payment_method', '')),
            'status' => (string) $request->input('status', 'pending'),
        ];
    }

    /** @param array<string,mixed> $values */
    private function validate(\PDO $pdo, array $values, int $excludeId = 0): array
    {
        $v = (new Validator())
            ->required($values, 'employee_id', 'Employee')
            ->inArray((string) $values['status'], ['pending', 'paid'], 'Status')
            ->regex((string) ($values['month_label'] ?? ''), '/^\d{4}-(0[1-9]|1[0-2])$/', 'Salary month', 'Salary month must be in YYYY-MM format.');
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
        if (Salary::exists($pdo, (int) $values['employee_id'], (string) $values['month_year'], $excludeId)) {
            $v->add('A salary record for this employee and month already exists.');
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
        if (!isset($row['month_label']) && !empty($row['month_year'])) {
            $row['month_label'] = substr((string) $row['month_year'], 0, 7);
        }
        $this->view('salaries/form', $this->pageData($pdo, $isEdit ? 'Edit Salary' : 'New Salary Record', 'salary', [
            'row' => $row,
            'employees' => $employees,
            'errors' => $errors,
            'isEdit' => $isEdit,
            'formAction' => $isEdit ? 'salary/' . $id . '/edit' : 'salary',
        ]));
    }
}
