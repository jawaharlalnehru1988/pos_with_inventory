<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Middleware\AuthMiddleware;
use App\Models\AuditLog;
use App\Services\Captcha;
use App\Services\PasswordResetService;
use App\Validators\LoginValidator;

final class AuthController extends Controller
{
    public function loginForm(Request $request): void
    {
        if (!Database::isInstalled()) {
            $this->redirect('install.php');
        }
        if (Auth::check()) {
            $this->redirect('dashboard');
        }
        $this->view('auth/login', [
            'pageTitle' => 'Login',
            'error' => '',
        ], 'auth');
    }

    public function login(Request $request): void
    {
        csrf_check();
        [$data, $error] = LoginValidator::validate($_POST);

        if ($error === '') {
            $pdo = Database::connect();
            [$ok, $message] = Auth::attempt($pdo, $data['username'], $data['password']);
            if ($ok) {
                flash($message);
                $this->redirect('dashboard');
            }
            $error = $message;
        }

        keep_old(['username' => $data['username']]);
        $this->view('auth/login', [
            'pageTitle' => 'Login',
            'error' => $error,
        ], 'auth');
    }

    public function forgotForm(Request $request): void
    {
        if (!Database::isInstalled()) {
            $this->redirect('install.php');
        }
        if (Auth::check()) {
            $this->redirect('dashboard');
        }
        $this->renderForgot('', old('email'));
    }

    public function forgot(Request $request): void
    {
        csrf_check();
        $email = strtolower(trim((string) $request->input('email', '')));
        $error = '';

        if ($email === '') {
            $error = 'Enter your registered email address.';
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $error = 'Enter a valid email address.';
        } elseif (!(new Captcha())->verify((string) $request->input('captcha', ''))) {
            $error = 'Incorrect or expired security code. Try again.';
        }

        if ($error === '') {
            $service = new PasswordResetService(Database::connect());
            $result = $service->request(
                $email,
                (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
                (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
            );
            flash($result['message']);
            $this->redirect('login');
        }

        keep_old(['email' => $email]);
        $this->renderForgot($error, $email);
    }

    public function resetForm(Request $request): void
    {
        if (!Database::isInstalled()) {
            $this->redirect('install.php');
        }
        if (Auth::check()) {
            $this->redirect('dashboard');
        }
        $this->renderReset((string) $request->input('token', ''), '');
    }

    public function reset(Request $request): void
    {
        csrf_check();
        $token = (string) $request->input('token', '');
        $error = '';

        if (!(new Captcha())->verify((string) $request->input('captcha', ''))) {
            $error = 'Incorrect or expired security code. Try again.';
        } else {
            $service = new PasswordResetService(Database::connect());
            $result = $service->reset(
                $token,
                (string) $request->input('password', ''),
                (string) $request->input('password_confirmation', '')
            );
            if ($result['ok']) {
                flash($result['message']);
                $this->redirect('login');
            }
            $error = $result['message'];
        }

        $this->renderReset($token, $error);
    }

    public function changePasswordForm(Request $request): void
    {
        AuthMiddleware::requireLogin();
        $pdo = $this->db();
        $this->view('account/change_password', $this->pageData($pdo, 'Change Password', 'change-password', [
            'errors' => [],
        ]));
    }

    public function changePassword(Request $request): void
    {
        AuthMiddleware::requireLogin();
        csrf_check();

        $pdo = $this->db();
        $userId = (int) Auth::id();
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirmation = (string) ($_POST['new_password_confirmation'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $currentHash = (string) $stmt->fetchColumn();
        $currentOk = $currentHash !== '' && password_verify($current, $currentHash);

        $errors = [];
        if (!$currentOk) {
            $errors[] = 'Current password is incorrect.';
        }
        if (mb_strlen($new) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        }
        if ($new !== $confirmation) {
            $errors[] = 'New password and confirmation do not match.';
        }
        if ($currentOk && password_verify($new, $currentHash)) {
            $errors[] = 'New password must be different from your current password.';
        }

        if ($errors !== []) {
            if (!$currentOk) {
                AuditLog::log($pdo, $userId, 'password_change_failed', 'auth', (string) $userId, 'Current password check failed');
            }
            $this->view('account/change_password', $this->pageData($pdo, 'Change Password', 'change-password', [
                'errors' => $errors,
            ]));
            return;
        }

        $update = $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?');
        $update->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
        AuditLog::log($pdo, $userId, 'password_changed', 'auth', (string) $userId, 'Password changed by account owner');
        flash('Your password has been changed.');
        $this->redirect('account/change-password');
    }

    public function logout(Request $request): void
    {
        csrf_check();
        Auth::logout(Database::connect());
        flash('You have been logged out.');
        $this->redirect('login');
    }

    private function renderForgot(string $error, string $email): void
    {
        $this->view('auth/forgot_password', [
            'pageTitle' => 'Forgot password',
            'error' => $error,
            'email' => $email,
            'captcha' => (new Captcha())->challenge(),
        ], 'auth');
    }

    private function renderReset(string $token, string $error): void
    {
        $this->view('auth/reset_password', [
            'pageTitle' => 'Reset password',
            'error' => $error,
            'token' => $token,
            'captcha' => (new Captcha())->challenge(),
        ], 'auth');
    }
}
