<?php
/** Scanning tickets for an organiser who put you on their team. */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth_check.php';
requireLogin();
require_once __DIR__ . '/includes/tie/bootstrap.php';
require_once __DIR__ . '/includes/tie/Staff.php';
require_once __DIR__ . '/includes/dashboard_shell.php';
require_once __DIR__ . '/includes/gate_screen.php';

$duties = (new UthengaStaffService($pdo))->gateDuties((string) $_SESSION['user_id']);
$for = (string) ($_REQUEST['for'] ?? '');
if (!isset($duties[$for])) $for = (string) (array_key_first($duties) ?? '');
// Only events, and only the ones this person was given.
$doors = $for === '' ? [] : array_values(array_filter(UthengaGate::doors($for), static fn(array $d): bool => $d['kind'] === 'event' && ($duties[$for]['all'] || in_array($d['id'], $duties[$for]['listings'], true))));
$others = '';
foreach (array_diff(array_keys($duties), [$for]) as $id) $others .= '<a href="' . BASE_URL . 'gate-duty.php?for=' . rawurlencode((string) $id) . '">' . e(uthenga_vendor_business_name((string) $id)) . '</a> ';
uthenga_gate_screen($for, $doors, ['title' => $for === '' ? 'Gate duty' : 'Gate duty for ' . uthenga_vendor_business_name($for), 'active' => 'gate-duty.php', 'actions' => $others], ['for' => $for]);
