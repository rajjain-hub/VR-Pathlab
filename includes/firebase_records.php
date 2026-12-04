<?php
declare(strict_types=1);
require_once __DIR__.'/firebase_auth.php';
// Server-side record access. All identities must come from an authenticated session,
// never from request parameters. Existing SQL pages do not call these functions yet.
function vrRecordQuery(string $collection,string $field,string $uid,int $limit=100): array {
    if(!in_array($collection,['bookings','contact_enquiries','lab_reports'],true)||$field!=='owner_uid'||$limit<1||$limit>200)throw new InvalidArgumentException('Invalid query');
    $rows=vrFirestore(':runQuery','POST',['structuredQuery'=>[
        'from'=>[['collectionId'=>$collection]],
        'where'=>['fieldFilter'=>['field'=>['fieldPath'=>$field],'op'=>'EQUAL','value'=>vrFsValue(vrAuthUid($uid))]],
        'limit'=>$limit
    ]]);
    $result=[];
    foreach($rows as $row){
        if(!isset($row['document']))continue;
        $doc=$row['document'];
        $fields=array_map('vrFsDecode',$doc['fields']??[]);
        if(($fields['owner_uid']??null)!==$uid)throw new RuntimeException('Record ownership mismatch');
        $result[]=['id'=>basename($doc['name']),'fields'=>$fields];
    }
    return $result;
}
function vrCustomerRecords(string $uid,string $collection,int $limit=100): array {
    vrAuthProfile($uid,'customer');
    if(!in_array($collection,['bookings','contact_enquiries'],true))throw new InvalidArgumentException('Invalid collection');
    return vrRecordQuery($collection,'owner_uid',$uid,$limit);
}
// Calendar months, clamped to the final day of the destination month (SQL-compatible).
function vrReportExpiry(DateTimeImmutable $uploaded): DateTimeImmutable {
    $target=$uploaded->modify('first day of this month')->modify('+6 months');
    return $target->setTime((int)$uploaded->format('H'),(int)$uploaded->format('i'),(int)$uploaded->format('s'))->setDate((int)$target->format('Y'),(int)$target->format('m'),min((int)$uploaded->format('d'),(int)$target->format('t')));
}
function vrReportVisible(array $fields,string $uid,DateTimeImmutable $now): bool {
    if(($fields['owner_uid']??null)!==$uid||!is_string($fields['created_at']??null))return false;
    $raw=$fields['created_at'];
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:sP',$raw);
    if(!$date||$date->format('Y-m-d\\TH:i:sP')!==$raw)return false;
    return $date<=$now&&$now<vrReportExpiry($date);
}
function vrCustomerReport(string $uid,string $id): ?array {
    vrAuthProfile($uid,'customer');
    $doc=vrFsGet('lab_reports',$id);
    if(!$doc)return null;
    $fields=$doc['fields'];
    if(!vrReportVisible($fields,$uid,new DateTimeImmutable('now',new DateTimeZone('UTC'))))return null;
    $booking=vrFsGet('bookings',(string)($fields['booking_id']??''));
    if(!$booking||($booking['fields']['owner_uid']??null)!==$uid)return null;
    return $fields;
}
