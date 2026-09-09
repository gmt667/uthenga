<?php
$reset = file_get_contents(dirname(__DIR__) . '/tools/financial_test_reset.php');
if ($reset === false) throw new RuntimeException('Financial test reset tool is missing.');
foreach ([
    'UthengaFinancialTestDatabase::configuration(getenv())', 'UthengaFinancialTestDatabase::connect(getenv())',
    'uthenga_app', 'uthenga_db', '$allowlist', 'unexpected tables detected', 'non-disposable data detected',
    "in_array('--confirm', \$argv, true)", 'Type RESET', '$dropOrder', 'uthenga_provider_callback_processing',
    'uthenga_provider_callback_receipts', 'uthenga_test_migrations', 'DROP TABLE IF EXISTS', 'Reset incomplete',
    'FinancialTestActorFixtureRegistry.php', 'UthengaFinancialTestActorFixtureRegistry::descriptor', 'uthenga_test_actor_', 'invalid rules fixture shape', 'invalid users fixture shape',
    'foreign key outside the validated legacy fixture set', 'information_schema.triggers', 'information_schema.routines',
    '$foreignKeys', '$legacyDropOrder', 'invalid negative rules_bad fixture shape', 'invalid negative rules_bad fixture index contract',
    'invalid negative rules_bad foreign-key target', "'_other_bad'", 'expectedParent',
    'invalid equivalent rules fixture contract', 'invalid other_bad fixture shape',
    'invalid equivalent users fixture shape',
] as $required) if (!str_contains($reset, $required)) throw new RuntimeException('Reset tool lacks required control: ' . $required);
if (str_contains($reset, 'DROP DATABASE') || str_contains($reset, 'FOREIGN_KEY_CHECKS')) throw new RuntimeException('Reset tool contains an unsafe reset operation.');
if (strpos($reset, "'uthenga_provider_callback_processing'") > strpos($reset, "'uthenga_provider_callback_receipts'")) throw new RuntimeException('Reset order is not child-first.');
if (strpos($reset, 'Planned disposable test-schema reset:') > strpos($reset, "Type RESET to remove only these disposable test tables:")) throw new RuntimeException('Reset confirmation can occur before the inventory is displayed.');
// Naming contract must cover every suffix produced by both scenario runners.
$contract = '/^uthenga_test_actor_[a-f0-9]{8}_(?:(?:users|rules)_(?:fresh|legacy|partial|equiv|bad|badfk|rerun|delete|failure|badcolumn)|other_bad)$/';
// All known token-79b2a7e3 orphans plus 085-runner suffixes must be accepted.
foreach ([
    'uthenga_test_actor_79b2a7e3_users_fresh', 'uthenga_test_actor_79b2a7e3_users_legacy',
    'uthenga_test_actor_79b2a7e3_users_partial', 'uthenga_test_actor_79b2a7e3_users_equiv',
    'uthenga_test_actor_79b2a7e3_rules_fresh', 'uthenga_test_actor_79b2a7e3_rules_equiv',
    'uthenga_test_actor_79b2a7e3_rules_bad', 'uthenga_test_actor_79b2a7e3_other_bad',
    // 085-runner additional suffixes
    'uthenga_test_actor_79b2a7e3_rules_badfk', 'uthenga_test_actor_79b2a7e3_users_badfk',
    'uthenga_test_actor_79b2a7e3_rules_badcolumn', 'uthenga_test_actor_79b2a7e3_users_badcolumn',
    'uthenga_test_actor_79b2a7e3_rules_rerun', 'uthenga_test_actor_79b2a7e3_users_rerun',
    'uthenga_test_actor_79b2a7e3_rules_delete', 'uthenga_test_actor_79b2a7e3_users_delete',
    'uthenga_test_actor_79b2a7e3_rules_failure', 'uthenga_test_actor_79b2a7e3_users_failure',
] as $known) if (preg_match($contract, $known) !== 1) throw new RuntimeException('Known legacy fixture was rejected by the naming contract: ' . $known);
// Lookalikes, unknown suffixes, and cross-token variants must be rejected.
foreach ([
    'uthenga_test_actor_79b2a7e3_anything_bad', 'uthenga_test_actor_79b2a7e3_other_fresh',
    'uthenga_test_actor_79b2a7e3_rules_bad_extra', 'uthenga_test_actor_79B2A7E3_rules_bad',
    'uthenga_test_actor_79b2a7e3_other_badfk', 'uthenga_test_actor_79b2a7e3_users_unknown',
    'uthenga_test_actor_79b2a7e3_rules_unknown',
] as $unknown) if (preg_match($contract, $unknown) === 1) throw new RuntimeException('Arbitrary similarly named fixture was accepted by the naming contract: ' . $unknown);
if (!str_contains($reset, 'if (!isset($legacy[$child]) || !isset($legacy[$parent]))')) throw new RuntimeException('Foreign keys to normal tables are not rejected.');
if (!str_contains($reset, '$descriptor[\'scenario\'] === \'bad\'') || !str_contains($reset, "'ix_actor'")) throw new RuntimeException('Negative rules_bad contract is not strictly validated.');
echo "Financial test reset static tests passed.\n";
