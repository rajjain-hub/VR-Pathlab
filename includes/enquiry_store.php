<?php
declare(strict_types=1);
require_once __DIR__.'/firestore_documents.php';
// Transitional enquiry store. SQL authentication stays authoritative until account migration.
function vrEnquiriesCloud(): bool {return getenv('VR_ENQUIRY_BACKEND')==='firestore';}
function vrEnquiryCreate(array $fields): void {
    $now=gmdate('c');
    vrFsCreate('enquiries_v2',bin2hex(random_bytes(16)),array_merge($fields,['status'=>'new','admin_reply'=>null,'replied_at'=>null,'created_at'=>$now,'updated_at'=>$now]));
}
function vrEnquiryList(?int $customerId=null): array {
    $query=['from'=>[['collectionId'=>'enquiries_v2']],'limit'=>200,'orderBy'=>[['field'=>['fieldPath'=>'created_at'],'direction'=>'DESCENDING']]];
    if($customerId!==null){
        if($customerId<1)throw new InvalidArgumentException('Invalid customer');
        $query['where']=['fieldFilter'=>['field'=>['fieldPath'=>'user_id'],'op'=>'EQUAL','value'=>vrFsValue($customerId)]];
    }
    $rows=vrFirestore(':runQuery','POST',['structuredQuery'=>$query]);
    $result=[];
    foreach($rows as $row){
        if(!isset($row['document']))continue;
        $doc=$row['document'];$fields=array_map('vrFsDecode',$doc['fields']??[]);
        if($customerId!==null&&($fields['user_id']??null)!==$customerId)throw new RuntimeException('Enquiry ownership mismatch');
        $fields['id']=basename($doc['name']);$result[]=$fields;
    }
    return $result;
}
function vrEnquiryReply(string $id,string $status,string $reply,int $adminId): void {
    if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!in_array($status,['new','in_progress','resolved'],true)||mb_strlen($reply)>5000||$adminId<1)throw new InvalidArgumentException('Invalid enquiry update');
    $doc=vrFsGet('enquiries_v2',$id);
    if(!$doc)throw new RuntimeException('Enquiry not found');
    $fields=$doc['fields'];$fields['status']=$status;$fields['admin_reply']=$reply!==''?$reply:null;
    $fields['replied_at']=$reply!==''?gmdate('c'):null;$fields['updated_at']=gmdate('c');$fields['updated_by']=$adminId;
    vrFsReplace('enquiries_v2',$id,$fields,(string)$doc['updateTime']);
}
