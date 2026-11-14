<?php
/**
 * Musawo - secure file uploads (doctor licence documents).
 *
 * Rules: allow-listed MIME types detected with finfo (the client-supplied type
 * and extension are ignored), 5 MB limit, random filenames, files stored in
 * storage/uploads/ outside the web root and served only through an
 * auth-checked PHP script that calls serve_stored_file().
 */

const UPLOAD_MAX_BYTES = 5242880; // 5 MB

/** MIME type => extension for licence documents. */
function upload_allowed_types(): array
{
    return [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
    ];
}

function doctor_docs_dir(): string
{
    return storage_path('uploads/doctor_docs');
}

/** True when a file field was actually submitted (not left empty). */
function upload_present(?array $file): bool
{
    return is_array($file) && isset($file['error']) && !is_array($file['error']) && (int) $file['error'] !== UPLOAD_ERR_NO_FILE;
}

/**
 * Validate one entry of $_FILES and move it into $destDir.
 *
 * Returns ['ok' => true, 'stored_name', 'original_name', 'mime_type', 'size_bytes', 'sha256', 'path']
 * or      ['ok' => false, 'error' => 'message for the user'].
 */
function handle_upload(?array $file, string $destDir, ?array $allowedTypes = null, int $maxBytes = UPLOAD_MAX_BYTES): array
{
    $allowedTypes = $allowedTypes ?? upload_allowed_types();
    $fail = function (string $message): array {
        return ['ok' => false, 'error' => $message];
    };

    if (!is_array($file) || !isset($file['error'], $file['tmp_name']) || is_array($file['error'])) {
        return $fail('No file was uploaded.');
    }
    switch ((int) $file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return $fail('No file was uploaded.');
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return $fail('The file is too large. The limit is ' . round($maxBytes / 1048576) . ' MB.');
        default:
            return $fail('The upload failed. Please try again.');
    }

    $tmp = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        return $fail('The upload failed. Please try again.');
    }
    $size = (int) filesize($tmp);
    if ($size <= 0) {
        return $fail('The file is empty.');
    }
    if ($size > $maxBytes) {
        return $fail('The file is too large. The limit is ' . round($maxBytes / 1048576) . ' MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);
    if (!isset($allowedTypes[$mime])) {
        return $fail('Only PDF, JPG and PNG files are allowed.');
    }
    // Second check of the content itself, beyond the MIME sniff.
    if ($mime === 'application/pdf') {
        $head = (string) file_get_contents($tmp, false, null, 0, 5);
        if ($head !== '%PDF-') {
            return $fail('The file is not a valid PDF.');
        }
    } elseif (@getimagesize($tmp) === false) {
        return $fail('The file is not a valid image.');
    }

    if (!is_dir($destDir) && !@mkdir($destDir, 0750, true) && !is_dir($destDir)) {
        app_log('error', 'Upload directory cannot be created', ['dir' => $destDir]);
        return $fail('The server could not store the file.');
    }

    $storedName = random_token(16) . '.' . $allowedTypes[$mime];
    $path = rtrim($destDir, '/') . '/' . $storedName;
    $sha256 = (string) hash_file('sha256', $tmp);
    if (!move_uploaded_file($tmp, $path)) {
        app_log('error', 'move_uploaded_file failed', ['dest' => $path]);
        return $fail('The server could not store the file.');
    }
    @chmod($path, 0640);

    $original = basename(str_replace('\\', '/', (string) ($file['name'] ?? 'document')));
    $original = preg_replace('/[^\w .()\-]+/u', '_', $original);
    $original = mb_substr($original !== null && $original !== '' ? $original : 'document', 0, 200);

    return [
        'ok'            => true,
        'stored_name'   => $storedName,
        'original_name' => $original,
        'mime_type'     => $mime,
        'size_bytes'    => $size,
        'sha256'        => $sha256,
        'path'          => $path,
    ];
}

/**
 * Store a doctor's licence document and record it in doctor_documents.
 * Returns ['ok' => true, 'id' => int] or ['ok' => false, 'error' => string].
 */
function store_doctor_document(int $doctorUserId, ?array $file, string $docType = 'practising_licence'): array
{
    $result = handle_upload($file, doctor_docs_dir());
    if (!$result['ok']) {
        return $result;
    }
    try {
        $id = db_insert(
            'INSERT INTO doctor_documents (doctor_id, doc_type, original_name, stored_name, mime_type, size_bytes, sha256)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$doctorUserId, $docType, $result['original_name'], $result['stored_name'], $result['mime_type'], $result['size_bytes'], $result['sha256']]
        );
    } catch (Throwable $ex) {
        @unlink($result['path']);
        throw $ex;
    }
    return ['ok' => true, 'id' => $id];
}

/**
 * Stream a stored file to the browser (inline). The CALLER must have checked
 * that the user is allowed to see it. $storedName comes from the database.
 */
function serve_stored_file(string $dir, string $storedName, string $mimeType, string $downloadName): void
{
    if (!preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png)$/', $storedName)) {
        abort_page(404, 'File not found');
    }
    $path = rtrim($dir, '/') . '/' . $storedName;
    if (!is_file($path) || !is_readable($path)) {
        abort_page(404, 'File not found');
    }
    $allowed = upload_allowed_types();
    if (!isset($allowed[$mimeType])) {
        $mimeType = 'application/octet-stream';
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', $downloadName) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: frame-ancestors 'self'");
    readfile($path);
    exit;
}

/** Delete a stored file from disk (used when a sign-up is rolled back). */
function delete_stored_file(string $dir, string $storedName): void
{
    if (preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png)$/', $storedName)) {
        @unlink(rtrim($dir, '/') . '/' . $storedName);
    }
}
