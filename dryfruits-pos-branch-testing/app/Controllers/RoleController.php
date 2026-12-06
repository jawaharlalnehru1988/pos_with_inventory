<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Validators\Validator;
use PDOException;
use RuntimeException;

final class RoleController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'roles.view');
        $this->view('roles/index', $this->pageData($pdo, 'Roles and Permissions', 'roles', [
            'rows' => Role::all($pdo),
            'canEdit' => Auth::hasPermission($pdo, 'roles.edit'),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'roles.edit');
        $this->renderForm($pdo, [], [], false);
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'roles.edit');
        $values = $this->values($request);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, false);
            return;
        }
        try {
            $id = Role::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'roles', (string) $id, 'Role created: ' . $values['name']);
            flash('Role created. Assign permissions next.');
            $this->redirect('roles/' . $id . '/permissions');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['Role name is already in use.'], false);
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'roles.edit');
        $row = Role::find($pdo, (int) ($params['id'] ?? 0));
        if (!$row) {
            $this->redirect('roles');
        }
        $this->renderForm($pdo, $row, [], true, (int) $row['id']);
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'roles.edit');
        $id = (int) ($params['id'] ?? 0);
        $existing = Role::find($pdo, $id);
        if (!$existing) {
            $this->redirect('roles');
        }
        $values = $this->values($request);
        if (strcasecmp((string) $existing['name'], 'Administrator') === 0) {
            $values['name'] = (string) $existing['name'];
        }
        $errors = $this->validate($pdo, $values, $id);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, true, $id);
            return;
        }
        try {
            Role::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'roles', (string) $id, 'Role updated: ' . $values['name']);
            flash('Role updated.');
            $this->redirect('roles');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['Role name is already in use.'], true, $id);
        }
    }

    public function permissions(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'roles.view');
        $id = (int) ($params['id'] ?? 0);
        $role = Role::find($pdo, $id);
        if (!$role) {
            $this->redirect('roles');
        }
        $isAdministrator = strcasecmp((string) $role['name'], 'Administrator') === 0;
        $this->view('roles/permissions', $this->pageData($pdo, 'Permissions - ' . $role['name'], 'roles', [
            'role' => $role,
            'groups' => Permission::grouped($pdo),
            'assigned' => Role::permissionIds($pdo, $id),
            'canEdit' => Auth::hasPermission($pdo, 'roles.edit') && !$isAdministrator,
            'isAdministrator' => $isAdministrator,
        ]));
    }

    public function updatePermissions(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'roles.edit');
        $id = (int) ($params['id'] ?? 0);
        $role = Role::find($pdo, $id);
        if (!$role) {
            $this->redirect('roles');
        }
        $raw = $request->input('permissions', []);
        $ids = is_array($raw) ? array_map('intval', $raw) : [];
        try {
            Role::replacePermissions($pdo, $id, $ids);
            AuditLog::log($pdo, Auth::id(), 'update', 'roles', (string) $id, 'Role permissions updated: ' . $role['name']);
            flash('Role permissions saved.');
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
        }
        $this->redirect('roles/' . $id . '/permissions');
    }

    /** @return array<string,mixed> */
    private function values(Request $request): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'description' => trim((string) $request->input('description', '')),
        ];
    }

    /** @param array<string,mixed> $values */
    private function validate(\PDO $pdo, array $values, int $excludeId = 0): array
    {
        $v = (new Validator())
            ->required($values, 'name', 'Role name')
            ->regex((string) $values['name'], '/^[A-Za-z][A-Za-z0-9 _-]{2,49}$/', 'Role name', 'Role name must be 3-50 letters, numbers, spaces, hyphens or underscores.');
        if (Role::nameExists($pdo, (string) $values['name'], $excludeId)) {
            $v->add('Role name is already in use.');
        }
        return $v->errors();
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,string> $errors
     */
    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit, int $id = 0): void
    {
        $this->view('roles/form', $this->pageData($pdo, $isEdit ? 'Edit Role' : 'New Role', 'roles', [
            'row' => $row,
            'errors' => $errors,
            'isEdit' => $isEdit,
            'formAction' => $isEdit ? 'roles/' . $id . '/edit' : 'roles',
        ]));
    }
}
