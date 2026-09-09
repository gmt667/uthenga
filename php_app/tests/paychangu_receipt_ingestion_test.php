<?php
require_once dirname(__DIR__) . '/includes/financial_callbacks.php';
$raw=json_encode(['event_type'=>'checkout.payment','tx_ref'=>'TEST-RECEIPT-1','charge_id'=>'event-test-1','currency'=>'MWK','amount'=>'10.00','status'=>'success']);$secret='fixture-only-secret';
$event=(new UthengaPaychanguCallbackAdapter())->authenticate($raw,hash_hmac('sha256',$raw,$secret),$secret);
if($event['state']!=='SUCCESSFUL'||$event['digest']!==hash('sha256',$raw))throw new RuntimeException('Receipt fixture was not normalized.');
foreach(['',str_repeat('f',64)]as$sig){try{(new UthengaPaychanguCallbackAdapter())->authenticate($raw,$sig,$secret);throw new RuntimeException('Invalid signature accepted.');}catch(InvalidArgumentException $expected){}}
echo "PayChangu receipt ingestion tests passed.\n";
