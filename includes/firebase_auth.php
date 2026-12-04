<?php
declare(strict_types=1);
require_once __DIR__.'/firestore_documents.php';
// Migration primitives only. Do not enable until all account consumers use Firebase UIDs.
function vrAuthCall(string $operation,array $payload): array {
    if(!in_array($operation,['signUp','signInWithPassword','lookup'],true))throw new InvalidArgumentException('Unsupported auth operation');
    $key=(string)getenv('FIREBASE_WEB_API_KEY');
    if($key==='')throw new RuntimeException('Firebase web API key missing');
    return vrFirebaseHttp('https://identitytoolkit.googleapis.com/v1/accounts:'.$operation.'?key='.rawurlencode($key),'POST',['Content-Type: application/json'],json_encode($payload,JSON_THROW_ON_ERROR));
}
function vrAuthUid(string $uid): string {
    if(!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$uid))throw new RuntimeException('Invalid Firebase identity');
    return $uid;
}
function vrAuthProfile(string $uid,string $requiredRole): array {
    if(!in_array($requiredRole,['customer','admin'],true))throw new InvalidArgumentException('Invalid role');
    $doc=vrFsGet('user_profiles',vrAuthUid($uid));
    $profile=$doc['fields']??[];
    if(($profile['active']??false)!==true||($profile['role']??'')!==$requiredRole)throw new RuntimeException('Account access denied');
    return $profile;
}
function vrAuthSignIn(string $email,string $password,string $requiredRole): array {
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$password===''||strlen($password)>1024)throw new InvalidArgumentException('Invalid credentials');
    $result=vrAuthCall('signInWithPassword',['email'=>strtolower(trim($email)),'password'=>$password,'returnSecureToken'=>true]);
    $uid=vrAuthUid((string)($result['localId']??''));
    $profile=vrAuthProfile($uid,$requiredRole);
    if(strtolower((string)($profile['email']??''))!==strtolower((string)($result['email']??'')))throw new RuntimeException('Account identity mismatch');
    return ['uid'=>$uid,'profile'=>$profile];
}
// Registration does not grant any admin role; callers must enforce rate limits and CSRF first.
function vrAuthRegisterCustomer(string $email,string $password,string $name): string {
    $email=strtolower(trim($email));$name=trim($name);
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254||strlen($password)<8||strlen($password)>128||!preg_match('/[A-Z]/',$password)||!preg_match('/[0-9]/',$password)||!preg_match('/[^A-Za-z0-9]/',$password)||mb_strlen($name)<2||mb_strlen($name)>120)throw new InvalidArgumentException('Invalid registration');
    $result=vrAuthCall('signUp',['email'=>$email,'password'=>$password,'returnSecureToken'=>true]);
    $uid=vrAuthUid((string)($result['localId']??''));
    // Fail closed if profile creation fails. An orphan auth account requires administrative reconciliation.
    vrFsCreate('user_profiles',$uid,['email'=>$email,'full_name'=>$name,'role'=>'customer','active'=>true,'created_at'=>gmdate('c')]);
    return $uid;
}
