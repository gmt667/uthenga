<?php
/**
 * Run in the cPanel Terminal to turn on the automatic picture check. The key you type is not shown.
 *   php scripts/set_picture_check.php          asks for the key
 *   php scripts/set_picture_check.php file     you paste the key into a private file in cPanel's editor instead
 *   php scripts/set_picture_check.php off      every picture waits for the office again
 */
if (PHP_SAPI !== 'cli') exit;
$file = dirname(__DIR__) . '/php_app/.env';
$write = static function (?string $key) use ($file): void {
    $lines = array_filter(is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [], static fn($l) => !str_starts_with($l, 'UTHENGA_PICTURE_KEY='));
    if ($key !== null) $lines[] = 'UTHENGA_PICTURE_KEY="' . $key . '"';
    $old = umask(0077); file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX); umask($old);
};
if (($argv[1] ?? '') === 'off') { $write(null); exit("Off. Every picture waits for the office.\n"); }
if (($argv[1] ?? '') === 'file') {
    $drop = getenv('HOME') . '/paste-key-here.txt';
    $old = umask(0077); file_put_contents($drop, ''); umask($old);
    register_shutdown_function(static function () use ($drop): void { if (is_file($drop)) { file_put_contents($drop, str_repeat(' ', 300)); unlink($drop); } });
    echo "Paste the key into paste-key-here.txt in cPanel's File Manager and press Save Changes. Waiting...\n";
    for ($i = 0, $key = ''; $i < 900 && $key === ''; $i++) { clearstatcache(); $key = trim((string) @file_get_contents($drop)); if ($key === '') sleep(2); }
} else {
    echo 'Paste your OpenAI key, then press Enter (it stays hidden): ';
    shell_exec('stty -echo'); $key = (string) fgets(STDIN); shell_exec('stty echo'); echo "\n";
}
$key = preg_replace('/\x1b\[\d*~|[^\x21-\x7e]/', '', $key);
if (strlen($key) < 20 || !str_starts_with($key, 'sk-') || preg_match('/["\'\\\\]/', $key)) exit("That is not an OpenAI key. It starts with sk-. Nothing was changed.\n");
putenv("UTHENGA_PICTURE_KEY=$key");
$_ENV['UTHENGA_PICTURE_KEY'] = $_SERVER['UTHENGA_PICTURE_KEY'] = $key;
require dirname(__DIR__) . '/php_app/config.php';
require_once dirname(__DIR__) . '/php_app/includes/pictures.php';
$im = imagecreatetruecolor(400, 300); imagefill($im, 0, 0, imagecolorallocate($im, 92, 184, 250));
$said = ut_picture_scores($im);
if ($said === null) exit("The service did not accept that key. Check it, and that the OpenAI account is ready to use. Nothing was changed.\n");
$write($key);
echo "It works. Pictures are now checked by themselves.\nTo check the ones already on the site: php scripts/check_pictures.php\n";
