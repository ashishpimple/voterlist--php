<?php
// get_voter_by_id.php
// GET API: ?id=EPIC123 or ?epic_id=EPIC123

header('Content-Type: application/json; charset=UTF-8');
require_once __DIR__ . '/db_connect.php';

function jexit(int $code, array $payload) {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$id = '';
if (isset($_GET['id'])) { $id = trim((string)$_GET['id']); }
if (isset($_GET['epic_id'])) { $id = trim((string)$_GET['epic_id']); }
if ($id === '') {
    jexit(400, ['status' => 'error', 'message' => 'Provide id or epic_id query parameter']);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Find candidate table quickly
$table = null;
$candidates = [
    'voting_data_final_xls',
    'voter_data_final_xls',
    'Voting Data_Final',
    'Voting_Data_Final',
];

// Try exact candidates
$stmt = $conn->prepare('SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
if ($stmt) {
    foreach ($candidates as $cand) {
        $stmt->bind_param('s', $cand);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) { $table = $cand; break; }
    }
    $stmt->close();
}

// Fallback LIKE search
if (!$table) {
    $like = '%vot%final%';
    $f = $conn->prepare('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) LIKE ? LIMIT 1');
    if ($f) {
        $lk = $like;
        $f->bind_param('s', $lk);
        $f->execute();
        $r = $f->get_result();
        if ($row = $r->fetch_assoc()) { $table = $row['TABLE_NAME']; }
        $f->close();
    }
}

if (!$table) {
    jexit(500, ['status' => 'error', 'message' => 'Could not detect table']);
}

// Determine available columns
$cols = [];
$colRes = $conn->prepare('SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
$colRes->bind_param('s', $table);
$colRes->execute();
$res = $colRes->get_result();
while ($r = $res->fetch_assoc()) { $cols[$r['COLUMN_NAME']] = true; }
$colRes->close();

$pick = function(array $choices) use ($cols) {
    foreach ($choices as $c) { if (isset($cols[$c])) return $c; }
    return null;
};

$SR_NO_COL = $pick(['COL 1']);
$HOUSE_NO_COL = $pick(['COL 2']);
$NAME_COL = $pick(['COL 3']);
$GENDER_COL = $pick(['COL 5']);
$AGE_COL = $pick(['COL 6']);
$EPIC_COL = $pick(['COL 7', 'COL 8', 'COL 10']);
$MOBILE_COL = $pick(['COL 9']);

if (!$EPIC_COL) {
    jexit(500, ['status' => 'error', 'message' => 'EPIC column not found (tried COL 7, 8, 10)']);
}

// Build query
$select = [];
foreach ([
    $SR_NO_COL, $HOUSE_NO_COL, $NAME_COL, $GENDER_COL, $AGE_COL, $EPIC_COL, $MOBILE_COL
] as $c) { if ($c) { $select[] = '`' . $c . '`'; } }

$sql = 'SELECT ' . implode(', ', $select) . ' FROM `' . $table . '` WHERE UPPER(`' . $EPIC_COL . '`) = UPPER(?) LIMIT 1';
$q = $conn->prepare($sql);
$uq = strtoupper($id);
$q->bind_param('s', $uq);
$q->execute();
$result = $q->get_result();
$row = $result->fetch_assoc();
$q->close();

if (!$row) {
    jexit(404, ['status' => 'not_found', 'message' => 'No voter found for given id']);
}

$data = [
    'अनु क्र.' => $SR_NO_COL ? $row[$SR_NO_COL] : null,
    'घर क्र.' => $HOUSE_NO_COL ? $row[$HOUSE_NO_COL] : null,
    'नाव' => $NAME_COL ? $row[$NAME_COL] : null,
    'लिंग' => $GENDER_COL ? $row[$GENDER_COL] : null,
    'वय' => $AGE_COL ? $row[$AGE_COL] : null,
    'मतदान कार्ड क्र.' => $row[$EPIC_COL],
    'मोबाईल नं.' => $MOBILE_COL ? $row[$MOBILE_COL] : null,
];

jexit(200, ['status' => 'success', 'data' => $data]);
