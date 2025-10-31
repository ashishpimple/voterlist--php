<?php
/**
 * fetch_voter_data.php
 * ✅ हा कोड सुरक्षित (Prepared Statements वापरून), त्रुटी हाताळणीसह आणि 
 * तुमच्या मागणीनुसार (केवळ ७ मराठी कॉलम) डेटा देतो.
 * 🛑 'db_connect.php' मध्ये तुमचे डेटाबेस कनेक्शन (MySQLi) बरोबर असल्याची खात्री करा.
 */

// 1. db_connect.php ला समाविष्ट करा (या फाइलमध्ये $conn कनेक्शन ऑब्जेक्ट असावा)
include 'db_connect.php'; 

// JSON Header सेट करा
header('Content-Type: application/json;charset=UTF-8');

// 🚨 कनेक्शन त्रुटी तपासा
if ($conn->connect_error) {
    // कनेक्शन फेल झाल्यास JSON एरर पाठवा
    http_response_code(500); // 500 Internal Server Error
    die(json_encode([
        'status' => 'error',
        'message' => 'Database Connection Failed: ' . $conn->connect_error
    ], JSON_UNESCAPED_UNICODE));
}

// 2. 🚨 डेटाबेस कॉलम नावे निश्चित करा (COL 1, COL 2, COL 3, COL 5, COL 6, COL 7, COL 9)
$SR_NO_COL      = 'COL 1'; // अनु क्र.
$HOUSE_NO_COL   = 'COL 2'; // घर क्र.
$NAME_MARATHI_COL = 'COL 3'; // नाव
$GENDER_COL     = 'COL 5'; // लिंग 
$AGE_COL        = 'COL 6'; // वय 
$EPIC_ID_COL    = 'COL 7'; // मतदान कार्ड क्र.
$MOBILE_COL     = 'COL 9'; // मोबाईल नं. 


$raw_table = 'Voting Data_Final.xls'; 
$input_query = ""; 
$search_field = ""; 
$limit = 100; // एकावेळी दाखवायचे रेकॉर्ड्सची मर्यादा
$offset = 0;   // pagination साठी
$order_by = null; // sr_no | name | age | house_no
$sort = 'ASC';
$action = 'list'; // 'list' | 'count'

// ✅ वास्तविक MySQL टेबल नाव ओळखा (import मध्ये .xls/.xlsx काढलेले किंवा spaces -> underscores असू शकतात)
$base_table = preg_replace('/\.(xlsx?|csv)$/i', '', $raw_table);
$table_candidates = array_values(array_unique([
    $base_table,
    str_replace(' ', '_', $base_table),
    strtolower($base_table),
    strtolower(str_replace(' ', '_', $base_table)),
]));

$table = null;
$checkStmt = $conn->prepare('SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
if ($checkStmt) {
    foreach ($table_candidates as $cand) {
        $checkStmt->bind_param('s', $cand);
        if ($checkStmt->execute()) {
            $checkStmt->store_result();
            if ($checkStmt->num_rows > 0) { $table = $cand; break; }
        }
    }
    $checkStmt->close();
}

if (!$table) {
    // fuzzy search (LIKE) attempt
    $like = '%' . str_replace(' ', '%', strtolower($base_table)) . '%';
    $fstmt = $conn->prepare('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) LIKE ? LIMIT 1');
    if ($fstmt) {
        $fstmt->bind_param('s', $like);
        if ($fstmt->execute()) {
            $fr = $fstmt->get_result();
            if ($row = $fr->fetch_assoc()) { $table = $row['TABLE_NAME']; }
        }
        $fstmt->close();
    }
}

if (!$table) {
    http_response_code(500);
    die(json_encode([
        'status' => 'error',
        'message' => 'Table not found. Tried: ' . implode(', ', $table_candidates)
    ], JSON_UNESCAPED_UNICODE));
}
// 3. POST/GET डेटा वाचून घ्या
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // JSON डेटा सुरक्षितपणे हाताळणे
    $input_data = json_decode(file_get_contents('php://input'), true); 
    // 'query' (शोध मूल्य) आणि 'search_field' (शोध प्रकार) JSON बॉडीमधून वाचा
    $input_query = isset($input_data['query']) ? trim($input_data['query']) : '';
    $search_field = isset($input_data['search_field']) ? strtolower(trim($input_data['search_field'])) : '';
    if (isset($input_data['limit'])) {
        $limit = max(1, min(1000, (int)$input_data['limit']));
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // GET क्वेरी-पॅरामीटर्स: ?search_field=...&query=...&limit=...&offset=...&order_by=...&sort=...
    $input_query = isset($_GET['query']) ? trim($_GET['query']) : '';
    $search_field = isset($_GET['search_field']) ? strtolower(trim($_GET['search_field'])) : '';
    if (isset($_GET['limit'])) { $limit = max(1, min(1000, (int)$_GET['limit'])); }
    if (isset($_GET['offset'])) { $offset = max(0, (int)$_GET['offset']); }
    if (isset($_GET['order_by'])) { $order_by = strtolower(trim($_GET['order_by'])); }
    if (isset($_GET['sort'])) { $sort = strtoupper(trim($_GET['sort'])) === 'DESC' ? 'DESC' : 'ASC'; }
    if (isset($_GET['action'])) { $action = strtolower(trim($_GET['action'])) === 'count' ? 'count' : 'list'; }
}

// 4. निवडण्यासाठी आवश्यक असलेले सर्व कॉलम (टेबलमधील actual कॉलम नावांशी मॅप)
$desired_cols = [
    'col1' => $SR_NO_COL,
    'col2' => $HOUSE_NO_COL,
    'col3' => $NAME_MARATHI_COL,
    'col5' => $GENDER_COL,
    'col6' => $AGE_COL,
    'col7' => $EPIC_ID_COL,
    'col9' => $MOBILE_COL,
];

// टेबलचे सर्व कॉलम वाचा
$actual_cols = [];
$colStmt = $conn->prepare('SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
if ($colStmt) {
    $colStmt->bind_param('s', $table);
    if ($colStmt->execute()) {
        $res = $colStmt->get_result();
        while ($r = $res->fetch_assoc()) { $actual_cols[] = $r['COLUMN_NAME']; }
    }
    $colStmt->close();
}

// Debug: just list columns
if (isset($_GET['debug']) && $_GET['debug'] === 'columns') {
    echo json_encode([
        'status' => 'ok',
        'table' => $table,
        'columns' => $actual_cols
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Heuristic column detection from sample data (fix mis-mapping like age/gender/mobile/epic + english name)
$detected = ['epic' => null, 'mobile' => null, 'age' => null, 'gender' => null, 'name_en' => null];
if (!empty($actual_cols)) {
    $select_all = implode(', ', array_map(fn($c) => '`' . $c . '`', $actual_cols));
    $sample_limit = 200;
    $sqlSample = "SELECT $select_all FROM `$table` LIMIT $sample_limit";
    if ($s = $conn->prepare($sqlSample)) {
        if ($s->execute()) {
            $rs = $s->get_result();
            $counts = [ 'epic' => [], 'mobile' => [], 'age' => [], 'gender' => [], 'name_en' => [] ];
            foreach ($actual_cols as $c) { $counts['epic'][$c]=0; $counts['mobile'][$c]=0; $counts['age'][$c]=0; $counts['gender'][$c]=0; $counts['name_en'][$c]=0; }
            while ($r = $rs->fetch_assoc()) {
                foreach ($actual_cols as $c) {
                    $v = isset($r[$c]) ? trim((string)$r[$c]) : '';
                    if ($v === '') continue;
                    // mobile: 10 digits starting 6-9
                    if (preg_match('/^[6-9][0-9]{9}$/', $v)) { $counts['mobile'][$c]++; }
                    // epic: like ABC1234567 or alnum 10-12 (but not pure mobile)
                    if (!preg_match('/^[6-9][0-9]{9}$/', $v) && (preg_match('/^[A-Z]{3}[0-9]{7}$/i', $v) || preg_match('/^[A-Z0-9]{10,12}$/i', $v))) { $counts['epic'][$c]++; }
                    // age: integer 18..120
                    if (ctype_digit($v)) { $n = (int)$v; if ($n >= 18 && $n <= 120) { $counts['age'][$c]++; } }
                    // gender
                    $vu = mb_strtoupper($v, 'UTF-8');
                    $is_gender_token = in_array($vu, ['M','F','MALE','FEMALE','पुरुष','स्त्री'], true);
                    if ($is_gender_token) { $counts['gender'][$c]++; }
                    // english name: letters/spaces/.'- and not detected as mobile/epic/gender
                    if (!preg_match('/^[6-9][0-9]{9}$/', $v)
                        && !preg_match('/^[A-Z0-9]{10,12}$/i', $v)
                        && !$is_gender_token
                        && preg_match('/^[A-Za-z\s\.\'\-]{3,}$/', $v)) {
                        $counts['name_en'][$c]++;
                    }
                }
            }
            foreach (['epic','mobile','age','gender'] as $k) {
                arsort($counts[$k]);
                $top = array_key_first($counts[$k]);
                if ($top !== null && $counts[$k][$top] >= 2) { $detected[$k] = $top; }
            }
            // name_en selection with guard against picking gender column
            arsort($counts['name_en']);
            $name_top = array_key_first($counts['name_en']);
            if ($name_top !== null && $counts['name_en'][$name_top] >= 2) {
                $gender_top = $detected['gender'] ?? null;
                if ($name_top !== $gender_top && ($gender_top === null || ($counts['gender'][$name_top] ?? 0) < ($counts['name_en'][$name_top] ?? 0))) {
                    $detected['name_en'] = $name_top;
                }
            }
        }
        $s->close();
    }
}

if (isset($_GET['debug']) && $_GET['debug'] === 'detect') {
    echo json_encode(['status'=>'ok','detected'=>$detected], JSON_UNESCAPED_UNICODE);
    exit;
}

// नाव normalize करण्यासाठी helper
$norm = function($s) {
    $s = mb_strtolower($s, 'UTF-8');
    $s = str_replace([' ', '\\t', '\\n', '_', '-'], '', $s);
    return $s;
};

// helper: fuzzy find by patterns
$find_by_patterns = function(array $patterns) use ($actual_cols, $norm) {
    foreach ($patterns as $p) {
        $pn = $norm($p);
        foreach ($actual_cols as $ac) {
            $an = $norm($ac);
            if ($an === $pn || strpos($an, $pn) !== false) { return $ac; }
        }
    }
    return null;
};

// desired -> actual map (phase 1: exact-ish)
$map = [];
foreach ($desired_cols as $key => $label) {
    $targets = array_unique([$label, str_replace(' ', '_', $label), str_replace(' ', '', $label), strtoupper($label), strtolower($label)]);
    $found = null;
    foreach ($actual_cols as $ac) {
        foreach ($targets as $t) {
            if ($ac === $t || $norm($ac) === $norm($t)) { $found = $ac; break 2; }
        }
    }
    $map[$label] = $found; // may be null
}

// phase 2: heuristics for missing ones (by names)
$used = array_filter($map);
if (!$map[$EPIC_ID_COL]) {
    $map[$EPIC_ID_COL] = $find_by_patterns(['epic', 'epic_id', 'voterid', 'voter_id', 'epicid', 'मतदान', 'card']);
}
if (!$map[$MOBILE_COL]) {
    $map[$MOBILE_COL] = $find_by_patterns(['mobile', 'mob', 'phone', 'tel', 'contact', 'मोबाइल', 'फोन']);
}
if (!$map[$NAME_MARATHI_COL]) {
    $map[$NAME_MARATHI_COL] = $find_by_patterns(['name', 'full_name', 'नाव', 'नाम']);
}
if (!$map[$GENDER_COL]) {
    $map[$GENDER_COL] = $find_by_patterns(['gender', 'sex', 'लिंग']);
}
if (!$map[$AGE_COL]) {
    $map[$AGE_COL] = $find_by_patterns(['age', 'वय']);
}
if (!$map[$HOUSE_NO_COL]) {
    $map[$HOUSE_NO_COL] = $find_by_patterns(['house', 'house_no', 'houseno', 'घर', 'ghar', 'address']);
}
if (!$map[$SR_NO_COL]) {
    $map[$SR_NO_COL] = $find_by_patterns(['sr', 'serial', 'sno', 'srno', 'क्रम', 'अनु', 'col1', 'col01']);
}

// phase 3: data-driven overrides (use detected columns when available)
if (!empty($detected['epic']))   { $map[$EPIC_ID_COL] = $detected['epic']; }
if (!empty($detected['mobile'])) { $map[$MOBILE_COL]  = $detected['mobile']; }
if (!empty($detected['age']))    { $map[$AGE_COL]     = $detected['age']; }
if (!empty($detected['gender'])) { $map[$GENDER_COL]  = $detected['gender']; }

// final fallback: if still null, keep original text
foreach ($map as $k => $v) { if (!$v) { $map[$k] = $k; } }

// mapped columns list (add english name if detected)
// try detect english name by header if not from data
$name_en_col = $detected['name_en'] ?? null;
if (!$name_en_col) {
    $name_en_col = $find_by_patterns(['name_en','nameenglish','englishname','engname','name(english)','name english','e_name','ename','full_name_english','fullnameenglish','nameinenglish','english']);
}
// prevent using gender column as english name
if ($name_en_col && isset($map[$GENDER_COL]) && $name_en_col === $map[$GENDER_COL]) { $name_en_col = null; }
$columns_array = [
    $map[$SR_NO_COL],
    $map[$HOUSE_NO_COL],
    $map[$NAME_MARATHI_COL],
    $map[$GENDER_COL],
    $map[$AGE_COL],
    $map[$EPIC_ID_COL],
    $map[$MOBILE_COL],
];
if ($name_en_col) { $columns_array[] = $name_en_col; }

// प्रत्येक कॉलम नावाला बॅकटिक्सने सुरक्षित करा
$quoted_columns = array_map(function($col) {
    return "`" . $col . "`";
}, $columns_array);

$select_columns = implode(', ', $quoted_columns);
$param_value = null;
$param_type = null;

// 5. मुख्य शोध लॉजिक आणि Prepared Statement तयार करणे
$allowed_order = [
    'sr_no' => $map[$SR_NO_COL],
    'name' => $map[$NAME_MARATHI_COL],
    'age' => $map[$AGE_COL],
    'house_no' => $map[$HOUSE_NO_COL],
];

$types = '';
$values = [];
$where = [];

// Backward-compatible single search
if (!empty($input_query) && !empty($search_field)) {
    if ($search_field === 'voter_id' || $search_field === 'epic_id') {
$where[] = "UPPER(`" . $map[$EPIC_ID_COL] . "`) = UPPER(?)";
        $types .= 's';
        $values[] = strtoupper($input_query);
        $limit = min($limit, 1);
    } elseif ($search_field === 'name') {
        $where[] = "`" . $map[$NAME_MARATHI_COL] . "` LIKE ?";
        $types .= 's';
        $values[] = '%' . $input_query . '%';
    } elseif ($search_field === 'mobile_number') {
        $where[] = "`" . $map[$MOBILE_COL] . "` = ?";
        $types .= 's';
        $values[] = $input_query;
    } else {
        http_response_code(400);
        die(json_encode([
            'status' => 'error',
            'message' => 'Invalid search field provided. Allowed fields: voter_id, name, mobile_number.'
        ], JSON_UNESCAPED_UNICODE));
    }
}

// Extra filters via GET: house_no, gender, age_min, age_max
if (isset($_GET['house_no']) && $_GET['house_no'] !== '') {
    $where[] = "`" . $map[$HOUSE_NO_COL] . "` = ?";
    $types .= 's';
    $values[] = trim($_GET['house_no']);
}
if (isset($_GET['gender']) && $_GET['gender'] !== '') {
    $g = strtolower(trim($_GET['gender']));
    $gmap = ['m' => 'M', 'male' => 'M', 'f' => 'F', 'female' => 'F', 'पुरुष' => 'M', 'स्त्री' => 'F'];
    $gv = isset($gmap[$g]) ? $gmap[$g] : $_GET['gender'];
    $where[] = "`" . $map[$GENDER_COL] . "` = ?";
    $types .= 's';
    $values[] = $gv;
}
if (isset($_GET['age_min']) && is_numeric($_GET['age_min'])) {
    $where[] = "`" . $map[$AGE_COL] . "` >= ?";
    $types .= 'i';
    $values[] = (int)$_GET['age_min'];
}
if (isset($_GET['age_max']) && is_numeric($_GET['age_max'])) {
    $where[] = "`" . $map[$AGE_COL] . "` <= ?";
    $types .= 'i';
    $values[] = (int)$_GET['age_max'];
}

// Action: count vs list
if ($action === 'count') {
    $sql = "SELECT COUNT(*) AS total FROM `$table`";
} else {
    $sql = "SELECT $select_columns FROM `$table`";
}

if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }

// order by
if ($action !== 'count' && $order_by && isset($allowed_order[$order_by])) {
    $sql .= ' ORDER BY `' . $allowed_order[$order_by] . '` ' . $sort;
}

// pagination
$sql .= ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset;

$stmt = $conn->prepare($sql);

if ($stmt === false) {
    http_response_code(500);
    die(json_encode([
        'status' => 'error',
        'message' => 'SQL Prepare failed: ' . $conn->error . ' SQL: ' . $sql
    ], JSON_UNESCAPED_UNICODE));
}

// bind all params if any
if ($types !== '') {
    $stmt->bind_param($types, ...$values);
}

if (!$stmt->execute()) {
    http_response_code(500);
    die(json_encode([
        'status' => 'error',
        'message' => 'SQL Execute failed: ' . $stmt->error
    ], JSON_UNESCAPED_UNICODE));
}

if ($action === 'count') {
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    echo json_encode(['status' => 'success', 'total' => (int)$row['total']], JSON_UNESCAPED_UNICODE);
    $stmt->close();
    $conn->close();
    exit;
}

$result = $stmt->get_result();
$data = [];

// 8. निकाल (Result) प्रक्रिया
while ($row = $result->fetch_assoc()) {
    // Normalize gender to Marathi (पुरुष/स्त्री)
    $gender_raw = isset($row[$map[$GENDER_COL]]) ? trim((string)$row[$map[$GENDER_COL]]) : '';
    $gu = mb_strtoupper($gender_raw, 'UTF-8');
    if ($gu === 'M' || $gu === 'MALE' || $gender_raw === 'पुरुष') { $gender_out = 'पुरुष'; }
    elseif ($gu === 'F' || $gu === 'FEMALE' || $gender_raw === 'स्त्री') { $gender_out = 'स्त्री'; }
    else { $gender_out = $gender_raw; }
    // English gender too
    if ($gender_out === 'पुरुष') { $gender_en = 'Male'; }
    elseif ($gender_out === 'स्त्री') { $gender_en = 'Female'; }
    else { $gender_en = $gender_raw !== '' ? $gender_raw : null; }

    // Age to integer when numeric
    $age_val = isset($row[$map[$AGE_COL]]) ? $row[$map[$AGE_COL]] : null;
    if (is_string($age_val) && ctype_digit($age_val)) { $age_val = (int)$age_val; }

    // डेटाबेस कॉलम व्हॅल्यूज मराठी की (Key) सोबत जोडल्या आहेत.
    $new_row = [
        'अनु क्र.' => $row[$map[$SR_NO_COL]],            
        'घर क्र.' => $row[$map[$HOUSE_NO_COL]],        
        'नाव' => $row[$map[$NAME_MARATHI_COL]],      
        'लिंग' => $gender_out,
        'वय' => $age_val,   
        'मतदान कार्ड क्र.' => $row[$map[$EPIC_ID_COL]], 
'मोबाईल नं.' => $row[$map[$MOBILE_COL]],       
        'Gender (English)' => $gender_en,
    ];
    if (isset($name_en_col) && $name_en_col && array_key_exists($name_en_col, $row)) {
        $new_row['नाव (English)'] = $row[$name_en_col];
    }
    $data[] = $new_row;
}

// 9. JSON प्रतिसाद (Response) तयार करा
$response = [
    'status' => 'success',
    'total' => count($data),
    'data' => $data
];

echo json_encode($response, JSON_UNESCAPED_UNICODE);

// 10. कनेक्शन बंद करा
$stmt->close();
$conn->close();

?>