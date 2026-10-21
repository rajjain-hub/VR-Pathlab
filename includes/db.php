<?php
declare(strict_types=1);
/**
 * VR Pathlabs - XAMPP and Railway database connection.
 * File: includes/db.php
 */



// Railway environment variables with local XAMPP fallbacks.
$dbHost = getenv('MYSQLHOST') ?: getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('MYSQLPORT') ?: getenv('DB_PORT') ?: '3306';
$dbName = getenv('MYSQLDATABASE') ?: getenv('DB_NAME') ?: 'vr_pathlabs';
$dbUser = getenv('MYSQLUSER') ?: getenv('DB_USER') ?: 'root';

$dbPassword = getenv('MYSQLPASSWORD');

if ($dbPassword === false) {
    $dbPassword = getenv('DB_PASSWORD');
}

if ($dbPassword === false) {
    $dbPassword = '';
}

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

} catch (PDOException $exception) {

    error_log(
        'VR Pathlabs database connection failed: ' .
        $exception->getMessage()
    );

    http_response_code(500);

    exit('Database connection is currently unavailable.');
}
