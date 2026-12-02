<?php
// Local test fixture only: real templates, CSRF, HTTP multipart validator; no database.
if(PHP_SAPI!=='cli-server'||getenv('HD_BROWSER_TEST')!=='1'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(404);exit;}
require __DIR__.'/../../app/bootstrap.php';
require __DIR__.'/../../app/tenant.php';
require __DIR__.'/../../app/helpdesk.php';
use App\Core\Csrf;
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_ends_with($path,'/assets/app.js')){header('Content-Type: application/javascript');readfile(__DIR__.'/../../public/assets/app.js');return;}
if(!preg_match('~^(/helpdesk)?/rs-connect-2(/equipe)?$~',$path,$match)){http_response_code(404);exit;}
$base='http://'.$_SERVER['HTTP_HOST'].($match[1]??'');$mode=isset($match[2])?'team':'portal';
$tenant=['id'=>2,'slug'=>'rs-connect-2','name'=>'RS Connect'];$u=['id'=>$mode==='team'?5:4,'role'=>$mode==='team'?'technician':'requester'];$manager=false;$page='tickets';$url=workspace_url($base,$tenant,$mode);session_start();
function rows(string $sql,array $params=[]):array {
 if(str_contains($sql,'SELECT t.*,c.name'))return [['id'=>7,'status'=>'assigned','priority'=>'normal','assignee_id'=>5,'team_id'=>1,'category_id'=>1,'subject'=>'Teste de envio','category_name'=>'Suporte','team_name'=>'Suporte','requester_name'=>'Solicitante','assignee_name'=>'Técnico','created_at'=>'2026-12-01 12:00:00','updated_at'=>'2026-12-01 12:00:00']];
 if(str_contains($sql,'SELECT c.*,g.name'))return [['id'=>1,'name'=>'Suporte']];
 if(str_contains($sql,'AS unread')||str_contains($sql,'SELECT m.id,m.body'))return [];
 throw new RuntimeException('Consulta de teste inesperada');
}
function glyph(string $name):string{return '';}
function date_br(string $s):string{return $s;}
if(($_GET['page']??'')==='branding'){
 $page='branding';$u=['id'=>5,'role'=>'admin'];$manager=$mode==='team';$brand=['display_name'=>'Suporte Demo','accent'=>'#5146ba','has_logo'=>1];
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hd_upload_requested()||!Csrf::validateRequest()||!hd_brand_allowed($u,$mode)||($_POST['action']??'')!=='branding.save')hd_upload_response(403,['error'=>'Acesso inválido.']);
  try{[$name,$color]=hd_brand_fields($_POST);$logo=hd_brand_logo_validate($_FILES['logo']??null);}
  catch(DomainException $e){hd_upload_response(422,['error'=>$e->getMessage()]);}
  hd_upload_response(200,['saved'=>true,'tested_name'=>$name,'tested_color'=>$color,'tested_mime'=>$logo['mime']??null,'tested_sha256'=>$logo?hash('sha256',$logo['content']):null,'tested_remove'=>!$logo&&($_POST['remove_logo']??'')==='1']);
 }
 function action_link($url,$label,$icon=''){echo '<a href="'.e($url).'">'.e($label).'</a>';}
 ?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"></head><body><?php require __DIR__.'/../../app/release_view.php';?></body></html><?php return;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(isset($_GET['submission_status'])){
  if(!Csrf::validate(Csrf::requestToken()))hd_upload_response(403,['error'=>'Token inválido']);
  $key=hd_submission_key($_POST['_submission']??null);$r=$_SESSION['test_receipts'][$mode][$key]??null;
  hd_upload_response(200,$r?['confirmed'=>true,'redirect'=>$r['redirect']]:['confirmed'=>false]);
 }
 $action=$_POST['action']??'';
 if(!hd_upload_requested()||!Csrf::validate(Csrf::requestToken())||!hd_action_allowed($u,$mode,$action)||($_GET['page']??'')!=='tickets')hd_upload_response(403,['error'=>'Rota, operação ou token incorreto']);
 if($action!=='ticket.create'&&((string)($_POST['id']??'')!=='7'||(string)($_GET['ticket']??'')!=='7'))hd_upload_response(400,['error'=>'Chamado incorreto']);
 try{$a=hd_validate_attachment($_FILES['attachment']??null);}catch(DomainException $e){hd_upload_response(422,['error'=>$e->getMessage()]);}
 if(($_POST['body']??'')==='simular erro')hd_upload_response(422,['error'=>'Erro simulado para conferir recuperação.']);
 $key=hd_submission_key($_POST['_submission']??null);$hash=hd_submission_hash($mode,$action,$_POST,$a);$old=$_SESSION['test_receipts'][$mode][$key]??null;
 if($old&&$old['hash']!==$hash)hd_upload_response(422,['error'=>'Conflito de envio']);
 $result=['redirect'=>workspace_url($base,$tenant,$mode,'tickets').'&ticket=7','tested_action'=>$action,'tested_mime'=>$a['mime']??null,'tested_sha256'=>$a?hash('sha256',$a['content']):null,'hash'=>$hash,'replay'=>$old!==null];
 $_SESSION['test_receipts'][$mode][$key]=$result;hd_upload_response(200,$result);
}
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><script defer src="<?=e($base)?>/assets/app.js"></script></head><body><?php require __DIR__.'/../../app/operations_view.php';?></body></html>
