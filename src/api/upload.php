<?php
// ===== Secure Image Upload API =====
// POST /src/api/upload.php (multipart/form-data: file, folder=products|receipts|pod|reviews)
// Returns: { ok: true, url: "/LAGUNAFINDS-BACKEND/uploads/<folder>/<filename>", filename }
require_once __DIR__ . '/../config/config.php';

start_session();
$u = require_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_err('Method not allowed', 405);
}

$file = $_FILES['file'] ?? $_FILES['image'] ?? null;
if (!$file || !isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
    json_err('No valid image file uploaded.', 400);
}

$maxBytes = 5 * 1024 * 1024; // 5 MB
if ((int)$file['size'] > $maxBytes) {
    json_err('Image must be 5 MB or smaller.', 400);
}

$allowedFolders = ['products', 'receipts', 'pod', 'reviews', 'municipalities', 'heritage'];
$folder = strtolower(trim((string)($_POST['folder'] ?? $_GET['folder'] ?? 'products')));
if (!in_array($folder, $allowedFolders, true)) {
    json_err('Invalid upload target folder.', 400);
}

// Strict folder-level active-role RBAC enforcement
$folderRoles = [
    'municipalities' => [ROLE_ADMIN],
    'heritage'       => [ROLE_ADMIN],
    'products'       => [ROLE_SELLER],
    'pod'            => [ROLE_RIDER],
    'receipts'       => [ROLE_USER],
    'reviews'        => [ROLE_USER],
];
if (!in_array((int)$u['role_id'], $folderRoles[$folder], true)) {
    json_err('Forbidden upload folder for active role: ' . $u['role_name'], 403);
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($file['tmp_name']);
$mimeToExt = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];
if (!isset($mimeToExt[$mime])) {
    json_err('Only JPG, PNG, WebP, and GIF images are allowed.', 400);
}

$ext      = $mimeToExt[$mime];
$filename = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
$baseDir  = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $folder;

if (!is_dir($baseDir) && !mkdir($baseDir, 0755, true)) {
    json_err('Could not create upload directory.', 500);
}

$destPath = $baseDir . DIRECTORY_SEPARATOR . $filename;
if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    json_err('Failed to save uploaded image.', 500);
}

// Compute web URL: uses APP_URL env var on Render (so external frontends resolve images),
// or relative /LAGUNAFINDS-BACKEND/uploads/... on local XAMPP
$appUrl = rtrim((string)(getenv('APP_URL') ?: ''), '/');
if ($appUrl !== '') {
    $publicUrl = $appUrl . '/uploads/' . $folder . '/' . $filename;
} else {
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/LAGUNAFINDS-BACKEND/src/api/upload.php'));
    $backendRoot = preg_replace('#/src/api$#i', '', $scriptDir);
    $publicUrl = rtrim($backendRoot, '/') . '/uploads/' . $folder . '/' . $filename;
}

json_out([
    'ok'       => true,
    'url'      => $publicUrl,
    'filename' => $filename,
    'folder'   => $folder,
], 201);
