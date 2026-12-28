<?php
/** Metadata-driven, forward-only fee-rule actor relationship repair. */
final class UthengaFeeRuleActorMigration
{
    public static function apply(PDO $pdo): array
    {
        $schema=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        $columns=$pdo->prepare("SELECT column_name AS column_name,column_type AS column_type FROM information_schema.columns WHERE table_schema=? AND table_name='uthenga_fee_rules' AND column_name IN ('created_by','created_by_user_id')");$columns->execute([$schema]);$seen=[];foreach($columns as $row)$seen[$row['column_name']]=strtolower($row['column_type']);
        if(!isset($seen['created_by']))throw new RuntimeException('Fee-rule actor snapshot column is missing.');
        // The actor column must have exactly the type users.id has. Deployed
        // schemas use VARCHAR(30) ids ('U-1A2B3C4D'); the reference schema BIGINT.
        $users=$pdo->prepare("SELECT column_type AS type_value,collation_name AS collation_value FROM information_schema.columns WHERE table_schema=? AND table_name='users' AND column_name='id'");$users->execute([$schema]);$userId=$users->fetch(PDO::FETCH_ASSOC);
        if(!$userId)throw new RuntimeException('users.id is missing.');
        $isNumeric=str_starts_with(strtolower($userId['type_value']),'bigint');
        $target=$isNumeric?'BIGINT UNSIGNED':strtoupper($userId['type_value']).' CHARACTER SET utf8mb4 COLLATE '.$userId['collation_value'];
        $normalize=static fn(string $type):string=>preg_replace('/^(bigint)\(\d+\)/','$1',strtolower($type));
        if(isset($seen['created_by_user_id']) && $normalize($seen['created_by_user_id'])!==$normalize($userId['type_value'])){
            if((int)$pdo->query('SELECT COUNT(*) FROM uthenga_fee_rules WHERE created_by_user_id IS NOT NULL')->fetchColumn()>0)throw new RuntimeException('Fee-rule actor ID column has an incompatible type.');
            $pdo->exec("ALTER TABLE uthenga_fee_rules MODIFY COLUMN created_by_user_id {$target} NULL");
        }
        if(!isset($seen['created_by_user_id']))$pdo->exec("ALTER TABLE uthenga_fee_rules ADD COLUMN created_by_user_id {$target} NULL");
        $idx=$pdo->prepare("SELECT index_name AS index_name,seq_in_index AS seq_in_index FROM information_schema.statistics WHERE table_schema=? AND table_name='uthenga_fee_rules' AND column_name='created_by_user_id'");$idx->execute([$schema]);$indexed=false;foreach($idx as $row)if((int)$row['seq_in_index']===1)$indexed=true;if(!$indexed)$pdo->exec('ALTER TABLE uthenga_fee_rules ADD INDEX idx_fee_rules_created_by_user (created_by_user_id)');
        $fk=$pdo->prepare("SELECT rc.delete_rule AS delete_rule,kcu.referenced_table_name AS referenced_table_name,kcu.referenced_column_name AS referenced_column_name FROM information_schema.referential_constraints rc INNER JOIN information_schema.key_column_usage kcu ON kcu.constraint_schema=rc.constraint_schema AND kcu.constraint_name=rc.constraint_name AND kcu.table_name=rc.table_name WHERE rc.constraint_schema=? AND rc.table_name='uthenga_fee_rules' AND kcu.column_name='created_by_user_id'");$fk->execute([$schema]);$equivalent=false;foreach($fk as $row){if($row['referenced_table_name']==='users'&&$row['referenced_column_name']==='id'&&$row['delete_rule']==='SET NULL')$equivalent=true;else throw new RuntimeException('Incompatible fee-rule actor foreign key requires manual reviewed repair.');}
        if(!$equivalent)$pdo->exec('ALTER TABLE uthenga_fee_rules ADD CONSTRAINT fk_fee_rules_created_by_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL');
        $mapped=!$isNumeric?$pdo->exec("UPDATE uthenga_fee_rules r INNER JOIN users u ON r.created_by=u.id SET r.created_by_user_id=u.id WHERE r.created_by_user_id IS NULL"):$pdo->exec("UPDATE uthenga_fee_rules r INNER JOIN users u ON CAST(r.created_by AS UNSIGNED)=u.id SET r.created_by_user_id=u.id WHERE r.created_by_user_id IS NULL AND r.created_by REGEXP '^[0-9]+$'");
        $counts=$pdo->query("SELECT COUNT(*) examined,SUM(created_by_user_id IS NULL AND created_by IS NOT NULL AND created_by <> '') unresolved FROM uthenga_fee_rules")->fetch(PDO::FETCH_ASSOC);
        return ['examined'=>(int)$counts['examined'],'mapped'=>(int)$mapped,'unresolved'=>(int)$counts['unresolved']];
    }
}
