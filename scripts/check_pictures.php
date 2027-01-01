<?php
/** Runs the pictures already on the site through the automatic check, and says which a person should look at. Changes nothing. */
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__) . '/php_app');
require 'config.php'; require_once 'db.php'; require_once 'includes/pictures.php';
if (!ut_pictures_service()) exit("The automatic check is off. Run scripts/set_picture_check.php first.\n");
$n = $bad = 0;
$all = array_merge(glob('uploads/*/*.{jpg,png,webp}', GLOB_BRACE) ?: [], glob('assets/images/events/*/*-detail.jpg') ?: [], glob('storage/{venue,accommodation}-media/*.{jpg,png,webp}', GLOB_BRACE) ?: []);
foreach ($all as $f) {
    if (str_starts_with($f, 'uploads/teams/') || str_starts_with($f, 'uploads/shop/')) continue;
    try { $s = ut_picture_scores(ut_picture_open($f, (string) (new finfo(FILEINFO_MIME_TYPE))->file($f))); } catch (Throwable $e) { echo "could not open  $f\n"; continue; }
    if ($s === null) exit("The service stopped answering after $n pictures. Run this again later.\n");
    $n++; $most = max($s);
    if ($most >= UT_PICTURE_DOUBT) { $bad++; printf("%-4s %s  %s\n", round($most * 100) . '%', array_search($most, $s), $f); }
    usleep(150000);
}
echo "$n pictures checked, $bad to look at.\n";
