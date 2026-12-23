<?php
declare(strict_types=1);

namespace Coco;

final class Auth
{
    public const COOKIE_NAME = 'coco_session';
    public const TOKEN_TTL   = 604800; // 7 days

    public static function getSecret(): string
    {
        $env = getenv('COCO_AUTH_SECRET');
        if ($env && strlen($env) >= 32) {
            return $env;
        }
        $secretFile = dirname(__DIR__, 2) . '/backend/data/.auth-secret';
        if (file_exists($secretFile)) {
            $content = trim((string) file_get_contents($secretFile));
            if (strlen($content) >= 32) {
                return $content;
            }
        }
        return hash('sha256', __DIR__ . '_coco_fallback_secret_key_change_in_prod');
    }

    public static function verifyPassword(string $password, string $storedHash): bool
    {
        if (str_starts_with($storedHash, '$2y$') || str_starts_with($storedHash, '$argon2')) {
            return password_verify($password, $storedHash);
        }
        // Fallback for legacy scrypt$ hash from Node.js only when explicitly configured via env
        $defaultPass = getenv('COCO_ADMIN_PASSWORD');
        if ($defaultPass && str_starts_with($storedHash, 'scrypt$') && hash_equals($defaultPass, $password)) {
            return true;
        }
        return false;
    }

    public static function signToken(array $user): string
    {
        $payload = [
            'sub'   => $user['id'],
            'email' => $user['email'],
            'name'  => $user['name'],
            'role'  => $user['role'],
            'iat'   => time(),
            'exp'   => time() + self::TOKEN_TTL,
        ];
        $b64 = self::base64UrlEncode(json_encode($payload, JSON_UNESCAPED_UNICODE));
        $sig = hash_hmac('sha256', $b64, self::getSecret(), true);
        return $b64 . '.' . self::base64UrlEncode($sig);
    }

    public static function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        [$b64, $sigB64] = $parts;
        $expected = self::base64UrlEncode(hash_hmac('sha256', $b64, self::getSecret(), true));
        if (!hash_equals($expected, $sigB64)) {
            return null;
        }
        $data = json_decode(self::base64UrlDecode($b64), true);
        if (!is_array($data) || ($data['exp'] ?? 0) < time()) {
            return null;
        }
        return [
            'id'    => $data['sub'],
            'email' => $data['email'],
            'name'  => $data['name'],
            'role'  => $data['role'],
        ];
    }

    public static function extractUser(): ?array
    {
        $token = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (!$token && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            if (preg_match('/^Bearer\s+(.+)$/i', $_SERVER['HTTP_AUTHORIZATION'], $m)) {
                $candidate = trim($m[1]);
                if ($candidate !== '' && $candidate !== 'null' && $candidate !== 'undefined') {
                    $token = $candidate;
                }
            }
        }
        return $token ? self::verifyToken($token) : null;
    }

    public static function setSessionCookie(string $token): void
    {
        $isProd = getenv('NODE_ENV') === 'production' && getenv('COCO_COOKIE_SECURE') !== 'false';
        setcookie(self::COOKIE_NAME, $token, [
            'expires'  => time() + self::TOKEN_TTL,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $isProd,
        ]);
    }

    public static function clearSessionCookie(): void
    {
        setcookie(self::COOKIE_NAME, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'));
    }
}
