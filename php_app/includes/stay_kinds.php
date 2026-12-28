<?php
/** Places to stay of one kind, by what the owner called them or wrote about them. */
function uthenga_stays_like(array $words): array
{
    return array_values(array_filter(marketplace_fetch_properties('', 0, false), static function (array $l) use ($words): bool {
        $meta = json_decode((string) ($l['meta'] ?? ''), true) ?: [];
        $text = strtolower($l['title'] . ' ' . $l['description'] . ' ' . ($meta['category'] ?? '') . ' ' . implode(' ', array_column((array) ($meta['rooms'] ?? []), 'type')));
        foreach ($words as $word) if (str_contains($text, $word)) return true;
        return false;
    }));
}
