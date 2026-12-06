<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Services\LoginSessionService;
use App\Validators\Validator;
use PDOException;

final class UserController extends Controller
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'users.view');
        $this->view('users/index', $this->pageData($pdo, 'User Management', 'users', [
            'rows' => User::all($pdo, BranchContext::isHub($pdo) ? null : BranchContext::locationId($pdo)),
            'locations' => Location::all($pdo),
            'canCreate' => Auth::hasPermission($pdo, 'users.create'),
            'canEdit' => Auth::hasPermission($pdo, 'users.edit'),
            'canApproveMultiLogin' => $this->canApproveMultiLogin($pdo),
            'activeCounts' => LoginSessionService::activeCounts($pdo),
        ]));
    }

    public function create(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'users.create');
        $values = ['status' => 1, 'location_id' => BranchContext::locationId($pdo)];
        $this->renderForm($pdo, $values, [], false, $this->allowedRoles($pdo), Location::all($pdo), 0, $this->canApproveMultiLogin($pdo));
    }

    public function store(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'users.create');
        $values = $this->values($request, true);
        $values['allow_multiple_logins'] = $this->multiLoginValue($request, $pdo, null);
        $errors = $this->validate($pdo, $values);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, false, $this->allowedRoles($pdo), Location::all($pdo), 0, $this->canApproveMultiLogin($pdo));
            return;
        }
        try {
            $id = User::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'users', (string) $id, 'User account created: ' . $values['username']);
            if ((int) $values['allow_multiple_logins'] === 1) {
                AuditLog::log($pdo, Auth::id(), 'multilogin.approve', 'users', (string) $id, 'Multiple logins approved for ' . $values['username']);
            }
            flash('User account created.');
            $this->redirect('users');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['Username or email is already in use.'], false, $this->allowedRoles($pdo), Location::all($pdo), 0, $this->canApproveMultiLogin($pdo));
        }
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'users.edit');
        $row = User::find($pdo, (int) ($params['id'] ?? 0));
        if (!$row) {
            $this->redirect('users');
        }
        $this->assertManageable($pdo, $row);
        $this->renderForm($pdo, $row, [], true, $this->allowedRoles($pdo), Location::all($pdo), (int) $row['id'], $this->canApproveMultiLogin($pdo));
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'users.edit');
        $id = (int) ($params['id'] ?? 0);
        $existing = User::find($pdo, $id);
        if (!$existing) {
            $this->redirect('users');
        }
        $this->assertManageable($pdo, $existing);
        $values = $this->values($request, false);
        if ($id === Auth::id()) {
            $values['role_id'] = (int) $existing['role_id'];
            $values['status'] = 1;
            $values['location_id'] = $existing['location_id'] !== null ? (int) $existing['location_id'] : 0;
            $values['allow_multiple_logins'] = (int) ($existing['allow_multiple_logins'] ?? 0);
        }
        $values['allow_multiple_logins'] = $this->multiLoginValue($request, $pdo, $existing);
        if ($id === Auth::id()) {
            $values['allow_multiple_logins'] = (int) ($existing['allow_multiple_logins'] ?? 0);
        }
        $errors = $this->validate($pdo, $values, $id);
        if ($errors !== []) {
            $this->renderForm($pdo, $values, $errors, true, $this->allowedRoles($pdo), Location::all($pdo), $id, $this->canApproveMultiLogin($pdo));
            return;
        }
        try {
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
            flash('User account updated.');
            $this->redirect('users');
        } catch (PDOException $e) {
            $this->renderForm($pdo, $values, ['Username or email is already in use.'], true, $this->allowedRoles($pdo), Location::all($pdo), $id, $this->canApproveMultiLogin($pdo));
        }
    }

    public function toggleStatus(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'users.edit');
        $id = (int) ($params['id'] ?? 0);
        $row = User::find($pdo, $id);
        if (!$row) {
            $this->redirect('users');
        }
        $this->assertManageable($pdo, $row);
        if ($id === Auth::id()) {
            flash('You cannot disable your own account.', 'error');
            $this->redirect('users');
        }
        $status = (int) $request->input('status', (int) $row['status'] === 1 ? 0 : 1);
        User::setStatus($pdo, $id, $status);
        AuditLog::log($pdo, Auth::id(), 'update', 'users', (string) $id, 'User status set to ' . ($status ? 'active' : 'inactive'));
        flash('User status updated.');
        $this->redirect('users');
    }

    /** @return array<string,mixed> */
    private function values(Request $request, bool $requirePassword): array
    {
        return [
            'name' => trim((string) $request->input('name', '')),
            'username' => trim((string) $request->input('username', '')),
            'email' => trim((string) $request->input('email', '')),
            'phone' => trim((string) $request->input('phone', '')),
            'password' => (string) $request->input('password', ''),
            'role_id' => (int) $request->input('role_id', 0),
            'location_id' => (int) $request->input('location_id', 0),
            'status' => (int) $request->input('status', 1) === 1 ? 1 : 0,
            '_require_password' => $requirePassword,
        ];
    }

    /** @param array<string,mixed> $values */
    private function validate(\PDO $pdo, array $values, int $excludeId = 0): array
    {
        $v = (new Validator())
            ->required($values, 'name', 'Name')
            ->required($values, 'username', 'Username')
            ->required($values, 'role_id', 'Role')
            ->email((string) $values['email'], 'Email')
            ->regex((string) $values['username'], '/^[A-Za-z0-9_.-]{3,50}$/', 'Username', 'Username must be 3-50 letters, numbers, dots, hyphens or underscores.')
            ->regex((string) $values['phone'], '/^[0-9+\-\s]{7,20}$/', 'Phone', 'Phone number is invalid.');

        if (!empty($values['_require_password']) || (string) $values['password'] !== '') {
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

        $locationId = (int) ($values['location_id'] ?? 0);
        if (!BranchContext::isHub($pdo)) {
            $currentId = BranchContext::locationId($pdo);
            if ($currentId === null || ($locationId !== 0 && $locationId !== $currentId)) {
                $v->add('Users can only be assigned to your own branch.');
            }
        } elseif ($locationId > 0 && !Location::find($pdo, $locationId)) {
            $v->add('Selected branch was not found.');
        }

        if (User::usernameExists($pdo, (string) $values['username'], $excludeId)) {
            $v->add('Username is already in use.');
        }
        if (User::emailExists($pdo, (string) $values['email'], $excludeId)) {
            $v->add('Email is already in use.');
        }
        return $v->errors();
    }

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

    /** @param array<string,mixed>|null $existing */
    private function multiLoginValue(Request $request, \PDO $pdo, ?array $existing): int
    {
        if (!$this->canApproveMultiLogin($pdo)) {
            return (int) ($existing['allow_multiple_logins'] ?? 0);
        }
        if ($existing !== null && (int) ($existing['id'] ?? 0) === Auth::id()) {
            return (int) ($existing['allow_multiple_logins'] ?? 0);
        }
        return (int) $request->input('allow_multiple_logins', 0) === 1 ? 1 : 0;
    }

    /** @param array<string,mixed> $row */
    private function assertManageable(\PDO $pdo, array $row): void
    {
        if (!BranchContext::isHub($pdo)) {
            $currentId = BranchContext::locationId($pdo);
            if ($currentId === null || (int) ($row['location_id'] ?? 0) !== $currentId) {
                http_response_code(403);
                echo '403 Forbidden - this user belongs to another branch.';
                exit;
            }
        }
        if ((string) ($row['role_name'] ?? '') === 'Administrator'
            && !(Auth::role() === 'Administrator' && BranchContext::isHub($pdo))) {
            http_response_code(403);
            echo '403 Forbidden - administrator accounts are managed at the hub.';
            exit;
        }
    }

    /**
     * @param array<string,mixed> $row
     * @param array<int,string> $errors
     * @param array<int,array<string,mixed>> $roles
     * @param array<int,array<string,mixed>> $locations
     */
    private function renderForm(\PDO $pdo, array $row, array $errors, bool $isEdit, array $roles, array $locations, int $id = 0, bool $canApproveMultiLogin = false): void
    {
        $this->view('users/form', $this->pageData($pdo, $isEdit ? 'Edit User' : 'New User', 'users', [
            'row' => $row,
            'roles' => $roles,
            'locations' => $locations,
            'canChooseLocation' => BranchContext::isHub($pdo),
            'canApproveMultiLogin' => $canApproveMultiLogin,
            'errors' => $errors,
            'isEdit' => $isEdit,
            'formAction' => $isEdit ? 'users/' . $id . '/edit' : 'users',
        ]));
    }
}
