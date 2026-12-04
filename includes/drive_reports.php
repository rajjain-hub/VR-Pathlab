<?php
declare(strict_types=1);
const VR_REPORT_MAX = 4 * 1024 * 1024;
function vrDriveEnabled(): bool {
 return getenv('GOOGLE_DRIVE_FOLDER_ID') !== false && getenv('GOOGLE_DRIVE_FOLDER_ID') !== '';
}
function vrDriveRequest(string $url, string $method='GET', array $headers=[], ?string $body=null, int $limit=VR_REPORT_MAX): string {
 $ch=curl_init($url);
 $out='';
 curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$out,$limit):int{if(strlen($out)+strlen($chunk)>$limit)return 0;$out.=$chunk;return strlen($chunk);}]);
 if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$body);
 $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
 if($ok===false||$status<200||$status>=300)throw new RuntimeException('Drive request failed ('.$status.')');
 return $out;
}
function vrDriveToken(): string {
 static $token=null;
 if($token!==null)return $token;
 $params=['grant_type'=>'refresh_token','client_id'=>getenv('GOOGLE_CLIENT_ID'),'client_secret'=>getenv('GOOGLE_CLIENT_SECRET'),'refresh_token'=>getenv('GOOGLE_REFRESH_TOKEN')];
 foreach($params as $v)if(!$v)throw new RuntimeException('Drive credentials missing');
 $data=json_decode(vrDriveRequest('https://oauth2.googleapis.com/token','POST',['Content-Type: application/x-www-form-urlencoded'],http_build_query($params),65536),true,512,JSON_THROW_ON_ERROR);
 if(empty($data['access_token']))throw new RuntimeException('Drive token unavailable');
 return $token=$data['access_token'];
}
function vrDriveFolder(): string {
 $id=(string)getenv('GOOGLE_DRIVE_FOLDER_ID');
 if(!preg_match('/^[A-Za-z0-9_-]+$/D',$id))throw new RuntimeException('Invalid folder configuration');
 return $id;
}
function vrDriveUpload(string $key,string $pdf): void {
 if(!preg_match('/^[a-f0-9]{48}\.pdf$/D',$key)||strlen($pdf)>VR_REPORT_MAX||!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Invalid report');
 $boundary=bin2hex(random_bytes(24));
 $meta=json_encode(['name'=>$key,'parents'=>[vrDriveFolder()],'mimeType'=>'application/pdf'],JSON_THROW_ON_ERROR);
 $body="--".$boundary."\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n".$meta."\r\n--".$boundary."\r\nContent-Type: application/pdf\r\n\r\n".$pdf."\r\n--".$boundary."--\r\n";
 $data=json_decode(vrDriveRequest('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id','POST',['Authorization: Bearer '.vrDriveToken(),'Content-Type: multipart/related; boundary='.$boundary],$body,65536),true,512,JSON_THROW_ON_ERROR);
 if(empty($data['id']))throw new RuntimeException('Drive upload unconfirmed');
}
function vrDriveRead(string $key): string {
 if(!preg_match('/^[a-f0-9]{48}\.pdf$/D',$key))throw new RuntimeException('Invalid report key');
 $q="'".vrDriveFolder()."' in parents and name = '".$key."' and trashed = false";
 $url='https://www.googleapis.com/drive/v3/files?'.http_build_query(['q'=>$q,'fields'=>'nextPageToken,files(id,mimeType)','pageSize'=>2]);
 $headers=['Authorization: Bearer '.vrDriveToken()];
 $data=json_decode(vrDriveRequest($url,'GET',$headers,null,65536),true,512,JSON_THROW_ON_ERROR);
 $files=$data['files']??[];
 if(count($files)!==1||!empty($data['nextPageToken'])||($files[0]['mimeType']??'')!=='application/pdf')throw new RuntimeException('Report unavailable');
 $pdf=vrDriveRequest('https://www.googleapis.com/drive/v3/files/'.rawurlencode($files[0]['id']).'?alt=media','GET',$headers);
 if(!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Invalid stored report');
 return $pdf;
}
