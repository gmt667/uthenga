<?php
/** Only real YouTube videos count as a video link, however the link was copied. */
define('UT_TEST', true);
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/videos.php';
$good = 'cgaSnTnWOOE';
$bad = 0;
$is = static function (string $link, string $want) use (&$bad): void { if (ut_video_id($link) !== $want) { $bad++; echo "WRONG $link gave '" . ut_video_id($link) . "'\n"; } };
foreach (["https://www.youtube.com/watch?v=$good&list=RD$good&start_radio=1&pp=ygUW%3D", "youtube.com/watch?v=$good", "https://m.youtube.com/watch?app=desktop&v=$good", "https://youtu.be/$good?si=abc", "https://www.youtube.com/shorts/$good?feature=share", "https://www.youtube.com/live/$good", "https://www.youtube.com/embed/$good", "https://music.youtube.com/watch?v=$good", "  https://youtu.be/$good  "] as $link) $is($link, $good);
foreach (['', 'hello', 'https://www.youtube.com/', 'https://www.youtube.com/@uthenga', 'https://www.youtube.com/playlist?list=PL123', 'https://youtu.be/short', "https://evil.example/watch?v=$good", "https://youtube.com.evil.example/watch?v=$good", "https://notyoutube.com/watch?v=$good", "javascript:alert(1)//youtu.be/$good", 'https://youtu.be/"><script>1', "https://www.youtube.com/watch?v[]=$good", 'https://vimeo.com/123456789'] as $link) $is($link, '');
$html = ut_video_box(['youtube_id' => $good, 'title' => '<b>"x"</b>', 'channel' => '<i>y</i>'], 'About');
if (str_contains($html, '<b>') || str_contains($html, '<i>')) { $bad++; echo "WRONG names are not escaped\n"; }
echo $bad ? "$bad WRONG\n" : "OK\n";
exit($bad ? 1 : 0);
