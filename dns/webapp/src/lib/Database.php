<?php

class Database
{
    private static ?mysqli $conn = null;

    public static function get(): mysqli
    {
        if (self::$conn === null) {
            $cfg = require __DIR__ . '/../config.php';
            $conn = mysqli_connect($cfg['db_host'], $cfg['db_user'], $cfg['db_pass'], $cfg['db_name']);
            if (!$conn) {
                throw new RuntimeException('DB connection failed: ' . mysqli_connect_error());
            }
            mysqli_set_charset($conn, 'utf8mb4');
            self::$conn = $conn;
        }
        return self::$conn;
    }
}
