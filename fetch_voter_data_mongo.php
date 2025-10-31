<?php
/**
 * fetch_voter_data_mongo.php
 * MongoDB version of voter data fetching API
 * Similar functionality to fetch_voter_data.php but uses MongoDB
 */

require_once __DIR__ . '/db_connect_mongo.php';

// JSON Header
header('Content-Type: application/json;charset=UTF-8');

// Check MongoDB connection
if (!$mongo_connected) {
    http_response_code(500);
    die(json_encode([
        'status' => 'error',
        'message' => 'MongoDB Connection Failed: ' . ($mongo_error ?? 'Unknown error')
    ], JSON_UNESCAPED_UNICODE));
}

// Collection name (similar to table name in MySQL)
$collection_name = 'voters'; // You can make this configurable

// Get collection
$collection = $mongoDB->selectCollection($collection_name);

// Default parameters
$input_query = '';
$search_field = '';
$limit = 100;
$offset = 0;
$order_by = null;
$sort = 1; // 1 for ASC, -1 for DESC
$action = 'list';

// Handle POST/GET requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input_data = json_decode(file_get_contents('php://input'), true);
    $input_query = isset($input_data['query']) ? trim($input_data['query']) : '';
    $search_field = isset($input_data['search_field']) ? strtolower(trim($input_data['search_field'])) : '';
    if (isset($input_data['limit'])) {
        $limit = max(1, min(1000, (int)$input_data['limit']));
    }
    if (isset($input_data['offset'])) {
        $offset = max(0, (int)$input_data['offset']);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $input_query = isset($_GET['query']) ? trim($_GET['query']) : '';
    $search_field = isset($_GET['search_field']) ? strtolower(trim($_GET['search_field'])) : '';
    if (isset($_GET['limit'])) {
        $limit = max(1, min(1000, (int)$_GET['limit']));
    }
    if (isset($_GET['offset'])) {
        $offset = max(0, (int)$_GET['offset']);
    }
    if (isset($_GET['order_by'])) {
        $order_by = strtolower(trim($_GET['order_by']));
    }
    if (isset($_GET['sort'])) {
        $sort = strtoupper(trim($_GET['sort'])) === 'DESC' ? -1 : 1;
    }
    if (isset($_GET['action'])) {
        $action = strtolower(trim($_GET['action'])) === 'count' ? 'count' : 'list';
    }
}

// Build MongoDB filter
$filter = [];

// Search filter
if (!empty($input_query) && !empty($search_field)) {
    if ($search_field === 'voter_id' || $search_field === 'epic_id') {
        $filter['epic_id'] = ['$regex' => '^' . preg_quote($input_query, '/') . '$', '$options' => 'i'];
        $limit = min($limit, 1);
    } elseif ($search_field === 'name') {
        $filter['name'] = ['$regex' => $input_query, '$options' => 'i'];
    } elseif ($search_field === 'mobile_number') {
        $filter['mobile'] = $input_query;
    }
}

// Additional filters
if (isset($_GET['house_no']) && $_GET['house_no'] !== '') {
    $filter['house_no'] = trim($_GET['house_no']);
}
if (isset($_GET['gender']) && $_GET['gender'] !== '') {
    $g = strtolower(trim($_GET['gender']));
    $gmap = ['m' => 'M', 'male' => 'M', 'f' => 'F', 'female' => 'F', 'पुरुष' => 'M', 'स्त्री' => 'F'];
    $filter['gender'] = isset($gmap[$g]) ? $gmap[$g] : $_GET['gender'];
}
if (isset($_GET['age_min']) && is_numeric($_GET['age_min'])) {
    $filter['age'] = array_merge($filter['age'] ?? [], ['$gte' => (int)$_GET['age_min']]);
}
if (isset($_GET['age_max']) && is_numeric($_GET['age_max'])) {
    $filter['age'] = array_merge($filter['age'] ?? [], ['$lte' => (int)$_GET['age_max']]);
}

// Build options for MongoDB query
$options = [];

// Sort option
if ($action !== 'count' && $order_by) {
    $sort_field_map = [
        'sr_no' => 'sr_no',
        'name' => 'name',
        'age' => 'age',
        'house_no' => 'house_no'
    ];
    if (isset($sort_field_map[$order_by])) {
        $options['sort'] = [$sort_field_map[$order_by] => $sort];
    }
}

// Limit and skip for pagination
if ($action !== 'count') {
    $options['limit'] = $limit;
    $options['skip'] = $offset;
}

try {
    if ($action === 'count') {
        // Count documents
        $total = $collection->countDocuments($filter);
        echo json_encode([
            'status' => 'success',
            'total' => $total
        ], JSON_UNESCAPED_UNICODE);
    } else {
        // Find documents
        $cursor = $collection->find($filter, $options);
        $data = [];
        
        foreach ($cursor as $document) {
            // Normalize gender to Marathi
            $gender_raw = isset($document['gender']) ? trim((string)$document['gender']) : '';
            $gu = mb_strtoupper($gender_raw, 'UTF-8');
            if ($gu === 'M' || $gu === 'MALE' || $gender_raw === 'पुरुष') {
                $gender_out = 'पुरुष';
            } elseif ($gu === 'F' || $gu === 'FEMALE' || $gender_raw === 'स्त्री') {
                $gender_out = 'स्त्री';
            } else {
                $gender_out = $gender_raw;
            }
            
            $gender_en = ($gender_out === 'पुरुष') ? 'Male' : (($gender_out === 'स्त्री') ? 'Female' : ($gender_raw !== '' ? $gender_raw : null));
            
            // Build response in Marathi keys
            $row = [
                'अनु क्र.' => $document['sr_no'] ?? $document['col1'] ?? null,
                'घर क्र.' => $document['house_no'] ?? $document['col2'] ?? null,
                'नाव' => $document['name'] ?? $document['col3'] ?? null,
                'लिंग' => $gender_out,
                'वय' => isset($document['age']) ? (int)$document['age'] : ($document['col6'] ?? null),
                'मतदान कार्ड क्र.' => $document['epic_id'] ?? $document['col7'] ?? null,
                'मोबाईल नं.' => $document['mobile'] ?? $document['col9'] ?? null,
                'Gender (English)' => $gender_en,
            ];
            
            if (isset($document['name_en'])) {
                $row['नाव (English)'] = $document['name_en'];
            }
            
            $data[] = $row;
        }
        
        echo json_encode([
            'status' => 'success',
            'total' => count($data),
            'data' => $data
        ], JSON_UNESCAPED_UNICODE);
    }
} catch (Exception $e) {
    http_response_code(500);
    die(json_encode([
        'status' => 'error',
        'message' => 'MongoDB Query Error: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE));
}

?>

