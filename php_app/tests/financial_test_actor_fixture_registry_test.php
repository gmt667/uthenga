<?php
require_once __DIR__ . '/support/FinancialTestActorFixtureRegistry.php';
foreach ([
    'uthenga_test_actor_79b2a7e3_users_fresh','uthenga_test_actor_79b2a7e3_users_legacy',
    'uthenga_test_actor_79b2a7e3_users_partial','uthenga_test_actor_79b2a7e3_users_equiv',
    'uthenga_test_actor_79b2a7e3_rules_fresh','uthenga_test_actor_79b2a7e3_rules_equiv',
    'uthenga_test_actor_79b2a7e3_rules_bad','uthenga_test_actor_79b2a7e3_other_bad',
    // 085-runner variants
    'uthenga_test_actor_79b2a7e3_rules_badfk','uthenga_test_actor_79b2a7e3_users_badfk',
    'uthenga_test_actor_79b2a7e3_rules_badcolumn','uthenga_test_actor_79b2a7e3_users_badcolumn',
    'uthenga_test_actor_79b2a7e3_rules_rerun','uthenga_test_actor_79b2a7e3_users_rerun',
    'uthenga_test_actor_79b2a7e3_rules_delete','uthenga_test_actor_79b2a7e3_users_delete',
    'uthenga_test_actor_79b2a7e3_rules_failure','uthenga_test_actor_79b2a7e3_users_failure',
] as $fixture) if (UthengaFinancialTestActorFixtureRegistry::descriptor($fixture) === null) throw new RuntimeException('Known fixture was rejected: ' . $fixture);
foreach ([
    'uthenga_test_actor_79b2a7e3_other_fresh','uthenga_test_actor_79b2a7e3_rules_unknown',
    'uthenga_test_actor_79b2a7e3_rules_bad_extra','uthenga_test_actor_79B2A7E3_rules_bad',
    'uthenga_test_actor_79b2a7e3_other_badfk','uthenga_test_actor_79b2a7e3_users_invalid',
] as $fixture) if (UthengaFinancialTestActorFixtureRegistry::descriptor($fixture) !== null) throw new RuntimeException('Lookalike fixture was accepted: ' . $fixture);
echo "Financial test actor fixture registry tests passed.\n";
