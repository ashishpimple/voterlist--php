<?php
// upload_xlsx_to_json.php
// Accepts POST multipart/form-data with a file (xlsx/xls/csv) and returns its rows as JSON

// Response as JSON always
header('Content-Type: application/json; charset=UTF-8');

// Basic limits (adjust if needed)
@ini_set('memory_limit', '512M');
@set_time_limit(120);

function respond($code, $payload) {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, [
        'status' => 'error',
        'message' => 'Use POST with multipart/form-data and a file field named "file".'
    ]);
}

if (!isset($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
    respond(400, [
        'status' => 'error',
        'message' => 'No file uploaded. Send as multipart/form-data with key "file".'
    ]);
}

$origName = $_FILES['file']['name'] ?? 'upload';
$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
$allowed = ['xlsx', 'xls', 'csv'];
if (!in_array($ext, $allowed, true)) {
    respond(400, [
        'status' => 'error',
        'message' => 'Unsupported file type. Allowed: xlsx, xls, csv'
    ]);
}

// Optional params
$limit = isset($_POST['limit']) ? max(1, min(10000, (int)$_POST['limit'])) : 1000; // default 1000 rows
$sheetName = isset($_POST['sheet']) ? trim((string)$_POST['sheet']) : '';
$hasHeader = isset($_POST['has_header']) ? (strtolower($_POST['has_header']) !== 'false') : true; // default true
$delimiter = isset($_POST['delimiter']) ? (string)$_POST['delimiter'] : ','; // for CSV

$tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('upload_', true) . '.' . $ext;
if (!move_uploaded_file($_FILES['file']['tmp_name'], $tmpPath)) {
    respond(500, [
        'status' => 'error',
        'message' => 'Failed to move uploaded file.'
    ]);
}

try {
    if ($ext === 'csv') {
        $rows = [];
        $fh = fopen($tmpPath, 'r');
        if ($fh === false) {
            throw new RuntimeException('Unable to open CSV.');
        }
        // Try to detect delimiter if not provided
        if (!isset($_POST['delimiter'])) {
            $probe = fgets($fh);
            if ($probe !== false) {
                $counts = [',' => substr_count($probe, ','), '\t' => substr_count($probe, "\t"), ';' => substr_count($probe, ';'), '|' => substr_count($probe, '|')];
                arsort($counts);
                $delimiter = key($counts);
                // rewind to start
                fseek($fh, 0);
            }
        } else {
            // rewind to start
            fseek($fh, 0);
        }
        $headers = [];
        $rowCount = 0;
        while (($data = fgetcsv($fh, 0, $delimiter)) !== false) {
            if ($data === [null] || $data === false) { continue; }
            if ($rowCount === 0 && $hasHeader) {
                // sanitize headers
                $seen = [];
                foreach ($data as $i => $h) {
                    $h = trim((string)$h);
                    if ($h === '') { $h = 'COL' . ($i + 1); }
                    $h = preg_replace('/\s+/', '_', $h);
                    if (isset($seen[$h])) { $h .= '_' . ($seen[$h] + 1); $seen[$h]++; } else { $seen[$h] = 1; }
                    $headers[$i] = $h;
                }
                $rowCount++;
                continue;
            }
            if (!$hasHeader && empty($headers)) {
                for ($i = 0; $i < count($data); $i++) { $headers[$i] = 'COL' . ($i + 1); }
            }
            $assoc = [];
            foreach ($data as $i => $v) { $assoc[$headers[$i] ?? ('COL' . ($i + 1))] = $v; }
            $rows[] = $assoc;
            if (count($rows) >= $limit) { break; }
            $rowCount++;
        }
        fclose($fh);

        respond(200, [
            'status' => 'success',
            'file' => $origName,
            'type' => 'csv',
            'total' => count($rows),
            'data' => $rows,
        ]);
    } else {
        // XLSX/XLS via PhpSpreadsheet
        if (!class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory')) {
            respond(500, [
                'status' => 'error',
                'message' => 'PhpSpreadsheet not installed. Run: composer require phpoffice/phpspreadsheet',
                'hint' => 'Or upload CSV instead.'
            ]);
        }
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tmpPath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($tmpPath);

        if ($sheetName !== '') {
            // Try by name; fallback to index
            $ws = $spreadsheet->getSheetByName($sheetName);
            if ($ws === null && ctype_digit($sheetName)) {
                $idx = (int)$sheetName; // 0-based index support
                $ws = $spreadsheet->getSheet($idx);
            }
        } else {
            $ws = $spreadsheet->getActiveSheet();
        }
        if ($ws === null) {
            $ws = $spreadsheet->getActiveSheet();
        }

        $arr = $ws->toArray(null, true, true, false); // rows of arrays (0-based)
        $rows = [];
        $headers = [];
        $rowCount = 0;
        foreach ($arr as $rIdx => $cols) {
            if ($rIdx === 0 && $hasHeader) {
                // sanitize headers
                $seen = [];
                foreach ($cols as $i => $h) {
                    $h = trim((string)$h);
                    if ($h === '') { $h = 'COL' . ($i + 1); }
                    $h = preg_replace('/\s+/', '_', $h);
                    if (isset($seen[$h])) { $h .= '_' . ($seen[$h] + 1); $seen[$h]++; } else { $seen[$h] = 1; }
                    $headers[$i] = $h;
                }
                continue;
            }
            if (!$hasHeader && empty($headers)) {
                for ($i = 0; $i < count($cols); $i++) { $headers[$i] = 'COL' . ($i + 1); }
            }
            $assoc = [];
            foreach ($cols as $i => $v) { $assoc[$headers[$i] ?? ('COL' . ($i + 1))] = $v; }
            $rows[] = $assoc;
            if (count($rows) >= $limit) { break; }
            $rowCount++;
        }

        respond(200, [
            'status' => 'success',
            'file' => $origName,
            'type' => $ext,
            'sheet' => $ws->getTitle(),
            'total' => count($rows),
            'data' => $rows,
        ]);
    }
} catch (Throwable $e) {
    respond(500, [
        'status' => 'error',
        'message' => 'Failed to parse file: ' . $e->getMessage()
    ]);
} finally {
    if (is_file($tmpPath)) { @unlink($tmpPath); }
}
