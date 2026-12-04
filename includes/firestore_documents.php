<?php
declare(strict_types=1);
// Firestore document conversion helpers; no client access or SQL emulation.
require_once __DIR__.'/firebase_server.php';
function vrFsValue(mixed $v): array {
    if($v===null)return ['nullValue'=>null];
    if(is_bool($v))return ['booleanValue'=>$v];
    if(is_int($v))return ['integerValue'=>(string)$v];
    if(is_float($v)&&is_finite($v))return ['doubleValue'=>$v];
    if(is_string($v))return ['stringValue'=>$v];
    if(is_array($v)){
        if(array_is_list($v))return ['arrayValue'=>['values'=>array_map('vrFsValue',$v)]];
        return ['mapValue'=>['fields'=>vrFsFields($v)]];
    }
    throw new InvalidArgumentException('Unsupported Firestore value');
}
function vrFsFields(array $fields): array {
    $result=[];
    foreach($fields as $key=>$value)$result[(string)$key]=vrFsValue($value);
    return $result;
}
function vrFsDecode(array $value): mixed {
    if(array_key_exists('nullValue',$value))return null;
    foreach(['stringValue','booleanValue','doubleValue','timestampValue'] as $key)
        if(array_key_exists($key,$value))return $value[$key];
    if(isset($value['integerValue']))return (int)$value['integerValue'];
    if(isset($value['arrayValue']))return array_map('vrFsDecode',$value['arrayValue']['values']??[]);
    if(isset($value['mapValue']))return array_map('vrFsDecode',$value['mapValue']['fields']??[]);
    throw new RuntimeException('Unsupported Firestore response');
}
function vrFsDocumentPath(string $collection,string $id): string {
    if(!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,79}$/D',$collection)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$id))throw new InvalidArgumentException('Invalid document path');
    return '/'.$collection.'/'.$id;
}
function vrFsGet(string $collection,string $id): ?array {
    try {$doc=vrFirestore(vrFsDocumentPath($collection,$id));}
    catch(RuntimeException $e){if($e->getCode()===404)return null;throw $e;}
    return ['fields'=>array_map('vrFsDecode',$doc['fields']??[]),'updateTime'=>$doc['updateTime']??null];
}
function vrFsCreate(string $collection,string $id,array $fields): array {
    return vrFirestore(vrFsDocumentPath($collection,$id),'PATCH',['fields'=>vrFsFields($fields)],['currentDocument.exists'=>'false']);
}
function vrFsReplace(string $collection,string $id,array $fields,string $version): array {
    if($version==='')throw new InvalidArgumentException('Missing document version');
    return vrFirestore(vrFsDocumentPath($collection,$id),'PATCH',['fields'=>vrFsFields($fields)],['currentDocument.updateTime'=>$version]);
}
function vrFsDelete(string $collection,string $id,string $version): void {
    if($version==='')throw new InvalidArgumentException('Missing document version');
    vrFirestore(vrFsDocumentPath($collection,$id),'DELETE',null,['currentDocument.updateTime'=>$version]);
}
