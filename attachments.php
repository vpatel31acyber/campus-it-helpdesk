<?php
// attachments.php - checks and saves files attached to a ticket (like attaching to an email).
// Images, PDF, Word, Excel, PowerPoint, text, CSV and ZIP, up to 10 MB each and 10 per ticket.
// Files get a random name and live in uploads/ (blocked from direct access); attachment.php hands them out.

const ATTACH_MAX_BYTES = 10485760;   // 10 MB per file
const ATTACH_MAX_FILES = 10;         // per ticket
const ATTACH_EXT = [
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'pdf'  => 'application/pdf',
    'txt'  => 'text/plain',
    'log'  => 'text/plain',
    'csv'  => 'text/csv',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'zip'  => 'application/zip',
];

// "2.4 MB" style size text
function attachment_size_label($bytes) {
    $bytes = (int)$bytes;
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024) . ' KB';
    return $bytes . ' B';
}

// True when the browser sent more data than the server accepts (PHP then drops $_POST and $_FILES)
function upload_too_big() {
    return $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

// The files chosen in <input type="file" name="files[]" multiple>, as a plain list (empty slots removed)
function attachment_list($key = 'files') {
    $out = [];
    if (empty($_FILES[$key])) return $out;
    $f = $_FILES[$key];
    if (!is_array($f['name'])) {
        return ($f['error'] === UPLOAD_ERR_NO_FILE) ? [] : [$f];
    }
    foreach ($f['name'] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

function attachment_ext($name) {
    return strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
}

// Returns an error message for one file, or '' when it is fine.
function attachment_file_error($file) {
    $name = substr(preg_replace('/[^A-Za-z0-9._ -]/', '_', basename((string)$file['name'])), 0, 60);
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > ATTACH_MAX_BYTES) {
        return $name . ' is too big. The limit is 10 MB per file.';
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return $name . ' could not be uploaded. Try again.';
    }
    $ext = attachment_ext($file['name']);
    if (!isset(ATTACH_EXT[$ext])) {
        return $name . ' is not an allowed file type. You can attach images, PDF, Word, Excel, PowerPoint, text, CSV or ZIP.';
    }
    // look at the real file contents, not just the name the browser sent
    $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 4096);
    $ok = false;
    if (strpos(ATTACH_EXT[$ext], 'image/') === 0) {
        $info = @getimagesize($file['tmp_name']);
        $ok = $info && strpos($info['mime'], 'image/') === 0 && isset(ATTACH_EXT[$ext]) && in_array($info['mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
    } elseif ($ext === 'pdf') {
        $ok = strpos($head, '%PDF') === 0;
    } elseif (in_array($ext, ['zip', 'docx', 'xlsx', 'pptx'], true)) {
        $ok = strpos($head, 'PK') === 0;
    } elseif (in_array($ext, ['doc', 'xls', 'ppt'], true)) {
        $ok = strpos($head, "\xD0\xCF\x11\xE0") === 0;
    } else { // txt, log, csv: plain text has no NUL bytes
        $ok = strpos($head, "\0") === false;
    }
    return $ok ? '' : $name . ' does not look like a real ' . strtoupper($ext) . ' file.';
}

// Checks the whole selection. $already = files this ticket already has. Returns '' or the first error.
function attachment_errors($files, $already = 0) {
    if ($already + count($files) > ATTACH_MAX_FILES) {
        return 'A ticket can have up to ' . ATTACH_MAX_FILES . ' attachments.';
    }
    foreach ($files as $f) {
        $e = attachment_file_error($f);
        if ($e !== '') return $e;
    }
    return '';
}

// Call only after attachment_errors() returned ''. Returns how many files were saved.
function save_attachments($pdo, $ticket_id, $user_id, $files) {
    $saved = 0;
    foreach ($files as $file) {
        $ext = attachment_ext($file['name']);
        if (!isset(ATTACH_EXT[$ext])) continue;
        $stored = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/uploads/' . $stored)) continue;
        $original = substr(preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($file['name'])), 0, 100);
        $pdo->prepare(
            "INSERT INTO ticket_attachments (ticket_id, user_id, stored_name, original_name, mime, size) VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([$ticket_id, $user_id, $stored, $original, ATTACH_EXT[$ext], (int)$file['size']]);
        $saved++;
    }
    return $saved;
}
