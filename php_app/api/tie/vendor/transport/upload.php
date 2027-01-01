<?php
ob_start();
require_once __DIR__ . '/_bootstrap.php';

$requestId = UthengaTieObservability::requestId();
try {
    UthengaTieApi::requireFeature('bus_operations');
    $user = UthengaTieApi::requireAuthenticatedUser();
    if (!in_array($user['role'], VENDOR_ROLES, true)) throw UthengaTieErrors::authorization();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw UthengaTieErrors::validation(['method' => 'POST method required.']);
    }

    UthengaTieApi::requireCsrf();

    if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
        throw UthengaTieErrors::validation(['file' => 'Choose a file to upload.']);
    }

    $file = $_FILES['file'];
    $tmpFile = (string) ($file['tmp_name'] ?? '');
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmpFile)) {
        throw UthengaTieErrors::validation(['file' => 'Upload failed. Please choose a valid file.']);
    }

    $type = strtolower((string) ($_POST['type'] ?? 'image'));
    $uploadDir = __DIR__ . '/../../../../uploads/bus_ops';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $origName = basename((string) ($file['name'] ?? 'file'));
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    if ($type === 'image') {
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExts, true)) {
            throw UthengaTieErrors::validation(['file' => 'Only JPG, PNG and WEBP images are supported.']);
        }
    } else {
        $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx'];
        if (!in_array($ext, $allowedExts, true)) {
            throw UthengaTieErrors::validation(['file' => 'Only PDF, DOCX and image files are supported for documents.']);
        }
    }

    if ((int) filesize($tmpFile) > 10 * 1024 * 1024) {
        throw UthengaTieErrors::validation(['file' => 'Files must be 10 MB or smaller.']);
    }
    // The extension is only what the sender claims; check the content itself.
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmpFile);
    $expected = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'], 'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];
    if (!in_array($mime, $expected[$ext] ?? [], true)) {
        throw UthengaTieErrors::validation(['file' => 'This file does not match its type. Please export it again and retry.']);
    }

    $filename = 'bus_ops_' . ($type === 'image' ? 'image' : 'document') . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
    $targetPath = $uploadDir . '/' . $filename;

    $verdict = null;
    if (str_starts_with($mime, 'image/')) {
        require_once __DIR__ . '/../../../../includes/pictures.php';
        $verdict = ut_picture_judge_api($tmpFile, $mime);
    }
    $moved = @move_uploaded_file($tmpFile, $targetPath);
    if (!$moved) {
        throw UthengaTieErrors::validation(['file' => 'Could not save file to disk. Please try again.']);
    }

    @chmod($targetPath, 0644);
    if ($verdict) ut_picture_keep($targetPath, $verdict);
    $url = BASE_URL . 'uploads/bus_ops/' . $filename;

    ob_clean();
    bus_ops_respond($requestId, 'result', [
        'success' => true,
        'url' => $url,
        'filename' => $filename,
        'original_name' => $origName,
        'size' => (int) ($file['size'] ?? 0),
    ]);
} catch (Throwable $error) {
    ob_clean();
    UthengaTieApi::handleError($error, $requestId);
}
