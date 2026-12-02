<?php
// Query contract and input security checks; no database connection.
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/../app/tenant.php';require __DIR__.'/../app/helpdesk.php';
$n=0;$last=[];
function ok(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException($label);echo "[OK] $label\n";$n++;}
function rows(string $sql,array $args=[]):array{global $last;$last=[$sql,$args];return [];}
foreach(['super_admin'=>'team','admin'=>'team','technician'=>'team','requester'=>'portal'] as $role=>$mode){
 $u=['id'=>15,'role'=>$role,'password_hash'=>'hash-de-teste'];
 [$sql,$args]=hd_live_scope($u,$mode);ok(substr_count($sql,'?')===count($args),"Parâmetros de escopo $role");ok(str_contains($sql,"live_tenant.status='active'")&&str_contains($sql,"live_user.status='active'")&&in_array('hash-de-teste',$args,true),"Credencial e estado atual $role");
 ok($role==='super_admin'?str_contains($sql,"live_user.role='super_admin'"):str_contains($sql,'live_member.tenant_id=t.tenant_id')&&in_array($role,$args,true),"Vínculo atual $role");
 [$sql,$args]=hd_attachment_query($u,$mode);ok(substr_count($sql,'?')===count($args)+3,"Parâmetros de anexo $role");ok(str_contains($sql,'m.tenant_id=a.tenant_id')&&str_contains($sql,'t.tenant_id=m.tenant_id')&&str_contains($sql,'t.id=?'),"Anexo vinculado a chamado e empresa $role");ok(str_contains($sql,"m.visibility='public'")===($mode==='portal'),"Visibilidade de anexo $role");
 hd_messages(2,8,$mode,3,$u);[$sql,$args]=$last;ok(substr_count($sql,'?')===count($args)&&array_slice($args,0,3)===[2,8,3],"Parâmetros de mensagens $role");ok(str_contains($sql,'live_user.password_hash')&&str_contains($sql,'t.id=m.ticket_id')&&str_contains($sql,"m.visibility='public'")===($mode==='portal'),"Mensagens consultadas com autorização $role");
 hd_ticket_list(2,$u,$mode,'mine',8,'teste');[$sql,$args]=$last;ok(substr_count($sql,'?')===count($args)&&$args[0]===2,"Filtro e escopo parametrizados $role");
 hd_unread(2,$u,$mode);[$sql,$args]=$last;ok(substr_count($sql,'?')===count($args)&&str_contains($sql,'live_user.password_hash'),"Não lidas respeitam acesso $role");
}
[$sql,$args]=hd_live_scope(['id'=>15,'role'=>'technician','password_hash'=>'x'],'team');ok(str_contains($sql,'t.assignee_id=?')&&str_contains($sql,'tm.tenant_id=t.tenant_id'), 'Técnico só vê atribuídos e fila permitida');
[$sql,$args]=hd_live_scope(['id'=>15,'role'=>'requester','password_hash'=>'x'],'portal');ok(str_contains($sql,'t.requester_id=?'),'Solicitante limitado aos próprios tickets');
[$sql,$args]=hd_inbox_scope(['id'=>15,'role'=>'super_admin','password_hash'=>'x'],null,'global');ok(str_contains($sql,'live_user.password_hash')&&substr_count($sql,'?')===count($args),'Notificações globais verificam credencial');
[$sql,$args]=hd_live_scope(['id'=>15,'role'=>'requester'],'global');ok(str_starts_with($sql,'1=0'),'Modo incompatível negado');
echo "$n verificações de pré-produção OK (contratos de consultas; sem MySQL).\n";
