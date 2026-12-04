<?php
declare(strict_types=1);
// Server-only Firestore REST transport. Callers must enforce authorization.
function vrFirebaseProject(): string {
    $project=(string)getenv('FIREBASE_PROJECT_ID');
    if(!preg_match('/^[a-z][a-z0-9-]{4,29}$/D',$project))throw new RuntimeException('Firebase project not configured');
    return $project;
}
function vrFirebaseBase64(string $value): string {
    return rtrim(strtr(base64_encode($value),'+/','-_'),'=');
}
function vrFirebaseHttp(string $url,string $method,array $headers,?string $body=null): array {
    $ch=curl_init($url);
    $result='';
    curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$result):int{if(strlen($result)+strlen($chunk)>4194304)return 0;$result.=$chunk;return strlen($chunk);}]);
    if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$body);
    $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    if($ok===false)throw new RuntimeException('Firebase network request failed');
    if($status<200||$status>=300)throw new RuntimeException('Firebase HTTP '.$status,$status);
    return $result === '' ? [] : json_decode($result,true,512,JSON_THROW_ON_ERROR);
}
function vrFirebaseToken(): string {
    static $token=null,$expiry=0;
    if($token!==null&&time()<$expiry-60)return $token;
    vrFirebaseProject();
    $email=(string)getenv('FIREBASE_CLIENT_EMAIL');
    $pem=str_replace('\\n',"\n",(string)getenv('FIREBASE_PRIVATE_KEY'));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$pem==='')throw new RuntimeException('Firebase credentials missing');
    $now=time();
    $jwt=vrFirebaseBase64(json_encode(['alg'=>'RS256','typ'=>'JWT'],JSON_THROW_ON_ERROR)).'.'.vrFirebaseBase64(json_encode(['iss'=>$email,'scope'=>'https://www.googleapis.com/auth/datastore','aud'=>'https://oauth2.googleapis.com/token','iat'=>$now,'exp'=>$now+3600],JSON_THROW_ON_ERROR));
    $signature='';
    if(!openssl_sign($jwt,$signature,$pem,OPENSSL_ALGO_SHA256))throw new RuntimeException('Firebase signing failed');
    $result=vrFirebaseHttp('https://oauth2.googleapis.com/token','POST',['Content-Type: application/x-www-form-urlencoded'],http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$jwt.'.'.vrFirebaseBase64($signature)]));
    if(empty($result['access_token']))throw new RuntimeException('Firebase access token missing');
    $expiry=$now+(int)($result['expires_in']??3600);
    return $token=$result['access_token'];
}
function vrFirestore(string $path,string $method='GET',?array $data=null,array $query=[]): array {
    if(!preg_match('~^[A-Za-z0-9_./:-]*$~D',$path)||str_contains($path,'..'))throw new InvalidArgumentException('Invalid Firestore path');
    $url='https://firestore.googleapis.com/v1/projects/'.vrFirebaseProject().'/databases/(default)/documents'.$path;
    if($query)$url.='?'.http_build_query($query);
    return vrFirebaseHttp($url,$method,['Authorization: Bearer '.vrFirebaseToken(),'Content-Type: application/json'],$data===null?null:json_encode($data,JSON_THROW_ON_ERROR));
}
