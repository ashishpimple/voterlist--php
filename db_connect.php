<?php
// Pure DB connection file. Do NOT include this file from itself.
// Uses environment variables if available, falls back to defaults

// Load environment variables from .env file if it exists
if (file_exists(__DIR__ . '/.env')) {
    $env_lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($env_lines as $line) {
        if (strpos(trim($line), '#') === 0) continue; // Skip comments
        if (strpos($line, '=') === false) continue;
        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (!empty($key)) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

// Get database credentials from environment variables or use defaults
$servername = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? 'localhost');
$username   = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? 'root');
$password   = getenv('DB_PASSWORD') ?: ($_ENV['DB_PASSWORD'] ?? '1234');
$dbname     = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? 'voter_new');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli($servername, $username, $password, $dbname);
$conn->set_charset('utf8mb4');
?>
