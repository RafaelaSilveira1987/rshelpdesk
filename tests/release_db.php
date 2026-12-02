<?php
// Real SQL integration; NEVER run against production. Requires disposable *_test DB with all migrations.
require __DIR__.'/../app/bootstrap.php';require __DIR__.'/../app/tenant.php';require __DIR__.'/../app/security.php';require __DIR__.'/../app/dashboard.php';require __DIR__.'/../app/helpdesk.php';
if(PHP_SAPI!=='cli'||!str_ends_with((string)\App\Core\Env::get('DB_DATABASE',''),'_test')){fwrite(STDERR,"Use banco descartável com sufixo _test.\n");exit(1);}
$p=db();if(!str_ends_with((string)$p->query('SELECT DATABASE()')->fetchColumn(),'_test'))exit(1);
$tag=bin2hex(random_bytes(8));$tenants=[];$users=[];$old='senha-anterior-123';
function ok($v,$s){if(!$v)throw new RuntimeException($s);echo "[OK] $s\n";}
function tenant_fixture($p,$tag,&$tenants){$p->prepare('INSERT INTO tenants(name,slug) VALUES(?,?)')->execute(['Teste '.$tag,'teste-'.$tag]);$id=(int)$p->lastInsertId();$tenants[]=$id;return ['id'=>$id,'name'=>'Teste '.$tag,'slug'=>'teste-'.$tag];}
function user_fixture($p,$t,$role,$tag,&$users,$old){$hash=password_hash($old,PASSWORD_DEFAULT);$p->prepare('INSERT INTO users(tenant_id,name,email,password_hash,role) VALUES(?,?,?,?,?)')->execute([$t['id'],'Teste '.$role,$tag.'@example.invalid',$hash,$role]);$id=(int)$p->lastInsertId();$users[]=$id;$p->prepare('INSERT INTO company_memberships(tenant_id,user_id,role) VALUES(?,?,?)')->execute([$t['id'],$id,$role]);return ['id'=>$id,'role'=>$role,'tenant_id'=>$t['id'],'password_hash'=>$hash];}
try{
 $t=tenant_fixture($p,$tag,$tenants);$other=tenant_fixture($p,$tag.'b',$tenants);$tid=$t['id'];
 $r=user_fixture($p,$t,'requester',$tag.'r',$users,$old);$r2=user_fixture($p,$t,'requester',$tag.'r2',$users,$old);$a=user_fixture($p,$t,'admin',$tag.'a',$users,$old);$tech=user_fixture($p,$t,'technician',$tag.'t',$users,$old);$tech2=user_fixture($p,$t,'technician',$tag.'t2',$users,$old);$out=user_fixture($p,$other,'admin',$tag.'out',$users,$old);
 $p->prepare('INSERT INTO hd_teams(tenant_id,name) VALUES(?,?)')->execute([$tid,'Suporte']);$team=(int)$p->lastInsertId();$p->prepare('INSERT INTO hd_team_members(tenant_id,team_id,user_id) VALUES(?,?,?)')->execute([$tid,$team,$tech['id']]);$p->prepare('INSERT INTO hd_categories(tenant_id,team_id,name) VALUES(?,?,?)')->execute([$tid,$team,'Suporte']);$cat=(int)$p->lastInsertId();
 $data=['_submission'=>bin2hex(random_bytes(16)),'subject'=>'Teste','category_id'=>$cat,'priority'=>'normal','body'=>'Teste'];[, $ticket]=hd_post($r,$t,'portal','ticket.create',$data);hd_post($r,$t,'portal','ticket.create',$data);
 ok(hd_inbox_summary($tech,$t,'team')['unread']===1,'Técnico da fila recebe um aviso sem duplicação');ok(hd_inbox_summary($a,$t,'team')['unread']===1,'Admin recebe chamado');ok(hd_inbox_summary($tech2,$t,'team')['unread']===0,'Técnico sem fila não recebe');ok(hd_inbox_summary($out,$other,'team')['unread']===0,'Outra empresa isolada');ok(hd_inbox_summary($r2,$t,'portal')['unread']===0,'Outro solicitante isolado');
 hd_post($tech,$t,'team','ticket.claim',['id'=>$ticket]);ok(hd_inbox_summary($r,$t,'portal')['unread']===1,'Solicitante informado da atribuição');$before=hd_inbox_summary($r,$t,'portal')['unread'];hd_post($tech,$t,'team','ticket.note',['_submission'=>bin2hex(random_bytes(16)),'id'=>$ticket,'body'=>'Interna']);ok(hd_inbox_summary($r,$t,'portal')['unread']===$before,'Nota interna não chega ao solicitante');
 hd_post($tech,$t,'team','ticket.reply',['_submission'=>bin2hex(random_bytes(16)),'id'=>$ticket,'body'=>'Pública']);ok(hd_inbox_summary($r,$t,'portal')['unread']===$before+1,'Resposta pública notifica');$items=hd_inbox_items($r,$t,'portal');$foreignId=(int)$items[0]['id'];try{hd_inbox_mark($r2,$t,'portal',$foreignId);throw new RuntimeException('Acesso indevido');}catch(DomainException){ok(true,'Marcação de aviso alheio bloqueada');}hd_inbox_mark($r,$t,'portal');ok(hd_inbox_summary($r,$t,'portal')['unread']===0,'Leitura persistente');
 hd_brand_save($a,$t,'team',['display_name'=>'Suporte personalizado','accent'=>'#176c61']);ok(hd_brand_info($t)['display_name']==='Suporte personalizado'&&hd_brand_info($other)['display_name']===$other['name'],'Marca isolada');
 // Direct SQL fixture of an internal attachment; validates real read authorization, not the HTTP upload parser.
 $internal=hd_one("SELECT id FROM hd_messages WHERE tenant_id=? AND ticket_id=? AND visibility='internal'",[$tid,$ticket]);
 $p->prepare('INSERT INTO hd_attachments(tenant_id,message_id,filename,mime,content) VALUES(?,?,?,?,?)')->execute([$tid,$internal['id'],'teste.png','image/png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')]);$aid=(int)$p->lastInsertId();
 function get_attachment($u,$mode,$tid,$aid,$ticket){[$sql,$args]=hd_attachment_query($u,$mode);return rows($sql,array_merge([$tid,$aid,$ticket],$args));}
 ok(count(get_attachment($tech,'team',$tid,$aid,$ticket))===1,'Técnico responsável lê anexo interno');
 ok(!get_attachment($r,'portal',$tid,$aid,$ticket),'Solicitante não baixa anexo interno');
 ok(!get_attachment($out,'team',$tid,$aid,$ticket),'Admin de outra empresa não baixa anexo');
 ok(count(hd_messages($tid,$ticket,'portal',0,$r))===2,'Solicitante recebe apenas mensagens públicas');
 ok(!hd_messages($tid,$ticket,'portal',0,$r2),'Outro solicitante não lê mensagens');
 $p->prepare('INSERT INTO hd_team_members(tenant_id,team_id,user_id) VALUES(?,?,?)')->execute([$tid,$team,$tech2['id']]);
 hd_post($a,$t,'team','ticket.assign',['id'=>$ticket,'assignee_id'=>$tech2['id']]);
 ok(!hd_messages($tid,$ticket,'team',0,$tech)&&!get_attachment($tech,'team',$tid,$aid,$ticket),'Técnico anterior perde leitura após atribuição');
 ok(count(hd_messages($tid,$ticket,'team',0,$tech2))===3,'Novo responsável recebe histórico');
 $new=hd_password_save($r,['current_password'=>$old,'new_password'=>'nova-senha-segura-123','confirm_password'=>'nova-senha-segura-123']);ok(password_verify('nova-senha-segura-123',$new)&&hd_one('SELECT password_hash FROM users WHERE id=?',[$r['id']])['password_hash']===$new,'Senha própria gravada');
 ok(!hd_messages($tid,$ticket,'portal',0,$r),'Credencial antiga não lê mensagens');
 try{hd_post($r,$t,'portal','ticket.reply',['_submission'=>bin2hex(random_bytes(16)),'id'=>$ticket,'body'=>'Não deve gravar']);throw new RuntimeException('Credencial revogada aceitou escrita');}catch(DomainException){if($p->inTransaction())$p->rollBack();ok(true,'Credencial antiga não grava resposta');}
 $r['password_hash']=$new;ok(count(hd_messages($tid,$ticket,'portal',0,$r))===2,'Nova credencial mantém acesso próprio');
 $p->prepare("UPDATE company_memberships SET status='inactive' WHERE tenant_id=? AND user_id=?")->execute([$tid,$tech2['id']]);ok(!hd_messages($tid,$ticket,'team',0,$tech2)&&!get_attachment($tech2,'team',$tid,$aid,$ticket),'Vínculo revogado bloqueia leitura imediatamente');

}finally{
 if($p->inTransaction())$p->rollBack();foreach($tenants as $tid){foreach(['hd_notifications','hd_branding','hd_submissions','hd_attachments','hd_reads','hd_messages','hd_tickets','hd_categories','hd_team_members','hd_teams','audit_logs','company_memberships'] as $table)$p->prepare('DELETE FROM '.$table.' WHERE tenant_id=?')->execute([$tid]);}foreach($users as $uid){$p->prepare('DELETE FROM hd_login_attempts WHERE attempt_key=?')->execute([hd_login_limit_key('password-change:'.$uid,'account')]);$p->prepare('DELETE FROM users WHERE id=?')->execute([$uid]);}foreach($tenants as $tid)$p->prepare('DELETE FROM tenants WHERE id=?')->execute([$tid]);
}
