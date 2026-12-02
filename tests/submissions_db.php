<?php
// Integration: explicitly isolated, disposable test DB with migrations 001-007 applied.
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/../app/dashboard.php';require __DIR__.'/../app/helpdesk.php';
if(PHP_SAPI!=='cli'||!str_ends_with((string)\App\Core\Env::get('DB_DATABASE',''),'_test')){fwrite(STDERR,"Execute somente em banco isolado com sufixo _test.\n");exit(1);}
$p=db();if(!str_ends_with((string)$p->query('SELECT DATABASE()')->fetchColumn(),'_test'))exit(1);
$tag=bin2hex(random_bytes(8));$tid=null;$uid=null;
function ok($v,$s){if(!$v)throw new RuntimeException($s);echo "[OK] $s\n";}
try{
 $p->prepare('INSERT INTO tenants(name,slug) VALUES(?,?)')->execute(['Teste '.$tag,'teste-'.$tag]);$tid=(int)$p->lastInsertId();
 $p->prepare("INSERT INTO users(tenant_id,name,email,password_hash,role) VALUES(?,?,?,?,'requester')")->execute([$tid,'Teste',$tag.'@example.invalid',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);$uid=(int)$p->lastInsertId();
 $p->prepare("INSERT INTO company_memberships(tenant_id,user_id,role) VALUES(?,?,'requester')")->execute([$tid,$uid]);
 $p->prepare('INSERT INTO hd_teams(tenant_id,name) VALUES(?,?)')->execute([$tid,'Teste']);$team=(int)$p->lastInsertId();
 $p->prepare('INSERT INTO hd_categories(tenant_id,team_id,name) VALUES(?,?,?)')->execute([$tid,$team,'Teste']);$cat=(string)$p->lastInsertId();
 $u=['id'=>$uid,'tenant_id'=>$tid,'role'=>'requester'];$tenant=['id'=>$tid];$data=['_submission'=>bin2hex(random_bytes(16)),'subject'=>'Teste','category_id'=>$cat,'priority'=>'normal','body'=>'Teste'];
 [, $ticket]=hd_post($u,$tenant,'portal','ticket.create',$data);[, $again]=hd_post($u,$tenant,'portal','ticket.create',$data);ok($ticket===$again,'Mesmo protocolo após repetir abertura');
 ok(count(rows('SELECT id FROM hd_tickets WHERE tenant_id=?',[$tid]))===1,'Somente um chamado');
 $r=hd_submission_receipt($p,$tid,$uid,$data['_submission'],'portal');ok((int)$r['ticket_id']===$ticket,'Confirmação persistente');ok(hd_submission_receipt($p,$tid,$uid+1,$data['_submission'],'portal')===null,'Outro usuário não consulta confirmação');ok(hd_submission_receipt($p,$tid,$uid,$data['_submission'],'team')===null,'Outro ambiente não consulta confirmação');
 try{hd_post($u,$tenant,'portal','ticket.create',['body'=>'Diferente']+$data);throw new RuntimeException('Conflito aceito');}catch(DomainException){if($p->inTransaction())$p->rollBack();ok(true,'Conflito rejeitado');}
 $reply=['_submission'=>bin2hex(random_bytes(16)),'id'=>(string)$ticket,'body'=>'Resposta'];hd_post($u,$tenant,'portal','ticket.reply',$reply);hd_post($u,$tenant,'portal','ticket.reply',$reply);ok(count(rows('SELECT id FROM hd_messages WHERE tenant_id=?',[$tid]))===2,'Somente uma mensagem adicional');
}finally{
 if($p->inTransaction())$p->rollBack();if($tid){foreach(['hd_notifications','hd_submissions','hd_attachments','hd_reads','hd_messages','hd_tickets','hd_categories','hd_team_members','hd_teams','audit_logs','company_memberships'] as $table)$p->prepare('DELETE FROM '.$table.' WHERE tenant_id=?')->execute([$tid]);if($uid)$p->prepare('DELETE FROM users WHERE id=? AND tenant_id=?')->execute([$uid,$tid]);$p->prepare('DELETE FROM tenants WHERE id=?')->execute([$tid]);}
}
