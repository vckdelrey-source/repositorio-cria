<?php
declare(strict_types=1);

function getDB(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: 'SEU_HOST_MYSQL';
    $db   = getenv('DB_NAME') ?: 'SEU_BANCO_MYSQL';
    $user = getenv('DB_USER') ?: 'SEU_USUARIO_MYSQL';
    $pass = getenv('DB_PASS') ?: 'SUA_SENHA_MYSQL';

    $dsn = "mysql:host={$host};dbname={$db};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}
