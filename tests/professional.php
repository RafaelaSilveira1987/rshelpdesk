<?php
require __DIR__.'/../app/tenant.php';require __DIR__.'/../app/helpdesk.php';
$n=0;function check($condition,$label){global $n;if(!$condition){fwrite(STDERR,"[FAIL] $label\n");exit(1);}echo "[OK] $label\n";$n++;}
$actions=['ticket.transfer','ticket.priority','ticket.note','ticket.wait','ticket.reopen','ticket.close'];
foreach(['global','team','portal'] as $mode)foreach(['super_admin','admin','technician','requester'] as $role){$u=['id'=>4,'role'=>$role];$allowed=match(true){$mode==='team'&&in_array($role,['super_admin','admin'],true)=>$actions,$mode==='team'&&$role==='technician'=>['ticket.note','ticket.wait'],$mode==='portal'&&$role==='requester'=>['ticket.reopen','ticket.close'],default=>[]};foreach($actions as $a)check(hd_action_allowed($u,$mode,$a)===in_array($a,$allowed,true),"$mode $role $a");}
foreach(['open','assigned','waiting_requester','waiting_internal','resolved','closed','invalid'] as $s){check(hd_working($s)===in_array($s,['assigned','waiting_requester','waiting_internal'],true),"Estado de atendimento $s");check(hd_finished($s)===in_array($s,['resolved','closed'],true),"Estado final $s");}
foreach(['image/png','image/jpeg','image/webp','application/pdf','text/html','application/x-php','image/svg+xml','application/zip'] as $m)check(hd_attachment_type($m)===in_array($m,['image/png','image/jpeg','image/webp','application/pdf'],true),"Tipo de arquivo $m");
check(hd_status_label('waiting_requester')==='Aguardando solicitante','Rótulo de espera');check(hd_status_label('closed')==='Encerrado','Rótulo de encerramento');
echo "$n verificações adicionais de regras OK (sem MySQL)\n";
