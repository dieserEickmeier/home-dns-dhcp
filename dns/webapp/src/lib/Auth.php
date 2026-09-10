<?php

class Auth
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public static function isLoggedIn(): bool
    {
        self::start();
        return !empty($_SESSION['user']);
    }

    public static function requireLogin(): void
    {
        self::start();
        if (!self::isLoggedIn()) {
            header('Location: /login.php');
            exit;
        }
    }

    public static function requireLoginApi(): void
    {
        self::start();
        if (!self::isLoggedIn()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'not authenticated']);
            exit;
        }
    }

    public static function attempt(string $user, string $pass): bool
    {
        $cfg = require __DIR__ . '/../config.php';
        if (hash_equals($cfg['admin_user'], $user) && hash_equals($cfg['admin_password'], $pass)) {
            self::start();
            $_SESSION['user'] = $user;
            return true;
        }
        return false;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        session_destroy();
    }
}
