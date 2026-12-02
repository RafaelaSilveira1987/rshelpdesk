<?php
require_once __DIR__.'/upload.php';
require_once __DIR__.'/submission.php';
require_once __DIR__.'/release.php';
function hd_manager(array $u,string $mode): bool {return $mode==='team'&&in_array($u['role'],['super_admin','admin'],true);}
function hd_action_allowed(array $u,string $mode,string $action): bool {
 return match($action){'team.save','category.save','ticket.release','ticket.assign'=>hd_manager($u,$mode),'ticket.transfer','ticket.priority'=>hd_manager($u,$mode),'ticket.note','ticket.wait'=>($mode==='team'&&in_array($u['role'],['super_admin','admin','technician'],true)),'ticket.reopen','ticket.close'=>hd_manager($u,$mode)||($mode==='portal'&&$u['role']==='requester'),'ticket.create'=>$mode==='portal'&&$u['role']==='requester','ticket.claim'=>$mode==='team'&&$u['role']==='technician','ticket.reply','ticket.resolve'=>($mode==='team'&&in_array($u['role'],['admin','super_admin','technician'],true))||($action==='ticket.reply'&&$mode==='portal'&&$u['role']==='requester'),default=>false};
}
function hd_scope(array $u,string $mode,string $alias='t'): array {
 if(hd_manager($u,$mode))return ['1=1',[]];
 if($mode==='portal'&&$u['role']==='requester')return ["$alias.requester_id=?",[$u['id']]];
 if($mode==='team'&&$u['role']==='technician')return ["($alias.assignee_id=? OR ($alias.status='open' AND $alias.assignee_id IS NULL AND EXISTS (SELECT 1 FROM hd_team_members tm JOIN hd_teams g ON g.tenant_id=tm.tenant_id AND g.id=tm.team_id WHERE tm.tenant_id=$alias.tenant_id AND tm.team_id=$alias.team_id AND tm.user_id=? AND g.status='active')))",[$u['id'],$u['id']]];
 return ['1=0',[]];
}
// Recheck live membership and credential on the same SQL statement as sensitive reads.
function hd_live_scope(array $u,string $mode,string $alias='t'): array {
 [$scope,$args]=hd_scope($u,$mode,$alias);
 $scope.=" AND EXISTS (SELECT 1 FROM tenants live_tenant WHERE live_tenant.id=$alias.tenant_id AND live_tenant.status='active')";
 $scope.=" AND EXISTS (SELECT 1 FROM users live_user WHERE live_user.id=? AND live_user.status='active'";
 $args[]=(int)$u['id'];
 if(isset($u['password_hash'])){$scope.=' AND BINARY live_user.password_hash=?';$args[]=$u['password_hash'];}
 if($u['role']==='super_admin'){$scope.=" AND live_user.role='super_admin'";}
 else{$scope.=" AND live_user.role<>'super_admin' AND EXISTS (SELECT 1 FROM company_memberships live_member WHERE live_member.tenant_id=$alias.tenant_id AND live_member.user_id=live_user.id AND live_member.status='active' AND live_member.role=?)";$args[]=$u['role'];}
 if(!empty($u['public_access']))$scope.=" AND EXISTS (SELECT 1 FROM hd_public_portals pp WHERE pp.tenant_id=$alias.tenant_id AND pp.access_mode IN ('public','hybrid'))";
 return [$scope.')',$args];
}
// Call inside transaction, after acquiring the tenant lock, before any mutation.
function hd_lock_actor(array $u,?int $tid): void {
 $args=[(int)$u['id']];$sql="SELECT id,password_hash,role FROM users WHERE id=? AND status='active' FOR UPDATE";
 $a=hd_one($sql,$args);
 if(isset($u['password_hash'])&&!hash_equals($a['password_hash'],$u['password_hash']))throw new DomainException('Sessão alterada. Entre novamente.');
 if($u['role']==='super_admin'){if($a['role']!=='super_admin')throw new DomainException('Acesso revogado.');return;}
 if($tid===null||$a['role']==='super_admin')throw new DomainException('Acesso revogado.');
 hd_one("SELECT user_id FROM company_memberships WHERE tenant_id=? AND user_id=? AND role=? AND status='active' FOR UPDATE",[$tid,$u['id'],$u['role']]);
 if(!empty($u['public_access']))hd_one("SELECT tenant_id FROM hd_public_portals WHERE tenant_id=? AND access_mode IN ('public','hybrid') FOR UPDATE",[$tid]);
}
function hd_attachment_query(array $u,string $mode): array {
 [$scope,$args]=hd_live_scope($u,$mode);
 return ["SELECT a.filename,a.content FROM hd_attachments a JOIN hd_messages m ON m.tenant_id=a.tenant_id AND m.id=a.message_id JOIN hd_tickets t ON t.tenant_id=m.tenant_id AND t.id=m.ticket_id WHERE a.tenant_id=? AND a.id=? AND t.id=? AND ($scope)".($mode==='portal'?" AND m.visibility='public'":''),$args];
}
function hd_teams(int $tid): array {return rows('SELECT g.*,(SELECT COUNT(*) FROM hd_team_members m JOIN company_memberships cm ON cm.tenant_id=m.tenant_id AND cm.user_id=m.user_id JOIN users u ON u.id=m.user_id WHERE m.tenant_id=g.tenant_id AND m.team_id=g.id AND cm.status=\'active\' AND cm.role=\'technician\' AND u.status=\'active\') AS members FROM hd_teams g WHERE g.tenant_id=? ORDER BY g.name',[$tid]);}
function hd_categories(int $tid,bool $active=false): array {return rows('SELECT c.*,g.name AS team_name FROM hd_categories c JOIN hd_teams g ON g.tenant_id=c.tenant_id AND g.id=c.team_id WHERE c.tenant_id=?'.($active?" AND c.status='active' AND g.status='active'":'').' ORDER BY c.name',[$tid]);}
function hd_ticket_list(int $tid,array $u,string $mode,string $filter='all',?int $id=null,string $search='',int $offset=0): array {
 [$where,$params]=hd_live_scope($u,$mode);$extra=match($filter){'open'=>" AND t.status='open'",'mine'=>" AND t.assignee_id=?",'resolved'=>" AND t.status IN ('resolved','closed')",'assigned'=>" AND t.status='assigned'",'closed'=>" AND t.status='closed'",'waiting_requester'=>" AND t.status='waiting_requester'",'waiting_internal'=>" AND t.status='waiting_internal'",default=>''};if($filter==='mine')$params[]=$u['id'];if($id!==null){$extra.=' AND t.id=?';$params[]=$id;}
 if($search!==''){$extra.=" AND (t.subject LIKE ? OR CAST(t.id AS CHAR)=? OR r.name LIKE ?)";$params[]='%'.$search.'%';$params[]=ltrim($search,'#');$params[]='%'.$search.'%';}
 $offset=max(0,min(1000000,$offset));
 return rows("SELECT t.*,c.name AS category_name,g.name AS team_name,r.name AS requester_name,a.name AS assignee_name FROM hd_tickets t JOIN hd_categories c ON c.tenant_id=t.tenant_id AND c.id=t.category_id JOIN hd_teams g ON g.tenant_id=t.tenant_id AND g.id=t.team_id JOIN users r ON r.id=t.requester_id LEFT JOIN users a ON a.id=t.assignee_id WHERE t.tenant_id=? AND ($where) $extra ORDER BY FIELD(t.priority,'critical','high','normal','low'),t.updated_at DESC,t.id DESC LIMIT 51 OFFSET $offset",array_merge([$tid],$params));
}
function hd_counts(?int $tid=null,?array $u=null,string $mode='global'): array {
 $where='1=1';$args=[];if($tid!==null){$where='t.tenant_id=?';$args=[$tid];}if($u!==null){[$scope,$p]=hd_live_scope($u,$mode);$where.=" AND ($scope)";$args=array_merge($args,$p);}
 $r=rows("SELECT COUNT(*) AS total,COALESCE(SUM(t.status='open'),0) AS open,COALESCE(SUM(t.status IN ('assigned','waiting_requester','waiting_internal')),0) AS assigned,COALESCE(SUM(t.status IN ('resolved','closed')),0) AS resolved FROM hd_tickets t WHERE $where",$args)[0];return array_map('intval',$r);
}
function hd_text($v,int $limit): string {if(!is_string($v))throw new DomainException('Campo inválido.');$v=trim($v);if($v===''||strlen($v)>$limit)throw new DomainException('Preencha os campos respeitando o limite indicado.');return $v;}
function hd_id($v): int {$id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new DomainException('Registro inválido.');return $id;}
function hd_status($v): string {if(!in_array($v,['active','inactive'],true))throw new DomainException('Status inválido.');return $v;}
function hd_one(string $sql,array $params): array {$q=db()->prepare($sql);$q->execute($params);$a=$q->fetch();if(!$a)throw new DomainException('Registro indisponível neste ambiente.');return $a;}
function hd_post(array $u,array $tenant,string $mode,string $action,array $data): array {
 if(!hd_action_allowed($u,$mode,$action))throw new DomainException('Operação não autorizada.');$tid=(int)$tenant['id'];$uid=(int)$u['id'];$submission=hd_submission_action($action)?hd_submission_key($data['_submission']??null):null;
 if($submission)hd_submission_trace('validation_start',$submission);
 $attachment=$submission!==null?hd_validate_attachment($_FILES['attachment']??null):null;
 $hash=$submission!==null?hd_submission_hash($mode,$action,$data,$attachment):null;
 if($submission)hd_submission_trace('validation_ok',$submission,['bytes'=>strlen($attachment['content']??'')]);
 $p=db();if($submission!==null)$p->exec('SET SESSION innodb_lock_wait_timeout=10');$p->beginTransaction();if($submission)hd_submission_trace('transaction_start',$submission);
 // Serializa mudanças operacionais e de configuração dentro de um tenant.
 hd_one("SELECT id FROM tenants WHERE id=? AND status='active' FOR UPDATE",[$tid]);
 hd_lock_actor($u,$tid);
 if($submission!==null){
  $receipt=hd_submission_receipt($p,$tid,$uid,$submission,$mode,true);
  if($receipt){$existing=hd_submission_match($receipt,$action,$hash);$p->commit();hd_submission_trace('replay',$submission);return ['tickets',$existing];}
 }
 $dest='tickets';$ticketId=null;
 if($action==='team.save'){
  $name=hd_text($data['name']??'',150);$status=hd_status($data['status']??'active');$id=empty($data['id'])?null:hd_id($data['id']);$members=$data['members']??[];if(!is_array($members)||count($members)>500)throw new DomainException('Equipe inválida.');$members=array_unique(array_map('hd_id',$members));
  foreach($members as $m)hd_one("SELECT m.user_id FROM company_memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.user_id=? AND m.role='technician' AND m.status='active' AND u.status='active'",[$tid,$m]);
  if($id){hd_one('SELECT id FROM hd_teams WHERE tenant_id=? AND id=? FOR UPDATE',[$tid,$id]);if($status==='inactive'&&rows("SELECT id FROM hd_tickets WHERE tenant_id=? AND team_id=? AND status NOT IN ('resolved','closed') LIMIT 1",[$tid,$id]))throw new DomainException('Resolva os chamados pendentes antes de desativar a equipe.');$p->prepare('UPDATE hd_teams SET name=?,status=? WHERE tenant_id=? AND id=?')->execute([$name,$status,$tid,$id]);}else{$p->prepare('INSERT INTO hd_teams(tenant_id,name,status) VALUES(?,?,?)')->execute([$tid,$name,$status]);$id=(int)$p->lastInsertId();}
  $p->prepare('DELETE FROM hd_team_members WHERE tenant_id=? AND team_id=?')->execute([$tid,$id]);foreach($members as $m)$p->prepare('INSERT INTO hd_team_members(tenant_id,team_id,user_id) VALUES(?,?,?)')->execute([$tid,$id,$m]);$dest='teams';
 }elseif($action==='category.save'){
  $name=hd_text($data['name']??'',150);$status=hd_status($data['status']??'active');$team=hd_id($data['team_id']??null);$id=empty($data['id'])?null:hd_id($data['id']);hd_one('SELECT id FROM hd_teams WHERE tenant_id=? AND id=?',[$tid,$team]);if($id){hd_one('SELECT id FROM hd_categories WHERE tenant_id=? AND id=?',[$tid,$id]);$p->prepare('UPDATE hd_categories SET name=?,team_id=?,status=? WHERE tenant_id=? AND id=?')->execute([$name,$team,$status,$tid,$id]);}else{$p->prepare('INSERT INTO hd_categories(tenant_id,team_id,name,status) VALUES(?,?,?,?)')->execute([$tid,$team,$name,$status]);$id=(int)$p->lastInsertId();}$dest='categories';
 }elseif($action==='ticket.create'){
  $cat=hd_id($data['category_id']??null);$subject=hd_text($data['subject']??'',180);$body=hd_text($data['body']??'',10000);$priority=$data['priority']??'normal';if(!in_array($priority,['low','normal','high','critical'],true))throw new DomainException('Prioridade inválida.');$c=hd_one("SELECT c.team_id FROM hd_categories c JOIN hd_teams g ON g.tenant_id=c.tenant_id AND g.id=c.team_id WHERE c.tenant_id=? AND c.id=? AND c.status='active' AND g.status='active'",[$tid,$cat]);$p->prepare('INSERT INTO hd_tickets(tenant_id,category_id,team_id,requester_id,subject,priority) VALUES(?,?,?,?,?,?)')->execute([$tid,$cat,$c['team_id'],$uid,$subject,$priority]);$id=$ticketId=(int)$p->lastInsertId();$p->prepare('INSERT INTO hd_messages(tenant_id,ticket_id,author_id,body) VALUES(?,?,?,?)')->execute([$tid,$id,$uid,$body]);hd_store_attachment($p,$tid,(int)$p->lastInsertId(),$attachment);
 }else{
  $id=$ticketId=hd_id($data['id']??null);[$scope,$params]=hd_scope($u,$mode);$t=hd_one("SELECT t.* FROM hd_tickets t WHERE t.tenant_id=? AND t.id=? AND ($scope) FOR UPDATE",array_merge([$tid,$id],$params));$manager=hd_manager($u,$mode);$owns=(int)$t['assignee_id']===$uid;
  if($action==='ticket.claim'){if($t['status']!=='open'||$t['assignee_id']!==null)throw new DomainException('Chamado já assumido.');$q=$p->prepare("UPDATE hd_tickets SET assignee_id=?,status='assigned' WHERE tenant_id=? AND id=? AND status='open' AND assignee_id IS NULL");$q->execute([$uid,$tid,$id]);if($q->rowCount()!==1)throw new DomainException('Chamado já assumido.');}
  elseif($action==='ticket.assign'){if(hd_finished($t['status']))throw new DomainException('Chamado resolvido.');$to=hd_id($data['assignee_id']??null);hd_one("SELECT m.user_id FROM hd_team_members m JOIN company_memberships cm ON cm.tenant_id=m.tenant_id AND cm.user_id=m.user_id JOIN users u ON u.id=m.user_id JOIN hd_teams g ON g.tenant_id=m.tenant_id AND g.id=m.team_id WHERE m.tenant_id=? AND m.team_id=? AND m.user_id=? AND cm.status='active' AND cm.role='technician' AND u.status='active' AND g.status='active'",[$tid,$t['team_id'],$to]);$p->prepare("UPDATE hd_tickets SET assignee_id=?,status='assigned' WHERE tenant_id=? AND id=?")->execute([$to,$tid,$id]);}
  elseif($action==='ticket.release'){if(!hd_working($t['status']))throw new DomainException('Chamado não está em atendimento.');$p->prepare("UPDATE hd_tickets SET assignee_id=NULL,status='open' WHERE tenant_id=? AND id=?")->execute([$tid,$id]);}
  elseif($action==='ticket.resolve'){if(!$manager&&!$owns)throw new DomainException('Assuma o chamado antes de concluir.');if(!hd_working($t['status']))throw new DomainException('Chamado não está em atendimento.');$p->prepare("UPDATE hd_tickets SET status='resolved' WHERE tenant_id=? AND id=?")->execute([$tid,$id]);}
  elseif($action==='ticket.transfer'){
   if(hd_finished($t['status']))throw new DomainException('Reabra o chamado antes de transferir.');
   $cat=hd_id($data['category_id']??null);$c=hd_one("SELECT c.team_id FROM hd_categories c JOIN hd_teams g ON g.tenant_id=c.tenant_id AND g.id=c.team_id WHERE c.tenant_id=? AND c.id=? AND c.status='active' AND g.status='active'",[$tid,$cat]);
   $p->prepare("UPDATE hd_tickets SET category_id=?,team_id=?,assignee_id=NULL,status='open' WHERE tenant_id=? AND id=?")->execute([$cat,$c['team_id'],$tid,$id]);
  }elseif($action==='ticket.priority'){
   if(hd_finished($t['status']))throw new DomainException('Chamado finalizado.');$priority=$data['priority']??'';if(!in_array($priority,['low','normal','high','critical'],true))throw new DomainException('Prioridade inválida.');$p->prepare('UPDATE hd_tickets SET priority=? WHERE tenant_id=? AND id=?')->execute([$priority,$tid,$id]);
  }elseif($action==='ticket.wait'){
   if((!$manager&&!$owns)||!hd_working($t['status']))throw new DomainException('Assuma o chamado antes de mudar a situação.');$status=$data['status']??'';if(!hd_working($status))throw new DomainException('Status inválido.');if($t['assignee_id']===null)throw new DomainException('Atribua um técnico primeiro.');$p->prepare('UPDATE hd_tickets SET status=? WHERE tenant_id=? AND id=?')->execute([$status,$tid,$id]);
  }elseif($action==='ticket.reopen'){
   if(!hd_finished($t['status']))throw new DomainException('O chamado ainda está ativo.');hd_one("SELECT id FROM hd_teams WHERE tenant_id=? AND id=? AND status='active'",[$tid,$t['team_id']]);$p->prepare("UPDATE hd_tickets SET status='open',assignee_id=NULL WHERE tenant_id=? AND id=?")->execute([$tid,$id]);
  }elseif($action==='ticket.close'){
   if($t['status']!=='resolved')throw new DomainException('Somente chamados resolvidos podem ser encerrados.');$p->prepare("UPDATE hd_tickets SET status='closed' WHERE tenant_id=? AND id=?")->execute([$tid,$id]);
  }elseif(in_array($action,['ticket.reply','ticket.note'],true)){if(hd_finished($t['status'])||(!$manager&&$mode==='team'&&!$owns))throw new DomainException('Não é possível responder este chamado.');$body=hd_text($data['body']??'',10000);$visibility=$action==='ticket.note'?'internal':'public';$p->prepare('INSERT INTO hd_messages(tenant_id,ticket_id,author_id,body,visibility) VALUES(?,?,?,?,?)')->execute([$tid,$id,$uid,$body,$visibility]);$mid=(int)$p->lastInsertId();hd_store_attachment($p,$tid,$mid,$attachment);$p->prepare('UPDATE hd_tickets SET updated_at=CURRENT_TIMESTAMP WHERE tenant_id=? AND id=?')->execute([$tid,$id]);if($mode==='portal'&&$t['status']==='waiting_requester')$p->prepare("UPDATE hd_tickets SET status='assigned' WHERE tenant_id=? AND id=?")->execute([$tid,$id]);}
 }
 if($ticketId!==null)hd_notify($p,$tid,$ticketId,$uid,$action);
 audit($u,$action,['id'=>$id]+(isset($t)?['previous_status'=>$t['status'],'previous_team_id'=>$t['team_id'],'previous_assignee_id'=>$t['assignee_id']]:[])+array_intersect_key($data,array_flip(['category_id','assignee_id','priority','status'])));if($submission!==null){$p->prepare('INSERT INTO hd_submissions(tenant_id,user_id,submission_key,mode,action,payload_hash,ticket_id) VALUES(?,?,?,?,?,?,?)')->execute([$tid,$uid,$submission,$mode,$action,$hash,$ticketId]);hd_submission_trace('before_commit',$submission);}
 $p->commit();if($submission)hd_submission_trace('committed',$submission);return [$dest,$ticketId];
}
function hd_status_label(string $s): string {return ['open'=>'Na fila','assigned'=>'Em atendimento','resolved'=>'Resolvido','closed'=>'Encerrado','waiting_requester'=>'Aguardando solicitante','waiting_internal'=>'Análise interna'][$s]??$s;}
function hd_priority_label(string $s): string {return ['low'=>'Baixa','normal'=>'Normal','high'=>'Alta','critical'=>'Crítica'][$s]??$s;}

function hd_working($s): bool {return in_array($s,['assigned','waiting_requester','waiting_internal'],true);}
function hd_finished($s): bool {return in_array($s,['resolved','closed'],true);}
function hd_attachment_type(string $mime): bool {return in_array($mime,['image/png','image/jpeg','image/webp','application/pdf'],true);}
function hd_store_attachment(PDO $p,int $tid,int $mid,?array $attachment): void {
 if($attachment===null)return;
 hd_submission_trace('attachment_write_start','',['bytes'=>strlen($attachment['content'])]);
 $q=$p->prepare('INSERT INTO hd_attachments(tenant_id,message_id,filename,mime,content) VALUES(?,?,?,?,?)');
 $q->bindValue(1,$tid,PDO::PARAM_INT);$q->bindValue(2,$mid,PDO::PARAM_INT);$q->bindValue(3,$attachment['name']);$q->bindValue(4,$attachment['mime']);$q->bindValue(5,$attachment['content'],PDO::PARAM_LOB);
 $q->execute();hd_submission_trace('attachment_write_ok');
}
function hd_messages(int $tid,int $id,string $mode,int $after,array $u): array {
 [$scope,$args]=hd_live_scope($u,$mode);
 return rows("SELECT m.id,m.body,m.created_at,m.author_id,m.visibility,u.name,a.id AS attachment_id,a.filename FROM hd_messages m JOIN hd_tickets t ON t.tenant_id=m.tenant_id AND t.id=m.ticket_id JOIN users u ON u.id=m.author_id LEFT JOIN hd_attachments a ON a.tenant_id=m.tenant_id AND a.message_id=m.id WHERE m.tenant_id=? AND m.ticket_id=? AND m.id>? AND ($scope)".($mode==='portal'?" AND m.visibility='public'":'').' ORDER BY m.id'.($after>0?' LIMIT 200':''),array_merge([$tid,$id,$after],$args));
}
function hd_unread(int $tid,array $u,string $mode): array {
 [$scope,$params]=hd_live_scope($u,$mode);$visible=$mode==='portal'?" AND m.visibility='public'":'';
 return rows("SELECT t.id,COUNT(m.id) AS unread FROM hd_tickets t JOIN hd_messages m ON m.tenant_id=t.tenant_id AND m.ticket_id=t.id LEFT JOIN hd_reads r ON r.tenant_id=t.tenant_id AND r.ticket_id=t.id AND r.user_id=? WHERE t.tenant_id=? AND ($scope) AND m.author_id<>? AND m.id>COALESCE(r.last_message_id,0)$visible GROUP BY t.id",array_merge([$u['id'],$tid],$params,[$u['id']]));
}
function hd_mark_read(int $tid,int $id,int $uid,int $last): void {if($last>0)db()->prepare('INSERT INTO hd_reads(tenant_id,ticket_id,user_id,last_message_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE last_message_id=GREATEST(last_message_id,VALUES(last_message_id))')->execute([$tid,$id,$uid,$last]);}
