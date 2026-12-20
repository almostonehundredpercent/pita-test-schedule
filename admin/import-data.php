<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/student-number.php';

$type = strtolower(trim((string)($_POST['type'] ?? $_GET['type'] ?? 'students')));
if (!in_array($type, ['students', 'instructors'], true)) {
    http_response_code(400);
    exit('Unknown import type.');
}

function bulkImportEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function bulkImportNormalize(string $value): string
{
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    return function_exists('mb_strtoupper')
        ? mb_strtoupper($value, 'UTF-8')
        : strtoupper($value);
}

function bulkImportNameKey(string $value): string
{
    return bulkImportNormalize($value);
}

function bulkImportSplitName(string $value): ?array
{
    $parts = preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($parts) || count($parts) < 2) {
        return null;
    }

    return [
        'first_name' => array_shift($parts),
        'last_name' => array_pop($parts),
        'middle_name' => implode(' ', $parts),
    ];
}

function bulkImportCourseAliases(string $course): array
{
    $course = bulkImportNormalize($course);
    $parts = preg_split('/\s*\/\s*/u', $course, -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($parts) && count($parts) === 2) {
        return array_values(array_unique(array_map('bulkImportNormalize', $parts)));
    }

    return [$course];
}

function bulkImportReference(): array
{
    $path = __DIR__ . '/../data/confirmed-course-block-reference.csv';
    if (!is_readable($path)) {
        throw new RuntimeException('The confirmed course/block reference file is missing.');
    }

    $handle = fopen($path, 'rb');
    if ($handle === false) {
        throw new RuntimeException('The confirmed course/block reference file could not be opened.');
    }

    $headers = fgetcsv($handle);
    if (!is_array($headers)) {
        fclose($handle);
        throw new RuntimeException('The confirmed course/block reference file is empty.');
    }

    $reference = ['courses' => [], 'blocks' => [], 'assignments' => []];
    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) < 4) {
            continue;
        }

        [$subjectCode, $course, $blockList] = [$row[0], $row[1], $row[2]];
        $course = bulkImportNormalize((string)$course);
        $subjectKey = bulkImportNormalize((string)$subjectCode);
        $blocks = preg_split('/\s*,\s*/u', trim((string)$blockList), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($blocks) || $blocks === []) {
            $blocks = [''];
        }

        foreach (bulkImportCourseAliases($course) as $courseAlias) {
            $reference['courses'][$courseAlias] = true;
            foreach ($blocks as $block) {
                $block = bulkImportNormalize((string)$block);
                $reference['blocks'][$courseAlias][$block] = true;
                $reference['assignments'][$courseAlias][$block][$subjectKey] = [
                    'subject_code' => trim((string)$subjectCode),
                    'course_label' => $course,
                    'block_name' => $block,
                ];
            }
        }
    }
    fclose($handle);

    return $reference;
}

function bulkImportCellColumn(string $reference): int
{
    if (!preg_match('/^([A-Z]+)/i', $reference, $matches)) {
        return 0;
    }

    $column = 0;
    foreach (str_split(strtoupper($matches[1])) as $letter) {
        $column = $column * 26 + ord($letter) - 64;
    }

    return max(0, $column - 1);
}

function bulkImportParseXlsx(string $path): array
{
    if (!class_exists(ZipArchive::class) || !class_exists(DOMDocument::class)) {
        throw new RuntimeException('Excel import needs the PHP ZIP and XML extensions enabled.');
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('The Excel file could not be opened. Save it as .xlsx and try again.');
    }

    try {
        if ($zip->numFiles > 256) {
            throw new RuntimeException('The Excel workbook contains too many internal files.');
        }

        $uncompressedBytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            $uncompressedBytes += (int)($stat['size'] ?? 0);
            if ($uncompressedBytes > 12000000) {
                throw new RuntimeException('The uncompressed workbook is too large to preview.');
            }
        }

        $loadXml = static function (string $entry) use ($zip): ?DOMDocument {
            $contents = $zip->getFromName($entry);
            if (!is_string($contents)) {
                return null;
            }

            $document = new DOMDocument();
            $previousErrors = libxml_use_internal_errors(true);
            $loaded = $document->loadXML($contents, LIBXML_NONET | LIBXML_COMPACT);
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
            if (!$loaded) {
                throw new RuntimeException('The Excel workbook has invalid XML.');
            }

            return $document;
        };

        $workbook = $loadXml('xl/workbook.xml');
        $relationships = $loadXml('xl/_rels/workbook.xml.rels');
        $sheetPath = 'xl/worksheets/sheet1.xml';

        if ($workbook instanceof DOMDocument && $relationships instanceof DOMDocument) {
            $workbookXPath = new DOMXPath($workbook);
            $sheet = $workbookXPath->query('//*[local-name()="sheets"]/*[local-name()="sheet"]')->item(0);
            if ($sheet instanceof DOMElement) {
                $relationshipId = $sheet->getAttributeNS(
                    'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                    'id'
                );
                if ($relationshipId !== '') {
                    $relationshipXPath = new DOMXPath($relationships);
                    foreach ($relationshipXPath->query('//*[local-name()="Relationship"]') as $relationship) {
                        if ($relationship instanceof DOMElement && $relationship->getAttribute('Id') === $relationshipId) {
                            $target = str_replace('\\', '/', $relationship->getAttribute('Target'));
                            $target = ltrim($target, '/');
                            if ($target === '' || str_contains($target, '..')) {
                                throw new RuntimeException('The workbook has an invalid first-sheet path.');
                            }
                            $sheetPath = str_starts_with($target, 'xl/')
                                ? $target
                                : 'xl/' . $target;
                            break;
                        }
                    }
                }
            }
        }

        $sheetDocument = $loadXml($sheetPath);
        if (!$sheetDocument instanceof DOMDocument) {
            throw new RuntimeException('The workbook has no readable first worksheet.');
        }

        $sharedStrings = [];
        $sharedDocument = $loadXml('xl/sharedStrings.xml');
        if ($sharedDocument instanceof DOMDocument) {
            $sharedXPath = new DOMXPath($sharedDocument);
            foreach ($sharedXPath->query('//*[local-name()="si"]') as $item) {
                $sharedStrings[] = $item->textContent;
            }
        }

        $worksheetXPath = new DOMXPath($sheetDocument);
        $rows = [];
        $fallbackRow = 0;
        foreach ($worksheetXPath->query('//*[local-name()="sheetData"]/*[local-name()="row"]') as $rowNode) {
            if (!$rowNode instanceof DOMElement) {
                continue;
            }

            $fallbackRow++;
            $rowNumber = (int)$rowNode->getAttribute('r');
            if ($rowNumber <= 0) {
                $rowNumber = $fallbackRow;
            }

            $values = [];
            foreach ($worksheetXPath->query('./*[local-name()="c"]', $rowNode) as $cell) {
                if (!$cell instanceof DOMElement) {
                    continue;
                }

                $column = bulkImportCellColumn($cell->getAttribute('r'));
                $cellType = $cell->getAttribute('t');
                $valueNode = $worksheetXPath->query('./*[local-name()="v"]', $cell)->item(0);
                $value = $valueNode?->textContent ?? '';

                if ($cellType === 's') {
                    $value = $sharedStrings[(int)$value] ?? '';
                } elseif ($cellType === 'inlineStr') {
                    $value = $cell->textContent;
                }

                $values[$column] = trim((string)$value);
            }

            if ($values !== []) {
                ksort($values);
                $dense = [];
                $lastColumn = max(array_keys($values));
                for ($column = 0; $column <= $lastColumn; $column++) {
                    $dense[] = $values[$column] ?? '';
                }
                $rows[] = ['line' => $rowNumber, 'values' => $dense];
            }
        }

        return $rows;
    } finally {
        $zip->close();
    }
}

function bulkImportReadFile(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Choose a CSV or .xlsx file before previewing.');
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > 2000000) {
        throw new RuntimeException('The upload must be a non-empty file no larger than 2 MB.');
    }

    $temporaryPath = (string)($file['tmp_name'] ?? '');
    if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
        throw new RuntimeException('The uploaded file could not be verified.');
    }

    $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($extension === 'xlsx') {
        return bulkImportParseXlsx($temporaryPath);
    }
    if ($extension !== 'csv') {
        throw new RuntimeException('Use a .csv or .xlsx file.');
    }

    $handle = fopen($temporaryPath, 'rb');
    if ($handle === false) {
        throw new RuntimeException('The CSV file could not be opened.');
    }

    $rows = [];
    $line = 0;
    $delimiter = ',';
    try {
        $firstLine = fgets($handle);
        if ($firstLine === false) {
            throw new RuntimeException('The CSV file is empty.');
        }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
        $delimiterCounts = [
            ',' => substr_count($firstLine, ','),
            ';' => substr_count($firstLine, ';'),
            "\t" => substr_count($firstLine, "\t"),
        ];
        arsort($delimiterCounts);
        $delimiter = (string)array_key_first($delimiterCounts);
        rewind($handle);

        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $line++;
            $cells = array_map(static fn($value): string => trim((string)$value), $cells);
            if ($line === 1 && isset($cells[0])) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cells[0]) ?? $cells[0];
            }
            if (count(array_filter($cells, static fn($value): bool => $value !== '')) === 0) {
                continue;
            }
            $rows[] = ['line' => $line, 'values' => $cells];
            if (count($rows) > 501) {
                throw new RuntimeException('A file can contain at most 500 data rows.');
            }
        }
    } finally {
        fclose($handle);
    }

    return $rows;
}

function bulkImportHeaderMap(array $headerCells, string $type): array
{
    $required = $type === 'students'
        ? ['studentnumber' => 'Student Number', 'studentname' => 'Student Name', 'block' => 'Block', 'course' => 'Course', 'year' => 'Year']
        : ['instructorname' => 'Instructor Name', 'subjectcode' => 'Subject Code', 'course' => 'Course', 'block' => 'Block'];

    $available = [];
    foreach ($headerCells as $index => $cell) {
        $key = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$cell) ?? '');
        if ($key !== '') {
            $available[$key] = (int)$index;
        }
    }

    $map = [];
    foreach ($required as $key => $label) {
        if (!array_key_exists($key, $available)) {
            throw new RuntimeException('Missing required column: ' . $label . '. Download the matching template and keep its column names.');
        }
        $map[$label] = $available[$key];
    }

    return $map;
}

function bulkImportDatabaseCatalog(PDO $pdo): array
{
    $programs = [];
    foreach ($pdo->query("SELECT id, program_code FROM programs WHERE status = 'ACTIVE'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $programs[bulkImportNormalize((string)$row['program_code'])] = (int)$row['id'];
    }

    $years = [];
    foreach ($pdo->query('SELECT id, year_number FROM year_levels')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $years[(int)$row['year_number']] = (int)$row['id'];
    }

    $sections = [];
    foreach ($pdo->query("SELECT id, program_id, year_level_id, section_name FROM sections WHERE status = 'ACTIVE'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = (int)$row['program_id'] . ':' . (int)$row['year_level_id'] . ':' . bulkImportNormalize((string)$row['section_name']);
        $sections[$key] = (int)$row['id'];
    }

    $students = [];
    $studentNumbers = [];
    $studentRows = $pdo->query("
        SELECT s.student_number, s.first_name, s.middle_name, s.last_name, p.program_code, yl.year_number, sec.section_name
        FROM students s
        LEFT JOIN programs p ON p.id = s.program_id
        LEFT JOIN year_levels yl ON yl.id = s.year_level_id
        LEFT JOIN sections sec ON sec.id = s.section_id
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($studentRows as $row) {
        $studentNumbers[normalizeStudentNumber((string)$row['student_number'])] = true;
        $name = bulkImportNameKey(implode(' ', array_filter([
            (string)($row['first_name'] ?? ''),
            (string)($row['middle_name'] ?? ''),
            (string)($row['last_name'] ?? ''),
        ], static fn($part): bool => trim($part) !== '')));
        if ($name === '' || empty($row['program_code']) || empty($row['year_number']) || empty($row['section_name'])) {
            continue;
        }
        $students[$name . '|' . bulkImportNormalize((string)$row['program_code']) . '|' . (int)$row['year_number'] . '|' . bulkImportNormalize((string)$row['section_name'])] = true;
    }

    $instructors = [];
    foreach ($pdo->query('SELECT id, first_name, middle_name, last_name FROM instructors')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $name = bulkImportNameKey(implode(' ', array_filter([
            (string)($row['first_name'] ?? ''),
            (string)($row['middle_name'] ?? ''),
            (string)($row['last_name'] ?? ''),
        ], static fn($part): bool => trim($part) !== '')));
        if ($name !== '') {
            $instructors[$name][] = (int)$row['id'];
        }
    }

    $assignments = [];
    $assignmentRows = $pdo->query("
        SELECT i.first_name, i.middle_name, i.last_name, a.subject_code, a.course_label, a.block_name
        FROM instructor_teaching_assignments a
        INNER JOIN instructors i ON i.id = a.instructor_id
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($assignmentRows as $row) {
        $name = bulkImportNameKey(implode(' ', array_filter([
            (string)($row['first_name'] ?? ''),
            (string)($row['middle_name'] ?? ''),
            (string)($row['last_name'] ?? ''),
        ], static fn($part): bool => trim($part) !== '')));
        $key = implode('|', [
            $name,
            bulkImportNormalize((string)$row['subject_code']),
            bulkImportNormalize((string)$row['course_label']),
            bulkImportNormalize((string)$row['block_name']),
        ]);
        $assignments[$key] = true;
    }

    return [
        'programs' => $programs,
        'years' => $years,
        'sections' => $sections,
        'students' => $students,
        'student_numbers' => $studentNumbers,
        'instructors' => $instructors,
        'assignments' => $assignments,
    ];
}

function bulkImportValidate(PDO $pdo, string $type, array $rawRows, array $headerMap, array $reference): array
{
    $catalog = bulkImportDatabaseCatalog($pdo);
    $seen = [];
    $preview = [];
    $dataRows = array_slice($rawRows, 1);

    if (count($dataRows) > 500) {
        throw new RuntimeException('A file can contain at most 500 data rows.');
    }
    if ($dataRows === []) {
        throw new RuntimeException('The file has headers but no data rows.');
    }

    foreach ($dataRows as $rawRow) {
        $cells = $rawRow['values'];
        $get = static fn(string $label): string => trim((string)($cells[$headerMap[$label]] ?? ''));
        $issues = [];
        $notes = [];
        $display = ['line' => (int)$rawRow['line']];

        if ($type === 'students') {
            $studentNumber = normalizeStudentNumber($get('Student Number'));
            $name = $get('Student Name');
            $block = bulkImportNormalize($get('Block'));
            $courseInput = bulkImportNormalize($get('Course'));
            $yearInput = $get('Year');
            $display += ['student_number' => $studentNumber, 'name' => $name, 'block' => $block, 'course' => $courseInput, 'year' => $yearInput];

            if ($studentNumber === '') {
                $issues[] = 'Student Number is required.';
            } elseif (!hasValidStudentNumberFormat($studentNumber)) {
                $issues[] = 'Student Number must use the format 00-0000.';
            } elseif (isset($catalog['student_numbers'][$studentNumber]) || isset($seen['student-number:' . $studentNumber])) {
                $issues[] = 'Student Number already exists in the system or appears more than once in this file.';
            }
            $seen['student-number:' . $studentNumber] = true;

            if ($name === '') {
                $issues[] = 'Student Name is required.';
            }
            if ($block === '') {
                $issues[] = 'Block is required.';
            }
            if ($courseInput === '') {
                $issues[] = 'Course is required.';
            }
            if ($yearInput === '') {
                $issues[] = 'Year is required.';
            }

            $nameParts = bulkImportSplitName($name);
            if ($name !== '' && $nameParts === null) {
                $issues[] = 'Enter at least a first and last name.';
            }

            $year = ctype_digit($yearInput) ? (int)$yearInput : 0;
            if ($yearInput !== '' && ($year < 1 || $year > 4)) {
                $issues[] = 'Year must be a number from 1 to 4.';
            }

            $programCode = $courseInput;
            if (preg_match('/^(.+?)\s+([1-4])$/u', $courseInput, $courseMatch) === 1) {
                if ($year > 0 && (int)$courseMatch[2] !== $year) {
                    $issues[] = 'The year in Course does not match the Year column.';
                } else {
                    $programCode = trim($courseMatch[1]);
                }
            }
            $courseKey = bulkImportNormalize($programCode . ' ' . $year);
            if ($courseInput !== '' && $year > 0 && empty($reference['courses'][$courseKey])) {
                $issues[] = 'Course and Year do not exist in the confirmed reference data.';
            }
            if ($block !== '' && $courseInput !== '' && $year > 0 && empty($reference['blocks'][$courseKey][$block])) {
                $issues[] = 'This Block/Course/Year combination is not in the confirmed reference data.';
            }

            $programId = $catalog['programs'][$programCode] ?? null;
            $yearLevelId = $catalog['years'][$year] ?? null;
            if ($courseInput !== '' && $programId === null) {
                $issues[] = 'Course does not match an active program in the system.';
            }
            if ($year > 0 && $yearLevelId === null) {
                $issues[] = 'Year is not configured in the system.';
            }

            $sectionId = null;
            $sectionCode = '';
            if ($programId !== null && $yearLevelId !== null && $block !== '') {
                $sectionKey = $programId . ':' . $yearLevelId . ':' . $block;
                $sectionId = $catalog['sections'][$sectionKey] ?? null;
                $sectionCode = $programCode . '-' . $year . $block;
                if ($sectionId === null) {
                    $notes[] = 'A matching active section ' . $sectionCode . ' will be created or activated during import.';
                }
            }

            if ($nameParts !== null && $courseInput !== '' && $year > 0 && $block !== '') {
                $nameKey = bulkImportNameKey($name);
                $duplicateKey = implode('|', [$nameKey, $programCode, (string)$year, $block]);
                if (isset($catalog['students'][$duplicateKey]) || isset($seen[$duplicateKey])) {
                    $issues[] = 'Duplicate student with the same Course, Year, and Block.';
                }
                $seen[$duplicateKey] = true;
            }

            $display += [
                'first_name' => $nameParts['first_name'] ?? '',
                'middle_name' => $nameParts['middle_name'] ?? '',
                'last_name' => $nameParts['last_name'] ?? '',
                'program_code' => $programCode,
                'program_id' => $programId,
                'year_number' => $year,
                'year_level_id' => $yearLevelId,
                'section_code' => $sectionCode,
                'valid' => $issues === [],
                'issues' => $issues,
                'notes' => $notes,
            ];
        } else {
            $name = $get('Instructor Name');
            $subjectInput = $get('Subject Code');
            $courseInput = bulkImportNormalize($get('Course'));
            $block = bulkImportNormalize($get('Block'));
            $display += ['name' => $name, 'subject' => $subjectInput, 'course' => $courseInput, 'block' => $block];

            if ($name === '') {
                $issues[] = 'Instructor Name is required.';
            }
            if ($subjectInput === '') {
                $issues[] = 'Subject Code is required.';
            }
            if ($courseInput === '') {
                $issues[] = 'Course is required.';
            }
            if ($block === '') {
                $issues[] = 'Block is required.';
            }

            $nameParts = bulkImportSplitName($name);
            if ($name !== '' && $nameParts === null) {
                $issues[] = 'Enter at least a first and last name.';
            }

            $courseKey = bulkImportNormalize($courseInput);
            $blockKey = bulkImportNormalize($block);
            $subjectKey = bulkImportNormalize($subjectInput);
            $matchedAssignment = $reference['assignments'][$courseKey][$blockKey][$subjectKey] ?? null;
            if ($courseInput !== '' && empty($reference['courses'][$courseKey])) {
                $issues[] = 'Course does not exist in the confirmed reference data.';
            } elseif ($courseInput !== '' && $block !== '' && empty($reference['blocks'][$courseKey][$blockKey])) {
                $issues[] = 'This Block/Course combination is not in the confirmed reference data.';
            } elseif ($subjectInput !== '' && $matchedAssignment === null) {
                $issues[] = 'Subject Code does not match this Course and Block in the confirmed reference data.';
            }

            $nameKey = bulkImportNameKey($name);
            $existingInstructorIds = $catalog['instructors'][$nameKey] ?? [];
            if (count($existingInstructorIds) > 1) {
                $issues[] = 'More than one existing instructor has this name; resolve the duplicate before importing.';
            } elseif (count($existingInstructorIds) === 1) {
                $notes[] = 'Existing instructor record will be reused.';
            }

            if ($matchedAssignment !== null && $nameParts !== null) {
                $canonicalSubject = (string)$matchedAssignment['subject_code'];
                $canonicalCourse = (string)$matchedAssignment['course_label'];
                $canonicalBlock = (string)$matchedAssignment['block_name'];
                $duplicateKey = implode('|', [
                    $nameKey,
                    bulkImportNormalize($canonicalSubject),
                    bulkImportNormalize($canonicalCourse),
                    bulkImportNormalize($canonicalBlock),
                ]);
                if (isset($catalog['assignments'][$duplicateKey]) || isset($seen[$duplicateKey])) {
                    $issues[] = 'Duplicate instructor teaching assignment.';
                }
                $seen[$duplicateKey] = true;
                $display['subject_code'] = $canonicalSubject;
                $display['course_label'] = $canonicalCourse;
                $display['block_name'] = $canonicalBlock;
            }

            $display += [
                'first_name' => $nameParts['first_name'] ?? '',
                'middle_name' => $nameParts['middle_name'] ?? '',
                'last_name' => $nameParts['last_name'] ?? '',
                'name_key' => $nameKey,
                'valid' => $issues === [],
                'issues' => $issues,
                'notes' => $notes,
            ];
        }

        $preview[] = $display;
    }

    return $preview;
}

function bulkImportEnsureSection(PDO $pdo, string $driver, int $programId, int $yearLevelId, string $programCode, int $yearNumber, string $block): int
{
    $sectionCode = $programCode . '-' . $yearNumber . $block;
    $find = $pdo->prepare("SELECT id FROM sections WHERE program_id = ? AND year_level_id = ? AND UPPER(section_name) = ? AND status = 'ACTIVE' LIMIT 1");
    $find->execute([$programId, $yearLevelId, $block]);
    $existingId = $find->fetchColumn();
    if ($existingId !== false) {
        return (int)$existingId;
    }

    if ($driver === 'pgsql') {
        $insert = $pdo->prepare("
            INSERT INTO sections (program_id, year_level_id, section_name, section_code, capacity, status)
            VALUES (?, ?, ?, ?, 40, 'ACTIVE')
            ON CONFLICT (section_code) DO UPDATE SET status = 'ACTIVE'
        ");
    } else {
        $insert = $pdo->prepare("
            INSERT INTO sections (program_id, year_level_id, section_name, section_code, capacity, status)
            VALUES (?, ?, ?, ?, 40, 'ACTIVE')
            ON DUPLICATE KEY UPDATE status = 'ACTIVE'
        ");
    }
    $insert->execute([$programId, $yearLevelId, $block, $sectionCode]);
    $findCode = $pdo->prepare('SELECT id FROM sections WHERE section_code = ? LIMIT 1');
    $findCode->execute([$sectionCode]);
    $sectionId = $findCode->fetchColumn();
    if ($sectionId === false) {
        throw new RuntimeException('Could not create or find section ' . $sectionCode . '.');
    }

    return (int)$sectionId;
}

function bulkImportSave(PDO $pdo, string $driver, string $type, array $rows): array
{
    $pdo->beginTransaction();
    try {
        if ($type === 'students') {
            $insertStudent = $pdo->prepare("
                INSERT INTO students (
                    student_number, first_name, middle_name, last_name,
                    program_id, year_level_id, section_id, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'ACTIVE')
            ");

            foreach ($rows as $row) {
                $programId = (int)$row['program_id'];
                $yearLevelId = (int)$row['year_level_id'];
                $yearNumber = (int)$row['year_number'];
                $sectionId = bulkImportEnsureSection(
                    $pdo,
                    $driver,
                    $programId,
                    $yearLevelId,
                    (string)$row['program_code'],
                    $yearNumber,
                    (string)$row['block']
                );
                $insertStudent->execute([
                    (string)$row['student_number'],
                    (string)$row['first_name'],
                    (string)$row['middle_name'] !== '' ? (string)$row['middle_name'] : null,
                    (string)$row['last_name'],
                    $programId,
                    $yearLevelId,
                    $sectionId,
                ]);
            }

            $pdo->commit();
            return ['students' => count($rows), 'instructors' => 0, 'assignments' => 0];
        }

        $instructorIds = [];
        foreach ($pdo->query('SELECT id, first_name, middle_name, last_name FROM instructors')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $name = bulkImportNameKey(implode(' ', array_filter([
                (string)($row['first_name'] ?? ''),
                (string)($row['middle_name'] ?? ''),
                (string)($row['last_name'] ?? ''),
            ], static fn($part): bool => trim($part) !== '')));
            if ($name !== '') {
                $instructorIds[$name][] = (int)$row['id'];
            }
        }

        $insertInstructor = $pdo->prepare($driver === 'pgsql'
            ? "INSERT INTO instructors (first_name, middle_name, last_name, employment_status, status) VALUES (?, ?, ?, 'FULL_TIME', 'ACTIVE') RETURNING id"
            : "INSERT INTO instructors (first_name, middle_name, last_name, employment_status, status) VALUES (?, ?, ?, 'FULL_TIME', 'ACTIVE')"
        );
        $insertAssignment = $pdo->prepare("
            INSERT INTO instructor_teaching_assignments (instructor_id, subject_code, course_label, block_name)
            VALUES (?, ?, ?, ?)
        ");

        $createdInstructorNames = [];
        $createdCount = 0;
        foreach ($rows as $row) {
            $nameKey = (string)$row['name_key'];
            if (isset($createdInstructorNames[$nameKey])) {
                $instructorId = $createdInstructorNames[$nameKey];
            } elseif (count($instructorIds[$nameKey] ?? []) === 1) {
                $instructorId = $instructorIds[$nameKey][0];
            } elseif (!empty($instructorIds[$nameKey])) {
                throw new RuntimeException('Instructor name became ambiguous before import; refresh the preview and try again.');
            } else {
                $insertInstructor->execute([
                    (string)$row['first_name'],
                    (string)$row['middle_name'] !== '' ? (string)$row['middle_name'] : null,
                    (string)$row['last_name'],
                ]);
                $instructorId = $driver === 'pgsql'
                    ? (int)$insertInstructor->fetchColumn()
                    : (int)$pdo->lastInsertId();
                if ($driver === 'pgsql' && $instructorId <= 0) {
                    $selectId = $pdo->prepare("
                        SELECT id FROM instructors
                        WHERE UPPER(first_name) = UPPER(?) AND UPPER(last_name) = UPPER(?)
                        ORDER BY id DESC LIMIT 1
                    ");
                    $selectId->execute([(string)$row['first_name'], (string)$row['last_name']]);
                    $instructorId = (int)$selectId->fetchColumn();
                }
                if ($instructorId <= 0) {
                    throw new RuntimeException('Could not retrieve the new instructor record.');
                }
                $createdInstructorNames[$nameKey] = $instructorId;
                $createdCount++;
            }

            $insertAssignment->execute([
                $instructorId,
                (string)$row['subject_code'],
                (string)$row['course_label'],
                (string)$row['block_name'],
            ]);
        }

        $pdo->commit();
        return ['students' => 0, 'instructors' => $createdCount, 'assignments' => count($rows)];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

$successMessage = '';
if (isset($_SESSION['bulk_import_flash']) && is_array($_SESSION['bulk_import_flash'])) {
    $successMessage = (string)($_SESSION['bulk_import_flash']['message'] ?? '');
    unset($_SESSION['bulk_import_flash']);
}
$pageError = '';
$preview = null;

if (isset($_GET['template'])) {
    $templateType = strtolower(trim((string)$_GET['template']));
    if (!in_array($templateType, ['students', 'instructors'], true)) {
        http_response_code(400);
        exit('Unknown template type.');
    }

    $headers = $templateType === 'students'
        ? ['Student Number', 'Student Name', 'Block', 'Course', 'Year']
        : ['Instructor Name', 'Subject Code', 'Course', 'Block'];
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $templateType . '-import-template.csv"');
    $output = fopen('php://output', 'wb');
    fputcsv($output, $headers);
    fclose($output);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'preview') {
        try {
            $rawRows = bulkImportReadFile($_FILES['import_file'] ?? []);
            if (count($rawRows) < 2) {
                throw new RuntimeException('The file must include a header row and at least one data row.');
            }
            $headerMap = bulkImportHeaderMap($rawRows[0]['values'], $type);
            $reference = bulkImportReference();
            $previewRows = bulkImportValidate($pdo, $type, $rawRows, $headerMap, $reference);
            $token = bin2hex(random_bytes(24));
            $preview = [
                'type' => $type,
                'token' => $token,
                'expires' => time() + 900,
                'rows' => $previewRows,
            ];
            $_SESSION['bulk_import_preview'] = $preview;
        } catch (Throwable $error) {
            $pageError = $error->getMessage();
        }
    } elseif ($action === 'commit') {
        $stored = $_SESSION['bulk_import_preview'] ?? null;
        $submittedToken = (string)($_POST['preview_token'] ?? '');
        if (!is_array($stored)
            || ($stored['type'] ?? '') !== $type
            || (int)($stored['expires'] ?? 0) < time()
            || !hash_equals((string)($stored['token'] ?? ''), $submittedToken)) {
            $pageError = 'This preview expired or is no longer valid. Upload the file again.';
            unset($_SESSION['bulk_import_preview']);
        } else {
            $rows = $stored['rows'] ?? [];
            $hasErrors = false;
            foreach ($rows as $row) {
                if (empty($row['valid'])) {
                    $hasErrors = true;
                    break;
                }
            }

            if ($hasErrors || $rows === []) {
                $pageError = 'Fix every flagged row and upload the corrected file before saving.';
            } else {
                try {
                    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                    $saved = bulkImportSave($pdo, $driver, $type, $rows);
                    unset($_SESSION['bulk_import_preview']);
                    $message = $type === 'students'
                        ? $saved['students'] . ' official student roster record(s) imported.'
                        : $saved['assignments'] . ' teaching assignment(s) imported; ' . $saved['instructors'] . ' new instructor record(s) created.';
                    $_SESSION['bulk_import_flash'] = ['message' => $message];
                    header('Location: import-data.php?type=' . rawurlencode($type));
                    exit;
                } catch (Throwable $error) {
                    $pageError = 'Import was rolled back. ' . $error->getMessage();
                }
            }
        }
    }
}

if ($preview === null) {
    $stored = $_SESSION['bulk_import_preview'] ?? null;
    if (is_array($stored)
        && ($stored['type'] ?? '') === $type
        && (int)($stored['expires'] ?? 0) >= time()) {
        $preview = $stored;
    } elseif (is_array($stored)) {
        unset($_SESSION['bulk_import_preview']);
    }
}

$readyCount = 0;
$issueCount = 0;
if (is_array($preview)) {
    foreach ($preview['rows'] as $row) {
        if (!empty($row['valid'])) {
            $readyCount++;
        } else {
            $issueCount++;
        }
    }
}

$pageTitle = $type === 'students' ? 'Import Students' : 'Import Instructors';
$backPage = $type === 'students' ? 'students.php' : 'instructors.php';
$example = $type === 'students'
    ? 'Example: 20-0075, Juan Dela Cruz, A, BSIT, 1'
    : 'Example: Maria Santos, IT 17, BSIT 3, A';
?>
<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../config/speed-insights.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= bulkImportEscape($pageTitle) ?> | PITA Smart Scheduler</title>
    <link rel="icon" href="../img/pita.ico">
    <link rel="stylesheet" href="../bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/style.min.css">
    <link rel="stylesheet" href="../css/admin-theme.min.css?v=2">
    <style>
        .import-shell{max-width:1180px;margin:0 auto;padding:26px 18px 50px}
        .import-head{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin-bottom:22px}
        .import-head h1{margin:0;color:#012970;font-size:clamp(25px,3vw,34px);font-weight:750}
        .import-head p{margin:7px 0 0;color:#66758a}
        .import-actions{display:flex;flex-wrap:wrap;gap:10px}
        .import-card{background:#fff;border:1px solid #e2e9f2;border-radius:16px;padding:22px;box-shadow:0 12px 32px rgba(18,45,78,.06);margin-bottom:18px}
        .import-type-tabs{display:flex;gap:10px;margin-bottom:18px}
        .import-type-tabs a{border:1px solid #d5deea;border-radius:999px;padding:8px 15px;color:#244260;text-decoration:none;font-weight:650}
        .import-type-tabs a.active{background:#e9f2ff;border-color:#81aee8;color:#12437b}
        .import-template-note{color:#65758a;font-size:14px}
        .import-preview-wrap{overflow:auto}
        .import-preview-table{min-width:780px}
        .import-status{white-space:normal;min-width:260px}
        .import-help{font-size:13px;color:#69788c}
        @media(max-width:760px){.import-head{align-items:flex-start;flex-direction:column}.import-card{padding:17px}.import-type-tabs{flex-wrap:wrap}}
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/admin-header.php'; ?>
<main id="main" class="main">
    <div class="import-shell">
        <div class="import-head">
            <div>
                <p class="text-uppercase small fw-bold text-primary mb-1">People / Bulk import</p>
                <h1><?= bulkImportEscape($pageTitle) ?></h1>
                <p>Upload a CSV or Excel workbook, review every row, then save the import.</p>
            </div>
            <div class="import-actions">
                <a class="btn btn-outline-secondary" href="<?= bulkImportEscape($backPage) ?>">Back to manual entry</a>
                <a class="btn btn-outline-primary" href="import-data.php?template=<?= bulkImportEscape($type) ?>">
                    <i class="bi bi-download" aria-hidden="true"></i> Download CSV template
                </a>
            </div>
        </div>

        <div class="import-type-tabs" aria-label="Choose import type">
            <a class="<?= $type === 'students' ? 'active' : '' ?>" href="import-data.php?type=students">Students</a>
            <a class="<?= $type === 'instructors' ? 'active' : '' ?>" href="import-data.php?type=instructors">Instructors</a>
        </div>

        <?php if ($successMessage !== ''): ?>
            <div class="alert alert-success" role="status"><?= bulkImportEscape($successMessage) ?></div>
        <?php endif; ?>
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= bulkImportEscape($pageError) ?></div>
        <?php endif; ?>

        <section class="import-card" aria-labelledby="upload-title">
            <h2 id="upload-title" class="h5 text-primary">1. Choose a file</h2>
            <p class="import-help mb-3">
                <?= $type === 'students'
                    ? 'Required columns: Student Number, Student Name, Block, Course, Year. Use the official student ID (00-0000 format). Course is the program code (for example BSIT); enter the year separately.'
                    : 'Required columns: Instructor Name, Subject Code, Course, Block. Course includes its year, as in BSIT 3.'
                ?>
                <?= bulkImportEscape($example) ?>.
                The template contains the exact required headers.
            </p>
            <form method="post" enctype="multipart/form-data" action="import-data.php?type=<?= bulkImportEscape($type) ?>">
                <input type="hidden" name="type" value="<?= bulkImportEscape($type) ?>">
                <input type="hidden" name="action" value="preview">
                <div class="row align-items-end g-3">
                    <div class="col-lg-8">
                        <label for="importFile" class="form-label fw-semibold">CSV or Excel file (.csv, .xlsx)</label>
                        <input id="importFile" class="form-control" type="file" name="import_file" accept=".csv,.xlsx" required>
                        <div class="form-text">Maximum 500 rows and 2 MB. Excel imports read the first worksheet.</div>
                    </div>
                    <div class="col-lg-4 d-grid">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-eye" aria-hidden="true"></i> Preview rows</button>
                    </div>
                </div>
            </form>
        </section>

        <?php if (is_array($preview)): ?>
            <section class="import-card" aria-labelledby="preview-title">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <h2 id="preview-title" class="h5 text-primary mb-1">2. Review before saving</h2>
                        <p class="mb-0 text-muted"><?= count($preview['rows']) ?> row(s) · <?= $readyCount ?> ready · <?= $issueCount ?> with errors</p>
                    </div>
                    <?php if ($issueCount > 0): ?>
                        <span class="badge text-bg-danger">Correct the file and preview it again</span>
                    <?php else: ?>
                        <span class="badge text-bg-success">All rows passed validation</span>
                    <?php endif; ?>
                </div>

                <div class="import-preview-wrap">
                    <table class="table table-sm table-hover align-middle import-preview-table">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">Row</th>
                                <?php if ($type === 'students'): ?>
                                    <th scope="col">Student Number</th><th scope="col">Student Name</th><th scope="col">Block</th><th scope="col">Course</th><th scope="col">Year</th>
                                <?php else: ?>
                                    <th scope="col">Instructor Name</th><th scope="col">Subject Code</th><th scope="col">Course</th><th scope="col">Block</th>
                                <?php endif; ?>
                                <th scope="col">Validation</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($preview['rows'] as $row): ?>
                                <tr class="<?= empty($row['valid']) ? 'table-danger' : (!empty($row['notes']) ? 'table-warning' : '') ?>">
                                    <td><?= (int)$row['line'] ?></td>
                                    <?php if ($type === 'students'): ?>
                                        <td><?= bulkImportEscape($row['student_number'] ?? '') ?></td>
                                    <?php endif; ?>
                                    <td><?= bulkImportEscape($row['name'] ?? '') ?></td>
                                    <?php if ($type === 'students'): ?>
                                        <td><?= bulkImportEscape($row['block'] ?? '') ?></td>
                                        <td><?= bulkImportEscape($row['course'] ?? '') ?></td>
                                        <td><?= bulkImportEscape($row['year'] ?? '') ?></td>
                                    <?php else: ?>
                                        <td><?= bulkImportEscape($row['subject'] ?? '') ?></td>
                                        <td><?= bulkImportEscape($row['course'] ?? '') ?></td>
                                        <td><?= bulkImportEscape($row['block'] ?? '') ?></td>
                                    <?php endif; ?>
                                    <td class="import-status">
                                        <?php if (!empty($row['issues'])): ?>
                                            <span class="text-danger"><?= bulkImportEscape(implode(' ', $row['issues'])) ?></span>
                                        <?php elseif (!empty($row['notes'])): ?>
                                            <span class="text-warning-emphasis"><?= bulkImportEscape(implode(' ', $row['notes'])) ?></span>
                                        <?php else: ?>
                                            <span class="text-success">Ready</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($issueCount === 0 && $readyCount > 0): ?>
                    <form method="post" action="import-data.php?type=<?= bulkImportEscape($type) ?>" class="mt-3">
                        <input type="hidden" name="type" value="<?= bulkImportEscape($type) ?>">
                        <input type="hidden" name="action" value="commit">
                        <input type="hidden" name="preview_token" value="<?= bulkImportEscape($preview['token']) ?>">
                        <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle" aria-hidden="true"></i> Save <?= $readyCount ?> row(s)</button>
                    </form>
                <?php else: ?>
                    <p class="mb-0 mt-3 text-muted">No rows have been saved. Correct the errors, then upload the revised file for a new preview.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="import-card">
            <h2 class="h6 text-primary">Validation and records</h2>
            <ul class="mb-0">
                <li>Student roster imports require each official, unique student number. Duplicate IDs and duplicate students are flagged before saving.</li>
                <li>Course/block combinations and instructor subject assignments are checked against the confirmed reference data.</li>
                <li>Student records are linked to the matching program, year, and block. A missing section is created during import with capacity 40.</li>
                <li>Existing instructor names are reused when there is one exact name match; a duplicate instructor name in the database is flagged.</li>
                <li>Manual Add Student and Add Instructor forms remain available on their existing pages.</li>
            </ul>
        </section>
    </div>
</main>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>
</body>
</html>
