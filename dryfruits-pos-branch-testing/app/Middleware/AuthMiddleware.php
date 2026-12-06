<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;

final class AuthMiddleware
{
    public static function requireLogin(): void
    {
        if (!Auth::check()) {
            flash('Please log in to continue.', 'warning');
            redirect('login');
        }
    }
}
