<?php
// Render actual workspace templates, using fixed non-personal fixtures; CLI only.
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../../app/bootstrap.php';require __DIR__.'/../../app/tenant.php';require __DIR__.'/../../app/helpdesk.php';require __DIR__.'/../../app/console.php';
function rows(string $sql,array $params=[]):array {
 if(str_contains($sql,'SELECT id,name,slug FROM tenants'))return [['id'=>2,'name'=>'Empresa Demo','slug'=>'demo']];
 if(str_contains($sql,'COUNT(*) AS unread'))return [['unread'=>1,'latest'=>11]];
 if(str_contains($sql,'SELECT n.id,n.ticket_id'))return [['id'=>11,'ticket_id'=>7,'tenant_id'=>2,'name'=>'Empresa Demo','slug'=>'demo','subject'=>'Teste de notificação','event'=>'ticket.reply','created_at'=>'2026-12-01 12:00:00','read_at'=>null]];
 throw new RuntimeException('Consulta inesperada');
}
function glyph(string $name):string{return '<svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="6" fill="none" stroke="currentColor"/></svg>';}
function date_br(string $s):string{return $s;}
$mode=$argv[1]??'team';$role=$argv[2]??'admin';$page=$argv[3]??'inbox';$u=['id'=>7,'role'=>$role,'name'=>'Usuário Demo','email'=>'demo@example.invalid'];$tenant=$mode==='global'?null:['id'=>2,'name'=>'Empresa Demo','slug'=>'demo'];$base='http://rshelpdesk.test';$url=workspace_url($base,$tenant,$mode);$pages=workspace_pages($mode,$role);$brand=['display_name'=>'Suporte Demo','accent'=>'#176c61','has_logo'=>0];$roles=['super_admin'=>'Superadministrador','admin'=>'Administrador','technician'=>'Técnico','requester'=>'Solicitante'];$error='';$_SESSION=[];$_GET=['page'=>$page];
?><!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style><?=file_get_contents(__DIR__.'/../../public/assets/app.css')?></style><body class="workspace"><?php require __DIR__.'/../../app/workspace.php';?></body></html>
