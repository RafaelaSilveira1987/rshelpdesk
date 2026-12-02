<?php
// A receipt is committed atomically with its ticket/message. No separate pending row.
function hd_submission_action(string $action): bool {return in_array($action,['ticket.create','ticket.reply','ticket.note'],true);}
function hd_submission_key($value): string {
 if(!is_string($value)||!preg_match('/\A[0-9a-f]{32}\z/',$value))throw new DomainException('Identificador de envio inválido. Atualize a página.');
 return $value;
}
function hd_submission_input(): string {return '<input type="hidden" name="_submission" value="'.bin2hex(random_bytes(16)).'">';}
function hd_submission_scope(array $u,array $tenant,string $mode,?int $ticket=null): string {return (int)$tenant['id'].':'.(int)$u['id'].':'.$mode.':'.($ticket??'new');}
function hd_submission_hash(string $mode,string $action,array $data,?array $attachment): string {
 $fields=[];foreach(['id','subject','category_id','priority','body'] as $field)$fields[$field]=$data[$field]??null;
 return hash('sha256',serialize([$mode,$action,$fields,$attachment===null?null:[$attachment['name'],$attachment['mime'],hash('sha256',$attachment['content'])]]));
}
function hd_submission_receipt(PDO $p,int $tid,int $uid,string $key,string $mode,bool $lock=false): ?array {
 $q=$p->prepare('SELECT mode,action,payload_hash,ticket_id FROM hd_submissions WHERE tenant_id=? AND user_id=? AND submission_key=?'.($lock?' FOR UPDATE':''));$q->execute([$tid,$uid,$key]);$r=$q->fetch();return $r&&$r['mode']===$mode?$r:null;
}
function hd_submission_match(array $receipt,string $action,string $hash): int {
 if($receipt['action']!==$action||!hash_equals($receipt['payload_hash'],$hash))throw new DomainException('Este envio já foi registrado com outros dados. Consulte a confirmação antes de iniciar outra solicitação.');
 return (int)$receipt['ticket_id'];
}
function hd_submission_trace(string $stage,string $key='',array $meta=[]): void {
 if(!filter_var(\App\Core\Env::get('HD_UPLOAD_TRACE','false'),FILTER_VALIDATE_BOOL))return;
 error_log('RS HelpDesk upload '.json_encode(['stage'=>$stage,'key'=>substr($key,0,12)]+$meta,JSON_INVALID_UTF8_SUBSTITUTE));
}
