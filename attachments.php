<?php
// attachments.php - checks and saves a screenshot for a ticket.
// Only real images (png, jpg, gif, webp) up to 2 MB. The file gets a random name,
// lives in uploads/ (blocked from direct access) and is shown through attachment.php.

const ATTACH_MAX_BYTES = 2097152;   // 2 MB
const ATTACH_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

// Returns an error message, or '' when there is no file or the file is fine.
function attachment_error($file) {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > ATTACH_MAX_BYTES) {
        return 'The screenshot is too big. The limit is 2 MB.';
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'The screenshot could not be uploaded. Try again.';
    }
    // look at the real file contents, not the name the browser sent
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !isset(ATTACH_TYPES[$info['mime']])) {
        return 'Please attach a PNG, JPG, GIF or WebP image.';
    }
    return '';
}

// Call only after attachment_error() returned ''. Returns true if a file was saved.
function save_attachment($pdo, $ticket_id, $user_id, $file) {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return false;
    }
    $info = getimagesize($file['tmp_name']);
    $ext = ATTACH_TYPES[$info['mime']];
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/uploads/' . $stored)) {
        return false;
    }
    $original = substr(preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($file['name'])), 0, 100);
    $pdo->prepare(
        "INSERT INTO ticket_attachments (ticket_id, user_id, stored_name, original_name, mime) VALUES (?, ?, ?, ?, ?)"
    )->execute([$ticket_id, $user_id, $stored, $original, $info['mime']]);
    return true;
}
