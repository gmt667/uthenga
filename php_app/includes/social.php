<?php
/** Uthenga's own pages on other sites. An icon shows only when it has a link, so none of them leads nowhere. */
const UT_SOCIAL = [
    'facebook' => ['Facebook', ['facebook.com', 'fb.com'], ''],
    'whatsapp' => ['WhatsApp', ['wa.me', 'whatsapp.com'], ''],
    'x' => ['X', ['x.com', 'twitter.com'], 'https://x.com/'],
    'youtube' => ['YouTube', ['youtube.com', 'youtu.be'], 'https://www.youtube.com/@'],
    'instagram' => ['Instagram', ['instagram.com'], 'https://www.instagram.com/'],
];

/** @return array<string,string> site => link, only the ones that are set */
function ut_social_links(): array
{
    static $links = null;
    if ($links !== null) return $links;
    $saved = json_decode((string) getSetting('social_links', ''), true);
    $links = (is_array($saved) ? $saved : []) + ['facebook' => FACEBOOK_PAGE_URL, 'whatsapp' => 'https://wa.me/' . preg_replace('/\D/', '', SUPPORT_PHONE)];
    // The short address of a Facebook page fails in some phone apps, so send people straight to where it ends up.
    if (($links['facebook'] ?? '') === 'https://www.facebook.com/profile.php?id=61592102205321') $links['facebook'] = FACEBOOK_PAGE_URL;
    return $links = array_filter(array_intersect_key(array_merge(array_fill_keys(array_keys(UT_SOCIAL), ''), $links), UT_SOCIAL));
}

/** Turns what someone typed (a link or an @name) into a link to that site. '' stays ''. Throws when it belongs to another site. */
function ut_social_clean(string $site, string $typed): string
{
    [$name, $hosts, $prefix] = UT_SOCIAL[$site];
    $typed = trim($typed);
    if ($typed === '') return '';
    if ($prefix !== '' && preg_match('/^@?[\w.-]{2,60}$/', $typed) && !preg_match('/\.(com|be)$/i', $typed)) return $prefix . ltrim($typed, '@');
    if ($site === 'whatsapp' && preg_match('/^\+?[\d\s()-]{9,20}$/', $typed)) return 'https://wa.me/' . preg_replace('/^0/', '265', preg_replace('/\D/', '', $typed));
    if (!preg_match('~^https?://~i', $typed)) $typed = 'https://' . $typed;
    $host = preg_replace('/^(www|web|m|mobile|chat|api)\./', '', strtolower((string) parse_url($typed, PHP_URL_HOST)));
    if (!filter_var($typed, FILTER_VALIDATE_URL) || !in_array($host, $hosts, true) || strlen($typed) > 300) throw new RuntimeException('That is not a ' . $name . ' link. Copy the address of your ' . $name . ' page, or type its @name.');
    if (trim((string) parse_url($typed, PHP_URL_PATH), '/') === '') throw new RuntimeException('That ' . $name . ' link does not go to a page. Add your page name.');
    return preg_replace('~^http://~i', 'https://', $typed);
}

function ut_social_row(): string
{
    $row = '';
    foreach (ut_social_links() as $site => $link) {
        $label = 'Uthenga on ' . UT_SOCIAL[$site][0];
        $row .= '<li><a href="' . e($link) . '" target="_blank" rel="noopener" aria-label="' . $label . '" title="' . $label . '"><img src="' . BASE_URL . 'assets/images/social/' . $site . '.svg" alt="" width="24" height="24"></a></li>';
    }
    return $row === '' ? '' : '<ul class="ut-social">' . $row . '</ul>';
}
