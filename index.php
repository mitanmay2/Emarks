<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function respond(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function requestData(): array
{
    $rawBody = file_get_contents('php://input');
    $body = [];

    if ($rawBody !== false && trim($rawBody) !== '') {
        $decoded = json_decode($rawBody, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            respond([
                'success' => false,
                'message' => 'Invalid JSON payload.',
            ], 400);
        }

        if (is_array($decoded)) {
            $body = $decoded;
        }
    }

    return array_merge($_GET, $_POST, $body);
}

function databaseName(): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
        respond([
            'success' => false,
            'message' => 'DB_NAME may only contain letters, numbers, and underscores.',
        ], 500);
    }

    return DB_NAME;
}

function connection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT);
        $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        $dbName = databaseName();
        $pdo->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $dbName
        ));
        $pdo->exec(sprintf('USE `%s`', $dbName));
        ensureSchema($pdo);
    } catch (Throwable $exception) {
        respond([
            'success' => false,
            'message' => 'Unable to connect to MySQL.',
            'error' => $exception->getMessage(),
        ], 500);
    }

    return $pdo;
}

function ensureSchema(PDO $pdo): void
{
    static $schemaReady = false;

    if ($schemaReady) {
        return;
    }

    $tableExists = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
    if ($tableExists === false) {
        $schema = file_get_contents(__DIR__ . '/../database/schema.sql');
        if ($schema === false) {
            respond([
                'success' => false,
                'message' => 'Unable to read the schema file.',
            ], 500);
        }

        $pdo->exec($schema);
    }

    $schemaReady = true;
}

function stringOrNull(array $source, string $key): ?string
{
    if (!array_key_exists($key, $source)) {
        return null;
    }

    $value = trim((string) $source[$key]);
    return $value === '' ? null : $value;
}

function requiredString(array $source, string $key, string $label): string
{
    $value = stringOrNull($source, $key);
    if ($value === null) {
        throw new InvalidArgumentException($label . ' is required.');
    }

    return $value;
}

function intValue(array $source, string $key, int $default = 0): int
{
    return array_key_exists($key, $source) ? (int) $source[$key] : $default;
}

function floatValue(array $source, string $key, float $default = 0.0): float
{
    return array_key_exists($key, $source) ? (float) $source[$key] : $default;
}

function normalizeDateTime(?string $value): string
{
    if ($value === null || trim($value) === '') {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    try {
        return (new DateTimeImmutable($value))->format('Y-m-d H:i:s');
    } catch (Throwable $exception) {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}

function decodeJsonArray(?string $value): array
{
    if ($value === null || trim($value) === '') {
        return [];
    }

    $decoded = json_decode($value, true);
    return is_array($decoded) ? array_values($decoded) : [];
}

function encodeJson(array $value): string
{
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';
}

function hasSeedData(PDO $pdo): bool
{
    foreach (['users', 'students', 'subjects', 'marks', 'academic_years'] as $table) {
        $count = (int) $pdo->query(sprintf('SELECT COUNT(*) FROM `%s`', $table))->fetchColumn();
        if ($count > 0) {
            return true;
        }
    }

    return false;
}

function clearSeedTables(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

    foreach ([
        'marks',
        'faculty_subjects',
        'face_profiles',
        'audit_logs',
        'academic_year_semesters',
        'faculty',
        'students',
        'subjects',
        'classes',
        'grading_scheme',
        'assessment_types',
        'academic_years',
        'users',
    ] as $table) {
        $pdo->exec(sprintf('DELETE FROM `%s`', $table));
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

function upsertClass(PDO $pdo, array $class): array
{
    $record = [
        'id' => requiredString($class, 'id', 'Class id'),
        'name' => requiredString($class, 'name', 'Class name'),
        'grade' => intValue($class, 'grade'),
        'section' => strtoupper(requiredString($class, 'section', 'Section')),
        'students' => intValue($class, 'students', intValue($class, 'studentsCount', 0)),
    ];

    $statement = $pdo->prepare(
        'INSERT INTO classes (id, name, grade, section, students_count)
         VALUES (:id, :name, :grade, :section, :students_count)
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           grade = VALUES(grade),
           section = VALUES(section),
           students_count = VALUES(students_count)'
    );
    $statement->execute([
        ':id' => $record['id'],
        ':name' => $record['name'],
        ':grade' => $record['grade'],
        ':section' => $record['section'],
        ':students_count' => $record['students'],
    ]);

    return $record;
}

function upsertSubject(PDO $pdo, array $subject): array
{
    $record = [
        'id' => requiredString($subject, 'id', 'Subject id'),
        'name' => requiredString($subject, 'name', 'Subject name'),
        'code' => strtoupper(requiredString($subject, 'code', 'Subject code')),
    ];

    $statement = $pdo->prepare(
        'INSERT INTO subjects (id, name, code)
         VALUES (:id, :name, :code)
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           code = VALUES(code)'
    );
    $statement->execute([
        ':id' => $record['id'],
        ':name' => $record['name'],
        ':code' => $record['code'],
    ]);

    return $record;
}

function upsertStudent(PDO $pdo, array $student): array
{
    $record = [
        'id' => requiredString($student, 'id', 'Student id'),
        'name' => requiredString($student, 'name', 'Student name'),
        'prn' => requiredString($student, 'prn', 'PRN'),
        'academicYear' => requiredString($student, 'academicYear', 'Academic year'),
        'currentSemester' => intValue($student, 'currentSemester'),
        'email' => stringOrNull($student, 'email'),
    ];

    $statement = $pdo->prepare(
        'INSERT INTO students (id, name, prn, academic_year, current_semester, email)
         VALUES (:id, :name, :prn, :academic_year, :current_semester, :email)
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           prn = VALUES(prn),
           academic_year = VALUES(academic_year),
           current_semester = VALUES(current_semester),
           email = VALUES(email)'
    );
    $statement->execute([
        ':id' => $record['id'],
        ':name' => $record['name'],
        ':prn' => $record['prn'],
        ':academic_year' => $record['academicYear'],
        ':current_semester' => $record['currentSemester'],
        ':email' => $record['email'],
    ]);

    return $record;
}

function upsertFaculty(PDO $pdo, array $faculty): array
{
    $record = [
        'id' => requiredString($faculty, 'id', 'Faculty id'),
        'name' => requiredString($faculty, 'name', 'Faculty name'),
        'department' => stringOrNull($faculty, 'department'),
        'email' => stringOrNull($faculty, 'email'),
        'subjects' => array_values(array_filter(
            is_array($faculty['subjects'] ?? null) ? $faculty['subjects'] : [],
            static fn ($subject) => trim((string) $subject) !== ''
        )),
    ];

    $statement = $pdo->prepare(
        'INSERT INTO faculty (id, name, department, email)
         VALUES (:id, :name, :department, :email)
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           department = VALUES(department),
           email = VALUES(email)'
    );
    $statement->execute([
        ':id' => $record['id'],
        ':name' => $record['name'],
        ':department' => $record['department'],
        ':email' => $record['email'],
    ]);

    $pdo->prepare('DELETE FROM faculty_subjects WHERE faculty_id = :faculty_id')
        ->execute([':faculty_id' => $record['id']]);

    if ($record['subjects'] !== []) {
        $subjectStatement = $pdo->prepare(
            'INSERT INTO faculty_subjects (faculty_id, subject_name)
             VALUES (:faculty_id, :subject_name)'
        );

        foreach ($record['subjects'] as $subjectName) {
            $subjectStatement->execute([
                ':faculty_id' => $record['id'],
                ':subject_name' => trim((string) $subjectName),
            ]);
        }
    }

    return $record;
}

function saveMarksBatch(PDO $pdo, array $payload): int
{
    $subject = requiredString($payload, 'subject', 'Subject');
    $assessment = requiredString($payload, 'assessment', 'Assessment');
    $semester = intValue($payload, 'semesterId');
    $defaultMaxMarks = floatValue($payload, 'maxMarks', 100.0);
    $entries = $payload['entries'] ?? null;

    if (!is_array($entries) || $entries === []) {
        throw new InvalidArgumentException('At least one marks entry is required.');
    }

    $statement = $pdo->prepare(
        'INSERT INTO marks (student_id, subject, assessment_type, marks, max_marks, semester, entry_date)
         VALUES (:student_id, :subject, :assessment_type, :marks, :max_marks, :semester, :entry_date)
         ON DUPLICATE KEY UPDATE
           marks = VALUES(marks),
           max_marks = VALUES(max_marks),
           entry_date = VALUES(entry_date)'
    );

    $savedCount = 0;

    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $studentId = requiredString($entry, 'studentId', 'Student id');
        $marks = floatValue($entry, 'marks');
        $maxMarks = floatValue($entry, 'maxMarks', $defaultMaxMarks);

        if ($marks < 0 || $marks > $maxMarks) {
            throw new InvalidArgumentException(
                sprintf('Marks for %s must be between 0 and %s.', $studentId, $maxMarks)
            );
        }

        $statement->execute([
            ':student_id' => $studentId,
            ':subject' => $subject,
            ':assessment_type' => $assessment,
            ':marks' => $marks,
            ':max_marks' => $maxMarks,
            ':semester' => $semester,
            ':entry_date' => normalizeDateTime(stringOrNull($entry, 'entryDate')),
        ]);

        $savedCount++;
    }

    return $savedCount;
}

function writeAuditLog(PDO $pdo, array $log): array
{
    $record = [
        'timestamp' => normalizeDateTime(stringOrNull($log, 'timestamp')),
        'user' => requiredString($log, 'user', 'User'),
        'action' => requiredString($log, 'action', 'Action'),
        'details' => requiredString($log, 'details', 'Details'),
    ];

    $statement = $pdo->prepare(
        'INSERT INTO audit_logs (event_time, user_name, action_name, details)
         VALUES (:event_time, :user_name, :action_name, :details)'
    );
    $statement->execute([
        ':event_time' => $record['timestamp'],
        ':user_name' => $record['user'],
        ':action_name' => $record['action'],
        ':details' => $record['details'],
    ]);

    return $record;
}

function saveFaceProfile(PDO $pdo, string $email, array $profile): array
{
    $record = [
        'id' => stringOrNull($profile, 'id') ?? ('face_' . time()),
        'timestamp' => normalizeDateTime(stringOrNull($profile, 'timestamp')),
        'user' => stringOrNull($profile, 'user') ?? $email,
        'features' => is_array($profile['features'] ?? null) ? array_values($profile['features']) : [],
    ];

    $statement = $pdo->prepare(
        'INSERT INTO face_profiles (email, profile_id, user_name, recorded_at, features_json)
         VALUES (:email, :profile_id, :user_name, :recorded_at, :features_json)
         ON DUPLICATE KEY UPDATE
           profile_id = VALUES(profile_id),
           user_name = VALUES(user_name),
           recorded_at = VALUES(recorded_at),
           features_json = VALUES(features_json)'
    );
    $statement->execute([
        ':email' => $email,
        ':profile_id' => $record['id'],
        ':user_name' => $record['user'],
        ':recorded_at' => $record['timestamp'],
        ':features_json' => encodeJson($record['features']),
    ]);

    return $record;
}

function deleteById(PDO $pdo, string $table, string $idField, string $idValue): void
{
    $statement = $pdo->prepare(sprintf('DELETE FROM `%s` WHERE `%s` = :id', $table, $idField));
    $statement->execute([':id' => $idValue]);
}

function authenticateUser(PDO $pdo, string $email, string $password): ?array
{
    $statement = $pdo->prepare(
        'SELECT email, password, role, name, department
         FROM users
         WHERE LOWER(email) = LOWER(:email)
         LIMIT 1'
    );
    $statement->execute([':email' => $email]);
    $user = $statement->fetch();

    if (!$user || (string) $user['password'] !== $password) {
        return null;
    }

    return [
        'email' => $user['email'],
        'password' => $user['password'],
        'role' => $user['role'],
        'name' => $user['name'],
        'department' => $user['department'],
    ];
}

function seedDefaults(PDO $pdo, array $data): void
{
    clearSeedTables($pdo);

    $userStatement = $pdo->prepare(
        'INSERT INTO users (email, password, role, name, department)
         VALUES (:email, :password, :role, :name, :department)'
    );
    foreach (($data['users'] ?? []) as $user) {
        if (!is_array($user)) {
            continue;
        }

        $userStatement->execute([
            ':email' => requiredString($user, 'email', 'User email'),
            ':password' => requiredString($user, 'password', 'User password'),
            ':role' => requiredString($user, 'role', 'User role'),
            ':name' => requiredString($user, 'name', 'User name'),
            ':department' => stringOrNull($user, 'department'),
        ]);
    }

    $yearStatement = $pdo->prepare(
        'INSERT INTO academic_years (id, name, sort_order)
         VALUES (:id, :name, :sort_order)'
    );
    $semesterStatement = $pdo->prepare(
        'INSERT INTO academic_year_semesters (academic_year_id, sem, subjects_json)
         VALUES (:academic_year_id, :sem, :subjects_json)'
    );
    foreach (($data['academicYears'] ?? []) as $index => $year) {
        if (!is_array($year)) {
            continue;
        }

        $yearId = requiredString($year, 'id', 'Academic year id');
        $yearStatement->execute([
            ':id' => $yearId,
            ':name' => requiredString($year, 'name', 'Academic year name'),
            ':sort_order' => $index,
        ]);

        foreach (($year['semesters'] ?? []) as $semester) {
            if (!is_array($semester)) {
                continue;
            }

            $semesterStatement->execute([
                ':academic_year_id' => $yearId,
                ':sem' => intValue($semester, 'sem'),
                ':subjects_json' => encodeJson(
                    is_array($semester['subjects'] ?? null) ? $semester['subjects'] : []
                ),
            ]);
        }
    }

    $assessmentStatement = $pdo->prepare(
        'INSERT INTO assessment_types (type, max_marks, weightage, sort_order)
         VALUES (:type, :max_marks, :weightage, :sort_order)'
    );
    foreach (($data['assessmentTypes'] ?? []) as $index => $type) {
        if (!is_array($type)) {
            continue;
        }

        $assessmentStatement->execute([
            ':type' => requiredString($type, 'type', 'Assessment type'),
            ':max_marks' => floatValue($type, 'maxMarks'),
            ':weightage' => floatValue($type, 'weightage'),
            ':sort_order' => $index,
        ]);
    }

    $gradingStatement = $pdo->prepare(
        'INSERT INTO grading_scheme (grade, points, min_marks, sort_order)
         VALUES (:grade, :points, :min_marks, :sort_order)'
    );
    foreach (($data['gradingScheme'] ?? []) as $index => $grade) {
        if (!is_array($grade)) {
            continue;
        }

        $gradingStatement->execute([
            ':grade' => requiredString($grade, 'grade', 'Grade'),
            ':points' => floatValue($grade, 'points'),
            ':min_marks' => floatValue($grade, 'minMarks'),
            ':sort_order' => $index,
        ]);
    }

    foreach (($data['classes'] ?? []) as $class) {
        if (is_array($class)) {
            upsertClass($pdo, $class);
        }
    }

    foreach (($data['subjects'] ?? []) as $subject) {
        if (is_array($subject)) {
            upsertSubject($pdo, $subject);
        }
    }

    foreach (($data['students'] ?? []) as $student) {
        if (is_array($student)) {
            upsertStudent($pdo, $student);
        }
    }

    foreach (($data['faculty'] ?? []) as $faculty) {
        if (is_array($faculty)) {
            upsertFaculty($pdo, $faculty);
        }
    }

    if (!empty($data['marks']) && is_array($data['marks'])) {
        $markStatement = $pdo->prepare(
            'INSERT INTO marks (student_id, subject, assessment_type, marks, max_marks, semester, entry_date)
             VALUES (:student_id, :subject, :assessment_type, :marks, :max_marks, :semester, :entry_date)'
        );

        foreach ($data['marks'] as $mark) {
            if (!is_array($mark)) {
                continue;
            }

            $markStatement->execute([
                ':student_id' => requiredString($mark, 'studentId', 'Mark student id'),
                ':subject' => requiredString($mark, 'subject', 'Mark subject'),
                ':assessment_type' => requiredString($mark, 'assessmentType', 'Assessment type'),
                ':marks' => floatValue($mark, 'marks'),
                ':max_marks' => floatValue($mark, 'maxMarks', 100.0),
                ':semester' => intValue($mark, 'semester'),
                ':entry_date' => normalizeDateTime(stringOrNull($mark, 'entryDate')),
            ]);
        }
    }

    foreach (($data['auditLogs'] ?? []) as $log) {
        if (is_array($log)) {
            writeAuditLog($pdo, $log);
        }
    }

    if (!empty($data['faceData']) && is_array($data['faceData'])) {
        foreach ($data['faceData'] as $email => $profile) {
            if (is_array($profile) && trim((string) $email) !== '') {
                saveFaceProfile($pdo, (string) $email, $profile);
            }
        }
    }
}

function fetchBootstrap(PDO $pdo): array
{
    $users = $pdo->query(
        'SELECT email, password, role, name, department
         FROM users
         ORDER BY name ASC'
    )->fetchAll();

    $counts = [];
    foreach ($pdo->query('SELECT academic_year, COUNT(*) AS total FROM students GROUP BY academic_year') as $row) {
        $counts[$row['academic_year']] = (int) $row['total'];
    }

    $academicYears = [];
    foreach ($pdo->query('SELECT id, name, sort_order FROM academic_years ORDER BY sort_order ASC, name ASC') as $row) {
        $academicYears[$row['id']] = [
            'id' => $row['id'],
            'name' => $row['name'],
            'studentsCount' => $counts[$row['id']] ?? 0,
            'semesters' => [],
        ];
    }

    foreach ($pdo->query(
        'SELECT academic_year_id, sem, subjects_json
         FROM academic_year_semesters
         ORDER BY academic_year_id ASC, sem ASC'
    ) as $row) {
        if (!isset($academicYears[$row['academic_year_id']])) {
            continue;
        }

        $academicYears[$row['academic_year_id']]['semesters'][] = [
            'sem' => (int) $row['sem'],
            'subjects' => decodeJsonArray($row['subjects_json']),
        ];
    }

    $assessmentTypes = $pdo->query(
        'SELECT type, max_marks, weightage
         FROM assessment_types
         ORDER BY sort_order ASC, type ASC'
    )->fetchAll();
    $assessmentTypes = array_map(static function (array $row): array {
        return [
            'type' => $row['type'],
            'maxMarks' => (float) $row['max_marks'],
            'weightage' => (float) $row['weightage'],
        ];
    }, $assessmentTypes);

    $gradingScheme = $pdo->query(
        'SELECT grade, points, min_marks
         FROM grading_scheme
         ORDER BY sort_order ASC, min_marks DESC'
    )->fetchAll();
    $gradingScheme = array_map(static function (array $row): array {
        return [
            'grade' => $row['grade'],
            'points' => (float) $row['points'],
            'minMarks' => (float) $row['min_marks'],
        ];
    }, $gradingScheme);

    $classes = $pdo->query(
        'SELECT id, name, grade, section, students_count
         FROM classes
         ORDER BY grade ASC, section ASC, name ASC'
    )->fetchAll();
    $classes = array_map(static function (array $row): array {
        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'grade' => (int) $row['grade'],
            'section' => $row['section'],
            'students' => (int) $row['students_count'],
        ];
    }, $classes);

    $subjects = $pdo->query(
        'SELECT id, name, code
         FROM subjects
         ORDER BY name ASC'
    )->fetchAll();

    $students = $pdo->query(
        'SELECT id, name, prn, academic_year, current_semester, email
         FROM students
         ORDER BY prn ASC'
    )->fetchAll();
    $students = array_map(static function (array $row): array {
        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'prn' => $row['prn'],
            'academicYear' => $row['academic_year'],
            'currentSemester' => (int) $row['current_semester'],
            'email' => $row['email'],
        ];
    }, $students);

    $facultyRows = $pdo->query(
        'SELECT id, name, department, email
         FROM faculty
         ORDER BY name ASC'
    )->fetchAll();
    $faculty = [];
    foreach ($facultyRows as $row) {
        $faculty[$row['id']] = [
            'id' => $row['id'],
            'name' => $row['name'],
            'department' => $row['department'],
            'email' => $row['email'],
            'subjects' => [],
        ];
    }

    foreach ($pdo->query(
        'SELECT faculty_id, subject_name
         FROM faculty_subjects
         ORDER BY faculty_id ASC, subject_name ASC'
    ) as $row) {
        if (isset($faculty[$row['faculty_id']])) {
            $faculty[$row['faculty_id']]['subjects'][] = $row['subject_name'];
        }
    }

    $marks = $pdo->query(
        'SELECT student_id, subject, assessment_type, marks, max_marks, semester, entry_date
         FROM marks
         ORDER BY semester ASC, subject ASC, student_id ASC'
    )->fetchAll();
    $marks = array_map(static function (array $row): array {
        return [
            'studentId' => $row['student_id'],
            'subject' => $row['subject'],
            'assessmentType' => $row['assessment_type'],
            'marks' => (float) $row['marks'],
            'maxMarks' => (float) $row['max_marks'],
            'semester' => (int) $row['semester'],
            'entryDate' => $row['entry_date'],
        ];
    }, $marks);

    $auditLogs = $pdo->query(
        'SELECT event_time, user_name, action_name, details
         FROM audit_logs
         ORDER BY event_time DESC, id DESC'
    )->fetchAll();
    $auditLogs = array_map(static function (array $row): array {
        return [
            'timestamp' => $row['event_time'],
            'user' => $row['user_name'],
            'action' => $row['action_name'],
            'details' => $row['details'],
        ];
    }, $auditLogs);

    $faceData = [];
    foreach ($pdo->query(
        'SELECT email, profile_id, user_name, recorded_at, features_json
         FROM face_profiles
         ORDER BY email ASC'
    ) as $row) {
        $faceData[$row['email']] = [
            'id' => $row['profile_id'],
            'timestamp' => $row['recorded_at'],
            'user' => $row['user_name'],
            'features' => decodeJsonArray($row['features_json']),
        ];
    }

    return [
        'users' => $users,
        'academicYears' => array_values($academicYears),
        'assessmentTypes' => $assessmentTypes,
        'gradingScheme' => $gradingScheme,
        'classes' => $classes,
        'subjects' => $subjects,
        'students' => $students,
        'faculty' => array_values($faculty),
        'marks' => $marks,
        'auditLogs' => $auditLogs,
        'faceData' => $faceData,
    ];
}

$payload = requestData();
$action = (string) ($payload['action'] ?? 'bootstrap');
$pdo = connection();

try {
    switch ($action) {
        case 'bootstrap':
            $bootstrap = fetchBootstrap($pdo);
            respond([
                'success' => true,
                'data' => $bootstrap,
                'meta' => [
                    'hasData' => (
                        count($bootstrap['users']) > 0 ||
                        count($bootstrap['students']) > 0 ||
                        count($bootstrap['marks']) > 0
                    ),
                ],
            ]);

        case 'seed_defaults':
            $data = $payload['data'] ?? null;
            if (!is_array($data)) {
                throw new InvalidArgumentException('Seed data is required.');
            }

            $force = !empty($payload['force']);
            if (!$force && hasSeedData($pdo)) {
                $bootstrap = fetchBootstrap($pdo);
                respond([
                    'success' => true,
                    'message' => 'Database already contains data. Seed skipped.',
                    'data' => $bootstrap,
                ]);
            }

            $pdo->beginTransaction();
            seedDefaults($pdo, $data);
            $pdo->commit();

            $bootstrap = fetchBootstrap($pdo);
            respond([
                'success' => true,
                'message' => 'Database seeded successfully.',
                'data' => $bootstrap,
            ]);

        case 'login':
            $user = authenticateUser(
                $pdo,
                requiredString($payload, 'email', 'Email'),
                requiredString($payload, 'password', 'Password')
            );

            if ($user === null) {
                respond([
                    'success' => false,
                    'message' => 'Invalid credentials.',
                ], 401);
            }

            respond([
                'success' => true,
                'data' => [
                    'user' => $user,
                ],
            ]);

        case 'upsert_class':
            $record = upsertClass($pdo, is_array($payload['class'] ?? null) ? $payload['class'] : []);
            respond([
                'success' => true,
                'data' => [
                    'class' => $record,
                ],
            ]);

        case 'delete_class':
            deleteById($pdo, 'classes', 'id', requiredString($payload, 'id', 'Class id'));
            respond([
                'success' => true,
            ]);

        case 'upsert_subject':
            $record = upsertSubject($pdo, is_array($payload['subject'] ?? null) ? $payload['subject'] : []);
            respond([
                'success' => true,
                'data' => [
                    'subject' => $record,
                ],
            ]);

        case 'delete_subject':
            deleteById($pdo, 'subjects', 'id', requiredString($payload, 'id', 'Subject id'));
            respond([
                'success' => true,
            ]);

        case 'upsert_student':
            $record = upsertStudent($pdo, is_array($payload['student'] ?? null) ? $payload['student'] : []);
            respond([
                'success' => true,
                'data' => [
                    'student' => $record,
                ],
            ]);

        case 'delete_student':
            deleteById($pdo, 'students', 'id', requiredString($payload, 'id', 'Student id'));
            respond([
                'success' => true,
            ]);

        case 'upsert_faculty':
            $record = upsertFaculty($pdo, is_array($payload['faculty'] ?? null) ? $payload['faculty'] : []);
            respond([
                'success' => true,
                'data' => [
                    'faculty' => $record,
                ],
            ]);

        case 'delete_faculty':
            deleteById($pdo, 'faculty', 'id', requiredString($payload, 'id', 'Faculty id'));
            respond([
                'success' => true,
            ]);

        case 'save_marks_batch':
            $pdo->beginTransaction();
            $savedCount = saveMarksBatch($pdo, $payload);
            $pdo->commit();
            respond([
                'success' => true,
                'data' => [
                    'savedCount' => $savedCount,
                ],
            ]);

        case 'write_audit_log':
            $record = writeAuditLog($pdo, is_array($payload['log'] ?? null) ? $payload['log'] : []);
            respond([
                'success' => true,
                'data' => [
                    'log' => $record,
                ],
            ]);

        case 'save_face_profile':
            $email = requiredString($payload, 'email', 'Face profile email');
            $profile = is_array($payload['profile'] ?? null) ? $payload['profile'] : [];
            $record = saveFaceProfile($pdo, $email, $profile);
            respond([
                'success' => true,
                'data' => [
                    'email' => $email,
                    'profile' => $record,
                ],
            ]);

        case 'delete_face_profile':
            deleteById($pdo, 'face_profiles', 'email', requiredString($payload, 'email', 'Face profile email'));
            respond([
                'success' => true,
            ]);

        default:
            respond([
                'success' => false,
                'message' => 'Unsupported action.',
            ], 400);
    }
} catch (InvalidArgumentException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    respond([
        'success' => false,
        'message' => $exception->getMessage(),
    ], 422);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    respond([
        'success' => false,
        'message' => 'Server error while processing the request.',
        'error' => $exception->getMessage(),
    ], 500);
}
