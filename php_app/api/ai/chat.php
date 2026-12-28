<?php
/** One question for Uthenga AI. POST {message}, from our own pages only. */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/amai.php';
header('Content-Type: application/json; charset=utf-8');
$say = static function (int $status, array $body): never { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $say(405, ['success' => false, 'message' => 'Send a question.']);
$in = json_decode((string) file_get_contents('php://input'), true) ?: [];
if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) || empty($_SESSION['csrf_token'])) $say(403, ['success' => false, 'message' => 'This page has been open a while. Refresh it and ask again.']);
// "This is wrong": the question goes to the office, so that someone can put the answer right.
$keep = static function (string $what, string $words): void {
    // No names, no numbers that could be a phone or a card, no addresses.
    $words = trim(preg_replace(['/\S+@\S+/', '/\+?\d[\d\s().-]{5,}\d/', '~https?://\S+~'], ['(email)', '(number)', '(link)'], $words));
    try { dbExecute("INSERT INTO audit_logs (user_name, user_role, action, details) VALUES ('A visitor', 'Guest', ?, ?)", [$what, mb_substr($words, 0, 200)]); }
    catch (Throwable $error) { error_log('[Uthenga AI] Could not keep a question.'); }
};
$question = mb_substr(trim((string) ($in['message'] ?? '')), 0, 400);
if ($question === '') $say(422, ['success' => false, 'message' => 'Type a question first.']);
$asked = array_filter((array) ($_SESSION['amai_asked'] ?? []), static fn($at): bool => $at > time() - 600);
if (count($asked) >= 40) $say(429, ['success' => false, 'message' => 'That is a lot of questions. Give me ten minutes.']);
$_SESSION['amai_asked'] = [...$asked, time()];
if (!empty($in['wrong'])) { $keep('Uthenga AI was wrong', $question); $say(200, ['success' => true, 'message' => 'Thank you. Our team will put it right.']); }
$memory = (array) ($_SESSION['amai_memory'] ?? []);
try { $answer = UthengaAmai::answer($question, $memory); }
catch (Throwable $error) { error_log('[Uthenga AI] ' . $error->getMessage()); $say(500, ['success' => false, 'message' => 'I could not look that up. Please try again.']); }
$_SESSION['amai_memory'] = $memory;
if (!empty($answer['missed']) && mb_strlen($question) > 3) $keep('Uthenga AI had no answer', $question);
session_write_close();
if (empty($answer['web'])) $answer['reply'] = UthengaAmai::word($question, $answer);
$answer['web'] = !empty($answer['web']);
unset($answer['missed'], $answer['help'], $answer['taught']);
$say(200, ['success' => true] + $answer);
