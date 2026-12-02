<?php
require __DIR__.'/../app/tenant.php';require __DIR__.'/../app/helpdesk.php';
$n=0;function ok($v,$label){global $n;if(!$v){fwrite(STDERR,"FAIL $label\n");exit(1);}echo "[OK] $label\n";$n++;}
$roles=['super_admin','admin','technician','requester'];$actions=['team.save','category.save','ticket.create','ticket.claim','ticket.reply','ticket.resolve','ticket.release','ticket.assign'];
foreach(['global','team','portal'] as $mode)foreach($roles as $role){$u=['role'=>$role,'id'=>7];$expected=match(true){$mode==='team'&&in_array($role,['super_admin','admin'],true)=>['team.save','category.save','ticket.reply','ticket.resolve','ticket.release','ticket.assign'],$mode==='team'&&$role==='technician'=>['ticket.claim','ticket.reply','ticket.resolve'],$mode==='portal'&&$role==='requester'=>['ticket.create','ticket.reply'],default=>[]};foreach($actions as $a)ok(hd_action_allowed($u,$mode,$a)===in_array($a,$expected,true),"$mode $role $a");}
[$s,$p]=hd_scope(['role'=>'technician','id'=>7],'team');ok(str_contains($s,'assignee_id=?')&&str_contains($s,'assignee_id IS NULL')&&str_contains($s,'tm.tenant_id=t.tenant_id')&&str_contains($s,"g.status='active'")&&$p===[7,7],'Fila exige equipe e chamado sem responsável; próprios disponíveis');
[$s,$p]=hd_scope(['role'=>'requester','id'=>8],'portal');ok($s==='t.requester_id=?'&&$p===[8],'Solicitante limitado a seus chamados');
ok(hd_scope(['role'=>'requester','id'=>8],'team')===['1=0',[]],'Solicitante não tem escopo técnico');
ok(isset(workspace_pages('team','admin')['teams'],workspace_pages('team','admin')['categories'],workspace_pages('team','admin')['tickets']),'Admin acessa módulos');ok(!isset(workspace_pages('team','technician')['teams'])&&!isset(workspace_pages('portal','requester')['categories']),'Módulos administrativos restritos');
foreach([0,-1,'x',[],null] as $v){try{hd_id($v);ok(false,'ID inválido');}catch(DomainException){ok(true,'ID inválido bloqueado');}}
ok(hd_id('4')===4,'ID válido');ok(hd_text(' texto ',20)==='texto','Texto tratado');try{hd_text('',10);ok(false,'Campo obrigatório');}catch(DomainException){ok(true,'Campo obrigatório');}
echo "$n verificações de regras operacionais OK (sem MySQL)\n";
