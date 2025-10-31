<?php
// MongoDB connection file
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

// Check if MongoDB extension is installed
if (!extension_loaded('mongodb')) {
    die(json_encode([
        'status' => 'error',
        'message' => 'MongoDB PHP extension is not installed'
    ], JSON_UNESCAPED_UNICODE));
}

// Get MongoDB credentials from environment variables
// Priority: MONGO_CONNECTION_STRING > individual components

$mongo_connection_string = getenv('MONGO_CONNECTION_STRING') ?: ($_ENV['MONGO_CONNECTION_STRING'] ?? '');

// If connection string provided, use it directly
if (!empty($mongo_connection_string)) {
    // Replace <db_password> placeholder if present
    $mongo_db_password = getenv('MONGO_PASSWORD') ?: ($_ENV['MONGO_PASSWORD'] ?? '');
    if (!empty($mongo_db_password)) {
        $mongo_connection_string = str_replace('<db_password>', $mongo_db_password, $mongo_connection_string);
    }
    
    $uri = $mongo_connection_string;
    
    // Extract database name - use from env or try to extract from connection string
    $mongo_db = getenv('MONGO_DB') ?: ($_ENV['MONGO_DB'] ?? 'voter_db');
    
    // Try to extract db name from connection string (format: ...@cluster/dbname?...)
    // Pattern: after @cluster.net/ there might be dbname before ?
    if (preg_match('/@[^\/]+\/([^?\/]+)/', $mongo_connection_string, $matches)) {
        $extracted_db = trim($matches[1]);
        // Only use if it's not empty and doesn't look like a query parameter
        if (!empty($extracted_db) && $extracted_db !== '') {
            $mongo_db = $extracted_db;
        }
    }
} else {
    // Build connection string from individual components (for local MongoDB)
    $mongo_host = getenv('MONGO_HOST') ?: ($_ENV['MONGO_HOST'] ?? 'localhost');
    $mongo_port = getenv('MONGO_PORT') ?: ($_ENV['MONGO_PORT'] ?? '27017');
    $mongo_db = getenv('MONGO_DB') ?: ($_ENV['MONGO_DB'] ?? 'voter_db');
    $mongo_user = getenv('MONGO_USER') ?: ($_ENV['MONGO_USER'] ?? '');
    $mongo_password = getenv('MONGO_PASSWORD') ?: ($_ENV['MONGO_PASSWORD'] ?? '');
    
    // Build MongoDB connection URI
    $uri = "mongodb://";
    
    // Add authentication if username/password provided
    if (!empty($mongo_user) && !empty($mongo_password)) {
        $uri .= urlencode($mongo_user) . ':' . urlencode($mongo_password) . '@';
    }
    
    $uri .= $mongo_host . ':' . $mongo_port . '/' . $mongo_db;
}

try {
    // Create MongoDB client
    $mongoClient = new MongoDB\Client($uri);
    
    // Select database
    $mongoDB = $mongoClient->selectDatabase($mongo_db);
    
    // Test connection by listing collections
    $mongoDB->listCollections();
    
    // Connection successful
    $mongo_connected = true;
    
} catch (MongoDB\Driver\Exception\Exception $e) {
    // Connection failed
    $mongo_connected = false;
    $mongo_error = $e->getMessage();
    
    // For production, you might want to log this instead of exposing error
    if (getenv('APP_DEBUG') === 'true' || ($_ENV['APP_DEBUG'] ?? '') === 'true') {
        error_log("MongoDB Connection Error: " . $mongo_error);
    }
}

?>

