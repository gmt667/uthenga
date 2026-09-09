<?php
/** CLI-only contract tests for the real 085 migration entry point. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../tests/support/FinancialTestDatabase.php';
require_once __DIR__ . '/../tests/support/FinancialTestActorFixtureRegistry.php';
$pdo=UthengaFinancialTestDatabase::connect(getenv());$token='uthenga_test_actor_'.bin2hex(random_bytes(4));$children=[];$parents=[];$results=[];$cleanupBetween=null;
$q=static function(string $id):string{if(!UthengaFinancialTestActorFixtureRegistry::isScenarioIdentifier($id))throw new RuntimeException('Unsafe synthetic identifier.');return '`'.str_replace('`','``',$id).'`';};
$cleanup=function()use(&$children,&$parents,$pdo,$q){foreach(array_merge(array_reverse(array_unique($children)),array_reverse(array_unique($parents)))as$t)$pdo->exec('DROP TABLE IF EXISTS '.$q($t));};register_shutdown_function($cleanup);
$diagnose=function()use($pdo){$rows=$pdo->query("SELECT rc.constraint_name,kcu.table_name,kcu.referenced_table_name,kcu.referenced_column_name,rc.update_rule,rc.delete_rule FROM information_schema.referential_constraints rc INNER JOIN information_schema.key_column_usage kcu ON kcu.constraint_schema=rc.constraint_schema AND kcu.constraint_name=rc.constraint_name AND kcu.table_name=rc.table_name WHERE rc.constraint_schema=DATABASE() ORDER BY rc.constraint_name,kcu.table_name")->fetchAll(PDO::FETCH_ASSOC);foreach($rows as $row)fwrite(STDERR,'FK '.$row['constraint_name'].' owner='.$row['table_name'].' target='.$row['referenced_table_name'].'.'.$row['referenced_column_name'].' delete='.$row['delete_rule'].PHP_EOL);};
$run=function(string $name,callable $fn)use(&$results,&$cleanupBetween,$diagnose){$original=null;try{$fn();$results[$name]='PASS';}catch(Throwable $e){$original=$e;$results[$name]='FAIL';fwrite(STDERR,"FAIL $name: ".$e->getMessage().PHP_EOL);if(str_contains($e->getMessage(),'errno: 121'))$diagnose();}finally{if($cleanupBetween!==null)try{$cleanupBetween();}catch(Throwable $cleanupError){$results[$name]='FAIL';fwrite(STDERR,"FAIL cleanup $name: ".$cleanupError->getCode().PHP_EOL);}}};
$make=function(string $suffix,bool $legacy=false)use($pdo,$token,&$children,&$parents){$u=$token.'_users_'.$suffix;$r=$token.'_rules_'.$suffix;$parents[]=$u;$children[]=$r;$pdo->exec("CREATE TABLE `$u` (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB");$actor=$legacy?'created_by VARCHAR(255) NULL':'created_by VARCHAR(255) NULL, created_by_user_id BIGINT UNSIGNED NULL';$pdo->exec("CREATE TABLE `$r` (id INT PRIMARY KEY,$actor) ENGINE=InnoDB");return[$u,$r];};
$cleanupBetween=function()use(&$children,&$parents,$pdo,$q){foreach(array_merge(array_reverse(array_unique($children)),array_reverse(array_unique($parents)))as$t)$pdo->exec('DROP TABLE IF EXISTS '.$q($t));$children=[];$parents=[];};
$entry=__DIR__.'/../database/migrations/085_fee_rule_actor_relationship.php';
$invoke=function(string $users,string $rules)use($pdo,$entry){$collision=$pdo->query("SELECT table_name FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND constraint_type='FOREIGN KEY' AND constraint_name='fk_fee_rules_created_by_user'")->fetchColumn();if($collision!==false)throw new RuntimeException('Stable production FK name is owned by synthetic table '.$collision.'.');$pdo->exec("RENAME TABLE `$users` TO users, `$rules` TO uthenga_fee_rules");try{$migration=require $entry;if(!is_callable($migration))throw new RuntimeException('085 entry point invalid.');$migration($pdo);}finally{$pdo->exec("RENAME TABLE users TO `$users`, uthenga_fee_rules TO `$rules`");}};
// The operator runner requires the disposable schema to contain no application
// tables named users/uthenga_fee_rules. If present, fail rather than renaming.
foreach(['users','uthenga_fee_rules'] as $table){$stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$stmt->execute([$table]);if((int)$stmt->fetchColumn()!==0)throw new RuntimeException('Test database is not empty enough for isolated 085 scenarios.');}
$run('fresh_085',function()use($make,$invoke,$pdo){[$u,$r]=$make('fresh',true);$invoke($u,$r);});
$run('legacy_mapping_085',function()use($make,$invoke,$pdo){[$u,$r]=$make('legacy',true);$pdo->exec("INSERT INTO `$u` VALUES(9)");$pdo->exec("INSERT INTO `$r` VALUES(1,'9'),(2,'unknown')");$invoke($u,$r);$row=$pdo->query("SELECT created_by_user_id FROM `$r` WHERE id=1")->fetchColumn();if((int)$row!==9)throw new RuntimeException('numeric legacy actor was not mapped');});
$run('partial_repair_085',function()use($make,$invoke,$pdo){[$u,$r]=$make('partial');$invoke($u,$r);});
$run('equivalent_fk_085',function()use($make,$invoke,$pdo){[$u,$r]=$make('equiv');$pdo->exec("ALTER TABLE `$r` ADD KEY ix_actor(created_by_user_id), ADD CONSTRAINT fk_equiv_".substr(md5($r),0,8)." FOREIGN KEY(created_by_user_id) REFERENCES `$u`(id) ON DELETE SET NULL");$invoke($u,$r);});
$run('incompatible_column_085',function()use($make,$invoke,$pdo){[$u,$r]=$make('badcolumn');$pdo->exec("ALTER TABLE `$r` MODIFY created_by_user_id BIGINT NULL");try{$invoke($u,$r);throw new RuntimeException('incompatible column accepted');}catch(RuntimeException $expected){}});
$run('incompatible_fk_085',function()use($make,$invoke,$pdo){[$u,$r]=$make('badfk');$pdo->exec("ALTER TABLE `$r` ADD KEY ix_actor(created_by_user_id), ADD CONSTRAINT fk_bad_".substr(md5($r),0,8)." FOREIGN KEY(created_by_user_id) REFERENCES `$u`(id) ON DELETE RESTRICT");try{$invoke($u,$r);throw new RuntimeException('incompatible FK accepted');}catch(RuntimeException $expected){}});
$run('idempotent_rerun_085',function()use($make,$pdo,$entry){
    [$u,$r]=$make('rerun',true);
    // Keep the same canonical fixture in place for both calls. MariaDB retains
    // the stable production FK name on a renamed table, so moving it away
    // between calls would test harness behavior rather than migration 085.
    $pdo->exec("RENAME TABLE `$u` TO users, `$r` TO uthenga_fee_rules");
    try {
        $migration=require $entry;
        if(!is_callable($migration))throw new RuntimeException('085 entry point invalid.');
        $migration($pdo);
        $before=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND table_name='uthenga_fee_rules' AND constraint_name='fk_fee_rules_created_by_user'")->fetchColumn();
        $migration($pdo);
        $after=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND table_name='uthenga_fee_rules' AND constraint_name='fk_fee_rules_created_by_user'")->fetchColumn();
        if($before!==1||$after!==1)throw new RuntimeException('idempotent rerun changed foreign-key count');
    } finally {
        $pdo->exec("RENAME TABLE users TO `$u`, uthenga_fee_rules TO `$r`");
    }
});
$run('delete_set_null_085',function()use($make,$invoke,$pdo){[$u,$r]=$make('delete',true);$pdo->exec("INSERT INTO `$u` VALUES(6)");$pdo->exec("INSERT INTO `$r` VALUES(1,'6')");$invoke($u,$r);$pdo->exec("DELETE FROM `$u` WHERE id=6");$row=$pdo->query("SELECT created_by,created_by_user_id FROM `$r`")->fetch(PDO::FETCH_ASSOC);if($row['created_by']!=='6'||$row['created_by_user_id']!==null)throw new RuntimeException('SET NULL failed');});
$run('forced_failure_085',function()use($make,$invoke,$pdo){[$u,$r]=$make('failure',true);$pdo->exec("DROP TABLE `$u`");try{$invoke($u,$r);throw new RuntimeException('forced failure accepted');}catch(Throwable $expected){}});
$cleanup();foreach($results as$n=>$s)echo "$s $n".PHP_EOL;exit(in_array('FAIL',$results,true)?1:0);
