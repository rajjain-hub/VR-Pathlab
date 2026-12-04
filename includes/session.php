<?php
declare(strict_types=1);
// Opt-in Firestore sessions. Existing local PHP installations remain unchanged.
require_once __DIR__.'/firestore_documents.php';
final class VrFirestoreSession implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private array $versions=[];
    private const TTL=7200;
    private function key(string $id): string {return hash('sha256',$id);}
    public function open(string $path,string $name): bool{return true;}
    public function close(): bool{return true;}
    public function validateId(string $id): bool {
        $doc=vrFsGet('web_sessions',$this->key($id));
        return $doc!==null && (int)($doc['fields']['expires']??0)>time();
    }
    public function read(string $id): string|false {
        $key=$this->key($id);
        $doc=vrFsGet('web_sessions',$key);
        $this->versions[$key]=$doc['updateTime']??null;
        if(!$doc||(int)($doc['fields']['expires']??0)<=time())return '';
        return base64_decode((string)($doc['fields']['payload']??''),true);
    }
    public function write(string $id,string $data): bool {
        if(strlen($data)>65536)return false;
        $key=$this->key($id);
        $fields=['payload'=>base64_encode($data),'expires'=>time()+self::TTL];
        try {
            $version=$this->versions[$key]??null;
            $doc=$version?vrFsReplace('web_sessions',$key,$fields,$version):vrFsCreate('web_sessions',$key,$fields);
            $this->versions[$key]=$doc['updateTime']??null;
            return true;
        }catch(Throwable $e){error_log('Session write failed');return false;}
    }
    public function updateTimestamp(string $id,string $data): bool{return $this->write($id,$data);}
    public function destroy(string $id): bool {
        $key=$this->key($id);
        try {
            $doc=vrFsGet('web_sessions',$key);
            if($doc)vrFsReplace('web_sessions',$key,['payload'=>'','expires'=>0],(string)$doc['updateTime']);
            unset($this->versions[$key]);
            return true;
        }catch(Throwable $e){error_log('Session destruction failed');return false;}
    }
    // Expired documents are rejected at read time; scheduled cleanup is separate.
    public function gc(int $max_lifetime): int|false{return 0;}
}
function vrStartSession(): void {
    if(session_status()===PHP_SESSION_ACTIVE)return;
    if(headers_sent())throw new RuntimeException('Session must start before output');
    $cloud=getenv('VR_SESSION_BACKEND')==='firestore';
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$cloud||(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),'httponly'=>true,'samesite'=>'Lax']);
    if($cloud)session_set_save_handler(new VrFirestoreSession(),true);
    if(!session_start())throw new RuntimeException('Session unavailable');
}
