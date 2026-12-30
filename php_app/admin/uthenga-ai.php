<?php
/** Uthenga AI: what people asked that it could not answer, and the answers the office has given it. */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/amai.php';
requireAdminPermission('support.view');
$pageTitle = 'Uthenga AI';
$activeNav = 'admin-ai';
$error = '';
$may = adminHasPermission('support.manage');
$taught = amai_taught();
$left = json_decode((string) getSetting('ai_left', '[]'), true) ?: [];
$mark = static fn(string $q): string => substr(hash('sha256', implode(' ', amai_words($q)) ?: mb_strtolower($q)), 0, 16);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireAdminPermission('support.manage');
    try {
        if (!validateCsrf()) throw new RuntimeException('Your session has expired. Please try again.');
        $do = (string) ($_POST['do'] ?? '');
        $n = isset($_POST['n']) && $_POST['n'] !== '' ? (int) $_POST['n'] : -1;
        if ($do === 'save') {
            $asks = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', mb_substr((string) ($_POST['ask'] ?? ''), 0, 1000)))));
            $say = trim(mb_substr((string) ($_POST['say'] ?? ''), 0, 900));
            $link = trim(mb_substr((string) ($_POST['link'] ?? ''), 0, 300));
            if (!$asks) throw new RuntimeException('Write at least one way people ask it.');
            foreach ($asks as $line) if (count(amai_words($line)) < 2) throw new RuntimeException('“' . $line . '” is too short. It would answer questions about other things too. Use at least two words that matter.');
            if ($say === '') throw new RuntimeException('Write the answer.');
            if ($link !== '' && !preg_match('~^https://~', $link)) {
                $link = ltrim(preg_replace('~^(?:http://)?(?:www\.)?uthenga\.co/~i', '', $link), '/');
                if (!preg_match('~^[a-z0-9/_-]+\.php(?:\?[a-z0-9=&%_.-]*)?$~i', $link)) throw new RuntimeException('The page must be one of ours, like events.php, or start with https://');
            }
            $row = ['ask' => implode("\n", $asks), 'say' => $say, 'link' => $link];
            if (isset($taught[$n])) $taught[$n] = $row; else $taught[] = $row;
            if (count($taught) > 200) throw new RuntimeException('There are already 200 answers. Delete one you no longer need.');
            setSetting('ai_answers', json_encode(array_values($taught), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $_SESSION['user_id']);
            logAction('Uthenga AI taught', $asks[0]);
            $said = 'Saved. It answers this from now on.';
        } elseif ($do === 'delete' && isset($taught[$n]) && hash_equals($mark($taught[$n]['ask']), (string) ($_POST['is'] ?? ''))) {
            $gone = $taught[$n]; unset($taught[$n]);
            setSetting('ai_answers', json_encode(array_values($taught), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $_SESSION['user_id']);
            logAction('Uthenga AI answer deleted', strtok($gone['ask'], "\n"));
            $said = 'Deleted.';
        } elseif ($do === 'leave') {
            $left[] = $mark((string) ($_POST['q'] ?? ''));
            setSetting('ai_left', json_encode(array_values(array_unique(array_slice($left, -500)))), $_SESSION['user_id']);
            $said = 'Taken off the list.';
        } else throw new RuntimeException('Someone changed this list at the same time. Look again.');
        $_SESSION['admin_notice'] = $said;
        redirect(BASE_URL . 'admin/uthenga-ai.php' . ($do === 'save' ? '?try=' . rawurlencode($asks[0]) : ''));
    } catch (PDOException $fault) { throw $fault;
    } catch (RuntimeException $problem) { $error = $problem->getMessage(); }
}
$notice = $_SESSION['admin_notice'] ?? ''; unset($_SESSION['admin_notice']);
$missed = [];
foreach (dbQuery("SELECT action, details, created_at FROM audit_logs WHERE action IN ('Uthenga AI had no answer', 'Uthenga AI was wrong') AND created_at > DATE_SUB(NOW(), INTERVAL 60 DAY) ORDER BY id DESC LIMIT 1000") as $r) {
    $k = $mark((string) $r['details']);
    if (in_array($k, $left, true) || amai_taught_answer(mb_strtolower((string) $r['details']))) continue;
    $missed[$k] ??= ['q' => (string) $r['details'], 'n' => 0, 'last' => $r['created_at'], 'wrong' => false];
    $missed[$k]['n']++;
    $missed[$k]['wrong'] = $missed[$k]['wrong'] || $r['action'] === 'Uthenga AI was wrong';
}
uasort($missed, static fn(array $a, array $b): int => [$b['wrong'], $b['n'], $b['last']] <=> [$a['wrong'], $a['n'], $a['last']]);
$try = mb_substr(trim((string) ($_GET['try'] ?? '')), 0, 400);
$tried = null;
if ($try !== '') { define('UTHENGA_AI_TRYING', true); $memory = []; try { $tried = UthengaAmai::answer($try, $memory); } catch (Throwable $e) { error_log('[Uthenga AI] ' . $e->getMessage()); } }
$edit = isset($_GET['edit']) && isset($taught[(int) $_GET['edit']]) ? (int) $_GET['edit'] : -1;
$v = static fn(string $k): string => e((string) ($error !== '' && isset($_POST[$k]) ? $_POST[$k] : ($taught[$edit][$k] ?? ($k === 'ask' ? (string) ($_GET['about'] ?? '') : ''))));
$csrf = '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="page-header"><div><h1 class="page-title">Uthenga AI</h1><p class="text-muted">It looks up events, stays, buses, drinks and places by itself. Here you give it the answers it does not have.</p><p class="text-muted">Right now it reads <?= number_format(count(amai_listing_all())) ?> listings and <?= uthenga_map_ready() ? number_format(dbCount('SELECT COUNT(DISTINCT osm_ref) FROM uthenga_map_places')) . ' places on its map' : 'has no map yet' ?>. <?php $asked = dbCount('SELECT COUNT(*) FROM uthenga_listing_answers WHERE answer IS NULL'); ?><?= $asked ? number_format($asked) . ($asked === 1 ? ' question is' : ' questions are') . ' waiting for a business to answer.' : 'No question is waiting for a business.' ?></p></div><div><a class="btn btn-secondary" href="<?= PUBLIC_BASE_URL ?>ai/chat.php" target="_blank" rel="noopener">Open it</a></div></div>
<?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section><h2>Try a question</h2><form class="ws-filter" method="get"><input class="form-control" type="search" name="try" aria-label="A question" maxlength="400" placeholder="Ask it something" value="<?= e($try) ?>"><button class="btn btn-secondary">Ask</button></form>
<?php if ($tried): ?><div class="ai-tried"><p><?= e($tried['reply']) ?></p><?php if ($tried['items']): ?><ul><?php foreach ($tried['items'] as $i): ?><li><strong><?= e($i['title']) ?></strong>, <?= e($i['about']) ?><?= $i['price'] !== '' ? ', ' . e($i['price']) : '' ?></li><?php endforeach; ?></ul><?php endif; ?><?php if ($may && empty($tried['taught'])): ?><p><a href="?about=<?= rawurlencode($try) ?>#answer">Give it a better answer</a></p><?php endif; ?></div><?php endif; ?></section>
<section><h2>Questions it could not answer</h2>
<?php if (!$missed): ?><p class="cx-none">None in the last 60 days.</p><?php else: ?><table class="ws-table"><thead><tr><th>What people asked</th><th class="num">Times</th><th>Last asked</th><th><span class="sr-only">Decide</span></th></tr></thead><tbody><?php foreach (array_slice($missed, 0, 40, true) as $m): ?><tr><td><strong><?= e($m['q']) ?></strong><?= $m['wrong'] ? ' <span class="badge badge-pending">Someone said the answer was wrong</span>' : '' ?></td><td class="num"><?= number_format($m['n']) ?></td><td><?= e(office_when($m['last'])) ?></td><td><?php if ($may): ?><div class="staff__do"><a class="btn btn-secondary btn-sm" href="?about=<?= rawurlencode($m['q']) ?>#answer">Answer it</a><form method="post"><?= $csrf ?><input type="hidden" name="q" value="<?= e($m['q']) ?>"><button class="btn btn-secondary btn-sm" name="do" value="leave">Leave it</button></form></div><?php endif; ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<?php if ($may): ?><section><h2 id="answer"><?= $edit >= 0 ? 'Change an answer' : 'Give it an answer' ?></h2><form method="post" action="uthenga-ai.php" class="ws-form" style="max-width:640px"><?= $csrf ?><input type="hidden" name="n" value="<?= $edit >= 0 ? $edit : '' ?>">
  <label class="form-label" for="aa">How people ask it, one way on each line</label><textarea class="form-control" id="aa" name="ask" rows="3" maxlength="1000" required placeholder="do you have parking at the office&#10;office parking"><?= $v('ask') ?></textarea>
  <p class="text-muted" style="margin:0">It also understands other ways that use the same main words.</p>
  <label class="form-label" for="as">What it says</label><textarea class="form-control" id="as" name="say" rows="4" maxlength="900" required><?= $v('say') ?></textarea>
  <p class="text-muted" style="margin:0">Leave out prices and times that change, because nobody will remember to correct them here.</p>
  <label class="form-label" for="al">Page to open, if there is one</label><input class="form-control" id="al" name="link" maxlength="300" placeholder="faq.php" value="<?= $v('link') ?>">
  <p><button class="btn btn-primary" name="do" value="save"><?= $edit >= 0 ? 'Save' : 'Teach it' ?></button><?php if ($edit >= 0): ?> <a class="btn btn-secondary" href="uthenga-ai.php">Cancel</a><?php endif; ?></p></form></section><?php endif; ?>
<section><h2>Answers you gave it</h2>
<?php if (!$taught): ?><p class="cx-none">None yet.</p><?php else: ?><table class="ws-table"><thead><tr><th>When people ask</th><th>It says</th><th>Page</th><th><span class="sr-only">Change</span></th></tr></thead><tbody><?php foreach ($taught as $n2 => $a): ?><tr><td><?= nl2br(e($a['ask'])) ?></td><td><?= e($a['say']) ?></td><td><?= e($a['link'] !== '' ? $a['link'] : 'None') ?></td><td><?php if ($may): ?><div class="staff__do"><a class="btn btn-secondary btn-sm" href="?edit=<?= $n2 ?>#answer">Change</a><form method="post"><?= $csrf ?><input type="hidden" name="n" value="<?= $n2 ?>"><input type="hidden" name="is" value="<?= $mark($a['ask']) ?>"><button class="btn btn-danger btn-sm" name="do" value="delete" onclick="return confirm('Delete this answer?')">Delete</button></form></div><?php endif; ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></section>
<?php require_once __DIR__ . '/includes/admin_footer.php';
