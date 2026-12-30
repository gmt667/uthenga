<?php
/** A YouTube video beside a poster. We keep only YouTube's own name for it, and YouTube plays it. */
require_once __DIR__ . '/functions.php';

/** The video's name inside a YouTube link, however it was copied. '' when it is not one. */
function ut_video_id(string $link): string
{
    $link = trim($link);
    if ($link === '') return '';
    if (!preg_match('~^https?://~i', $link)) $link = 'https://' . $link;
    $parts = parse_url($link);
    $host = preg_replace('/^(www|m|music)\./', '', strtolower((string) ($parts['host'] ?? '')));
    $path = trim((string) ($parts['path'] ?? ''), '/');
    parse_str((string) ($parts['query'] ?? ''), $query);
    if ($host === 'youtu.be') $id = explode('/', $path)[0];
    elseif (!in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) return '';
    elseif ($path === 'watch') $id = $query['v'] ?? '';
    else $id = preg_match('~^(?:shorts|live|embed|v)/([^/]+)~', $path, $m) ? $m[1] : '';
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : '';
}

/** Asks YouTube what the video is. Throws when it is gone or may not play on other sites; stays quiet when YouTube cannot be reached. */
function ut_video_facts(string $id): array
{
    $none = ['title' => '', 'channel' => ''];
    if (!function_exists('curl_init')) return $none;
    $ask = curl_init('https://www.youtube.com/oembed?format=json&url=' . rawurlencode('https://www.youtube.com/watch?v=' . $id));
    curl_setopt_array($ask, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
    $said = curl_exec($ask);
    $code = (int) curl_getinfo($ask, CURLINFO_RESPONSE_CODE);
    curl_close($ask);
    if ($code === 401) throw new RuntimeException('The owner of that video does not let it play on other sites. Choose another one.');
    if ($code === 400 || $code === 404) throw new RuntimeException('YouTube has no public video at that link. Check it and try again.');
    $facts = $code === 200 ? json_decode((string) $said, true) : null;
    return is_array($facts) ? ['title' => mb_substr((string) ($facts['title'] ?? ''), 0, 200), 'channel' => mb_substr((string) ($facts['author_name'] ?? ''), 0, 120)] : $none;
}

/** @return array<string,array> item id => its video */
function ut_videos(array $itemIds): array
{
    $itemIds = array_values(array_unique(array_filter(array_map('strval', $itemIds))));
    if (!$itemIds || !uthenga_table_exists('uthenga_videos')) return [];
    $found = [];
    foreach (dbQuery('SELECT * FROM uthenga_videos WHERE BINARY item_id IN (' . implode(',', array_fill(0, count($itemIds), '?')) . ')', $itemIds) as $v) $found[$v['item_id']] = $v;
    return $found;
}

/** Saves, changes or (with an empty link) takes off a video. Says what happened: 'saved', 'off' or 'same'. */
function ut_video_save(string $itemId, string $link, ?string $vendorId, string $by): string
{
    $now = ut_videos([$itemId])[$itemId] ?? null;
    if (trim($link) === '') {
        if (!$now) return 'same';
        dbExecute('DELETE FROM uthenga_videos WHERE BINARY item_id = ?', [$itemId]);
        return 'off';
    }
    $id = ut_video_id($link);
    if ($id === '') throw new RuntimeException('That is not a link to a YouTube video. Open the video on YouTube, press Share, and copy the link.');
    if ($now && $now['youtube_id'] === $id) return 'same';
    $facts = ut_video_facts($id);
    dbExecute('REPLACE INTO uthenga_videos (item_id, youtube_id, title, channel, vendor_id, added_by) VALUES (?,?,?,?,?,?)', [$itemId, $id, $facts['title'], $facts['channel'], $vendorId, $by]);
    return 'saved';
}

function ut_video_link(?array $video): string
{
    return $video ? 'https://www.youtube.com/watch?v=' . $video['youtube_id'] : '';
}

function ut_video_play(): string
{
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M8 5l11 7-11 7z"/></svg>';
}

/** The video in the page: a picture first, and YouTube's player when it is pressed. */
function ut_video_box(array $video, string $about): string
{
    $name = $video['title'] !== '' ? $video['title'] : $about;
    return '<figure class="ut-video"><a href="' . e(ut_video_link($video)) . '" target="_blank" rel="noopener" data-video="' . e($video['youtube_id']) . '" data-name="' . e($name) . '" aria-label="' . e('Play the video: ' . $name) . '"><img src="https://i.ytimg.com/vi/' . e($video['youtube_id']) . '/hqdefault.jpg" alt="" width="480" height="360" loading="lazy"><span>' . ut_video_play() . '</span></a>'
        . '<figcaption>' . e($name) . ($video['channel'] !== '' ? ', from ' . e($video['channel']) : '') . '. <a href="' . e(ut_video_link($video)) . '" target="_blank" rel="noopener">Watch on YouTube</a></figcaption></figure>';
}
