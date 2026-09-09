<?php
/** Shared, test-only naming registry for disposable fee-rule actor fixtures. */
final class UthengaFinancialTestActorFixtureRegistry
{
    private const SCENARIOS = ['fresh','legacy','partial','equiv','bad','badfk','rerun','delete','failure','badcolumn'];

    public static function descriptor(string $table): ?array
    {
        if (!preg_match('/^uthenga_test_actor_([a-f0-9]{8})_(users|rules|other)_([a-z]+)$/', $table, $match)) return null;
        if (!in_array($match[3], self::SCENARIOS, true) || ($match[2] === 'other' && $match[3] !== 'bad')) return null;
        return ['token'=>$match[1], 'kind'=>$match[2], 'scenario'=>$match[3]];
    }

    public static function isScenarioIdentifier(string $table): bool
    {
        return self::descriptor($table) !== null || preg_match('/^uthenga_test_actor_[a-f0-9]{8}_failure_bad$/', $table) === 1;
    }
}
