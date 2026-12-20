<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/validation.php';

if (!in_array(
    $directoryType ?? '',
    ['practices', 'providers'],
    true
)) {
    http_response_code(404);
    exit('Module not found.');
}

$isPractice = $directoryType === 'practices';

requirePermission($directoryType . '.manage');

$user = requireLogin();

$organizationId = (int) $user['organization_id'];
$userId = (int) $user['id'];

$isAdmin = in_array(
    'admin',
    array_column(getUserRoles(), 'role_slug'),
    true
);

$pageTitle = $isPractice ? 'Practices' : 'Providers';

$singular = $isPractice ? 'Practice' : 'Provider';

$moduleUrl = BASE_URL .
    'modules/' . $directoryType . '/index.php';

$table = $directoryType;

$fields = $isPractice ? [

    'practice_name' => [
        'label' => 'Practice Name',
        'required' => true,
        'max' => 150
    ],

    'practice_code' => [
        'label' => 'Practice Code',
        'required' => true,
        'max' => 30
    ],

    'organization_npi' => [
        'label' => 'Organization NPI',
        'max' => 10
    ],

    'tax_id' => [
        'label' => 'Tax ID / EIN',
        'max' => 10
    ],

    'specialty' => [
        'label' => 'Specialty',
        'max' => 100
    ],

    'email' => [
        'label' => 'Email',
        'type' => 'email',
        'max' => 191
    ],

    'phone' => [
        'label' => 'Phone',
        'max' => 30
    ],

    'address' => [
        'label' => 'Street Address',
        'max' => 255
    ],

    'city' => [
        'label' => 'City',
        'max' => 100
    ],

    'state' => [
        'label' => 'US State',
        'options' => array_combine(
            usStates(), usStates()
        )
    ],

    'zip_code' => [
        'label' => 'ZIP Code',
        'max' => 10
    ],

    'timezone' => [
        'label' => 'Practice Timezone',
        'required' => true,
        'options' => array_combine(
            usTimezones(), usTimezones()
        )
    ]

] : [

    'practice_id' => [
        'label' => 'Associated Practice',
        'required' => true,
        'options' => []
    ],

    'first_name' => [
        'label' => 'First Name',
        'required' => true,
        'max' => 100
    ],

    'last_name' => [
        'label' => 'Last Name',
        'required' => true,
        'max' => 100
    ],

    'credentials' => [
        'label' => 'Credentials (MD, DO, NP)',
        'max' => 30
    ],

    'npi' => [
        'label' => 'Individual NPI',
        'required' => true,
        'max' => 10
    ],

    'taxonomy_code' => [
        'label' => 'Taxonomy Code',
        'max' => 10
    ],

    'specialty' => [
        'label' => 'Specialty',
        'max' => 100
    ],

    'provider_type' => [
        'label' => 'Provider Type',
        'required' => true,
        'options' => [
            'physician' => 'Physician',
            'nurse_practitioner' => 'Nurse Practitioner',
            'physician_assistant' => 'Physician Assistant',
            'other' => 'Other'
        ]
    ],

    'email' => [
        'label' => 'Email',
        'type' => 'email',
        'max' => 191
    ],

    'phone' => [
        'label' => 'Phone',
        'max' => 30
    ]

];

$fields['status'] = [
    'label' => 'Status',
    'required' => true,
    'options' => [
        'active' => 'Active',
        'inactive' => 'Inactive'
    ]
];

// Restrict records to the current organization
// and assigned practices.

$practiceScope = "
    p.organization_id = ?
    AND (
        ? = 1
        OR EXISTS (
            SELECT 1
            FROM practice_assignments pa
            WHERE pa.organization_id =
                  p.organization_id
              AND pa.practice_id = p.id
              AND pa.user_id = ?
        )
    )
";

$scopeParams = [
    $organizationId,
    $isAdmin ? 1 : 0,
    $userId
];

$stmt = $pdo->prepare("
    SELECT p.id, p.practice_name
    FROM practices p
    WHERE $practiceScope
      AND p.status = 'active'
    ORDER BY p.practice_name
");

$stmt->execute($scopeParams);

$practiceOptions = $stmt->fetchAll();

if (!$isPractice) {

    foreach ($practiceOptions as $practice) {

        $fields['practice_id']['options'][
            $practice['id']
        ] = $practice['practice_name'];
    }
}

$fromSql = $isPractice
    ? 'practices p'
    : 'providers r INNER JOIN practices p
       ON p.id = r.practice_id
       AND p.organization_id = r.organization_id';

$alias = $isPractice ? 'p' : 'r';

function directoryRecord(int $id): ?array
{
    global $pdo, $fromSql, $practiceScope;
    global $scopeParams, $alias;

    $stmt = $pdo->prepare("
        SELECT $alias.*
        FROM $fromSql
        WHERE $practiceScope
          AND $alias.id = ?
        LIMIT 1
    ");

    $stmt->execute(
        array_merge($scopeParams, [$id])
    );

    return $stmt->fetch() ?: null;
}

$errors = [];

$success = $_SESSION['directory_success'] ?? '';

unset($_SESSION['directory_success']);

$values = [];

foreach ($fields as $name => $field) {
    $values[$name] = '';
}

$values['status'] = 'active';

if ($isPractice) {
    $values['timezone'] = 'America/New_York';
} else {
    $values['provider_type'] = 'physician';
}

$editId = 0;

$showForm = isset($_GET['add']);

$canCreate = !$isPractice || $isAdmin;

if (isset($_GET['edit'])) {

    $editId = filter_var(
        $_GET['edit'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$editId) {
        http_response_code(400);
        exit('Invalid record.');
    }

    $record = directoryRecord((int) $editId);

    if (!$record) {
        http_response_code(404);
        exit('Record not found.');
    }

    foreach ($fields as $name => $field) {
        $values[$name] = $record[$name] ?? '';
    }

    $showForm = true;
}

// Save record.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $rawId = $_POST['record_id'] ?? '0';

    $editId = filter_var(
        $rawId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0]]
    );

    if ($editId === false) {
        http_response_code(400);
        exit('Invalid record ID.');
    }

    $showForm = true;

    if ($editId > 0 && !directoryRecord($editId)) {
        http_response_code(404);
        exit('Record not found.');
    }

    if ($editId === 0 && !$canCreate) {
        http_response_code(403);
        exit('Only administrators can create practices.');
    }

    foreach ($fields as $name => $field) {

        $raw = $_POST[$name] ?? '';

        if (!is_string($raw)) {

            $errors[] = 'Invalid ' . $field['label'];

            continue;
        }

        $value = trim($raw);

        $values[$name] = $value;

        if (
            !empty($field['required']) &&
            $value === ''
        ) {
            $errors[] =
                $field['label'] . ' is required.';
        }

        if (
            isset($field['max']) &&
            mb_strlen($value) > $field['max']
        ) {
            $errors[] =
                $field['label'] . ' is too long.';
        }

        if (
            $value !== '' &&
            isset($field['options']) &&
            !array_key_exists(
                $value,
                $field['options']
            )
        ) {
            $errors[] =
                'Invalid ' . $field['label'] . '.';
        }
    }

    if (
        $values['email'] !== '' &&
        !filter_var(
            $values['email'],
            FILTER_VALIDATE_EMAIL
        )
    ) {
        $errors[] = 'Enter a valid email address.';
    }

    if ($isPractice) {

        $values['practice_code'] = strtoupper(
            $values['practice_code']
        );

        if (!preg_match(
            '/^[A-Z0-9_-]{2,30}$/D',
            $values['practice_code']
        )) {
            $errors[] = 'Invalid practice code.';
        }

        if (
            $values['organization_npi'] !== '' &&
            !validNpi($values['organization_npi'])
        ) {
            $errors[] =
                'Organization NPI checksum is invalid.';
        }

        if (
            $values['tax_id'] !== '' &&
            !validTaxId($values['tax_id'])
        ) {
            $errors[] =
                'Tax ID must contain nine digits.';
        }

        if (
            $values['zip_code'] !== '' &&
            !validZipCode($values['zip_code'])
        ) {
            $errors[] = 'Invalid US ZIP code.';
        }

    } else {

        if (!validNpi($values['npi'])) {
            $errors[] =
                'Individual NPI checksum is invalid.';
        }

        $values['taxonomy_code'] = strtoupper(
            $values['taxonomy_code']
        );

        if (
            $values['taxonomy_code'] !== '' &&
            !validTaxonomy($values['taxonomy_code'])
        ) {
            $errors[] = 'Invalid taxonomy code format.';
        }

        $practiceId = filter_var(
            $values['practice_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (
            !$practiceId ||
            !canAccessPractice((int) $practiceId)
        ) {
            $errors[] =
                'Select an authorized active practice.';
        }
    }

    if (!$errors) {

        try {

            $pdo->beginTransaction();

            if ($editId > 0) {

                // Lock and recheck authorized record.

                $stmt = $pdo->prepare("
                    SELECT $alias.id
                    FROM $fromSql
                    WHERE $practiceScope
                      AND $alias.id = ?
                    FOR UPDATE
                ");

                $stmt->execute(
                    array_merge(
                        $scopeParams,
                        [$editId]
                    )
                );

                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException(
                        'Record unavailable.'
                    );
                }
            }

            if (!$isPractice) {

                $stmt = $pdo->prepare("
                    SELECT p.id
                    FROM practices p
                    WHERE $practiceScope
                      AND p.id = ?
                      AND p.status = 'active'
                    FOR UPDATE
                ");

                $stmt->execute(
                    array_merge(
                        $scopeParams,
                        [(int) $values['practice_id']]
                    )
                );

                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException(
                        'Practice unavailable.'
                    );
                }
            }

            $data = [];

            foreach ($fields as $name => $field) {

                $data[$name] =
                    $values[$name] === ''
                    ? null
                    : $values[$name];
            }

            if ($isPractice) {

                $data['country'] = 'US';
                $data['currency'] = 'USD';

                if ($data['tax_id'] !== null) {

                    $digits = str_replace(
                        '-', '', $data['tax_id']
                    );

                    $data['tax_id'] =
                        substr($digits, 0, 2) .
                        '-' .
                        substr($digits, 2);
                }
            }

            if ($editId > 0) {

                $sets = [];

                foreach (array_keys($data) as $column) {
                    $sets[] = "`$column` = ?";
                }

                $sql = "UPDATE `$table` SET " .
                    implode(', ', $sets) .
                    " WHERE id = ?
                      AND organization_id = ?";

                $stmt = $pdo->prepare($sql);

                $stmt->execute(
                    array_merge(
                        array_values($data),
                        [$editId, $organizationId]
                    )
                );

                $recordId = $editId;
                $action = 'record_updated';

            } else {

                $data['organization_id'] =
                    $organizationId;

                $columns = array_keys($data);

                $placeholders = implode(
                    ',',
                    array_fill(
                        0,
                        count($columns),
                        '?'
                    )
                );

                $sql = "INSERT INTO `$table` (`" .
                    implode('`,`', $columns) .
                    "`) VALUES ($placeholders)";

                $stmt = $pdo->prepare($sql);

                $stmt->execute(array_values($data));

                $recordId = (int) $pdo->lastInsertId();

                $action = 'record_created';
            }

            $stmt = $pdo->prepare("
                INSERT INTO activity_logs (
                    organization_id,
                    user_id,
                    action,
                    module,
                    record_id,
                    description,
                    ip_address
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $organizationId,
                $userId,
                $action,
                $directoryType,
                $recordId,
                $singular . ' record saved.',
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            $pdo->commit();

            $_SESSION['directory_success'] =
                $singular . ' saved successfully.';

            header('Location: ' . $moduleUrl);

            exit;

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($exception->getMessage());

            if (
                $exception instanceof PDOException &&
                (string) $exception->getCode() === '23000'
            ) {
                $errors[] =
                    'Duplicate or conflicting record.';
            } else {
                $errors[] =
                    'Unable to save record. Please try again.';
            }
        }
    }
}

// Search and status filters.

$search = is_string($_GET['search'] ?? null)
    ? trim($_GET['search'])
    : '';

$search = mb_substr($search, 0, 100);

$statusFilter = is_string($_GET['status'] ?? null)
    ? $_GET['status']
    : '';

if (!in_array(
    $statusFilter,
    ['', 'active', 'inactive'],
    true
)) {
    $statusFilter = '';
}

$where = $practiceScope;

$params = $scopeParams;

if ($search !== '') {

    $searchColumns = $isPractice
        ? [
            'p.practice_name',
            'p.practice_code',
            'p.organization_npi',
            'p.city'
        ]
        : [
            "CONCAT(r.first_name, ' ', r.last_name)",
            'r.npi',
            'r.specialty',
            'p.practice_name'
        ];

    $conditions = [];

    foreach ($searchColumns as $column) {

        $conditions[] = "$column LIKE ?";

        $params[] = '%' . $search . '%';
    }

    $where .= ' AND (' .
        implode(' OR ', $conditions) . ')';
}

if ($statusFilter !== '') {

    $where .= " AND $alias.status = ?";

    $params[] = $statusFilter;
}

$select = $isPractice
    ? 'p.*'
    : 'r.*, p.practice_name';

$stmt = $pdo->prepare("
    SELECT $select
    FROM $fromSql
    WHERE $where
    ORDER BY $alias.id DESC
    LIMIT 200
");

$stmt->execute($params);

$records = $stmt->fetchAll();

// Actual database statistics.

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(
            $alias.status = 'active'
        ), 0) AS active,
        COALESCE(SUM(
            $alias.status = 'inactive'
        ), 0) AS inactive
    FROM $fromSql
    WHERE $practiceScope
");

$stmt->execute($scopeParams);

$stats = $stmt->fetch();

require __DIR__ . '/directory-view.php';