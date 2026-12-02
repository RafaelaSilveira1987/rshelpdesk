<?php
require __DIR__.'/../app/bootstrap.php';
use App\Core\Csrf;
require __DIR__.'/../app/security.php';
require_once __DIR__.'/../app/submission.php';
if(($_SERVER['HTTP_X_HELPDESK_UPLOAD']??'')==='1')hd_submission_trace('php_entry',is_string($_POST['_submission']??null)?$_POST['_submission']:'',['length'=>(int)($_SERVER['CONTENT_LENGTH']??0)]);
if(hd_production()) {ini_set('display_errors','0');ini_set('log_errors','1');}
set_exception_handler(static function(Throwable $ex): void {error_log('RS HelpDesk: '.$ex->getMessage());if(!headers_sent())http_response_code(500);echo 'Não foi possível carregar o sistema. Entre em contato com o suporte.';});
$base=rtrim(\App\Core\Env::get('APP_URL','http://rshelpdesk.test'),'/');
$cookie=hd_cookie_options($base);
if(hd_production()&&(!$cookie['secure']||!filter_var(\App\Core\Env::get('SECURITY_CSRF_ORIGIN_CHECK',true),FILTER_VALIDATE_BOOL)))throw new RuntimeException('Produção exige HTTPS e validação de origem CSRF.');
ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
session_name('rshelpdesk_session'); session_set_cookie_params($cookie); if(!session_start())throw new RuntimeException('Sessão indisponível.');
if(($_SERVER['HTTP_X_HELPDESK_UPLOAD']??'')==='1')hd_submission_trace('session_ready',is_string($_POST['_submission']??null)?$_POST['_submission']:'');
header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin'); header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
require __DIR__.'/../app/tenant.php';
require __DIR__.'/../app/dashboard.php';
require __DIR__.'/../app/helpdesk.php';
require __DIR__.'/../app/console.php';
require __DIR__.'/../app/export.php';
require __DIR__.'/../app/public_access.php';
$requestPath=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)??'/';
$basePath=rtrim(parse_url($base,PHP_URL_PATH)??'','/');
if($basePath!==''&&$requestPath!==$basePath&&!str_starts_with($requestPath,$basePath.'/')){http_response_code(404);exit('Portal inexistente.');}
$path=trim(substr($requestPath,strlen($basePath)),'/');
$parts=explode('/',$path); $mode='global'; $tenant=null;
if($path!==''&&$path!=='admin'&&$path!=='index.php'){
 if(count($parts)>2||(isset($parts[1])&&$parts[1]!=='equipe')){http_response_code(404);exit('Portal inexistente.');}
 $q=db()->prepare("SELECT * FROM tenants WHERE slug=? AND status='active'");$q->execute([$parts[0]]);$tenant=$q->fetch();if(!$tenant){http_response_code(404);exit('Portal indisponível.');}$mode=isset($parts[1])?'team':'portal';
}
$url=workspace_url($base,$tenant,$mode);
// Public branding only, never ticket attachments. Tenant already resolved and active.
if(isset($_GET['brand_logo'])){
 if(!$tenant||$mode!=='portal'||$_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(404);exit;}
 $logo=rows('SELECT logo_mime,logo_content FROM hd_branding WHERE tenant_id=?',[(int)$tenant['id']])[0]??null;
 if(!$logo||!in_array($logo['logo_mime'],['image/png','image/jpeg','image/webp'],true)||!$logo['logo_content']){http_response_code(404);exit;}
 session_write_close();header('Content-Type: '.$logo['logo_mime']);header('Content-Security-Policy: sandbox');echo $logo['logo_content'];exit;
}
$publicMode=$mode==='portal'?hd_public_mode((int)$tenant['id']):'restricted';
$publicAvailable=$mode==='portal'&&hd_public_available($publicMode);
$publicAccess=$_GET['access']??'';if(!is_string($publicAccess)||!in_array($publicAccess,['new','follow','verify'],true))$publicAccess='';
$u=null;$error='';
function identity($id,$tenant,$mode){$q=db()->prepare("SELECT * FROM users WHERE id=? AND status='active'");$q->execute([$id]);$a=$q->fetch();if(!$a)return null;if($mode==='global')return $a['role']==='super_admin'?$a:null;if($a['role']==='super_admin'){if($mode!=='team')return null;$a['tenant_id']=$tenant['id'];return $a;}$q=db()->prepare("SELECT role FROM company_memberships WHERE tenant_id=? AND user_id=? AND status='active'");$q->execute([$tenant['id'],$id]);$role=$q->fetchColumn();if(!$role||!portal_role($role,$mode))return null;$a['role']=$role;$a['tenant_id']=$tenant['id'];return $a;}
if(isset($_SESSION['uid'])){$u=identity($_SESSION['uid'],$tenant,$mode);if($u&&!hash_equals((string)($_SESSION['credential_version']??''),hash('sha256',$u['password_hash']))){$u=null;$_SESSION=[];session_regenerate_id(true);}}
if(!hd_public_session_allows($_SESSION,$tenant,$mode,$u,$publicAvailable?$publicMode:'restricted',time())){
 if($mode==='portal'&&$tenant&&(int)$tenant['id']===($_SESSION['public_portal']['tid']??null)){unset($_SESSION['uid'],$_SESSION['credential_version'],$_SESSION['public_portal']);session_regenerate_id(true);}
 $u=null;
}
if($u&&isset($_SESSION['public_portal']))$u['public_access']=true;
$pages=$u?workspace_pages($mode,$u['role']):['overview'=>'Visão geral'];
$page=$_GET['page']??'overview';
if(!is_string($page)||!in_array($page,['overview','companies','users','audit','teams','categories','tickets','queues','productivity','sla','reports','notifications','settings','inbox','profile','branding'],true)){http_response_code(404);exit('Página não encontrada.');}
if($u&&!isset($pages[$page])){http_response_code(403);exit('Acesso negado.');}
if(isset($_GET['inbox_feed'])){
 if($_SERVER['REQUEST_METHOD']!=='POST'||!$u||!hd_inbox_allowed($mode,$u['role'])||!Csrf::validateRequest())hd_upload_response(403,['error'=>'Acesso inválido.']);
 session_write_close();hd_upload_response(200,hd_inbox_summary($u,$tenant,$mode));
}
if(isset($_GET['submission_status'])){
 if($_SERVER['REQUEST_METHOD']!=='POST'||!$u||!$tenant||!isset($pages['tickets'])||!Csrf::validateRequest())hd_upload_response(403,['error'=>'Sessão ou acesso inválido.']);
 try{$key=hd_submission_key($_POST['_submission']??null);session_write_close();$r=hd_submission_receipt(db(),(int)$tenant['id'],(int)$u['id'],$key,$mode);
 if(!$r)hd_upload_response(200,['confirmed'=>false]);
 $destination=workspace_url($base,$tenant,$mode,'tickets');if(hd_ticket_list((int)$tenant['id'],$u,$mode,'all',(int)$r['ticket_id']))$destination.='&ticket='.(int)$r['ticket_id'];
 hd_upload_response(200,['confirmed'=>true,'redirect'=>$destination]);
 }catch(DomainException $ex){hd_upload_response(400,['error'=>$ex->getMessage()]);}catch(Throwable $ex){error_log('RS HelpDesk receipt: '.$ex->getMessage());hd_upload_response(500,['error'=>'Não foi possível consultar a confirmação.']);}
}
if(isset($_GET['export'])){
 if($_SERVER['REQUEST_METHOD']!=='GET'||!$u||!hd_export_allowed($mode,$u['role'],$page)||$_GET['export']!=='csv'){http_response_code(403);exit('Acesso negado.');}
 try{$exportTid=console_filter($_GET['company']??null);}catch(DomainException $ex){http_response_code(400);exit('Empresa inválida.');}
 if($exportTid!==null&&!rows('SELECT id FROM tenants WHERE id=?',[$exportTid])){http_response_code(404);exit('Empresa não encontrada.');}
 hd_console_export($page,$exportTid);exit;
}
// Read endpoints share the same authenticated tenant and ticket scope as the HTML view.
if(isset($_GET['attachment'])||isset($_GET['feed'])){
 if(!$u||!$tenant||!isset($pages['tickets'])){http_response_code(403);exit;}
 $tid=(int)$tenant['id'];$id=filter_var($_GET['ticket']??null,FILTER_VALIDATE_INT);
 if(isset($_GET['attachment'])){
  $aid=filter_var($_GET['attachment'],FILTER_VALIDATE_INT);
  if($_SERVER['REQUEST_METHOD']!=='GET'||!$id||!$aid){http_response_code(404);exit;}
  [$sql,$args]=hd_attachment_query($u,$mode);$a=rows($sql,array_merge([$tid,$aid,$id],$args))[0]??null;
  if(!$a){http_response_code(404);exit;}
  header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="'.preg_replace('/[^a-zA-Z0-9_.-]/','_', $a['filename']).'"');header('Content-Security-Policy: sandbox');echo $a['content'];exit;
 }
 if($_SERVER['REQUEST_METHOD']!=='POST'||!Csrf::validateRequest()){http_response_code(403);exit;}
 session_write_close();
 $payload=['messages'=>[],'ticket'=>null];
 if($id){$t=hd_ticket_list($tid,$u,$mode,'all',$id)[0]??null;if(!$t){http_response_code(404);exit;}
  $after=max(0,(int)($_POST['after']??0));$msgs=hd_messages($tid,$id,$mode,$after,$u);
  foreach($msgs as &$m){$m['created_at']=date_br($m['created_at']);}unset($m);
  // Acknowledge only the already-rendered cursor, and only if it belongs to this visible thread.
  if($after&&($_POST['visible']??'')==='1'&&rows("SELECT id FROM hd_messages WHERE tenant_id=? AND ticket_id=? AND id=?".($mode==='portal'?" AND visibility='public'":''),[$tid,$id,$after]))hd_mark_read($tid,$id,(int)$u['id'],$after);
  $payload['messages']=$msgs;$payload['ticket']=['status'=>$t['status'],'priority'=>$t['priority'],'assignee_id'=>$t['assignee_id'],'team_id'=>$t['team_id'],'category_id'=>$t['category_id'],'label'=>hd_status_label($t['status'])];
 }
 $payload['unread']=hd_unread($tid,$u,$mode);$payload['counts']=hd_counts($tid,$u,$mode);
 header('Content-Type: application/json; charset=utf-8');echo json_encode($payload,JSON_THROW_ON_ERROR);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(empty($_POST)&&!empty($_SERVER['CONTENT_LENGTH'])){if(hd_upload_requested())hd_upload_response(413,['error'=>'Envio acima do limite do servidor. Escolha um arquivo menor.']);http_response_code(413);exit('Envio acima do limite do servidor. Volte e tente um arquivo menor.');} if(!Csrf::validateRequest()){if(hd_upload_requested())hd_upload_response(403,['error'=>'Sessão expirada ou inválida. Guarde seu texto e entre novamente.']);http_response_code(403);exit('Sessão inválida.');}
 $action=$_POST['action']??'';
 if(hd_upload_requested()){hd_submission_trace('http_received',is_string($_POST['_submission']??null)?$_POST['_submission']:'',['length'=>(int)($_SERVER['CONTENT_LENGTH']??0),'upload_error'=>$_FILES['attachment']['error']??$_FILES['logo']['error']??null]);}
 if(hd_upload_requested()){
  $ticketUpload=$u&&is_string($action)&&in_array($action,['ticket.create','ticket.reply','ticket.note'],true)&&hd_action_allowed($u,$mode,$action);
  $brandUpload=$u&&$tenant&&$page==='branding'&&$action==='branding.save'&&hd_brand_allowed($u,$mode);
  if(!$ticketUpload&&!$brandUpload)hd_upload_response(403,['error'=>'Sessão ou permissão inválida. Confira seu acesso.']);
 }
 try{
 if(!$u&&$mode==='portal'&&$publicAvailable&&$action==='public.request'){
 hd_public_request((int)$tenant['id'],$_POST);if(!session_write_close())throw new RuntimeException('Não foi possível persistir a sessão de verificação.');header('Location: '.$url.'?access=verify');exit;
 }
 elseif(!$u&&$mode==='portal'&&$publicAvailable&&$action==='public.verify'){
 $tid=(int)$tenant['id'];$challenge=hd_public_verify_challenge($_SESSION,$tid,$_POST['reference']??null,$_POST['code']??null,time());try{$a=hd_public_account($tid,$challenge);}catch(Throwable $ex){hd_public_trace($ex instanceof DomainException?'account_denied':'account_error',$tid,$challenge);throw $ex;}
 $_SESSION=[];session_regenerate_id(true);$_SESSION['uid']=$a['id'];$_SESSION['credential_version']=hash('sha256',$a['password_hash']);$_SESSION['public_portal']=['tid'=>$tid,'expires'=>time()+28800];Csrf::regenerate();hd_public_trace('authenticated',$tid,$challenge);
 header('Location: '.workspace_url($base,$tenant,'portal','tickets').($challenge['intent']==='new'?'&new=1':''));exit;
 }
 elseif($action==='login'&&!$u){
 if($publicAvailable&&$publicMode==='public')throw new DomainException('Use a confirmação por e-mail para entrar neste portal.');
 $email=$_POST['email']??'';$password=$_POST['password']??'';
 if(!is_string($email)||!is_string($password)||strlen($email)>190||strlen($password)>1024)throw new DomainException('Credenciais inválidas ou perfil incompatível com este portal.');
 $email=strtolower(trim($email));$now=time();$key=hd_login_limit_key($email,(string)($_SERVER['REMOTE_ADDR']??'unknown'));
 if(!hd_login_reserve(db(),$key,$now)){http_response_code(429);header('Retry-After: '.(hd_login_window($now)+900-$now));throw new DomainException('Muitas tentativas de acesso. Tente novamente em alguns minutos.');}
 if(random_int(1,100)===1)hd_login_cleanup(db(),$now);
 $q=db()->prepare('SELECT * FROM users WHERE email=?');$q->execute([$email]);$a=$q->fetch();
 // Perform comparable password work even for unknown accounts.
 $verified=password_verify($password,$a['password_hash']??'$2y$12$MIwkFD4Cc1/2kxuXHjnryuRb81DSXi81MumfPHGQU2MmCWNfY2Oqa');
 if(!$a||!$verified||!($a=identity($a['id'],$tenant,$mode)))throw new DomainException('Credenciais inválidas ou perfil incompatível com este portal.');
 hd_login_clear(db(),$key,$now);audit($a,'login');$_SESSION=[];session_regenerate_id(true);$_SESSION['uid']=$a['id'];$_SESSION['credential_version']=hash('sha256',$a['password_hash']);Csrf::regenerate();} 
 elseif($action==='logout'){$_SESSION=[];session_destroy();$expired=$cookie;unset($expired['lifetime']);$expired['expires']=time()-3600;setcookie(session_name(),'', $expired);}
 elseif($u&&in_array($action,['inbox.read','inbox.open','inbox.read_all'],true)&&hd_inbox_allowed($mode,$u['role'])){
 $item=hd_inbox_mark($u,$tenant,$mode,$action==='inbox.read_all'?null:hd_id($_POST['id']??null));
 $destination=workspace_url($base,$tenant,$mode,'inbox');
 if($action==='inbox.open'&&$item){$target=$mode==='global'?['slug'=>$item['slug']]:$tenant;$destination=workspace_url($base,$target,$mode==='global'?'team':$mode,'tickets').'&ticket='.(int)$item['ticket_id'];}
 header('Location: '.$destination);exit;
 }
 elseif($u&&$action==='profile.password'&&!isset($_SESSION['public_portal'])&&hd_inbox_allowed($mode,$u['role'])){$hash=hd_password_save($u,$_POST);session_regenerate_id(true);$_SESSION['credential_version']=hash('sha256',$hash);Csrf::regenerate();$_SESSION['notice']='Senha alterada. As outras sessões serão invalidadas.';header('Location: '.workspace_url($base,$tenant,$mode,'profile'));exit;}
 elseif($u&&$action==='portal.access.save'&&$tenant&&hd_brand_allowed($u,$mode)){hd_public_save($u,$tenant,$mode,$_POST);$_SESSION['notice']='Modalidade de acesso salva.';header('Location: '.workspace_url($base,$tenant,$mode,'branding'));exit;}
 elseif($u&&$action==='branding.save'&&hd_brand_allowed($u,$mode)){
  if(hd_upload_requested())session_write_close();
  if(hd_upload_requested())hd_submission_trace('branding_save_start');
  hd_brand_save($u,$tenant,$mode,$_POST);
  if(hd_upload_requested()){hd_submission_trace('branding_save_committed');hd_upload_response(200,['saved'=>true]);}
  $_SESSION['notice']='Personalização salva.';header('Location: '.workspace_url($base,$tenant,$mode,'branding'));exit;
 }
 elseif($u&&$action==='sla.save'&&$mode==='team'&&console_allowed($mode,$u['role'],'sla')){sla_save($u,$tenant,$mode,$_POST);$_SESSION['notice']='Prazos salvos com sucesso.';header('Location: '.workspace_url($base,$tenant,$mode,'sla'));exit;}
 elseif($u&&is_string($action)&&hd_action_allowed($u,$mode,$action)){if(hd_upload_requested())session_write_close();if($action==='ticket.create'&&isset($_SESSION['public_portal']))hd_public_rate('ticket',(string)$u['id'],time());[$dest,$ticketId]=hd_post($u,$tenant,$mode,$action,$_POST);if(!hd_upload_requested())$_SESSION['notice']='Alteração salva com sucesso.';$destination=workspace_url($base,$tenant,$mode,$dest).($ticketId?'&ticket='.$ticketId:'');if(hd_upload_requested()){if($ticketId&&!hd_ticket_list((int)$tenant['id'],$u,$mode,'all',$ticketId))$destination=workspace_url($base,$tenant,$mode,'tickets');hd_upload_response(200,['redirect'=>$destination]);}header('Location: '.$destination);exit;}
 elseif($u&&is_string($action)&&(allowed($u,$action)||($action==='membership.update'&&$mode==='team'&&allowed($u,'user.create'))||($action==='tenant.update'&&$mode==='global'&&$u['role']==='super_admin'))){
 db()->beginTransaction();if($mode==='team')hd_one("SELECT id FROM tenants WHERE id=? AND status='active' FOR UPDATE",[$tenant['id']]);if($action!=='tenant.update')hd_lock_actor($u,$mode==='team'?(int)$tenant['id']:null);$name=trim($_POST['name']??'');if(in_array($action,['tenant.create','user.create','tenant.update'],true)&&(!$name||strlen($name)>150))throw new DomainException('Nome inválido.');
 if($action==='tenant.create'&&$mode==='global'){ $slug=portal_slug($name);if(in_array($slug,['admin','assets','index','equipe','index-php'],true))$slug.='-portal';$slug=substr($slug,0,150);$q=db()->prepare('SELECT id FROM tenants WHERE slug=?');$q->execute([$slug]);if($q->fetch())$slug.='-'.bin2hex(random_bytes(4));db()->prepare('INSERT INTO tenants(name,slug) VALUES(?,?)')->execute([$name,$slug]);audit($u,$action,['id'=>db()->lastInsertId()]);}
 elseif($action==='user.create'&&$mode==='team'){ $role=$_POST['role']??'';$email=strtolower(trim($_POST['email']??''));$password=$_POST['password']??'';if(!in_array($role,manageable_roles($u['role']),true)||!filter_var($email,FILTER_VALIDATE_EMAIL)||(strlen($password)<12||strlen($password)>72))throw new DomainException('Dados inválidos.');$q=db()->prepare('SELECT * FROM users WHERE email=?');$q->execute([$email]);$existing=$q->fetch();if($existing){throw new DomainException('Conta existente. O vínculo adicional exigirá convite seguro, disponível em versão futura.');}else{db()->prepare('INSERT INTO users(tenant_id,name,email,password_hash,role) VALUES(?,?,?,?,?)')->execute([$tenant['id'],$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);$id=db()->lastInsertId();}db()->prepare('INSERT INTO company_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$tenant['id'],$id,$role]);audit($u,$action,['id'=>$id]);}
 elseif($action==='tenant.update'&&$mode==='global'){
 $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);$status=$_POST['status']??'';
 if(!$id||!in_array($status,['active','inactive'],true))throw new DomainException('Dados inválidos.');
 $q=db()->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$id]);if(!$q->fetch())throw new DomainException('Empresa não encontrada.');hd_lock_actor($u,null);
 db()->prepare('UPDATE tenants SET name=?,status=? WHERE id=?')->execute([$name,$status,$id]);audit($u,$action,['id'=>$id,'status'=>$status]);
 }
 elseif($action==='membership.update'&&$mode==='team'){
 $id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT);$role=$_POST['role']??'';$status=$_POST['status']??'';$rolesAllowed=manageable_roles($u['role']);
 if(!$id||(int)$u['id']===$id||!in_array($role,$rolesAllowed,true)||!in_array($status,['active','inactive'],true))throw new DomainException('Alteração não autorizada.');
 $q=db()->prepare('SELECT role FROM company_memberships WHERE tenant_id=? AND user_id=? FOR UPDATE');$q->execute([$tenant['id'],$id]);$old=$q->fetchColumn();if(!$old||!in_array($old,$rolesAllowed,true))throw new DomainException('Vínculo não autorizado.');
 if($old==='technician'&&($role!=='technician'||$status!=='active')&&rows("SELECT id FROM hd_tickets WHERE tenant_id=? AND assignee_id=? AND status IN ('assigned','waiting_requester','waiting_internal') LIMIT 1",[$tenant['id'],$id]))throw new DomainException('Transfira ou devolva os chamados ativos antes de alterar este técnico.');
 if($u['role']==='super_admin'&&isset($_POST['account_name'],$_POST['account_email'])){
  $accountName=hd_text($_POST['account_name'],150);$accountEmail=strtolower(hd_text($_POST['account_email'],190));$password=$_POST['account_password']??'';
  if(!filter_var($accountEmail,FILTER_VALIDATE_EMAIL)||!is_string($password)||($password!==''&&(strlen($password)<12||strlen($password)>72)))throw new DomainException('Nome, e-mail ou senha inválidos.');
  hd_one("SELECT id FROM users WHERE id=? AND role<>'super_admin' FOR UPDATE",[$id]);
  db()->prepare('UPDATE users SET name=?,email=? WHERE id=?')->execute([$accountName,$accountEmail,$id]);
  if($password!=='')db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
  audit($u,'user.identity.update',['id'=>$id,'password_reset'=>$password!=='']);
 }
 db()->prepare('UPDATE company_memberships SET role=?,status=? WHERE tenant_id=? AND user_id=?')->execute([$role,$status,$tenant['id'],$id]);audit($u,$action,['id'=>$id,'role'=>$role,'status'=>$status]);
 }
 else throw new DomainException('Operação não autorizada neste ambiente.');db()->commit();
 }else{http_response_code(403);exit('Acesso negado.');}
 if($action==='login'){$destination=in_array($page,['overview','companies','users','audit','teams','categories','tickets','queues','productivity','sla','reports','notifications','settings','inbox','profile','branding'],true)&&isset(workspace_pages($mode,$a['role'])[$page])?$page:'overview';}
 else $destination=match($action){'tenant.create','tenant.update'=>'companies','user.create','membership.update'=>'users',default=>'overview'};
 if(in_array($action,['tenant.create','tenant.update','user.create','membership.update'],true))$_SESSION['notice']='Alteração salva com sucesso.';
 header('Location: '.workspace_url($base,$tenant,$mode,$destination));exit;
 }catch(Throwable $ex){try{if(db()->inTransaction())db()->rollBack();}catch(Throwable $rollback){error_log('RS HelpDesk: falha no rollback.');}$error=$ex instanceof DomainException?$ex->getMessage():($ex instanceof PDOException&&($ex->errorInfo[1]??0)===1062?'Já existe um registro com esses dados neste ambiente.':'Não foi possível concluir a operação.');if(!($ex instanceof DomainException))error_log('RS HelpDesk: '.$ex->getMessage());if(hd_upload_requested()){hd_submission_trace('failed',is_string($_POST['_submission']??null)?$_POST['_submission']:'',['type'=>get_class($ex),'db_code'=>$ex instanceof PDOException?(int)($ex->errorInfo[1]??0):0]);if($ex instanceof PDOException&&in_array((int)($ex->errorInfo[1]??0),[1153,2006,2013],true))$error='Falha na comunicação com o banco. Consulte a confirmação. O administrador deve conferir max_allowed_packet e o log do servidor.';hd_upload_response($ex instanceof DomainException?422:500,['error'=>$error]);}}
}
$brand=hd_brand_info($tenant);
$portalAccessSettings=$u&&$tenant&&$page==='branding'&&hd_brand_allowed($u,$mode)?['mode'=>hd_public_mode((int)$tenant['id']),'ready'=>hd_public_mail_config()!==null]:null;
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>RS HelpDesk · Central de suporte</title><link rel="stylesheet" href="<?=e($base)?>/assets/app.css?v=10931"><script defer src="<?=e($base)?>/assets/app.js?v=10931"></script></head>
<?php $roles=['super_admin'=>'Superadministrador','admin'=>'Administrador','technician'=>'Técnico','requester'=>'Solicitante']; ?>
<body class="<?= $u?'workspace':'login-page' ?><?= $mode==='portal'?' branded-portal':'' ?>"<?php if($mode==='portal'):?> style="--portal-accent:<?=e($brand['accent'])?>"<?php endif;?>>
<?php if(!$u): ?>
<div class="login-layout"><aside class="hero"><div class="brand"><span class="mark">RS</span><span>HelpDesk<small>RS DIGITAL LAB</small></span></div><div class="hero-content"><span class="eyebrow">SUPORTE QUE CONECTA</span><div class="orb" aria-hidden="true"><i></i><i></i><i></i><b>✓</b></div><h1>Conectamos<br>solicitações a <em>soluções.</em></h1><p>Organize o atendimento. Simplifique a comunicação. Transforme cada chamado em uma oportunidade.</p></div><div class="hero-footer">Uma solução RS Digital Lab <span>01 — HELP DESK</span></div></aside>
<main class="login-main"><div class="login-form"><span class="eyebrow"><?=e($mode==='portal'?$brand['display_name']:($tenant['name']??'ADMINISTRAÇÃO GLOBAL'))?> · <?= $mode==='team'?'ACESSO DA EQUIPE':($mode==='portal'?'PORTAL DO SOLICITANTE':'ADMINISTRAÇÃO') ?></span><?php if($mode==='portal'&&$brand['has_logo']):?><img class="portal-logo" src="<?=e(workspace_url($base,$tenant,'portal').'?brand_logo=1')?>" alt="<?=e($brand['display_name'])?>"><?php endif;?><?php if($publicAvailable): require __DIR__.'/../app/public_access_view.php'; endif;?><?php if(!$publicAvailable||($publicMode==='hybrid'&&$publicAccess==='')):?><h2>Bem-vindo.</h2><p class="muted">Acesse sua conta para continuar.</p><?php if($error):?><p class="alert" role="alert"><?=e($error)?></p><?php endif;?><form method="post"><?=Csrf::input()?><input type="hidden" name="action" value="login"><label for="email">E-mail</label><input id="email" type="email" name="email" autocomplete="username" placeholder="voce@empresa.com" required><label for="password">Senha</label><div class="password"><input id="password" type="password" name="password" autocomplete="current-password" placeholder="Sua senha" required><button type="button" class="reveal" aria-controls="password" aria-pressed="false">Mostrar</button></div><button class="primary full">Acessar plataforma <span>→</span></button></form><?php endif;?><?php if($tenant):?><p class="help portal-switch"><?php if($mode==='portal'):?><a href="<?=e(workspace_url($base,$tenant,'team'))?>">Sou administrador ou técnico →</a><?php else:?><a href="<?=e(workspace_url($base,$tenant,'portal'))?>">Sou solicitante →</a><?php endif;?></p><?php endif;?><?php if(!$publicAvailable):?><p class="help">Precisa de acesso? Entre em contato com seu administrador.</p><?php endif;?></div><footer>Desenvolvido por RS Digital Lab · v1.0.9.3.1</footer></main></div>
<?php else: require __DIR__.'/../app/workspace.php'; endif; ?></body></html>
