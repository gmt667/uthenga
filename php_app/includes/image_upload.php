<?php
/** Saves a picture a vendor uploaded and returns its address. Everything here goes through the picture check. */
require_once __DIR__ . '/pictures.php';

function uthenga_store_image(array $file, string $folder): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) throw new RuntimeException('The picture must be under 5 MB.');
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    // Judge the file by its content, never by the name or type the browser sent.
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($types[$type]) || !getimagesize($file['tmp_name'])) throw new RuntimeException('Use a JPG, PNG or WebP picture.');
    if (!is_uploaded_file($file['tmp_name'])) throw new RuntimeException('The picture could not be saved.');
    $folder = preg_replace('/[^a-z]/', '', $folder);
    $dir = __DIR__ . '/../uploads/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('The picture could not be saved.');
    $verdict = ut_picture_judge($file['tmp_name'], $type);
    $name = bin2hex(random_bytes(12)) . '.' . $types[$type];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('The picture could not be saved.');
    @chmod($dir . '/' . $name, 0644);
    ut_picture_keep($dir . '/' . $name, $verdict);
    return BASE_URL . 'uploads/' . $folder . '/' . $name;
}
