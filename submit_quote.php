<?php


require_once 'db.php';
require_once 'functions.php';

session_start();

/* ─── Guards ─────────────────────────────────────────────── */
requireAjax();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed.', [], 405);
}

/* ─── Read from $_POST (not php://input — we get FormData now) ── */
$firstName    = trim(strip_tags($_POST['first_name']    ?? ''));
$lastName     = trim(strip_tags($_POST['last_name']     ?? ''));
$rawEmail     = trim($_POST['email']                    ?? '');
$phone        = trim(strip_tags($_POST['phone']         ?? ''));
$organisation = trim(strip_tags($_POST['organisation']  ?? ''));
$orgType      = trim(strip_tags($_POST['org_type']      ?? ''));
$country      = trim(strip_tags($_POST['country']       ?? ''));
$urgency      = trim(strip_tags($_POST['urgency']       ?? 'standard'));
$deliveryDate = trim(strip_tags($_POST['delivery_date'] ?? ''));
$notes        = trim(strip_tags($_POST['notes']         ?? ''));
$source       = trim(strip_tags($_POST['source']        ?? ''));

/* Items array — sent as a JSON string field by quote.js */
$itemsJson = $_POST['items_json'] ?? '[]';
$rawItems  = json_decode($itemsJson, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($rawItems)) {
    jsonResponse(false, 'Invalid items data. Please try again.', [], 400);
}

/* ─── Validate ───────────────────────────────────────────── */
$email = sanitizeEmail($rawEmail);
if (!$email) {
    jsonResponse(false, 'A valid email address is required.', [], 422);
}

foreach ([
    'First name'   => $firstName,
    'Last name'    => $lastName,
    'Phone'        => $phone,
    'Organisation' => $organisation,
    'Country'      => $country,
] as $label => $val) {
    if (strlen($val) < 2) {
        jsonResponse(false, "$label is required (minimum 2 characters).", [], 422);
    }
}

if (count($rawItems) === 0) {
    jsonResponse(false, 'At least one item is required.', [], 422);
}
$rawItems = array_slice($rawItems, 0, 50);

/* Whitelists */
$allowedOrgTypes = ['public_hospital','private_hospital','clinic','laboratory',
                    'ngo','government','distributor','other',''];
$allowedUrgency  = ['standard','urgent','emergency','flexible'];
$allowedSources  = ['google','referral','social','conference','existing_client','other',''];
if (!in_array($orgType, $allowedOrgTypes, true)) $orgType = 'other';
if (!in_array($urgency, $allowedUrgency,  true)) $urgency = 'standard';
if (!in_array($source,  $allowedSources,  true)) $source  = '';

/* Delivery date */
$cleanDeliveryDate = null;
if ($deliveryDate !== '') {
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $deliveryDate);
    if ($dt && $dt > new DateTimeImmutable('today')) {
        $cleanDeliveryDate = $dt->format('Y-m-d');
    }
}

/* ─── FILE UPLOAD VALIDATION ─────────────────────────────── */
/*
 * $_FILES['attachments'] has the PHP multi-file structure:
 *   name[]  — original filenames
 *   type[]  — MIME types (not trusted, we re-check extension)
 *   tmp_name[] — temporary paths
 *   error[]    — UPLOAD_ERR_* constants
 *   size[]     — file sizes in bytes
 *
 * We validate each file strictly:
 *   • Must be in the allowed extension/MIME set
 *   • Must be ≤ 10 MB
 *   • Must pass is_uploaded_file() (prevents path traversal attacks)
 */
$MAX_FILE_SIZE    = 10 * 1024 * 1024; // 10 MB
$MAX_FILE_COUNT   = 5;
$ALLOWED_EXTS     = ['pdf','doc','docx','xls','xlsx'];
$ALLOWED_MIMES    = [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];

/* Upload directory — one level above the web root in production */
$uploadDir = dirname(__DIR__) . '/uploads/quote_attachments/';
if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0755, true)) {
        error_log('[submit_quote] Could not create upload dir: ' . $uploadDir);
        jsonResponse(false, 'Upload directory is not available.', [], 500);
    }
}

/* Normalise multi-file structure into a flat array of file entries */
$validatedFiles = [];
$filesInput     = $_FILES['attachments'] ?? [];

if (!empty($filesInput['name']) && is_array($filesInput['name'])) {
    $count = min(count($filesInput['name']), $MAX_FILE_COUNT);

    for ($fi = 0; $fi < $count; $fi++) {
        $err     = $filesInput['error'][$fi]    ?? UPLOAD_ERR_NO_FILE;
        $tmpName = $filesInput['tmp_name'][$fi] ?? '';
        $origName = $filesInput['name'][$fi]    ?? '';
        $size    = $filesInput['size'][$fi]     ?? 0;
        $mime    = $filesInput['type'][$fi]     ?? '';

        /* Skip empty / not-uploaded slots */
        if ($err === UPLOAD_ERR_NO_FILE || $tmpName === '' || !is_uploaded_file($tmpName)) {
            continue;
        }

        /* Upload errors */
        if ($err !== UPLOAD_ERR_OK) {
            error_log('[submit_quote] Upload error code ' . $err . ' for ' . $origName);
            jsonResponse(false, 'File upload failed for "' . htmlspecialchars($origName) . '". Please try again.', [], 422);
        }

        /* Size */
        if ($size > $MAX_FILE_SIZE) {
            jsonResponse(false, '"' . htmlspecialchars($origName) . '" exceeds the 10 MB file size limit.', [], 422);
        }

        /* Extension (use original name — MIME can be spoofed) */
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $ALLOWED_EXTS, true)) {
            jsonResponse(false, '"' . htmlspecialchars($origName) . '" is not an allowed file type. Use PDF, DOCX, DOC, XLSX or XLS.', [], 422);
        }

        /* Secondary MIME check (belt-and-suspenders) */
        if (!in_array($mime, $ALLOWED_MIMES, true)) {
            /* Some browsers send different MIME strings; trust extension over MIME */
            error_log('[submit_quote] MIME mismatch for ' . $origName . ': ' . $mime);
        }

        /* Generate a safe stored filename: uuid.ext */
        $safeFilename = bin2hex(random_bytes(16)) . '.' . $ext;

        $validatedFiles[] = [
            'tmp_name'   => $tmpName,
            'orig_name'  => substr(preg_replace('/[^a-zA-Z0-9._\- ]/', '_', $origName), 0, 200),
            'stored_name'=> $safeFilename,
            'mime'       => $mime,
            'size'       => $size,
            'ext'        => $ext,
            'dest_path'  => $uploadDir . $safeFilename,
            'web_path'   => 'uploads/quote_attachments/' . $safeFilename,
        ];
    }
}

/* ─── Rate limit (5 quotes per IP per hour) ──────────────── */
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
try {
    $tblCheck = $pdo->query("SHOW TABLES LIKE 'quote_requests'");
    if ($tblCheck && $tblCheck->rowCount() > 0) {
        $rs = $pdo->prepare(
            "SELECT COUNT(*) FROM quote_requests
             WHERE ip_address = :ip AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
        $rs->execute([':ip' => $ip]);
        if ((int)$rs->fetchColumn() >= 5) {
            jsonResponse(false, 'Too many requests from this IP. Please wait and try again.', [], 429);
        }
    }
} catch (PDOException $e) {
    error_log('[submit_quote rate-limit] ' . $e->getMessage());
}

try {
    ensureQuoteTables($pdo);
} catch (PDOException $e) {
    error_log('[submit_quote schema] ' . $e->getMessage());
    jsonResponse(false, 'Database configuration error.', [], 500);
}
$reference = 'FMQ-' . strtoupper(bin2hex(random_bytes(4)));


$movedFiles = [];
foreach ($validatedFiles as $f) {
    if (!move_uploaded_file($f['tmp_name'], $f['dest_path'])) {
        /* Clean up any files already moved */
        foreach ($movedFiles as $m) { @unlink($m['dest_path']); }
        error_log('[submit_quote] move_uploaded_file failed for ' . $f['orig_name']);
        jsonResponse(false, 'Could not save uploaded file "' . htmlspecialchars($f['orig_name']) . '". Please try again.', [], 500);
    }
    $movedFiles[] = $f;
}

/* ─── Database transaction ───────────────────────────────── */
try {
    $pdo->beginTransaction();

    /* 1. Insert quote header */
    $qStmt = $pdo->prepare("
        INSERT INTO quote_requests
            (reference, user_id, first_name, last_name, email, phone,
             organisation, org_type, country, urgency, delivery_date,
             notes, source, ip_address, status, created_at)
        VALUES
            (:ref, :uid, :fn, :ln, :email, :phone,
             :org, :ot, :country, :urgency, :ddate,
             :notes, :source, :ip, 'pending', NOW())
    ");
    $qStmt->execute([
        ':ref'     => $reference,
        ':uid'     => $_SESSION['user_id'] ?? null,
        ':fn'      => $firstName,
        ':ln'      => $lastName,
        ':email'   => $email,
        ':phone'   => $phone,
        ':org'     => $organisation,
        ':ot'      => $orgType,
        ':country' => $country,
        ':urgency' => $urgency,
        ':ddate'   => $cleanDeliveryDate,
        ':notes'   => $notes,
        ':source'  => $source,
        ':ip'      => $ip,
    ]);
    $quoteId = (int)$pdo->lastInsertId();

    /* 2. Insert line items */
    $iStmt = $pdo->prepare("
        INSERT INTO quote_request_items
            (quote_request_id, product_id, product_name,
             quantity, unit_price, unit, specification, is_custom, created_at)
        VALUES
            (:qid, :pid, :name, :qty, :price, :unit, :spec, :custom, NOW())
    ");

    foreach ($rawItems as $item) {
        $isCustom  = !empty($item['isCustom']);
        $productId = null;

        if (!$isCustom) {
            $rawId = $item['id'] ?? null;
            if (is_numeric($rawId) && (int)$rawId > 0) {
                $productId = (int)$rawId;
            } else {
                $isCustom = true;
            }
        }

        $itemName  = substr(trim(strip_tags($item['name'] ?? '')), 0, 255);
        $itemQty   = max(1, min(9999, (int)($item['qty'] ?? 1)));
        $itemPrice = null;
        if (isset($item['price']) && is_numeric($item['price']) && (float)$item['price'] > 0) {
            $itemPrice = round((float)$item['price'], 2);
        }
        $itemUnit = substr(trim(strip_tags($item['unit'] ?? 'piece')), 0, 30);
        $itemSpec = substr(trim(strip_tags($item['spec'] ?? '')), 0, 500);

        if (strlen($itemName) === 0) continue;

        $iStmt->execute([
            ':qid'    => $quoteId,
            ':pid'    => $productId,
            ':name'   => $itemName,
            ':qty'    => $itemQty,
            ':price'  => $itemPrice,
            ':unit'   => $itemUnit,
            ':spec'   => $itemSpec,
            ':custom' => $isCustom ? 1 : 0,
        ]);
    }

    /* 3. Insert attachments */
    if (!empty($movedFiles)) {
        $aStmt = $pdo->prepare("
            INSERT INTO quote_attachments
                (quote_request_id, original_filename, stored_filename,
                 file_path, file_size, file_type, created_at)
            VALUES
                (:qid, :orig, :stored, :path, :size, :type, NOW())
        ");
        foreach ($movedFiles as $f) {
            $aStmt->execute([
                ':qid'    => $quoteId,
                ':orig'   => $f['orig_name'],
                ':stored' => $f['stored_name'],
                ':path'   => $f['web_path'],
                ':size'   => $f['size'],
                ':type'   => $f['ext'],
            ]);
        }
    }

    $pdo->commit();

} catch (PDOException $e) {
    $pdo->rollBack();
    /* Clean up uploaded files since the DB insert failed */
    foreach ($movedFiles as $m) { @unlink($m['dest_path']); }
    error_log('[submit_quote persist] ' . $e->getMessage());
    jsonResponse(false, 'Could not save your quote request. Please try again.', [], 500);
}

/* ─── Success response ───────────────────────────────────── */
jsonResponse(true, 'Your quote request has been submitted successfully!', [
    'reference'        => $reference,
    'quote_id'         => $quoteId,
    'attachment_count' => count($movedFiles),
]);



function ensureQuoteTables(PDO $pdo): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;

    /* quote_requests */
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `quote_requests` (
            `id`            INT UNSIGNED   NOT NULL AUTO_INCREMENT,
            `reference`     VARCHAR(20)    NOT NULL,
            `user_id`       INT UNSIGNED   DEFAULT NULL,
            `first_name`    VARCHAR(60)    NOT NULL,
            `last_name`     VARCHAR(60)    NOT NULL,
            `email`         VARCHAR(180)   NOT NULL,
            `phone`         VARCHAR(30)    NOT NULL,
            `organisation`  VARCHAR(200)   NOT NULL,
            `org_type`      VARCHAR(40)    DEFAULT NULL,
            `country`       VARCHAR(80)    NOT NULL,
            `urgency`       VARCHAR(20)    NOT NULL DEFAULT 'standard',
            `delivery_date` DATE           DEFAULT NULL,
            `notes`         TEXT           DEFAULT NULL,
            `source`        VARCHAR(40)    DEFAULT NULL,
            `ip_address`    VARCHAR(45)    DEFAULT NULL,
            `status`        VARCHAR(20)    NOT NULL DEFAULT 'pending',
            `admin_notes`   TEXT           DEFAULT NULL,
            `created_at`    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `qr_reference_uq` (`reference`),
            KEY `qr_email_idx`  (`email`),
            KEY `qr_status_idx` (`status`),
            KEY `qr_ip_idx`     (`ip_address`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    /* quote_request_items */
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `quote_request_items` (
            `id`               INT UNSIGNED   NOT NULL AUTO_INCREMENT,
            `quote_request_id` INT UNSIGNED   NOT NULL,
            `product_id`       INT UNSIGNED   DEFAULT NULL,
            `product_name`     VARCHAR(255)   NOT NULL,
            `quantity`         SMALLINT       NOT NULL DEFAULT 1,
            `unit_price`       DECIMAL(12,2)  DEFAULT NULL,
            `unit`             VARCHAR(30)    NOT NULL DEFAULT 'piece',
            `specification`    VARCHAR(500)   DEFAULT NULL,
            `is_custom`        TINYINT(1)     NOT NULL DEFAULT 0,
            `created_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `qri_quote_idx` (`quote_request_id`),
            KEY `qri_prod_idx`  (`product_id`),
            CONSTRAINT `qri_quote_fk`
                FOREIGN KEY (`quote_request_id`)
                REFERENCES `quote_requests` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    /* quote_attachments — NEW table for uploaded documents */
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `quote_attachments` (
            `id`                INT UNSIGNED   NOT NULL AUTO_INCREMENT,
            `quote_request_id`  INT UNSIGNED   NOT NULL,
            `original_filename` VARCHAR(255)   NOT NULL  COMMENT 'Filename as uploaded by user',
            `stored_filename`   VARCHAR(80)    NOT NULL  COMMENT 'UUID-based safe filename on disk',
            `file_path`         VARCHAR(500)   NOT NULL  COMMENT 'Relative web path for admin download',
            `file_size`         INT UNSIGNED   NOT NULL  DEFAULT 0 COMMENT 'Bytes',
            `file_type`         VARCHAR(10)    NOT NULL  COMMENT 'Extension: pdf, docx, doc, xlsx, xls',
            `created_at`        DATETIME       NOT NULL  DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `qa_quote_idx` (`quote_request_id`),
            CONSTRAINT `qa_quote_fk`
                FOREIGN KEY (`quote_request_id`)
                REFERENCES `quote_requests` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        COMMENT='Documents uploaded by users when submitting a quote request.'
    ");
}