<?php
/** Canonical PayChangu receipt endpoint. It never fulfils or marks payment paid. */
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../includes/financial_callbacks.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['status'=>'rejected']); exit; }
$contentType=strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]));
if($contentType!=='application/json'){http_response_code(415);echo json_encode(['status'=>'rejected']);exit;}
$raw=(string)file_get_contents('php://input');
$signature=trim((string)($_SERVER['HTTP_SIGNATURE']??''));
$secret=(string)uthenga_env('PAYCHANGU_WEBHOOK_SECRET','');
try{
    $result=UthengaPaychanguReceiptIngestion::ingest($raw,$signature,$secret);
    http_response_code(200);echo json_encode(['status'=>'accepted','receipt_status'=>$result['status']]);
}catch(InvalidArgumentException $e){http_response_code(400);echo json_encode(['status'=>'rejected']);}
catch(Throwable $e){error_log('[PayChanguReceipt] persistence_failure');http_response_code(503);echo json_encode(['status'=>'retry']);}
