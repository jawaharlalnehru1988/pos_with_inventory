<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Small self-contained image-style CAPTCHA. It needs no external service and
 * no PHP image extension: the challenge is drawn as inline SVG and the answer
 * is kept only in the server-side session.
 */
final class Captcha
{
    public const SESSION_KEY = 'forgot_password_captcha';
    private const TTL = 600;
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const LENGTH = 6;

    /** @return array{svg:string,seconds:int} */
    public function challenge(): array
    {
        ensure_session();

        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        $_SESSION[self::SESSION_KEY] = [
            'code' => $code,
            'expires_at' => time() + self::TTL,
        ];

        return [
            'svg' => $this->svg($code),
            'seconds' => self::TTL,
        ];
    }

    public function verify(string $answer): bool
    {
        ensure_session();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        if (!is_array($entry) || !isset($entry['code'], $entry['expires_at'])) {
            return false;
        }
        if (time() > (int) $entry['expires_at']) {
            return false;
        }

        return hash_equals((string) $entry['code'], strtoupper(trim($answer)));
    }

    private function svg(string $code): string
    {
        $colors = ['#0f172a', '#1d4ed8', '#7c2d12', '#047857', '#6d28d9'];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="190" height="52" viewBox="0 0 190 52" role="img" aria-label="Security code">';
        $svg .= '<rect x="0" y="0" width="190" height="52" rx="6" fill="#f8fafc" stroke="#cbd5e1"/>';

        for ($i = 0; $i < 7; $i++) {
            $x1 = random_int(0, 190);
            $y1 = random_int(0, 52);
            $x2 = random_int(0, 190);
            $y2 = random_int(0, 52);
            $svg .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2
                . '" stroke="#cbd5e1" stroke-width="1"/>';
        }

        $length = strlen($code);
        for ($i = 0; $i < $length; $i++) {
            $x = 18 + ($i * 28);
            $y = random_int(32, 38);
            $rotation = random_int(-16, 16);
            $color = $colors[random_int(0, count($colors) - 1)];
            $svg .= '<text x="' . $x . '" y="' . $y . '" fill="' . $color
                . '" font-family="DejaVu Sans, Arial, sans-serif" font-size="26" font-weight="700"'
                . ' transform="rotate(' . $rotation . ' ' . $x . ' ' . $y . ')">'
                . htmlspecialchars($code[$i], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</text>';
        }

        for ($i = 0; $i < 24; $i++) {
            $svg .= '<circle cx="' . random_int(2, 188) . '" cy="' . random_int(2, 50)
                . '" r="' . random_int(1, 2) . '" fill="#94a3b8" opacity="0.6"/>';
        }

        return $svg . '</svg>';
    }
}
