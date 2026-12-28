<?php
/** One plain card for every account page that is not the main sign-in. Staff pages carry no public menu. */
require_once __DIR__ . '/functions.php';

function uthenga_auth_card(string $title, bool $staff = false): void
{
    $GLOBALS['uthenga_auth_staff'] = $staff;
    if (!$staff) {
        $pageTitle = $title;
        require __DIR__ . '/header.php';
        echo '<section class="ut-auth"><div class="ut-auth__card"><h1>' . e($title) . '</h1>';
        return;
    }
    $css = static fn(string $f): string => '<link rel="stylesheet" href="' . BASE_URL . "assets/css/$f?v=" . uthenga_asset_version("assets/css/$f") . '">';
    echo '<!DOCTYPE html><html lang="en" data-theme="' . e(uthenga_theme_preference()) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="base-url" content="' . e(BASE_URL) . '">'
        . '<link rel="icon" type="image/png" href="' . BASE_URL . 'assets/images/favicon.png"><title>' . e($title) . ' | ' . APP_NAME . '</title>' . $css('style.css') . $css('site.css') . '</head><body><main class="ut-auth ut-auth--staff"><div class="ut-auth__card">';
    $logoSize = 'lg';
    $logoLink = false;
    require __DIR__ . '/logo.php';
    echo '<h1>' . e($title) . '</h1>';
}

function uthenga_auth_say(string $error, string $good = ''): void
{
    if ($error !== '') echo '<div class="alert alert-error" role="alert">' . e($error) . '</div>';
    if ($good !== '') echo '<div class="alert alert-success" role="status">' . e($good) . '</div>';
}

function uthenga_auth_end(): void
{
    if (empty($GLOBALS['uthenga_auth_staff'])) {
        echo '</div></section>';
        $pageFooterScripts = ['assets/js/account.js'];
        require __DIR__ . '/footer.php';
        return;
    }
    echo '</div></main><script src="' . BASE_URL . 'assets/js/account.js?v=' . uthenga_asset_version('assets/js/account.js') . '"></script></body></html>';
}

/** A new password field and its repeat. */
function uthenga_auth_new_password(): void
{
    echo '<label class="form-label" for="password">New password</label><input class="form-control" type="password" id="password" name="password" minlength="' . MIN_PASSWORD_LEN . '" autocomplete="new-password" required><small>At least ' . MIN_PASSWORD_LEN . ' characters.</small>'
        . '<label class="form-label" for="password2">The same password again</label><input class="form-control" type="password" id="password2" name="password2" data-match="password" autocomplete="new-password" required>'
        . '<label class="ut-check"><input type="checkbox" data-show-password="password password2"> Show passwords</label>';
}

/** Emails a link that works once, for a short time. Returns the link so a test server can show it. */
function uthenga_auth_send_reset(array $user): string
{
    $token = bin2hex(random_bytes(32));
    dbExecute('DELETE FROM password_resets WHERE user_id = ?', [$user['id']]);
    dbExecute('INSERT INTO password_resets (user_id, reset_token_hash, expires_at) VALUES (?, ?, ?)', [$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + PASSWORD_RESET_TTL_MINUTES * 60)]);
    $link = BASE_URL . 'reset_password.php?token=' . $token;
    $minutes = (int) PASSWORD_RESET_TTL_MINUTES;
    uthenga_send_mail((string) $user['email'], 'Choose a new Uthenga password', '<h2>Choose a new password</h2><p>Someone asked to change the password for ' . e($user['email']) . ' on Uthenga.</p><p><a href="' . e($link) . '">Choose a new password</a></p><p>The link works once, for ' . $minutes . ' minutes. If it was not you, ignore this email and nothing changes.</p>',
        "Choose a new Uthenga password: $link\n\nThe link works once, for $minutes minutes. If it was not you, ignore this email and nothing changes.");
    return $link;
}

/** Whoever knew the old password should not stay signed in. */
function uthenga_auth_sign_out_others(string $userId): void
{
    if (uthenga_table_exists('device_sessions')) dbExecute('DELETE FROM device_sessions WHERE user_id = ? AND session_token <> ?', [$userId, (string) ($_SESSION['device_session_token'] ?? '')]);
}
