<?php
// Passwordless access is deliberately limited to a single requester portal.
use App\Core\Env;
function hd_public_mode_value($v): string {
 if(!is_string($v)||!in_array($v,['restricted','public','hybrid'],true))throw new DomainException('Modalidade de portal inválida.');return $v;
}
function hd_public_mode(int $tid): string {
 try{$q=db()->prepare('SELECT access_mode FROM hd_public_portals WHERE tenant_id=?');$q->execute([$tid]);return $q->fetchColumn()?:'restricted';}catch(PDOException $e){if(($e->errorInfo[0]??'')==='42S02')return 'restricted';throw $e;}
}
function hd_public_mail_config(): ?array {
 if(!filter_var(Env::get('HD_PUBLIC_ENABLED',false),FILTER_VALIDATE_BOOL))return null;
 $host=(string)Env::get('HD_SMTP_HOST','');$port=(string)Env::get('HD_SMTP_PORT','465');$user=(string)Env::get('HD_SMTP_USER','');$pass=(string)Env::get('HD_SMTP_PASSWORD','');$from=(string)Env::get('HD_SMTP_FROM','');
 if(!extension_loaded('openssl')||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]{0,252}$/D',$host)||!in_array($port,['465','587'],true)||$user===''||$pass===''||strlen($from)>190||!filter_var($from,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n<>]/',$from))return null;
 return ['host'=>$host,'port'=>(int)$port,'user'=>$user,'pass'=>$pass,'from'=>$from];
}
function hd_public_available(string $mode): bool {return $mode!=='restricted'&&hd_public_mail_config()!==null;}
function hd_public_save(array $u,array $tenant,string $mode,array $data): void {
 if(!hd_brand_allowed($u,$mode))throw new DomainException('Acesso negado.');$v=hd_public_mode_value($data['access_mode']??null);
 if($v!=='restricted'&&!hd_public_mail_config())throw new DomainException('Configure e habilite o serviço SMTP antes de liberar acesso público.');
 $tid=(int)$tenant['id'];$p=db();$p->beginTransaction();try{hd_one("SELECT id FROM tenants WHERE id=? AND status='active' FOR UPDATE",[$tid]);hd_lock_actor($u,$tid);$p->prepare('INSERT INTO hd_public_portals(tenant_id,access_mode) VALUES(?,?) ON DUPLICATE KEY UPDATE access_mode=?')->execute([$tid,$v,$v]);audit($u,'portal.access.save',['access_mode'=>$v]);$p->commit();}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function hd_public_email($v): string {
 if(!is_string($v)||strlen($v)>190)throw new DomainException('Informe um e-mail válido.');$v=strtolower(trim($v));if(!filter_var($v,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n<>]/',$v))throw new DomainException('Informe um e-mail válido.');return $v;
}
function hd_public_challenge(int $tid,string $email,string $name,string $intent,string $code,int $now): array {
 $key=bin2hex(random_bytes(32));return ['reference'=>strtoupper(bin2hex(random_bytes(6))),'tid'=>$tid,'email'=>$email,'name'=>$name,'intent'=>$intent,'key'=>$key,'digest'=>hash_hmac('sha256',$code,$key),'expires'=>$now+600,'attempts'=>0];
}
function hd_public_check(array &$c,int $tid,$code,int $now): bool {
 if(($c['tid']??null)!==$tid||($c['expires']??0)<=$now||($c['attempts']??5)>=5)return false;
 $c['attempts']++;return is_string($code)&&preg_match('/^[0-9]{8}$/D',$code)&&hash_equals($c['digest'],hash_hmac('sha256',$code,$c['key']));
}
// Non-secret correlation label; never log the code, digest, email or session ID.
function hd_public_challenge_status(?array $c,int $tid,int $now): string {
 if(!$c||($c['tid']??null)!==$tid||!isset($c['reference'],$c['key'],$c['digest']))return 'missing';
 if(($c['expires']??0)<=$now)return 'expired';
 if(($c['attempts']??5)>=5)return 'blocked';
 return 'ready';
}
function hd_public_trace(string $event,int $tid,?array $c=null): void {
 $ref=$c['reference']??'';$ref=is_string($ref)&&preg_match('/^[A-F0-9]{12}$/D',$ref)?$ref:'none';
 error_log('RS HelpDesk public: '.$event.' tenant='.$tid.' reference='.$ref);
}
function hd_public_verify_challenge(array &$session,int $tid,$reference,$code,int $now): array {
 $c=$session['public_challenge']??null;$c=is_array($c)?$c:null;
 $status=hd_public_challenge_status($c,$tid,$now);
 if($status==='ready'){
  if(!is_string($reference)||!hash_equals($c['reference'],$reference))$status='superseded';
  elseif(hd_public_check($session['public_challenge'],$tid,is_string($code)?trim($code):$code,$now)){
   unset($session['public_challenge']);hd_public_trace('verified',$tid,$c);return $c;
  }else $status=($session['public_challenge']['attempts']??5)>=5?'blocked':'incorrect';
 }
 hd_public_trace($status,$tid,$c);
 throw new DomainException(match($status){
  'missing'=>'A solicitação de código não está nesta sessão. Solicite outro código neste navegador.',
  'expired'=>'O código expirou. Solicite outro código.',
  'blocked'=>'Limite de tentativas atingido. Solicite outro código.',
  'superseded'=>'Esta tela pertence a uma solicitação anterior. Atualize a página e confira a referência do e-mail.',
  default=>'Código incorreto. Confira os oito dígitos e a referência do e-mail mais recente.'
 });
}
function hd_public_session_allows(array $session,?array $tenant,string $mode,?array $u,string $access,int $now): bool {
 if(!isset($session['public_portal']))return true;
 $s=$session['public_portal'];return $mode==='portal'&&$tenant&&(int)$tenant['id']===$s['tid']&&$u&&$u['role']==='requester'&&$access!=='restricted'&&($s['expires']??0)>$now;
}
function hd_public_account_eligible(array $a,?array $membership): bool {
 return $a['role']==='requester'&&$a['status']==='active'&&($membership===null||($membership['role']==='requester'&&$membership['status']==='active'));
}
function hd_public_account(int $tid,array $c): array {
 $p=db();$p->beginTransaction();try{
  hd_one("SELECT id FROM tenants WHERE id=? AND status='active' FOR UPDATE",[$tid]);if(!hd_public_available(hd_public_mode($tid)))throw new DomainException('Acesso público indisponível.');
  $q=$p->prepare('SELECT * FROM users WHERE email=? FOR UPDATE');$q->execute([$c['email']]);$a=$q->fetch();
  if($a){$q=$p->prepare('SELECT role,status FROM company_memberships WHERE tenant_id=? AND user_id=? FOR UPDATE');$q->execute([$tid,$a['id']]);$m=$q->fetch()?:null;if(!hash_equals(strtolower($a['email']),$c['email'])||!hd_public_account_eligible($a,$m))throw new DomainException('Não foi possível liberar este acesso. Utilize seu acesso habitual ou fale com o suporte.');}
  else{if($c['intent']==='follow')throw new DomainException('Não foi possível liberar este acesso. Abra uma solicitação ou fale com o suporte.');$hash=password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT);$p->prepare("INSERT INTO users(tenant_id,name,email,password_hash,role) VALUES(?,?,?,?,'requester')")->execute([$tid,$c['name'],$c['email'],$hash]);$a=['id'=>(int)$p->lastInsertId(),'password_hash'=>$hash,'role'=>'requester','status'=>'active'];$m=null;}
  if($m===null){if($c['intent']==='follow')throw new DomainException('Não foi possível liberar este acesso. Abra uma solicitação ou fale com o suporte.');$p->prepare("INSERT INTO company_memberships(tenant_id,user_id,role) VALUES(?,?,'requester')")->execute([$tid,$a['id']]);}
  audit(['id'=>$a['id'],'tenant_id'=>$tid],'portal.email.login',['new_membership'=>$m===null]);$p->commit();return $a;
 }catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
// SMTP accepts only authenticated TLS; no secrets or codes are logged.
function hd_smtp_reply($socket,array $expected): void {
 $code=0;for($i=0;$i<50;$i++){ $line=fgets($socket,4096);if($line===false||!preg_match('/^([0-9]{3})([ -])/',$line,$m))throw new RuntimeException('Resposta SMTP inválida.');$code=(int)$m[1];if($m[2]===' '){if(!in_array($code,$expected,true))throw new RuntimeException('SMTP recusou a operação ('.$code.').');return;}}
 throw new RuntimeException('Resposta SMTP longa demais.');
}
function hd_smtp_write($socket,string $s): void {while($s!==''){$n=fwrite($socket,$s);if(!$n)throw new RuntimeException('Falha de comunicação SMTP.');$s=substr($s,$n);}}
function hd_smtp_cmd($socket,string $s,array $codes): void {hd_smtp_write($socket,$s."\r\n");hd_smtp_reply($socket,$codes);}
function hd_public_send_code(array $cfg,string $email,string $code,?string $reference=null): void {
 $email=hd_public_email($email);if(!preg_match('/^[0-9]{8}$/D',$code)||($reference!==null&&!preg_match('/^[A-F0-9]{12}$/D',$reference)))throw new RuntimeException('Código ou referência inválida.');
 $ctx=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$cfg['host'],'allow_self_signed'=>false,'crypto_method'=>STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT|STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT]]);
 $socket=@stream_socket_client(($cfg['port']===465?'tls://':'tcp://').$cfg['host'].':'.$cfg['port'],$errno,$errstr,8,STREAM_CLIENT_CONNECT,$ctx);if(!$socket)throw new RuntimeException('Não foi possível conectar ao SMTP.');stream_set_timeout($socket,8);
 try{hd_smtp_reply($socket,[220]);hd_smtp_cmd($socket,'EHLO helpdesk.local',[250]);if($cfg['port']===587){hd_smtp_cmd($socket,'STARTTLS',[220]);if(!stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT|STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT))throw new RuntimeException('TLS SMTP indisponível.');hd_smtp_cmd($socket,'EHLO helpdesk.local',[250]);}
 hd_smtp_cmd($socket,'AUTH LOGIN',[334]);hd_smtp_cmd($socket,base64_encode($cfg['user']),[334]);hd_smtp_cmd($socket,base64_encode($cfg['pass']),[235]);hd_smtp_cmd($socket,'MAIL FROM:<'.$cfg['from'].'>',[250]);hd_smtp_cmd($socket,'RCPT TO:<'.$email.'>',[250,251]);hd_smtp_cmd($socket,'DATA',[354]);
 $msg='From: RS HelpDesk <'.$cfg['from'].">\r\nTo: <".$email.">\r\nSubject: ".($reference===null?'[TESTE SMTP] RS HelpDesk - nao autentica':'Codigo de acesso RS HelpDesk - '.$reference)."\r\nDate: ".gmdate('D, d M Y H:i:s').' +0000'."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($reference===null?"Mensagem de teste SMTP. Nenhum código desta mensagem autentica.\n":"Seu código de acesso: $code\nReferência: $reference\nVálido por 10 minutos. Não compartilhe. Se não solicitou, ignore este e-mail.\n"),76,"\r\n");hd_smtp_write($socket,$msg.".\r\n");hd_smtp_reply($socket,[250]);
 }finally{fclose($socket);}
}
function hd_public_rate(string $bucket,string $id,int $now,int $limit=8): void {
 // Independent from password-login buckets; DB serialization survives browser/session changes.
 if(!hd_login_reserve(db(),hash('sha256','public:'.$bucket."\0".$id),$now,$limit))throw new DomainException('Muitas solicitações. Aguarde alguns minutos antes de tentar novamente.');
}
function hd_public_request(int $tid,array $post): void {
 $cfg=hd_public_mail_config();if(!$cfg||!hd_public_available(hd_public_mode($tid)))throw new DomainException('Acesso público indisponível.');
 $email=hd_public_email($post['email']??null);$intent=$post['intent']??'';if(!in_array($intent,['new','follow'],true))throw new DomainException('Solicitação inválida.');$name=$intent==='new'?hd_text($post['name']??null,150):'';if($intent==='new'&&!hd_categories($tid,true))throw new DomainException('Este portal ainda não recebe novos chamados. Contate o suporte.');$now=time();
 // Session cooldown plus independent email and IP buckets (remote address may be proxy).
 if(($old=$_SESSION['public_challenge']??null)&&($old['expires']??0)>$now+540)throw new DomainException('Aguarde um minuto para solicitar outro código.');
 hd_public_rate('ip',(string)($_SERVER['REMOTE_ADDR']??'unknown'),$now,60);hd_public_rate('email',$email,$now,5);hd_public_rate('global','smtp',$now,300);
 if(random_int(1,100)===1)hd_login_cleanup(db(),$now);
 unset($_SESSION['public_challenge']);$code=str_pad((string)random_int(0,99999999),8,'0',STR_PAD_LEFT);
 $challenge=hd_public_challenge($tid,$email,$name,$intent,$code,$now);
 try{hd_public_send_code($cfg,$email,$code,$challenge['reference']);}catch(Throwable $e){error_log('RS HelpDesk: falha no envio de código SMTP.');throw new DomainException('Não foi possível enviar o código. Tente mais tarde ou contate o suporte.');}
 $challenge['expires']=time()+600;$_SESSION['public_challenge']=$challenge;hd_public_trace('issued',$tid,$challenge);
}
