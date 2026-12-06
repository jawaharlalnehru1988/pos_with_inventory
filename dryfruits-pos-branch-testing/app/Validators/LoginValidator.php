<?php
declare(strict_types=1);

namespace App\Validators;

final class LoginValidator
{
    /** @return array{0:array,1:string} */
    public static function validate(array $post): array
    {
        $data = [
            'username' => strtolower(trim((string) ($post['username'] ?? ''))),
            'password' => (string) ($post['password'] ?? ''),
        ];
        $error = '';
        if ($data['username'] === '' || $data['password'] === '') {
            $error = 'Enter both username and password.';
        } elseif (!preg_match('/^[a-z0-9._-]{3,50}$/', $data['username'])) {
            $error = 'Username contains invalid characters.';
        }
        return [$data, $error];
    }
}
