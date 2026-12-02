<?php
// Persistent notifications are generated inside the ticket transaction, after scope changes.
function hd_inbox_allowed(string $mode,string $role): bool {
 return ($mode==='global'&&$role==='super_admin')||($mode==='team'&&in_array($role,['super_admin','admin','technician'],true))||($mode==='portal'&&$role==='requester');
}
function hd_event_label(string $action): ?string {
 return ['ticket.create'=>'Novo chamado','ticket.claim'=>'Chamado assumido','ticket.assign'=>'Responsável atribuído','ticket.release'=>'Chamado devolvido à fila','ticket.transfer'=>'Chamado transferido','ticket.reply'=>'Nova resposta','ticket.note'=>'Nova nota interna','ticket.wait'=>'Situação alterada','ticket.resolve'=>'Chamado resolvido','ticket.reopen'=>'Chamado reaberto','ticket.close'=>'Chamado encerrado','ticket.priority'=>'Prioridade alterada'][$action]??null;
}
function hd_notify(PDO $p,int $tid,int $ticket,int $actor,string $action): void {
 if(hd_event_label($action)===null)return;
 // For requesters never generate internal note events. For technicians match the current queue/assignment.
 $sql="INSERT INTO hd_notifications(tenant_id,ticket_id,user_id,recipient_role,event) SELECT t.tenant_id,t.id,m.user_id,m.role,? FROM hd_tickets t JOIN company_memberships m ON m.tenant_id=t.tenant_id JOIN users u ON u.id=m.user_id WHERE t.tenant_id=? AND t.id=? AND m.user_id<>? AND m.status='active' AND u.status='active' AND (m.role='admin' OR (m.role='requester' AND t.requester_id=m.user_id AND ?<>'ticket.note') OR (m.role='technician' AND (t.assignee_id=m.user_id OR (t.assignee_id IS NULL AND t.status='open' AND EXISTS(SELECT 1 FROM hd_team_members tm JOIN hd_teams g ON g.tenant_id=tm.tenant_id AND g.id=tm.team_id WHERE tm.tenant_id=t.tenant_id AND tm.team_id=t.team_id AND tm.user_id=m.user_id AND g.status='active')))))";
 // A note must not notify an unassigned queue (it may later be assigned, but not leak a private note event).
 if($action==='ticket.note')$sql.=" AND (m.role<>'technician' OR t.assignee_id=m.user_id)";
 $p->prepare($sql)->execute([$action,$tid,$ticket,$actor,$action]);
 $p->prepare("INSERT INTO hd_notifications(tenant_id,ticket_id,user_id,recipient_role,event) SELECT ?,?,id,'super_admin',? FROM users WHERE role='super_admin' AND status='active' AND id<>?")->execute([$tid,$ticket,$action,$actor]);
}
function hd_inbox_scope(array $u,?array $tenant,string $mode): array {
 if(!hd_inbox_allowed($mode,$u['role']))throw new DomainException('Acesso negado.');
 $where="n.user_id=? AND n.recipient_role=? AND c.status='active'";$args=[(int)$u['id'],$u['role']];
 if($mode==='global'){
  $where.=" AND EXISTS (SELECT 1 FROM users live_user WHERE live_user.id=n.user_id AND live_user.role='super_admin' AND live_user.status='active'";
  if(isset($u['password_hash'])){$where.=' AND BINARY live_user.password_hash=?';$args[]=$u['password_hash'];}$where.=')';
 }else{
  if(!$tenant)throw new DomainException('Ambiente inválido.');
  [$scope,$params]=hd_live_scope($u,$mode);$where.=" AND n.tenant_id=? AND ($scope)";$args=array_merge($args,[(int)$tenant['id']],$params);
  if($mode==='portal')$where.=" AND n.event<>'ticket.note'";
 }
 return [$where,$args];
}
function hd_inbox_query(): string {return ' FROM hd_notifications n JOIN hd_tickets t ON t.tenant_id=n.tenant_id AND t.id=n.ticket_id JOIN tenants c ON c.id=n.tenant_id';}
function hd_inbox_summary(array $u,?array $tenant,string $mode): array {
 [$where,$args]=hd_inbox_scope($u,$tenant,$mode);
 $r=rows('SELECT COUNT(*) AS unread,COALESCE(MAX(n.id),0) AS latest'.hd_inbox_query()." WHERE $where AND n.read_at IS NULL",$args)[0];return array_map('intval',$r);
}
function hd_inbox_items(array $u,?array $tenant,string $mode,?int $id=null): array {
 [$where,$args]=hd_inbox_scope($u,$tenant,$mode);if($id!==null){$where.=' AND n.id=?';$args[]=$id;}
 return rows('SELECT n.id,n.ticket_id,n.tenant_id,n.event,n.created_at,n.read_at,t.subject,c.name,c.slug'.hd_inbox_query()." WHERE $where ORDER BY (n.read_at IS NULL) DESC,n.id DESC LIMIT 100",$args);
}
function hd_inbox_mark(array $u,?array $tenant,string $mode,?int $id=null): ?array {
 $items=hd_inbox_items($u,$tenant,$mode,$id);if($id!==null&&!$items)throw new DomainException('Notificação indisponível.');
 if($items){$ids=array_column($items,'id');$q=db()->prepare('UPDATE hd_notifications SET read_at=COALESCE(read_at,CURRENT_TIMESTAMP) WHERE user_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute(array_merge([(int)$u['id']],$ids));}
 return $id!==null?$items[0]:null;
}
function hd_brand_allowed(array $u,string $mode): bool {return hd_manager($u,$mode);}
function hd_brand_palette(): array {return ['#5146ba'=>'Índigo','#1769a6'=>'Azul','#176c61'=>'Verde petróleo','#93456c'=>'Vinho','#34465c'=>'Grafite'];}
function hd_brand_fields(array $data): array {
 $name=$data['display_name']??'';$color=$data['accent']??'';
 if(!is_string($name)||strlen(trim($name))>150||!is_string($color)||!isset(hd_brand_palette()[$color]))throw new DomainException('Nome ou cor inválidos.');
 return [trim($name),$color];
}
function hd_brand_info(?array $tenant): array {
 $default=['display_name'=>$tenant['name']??'RS HelpDesk','accent'=>'#5146ba','has_logo'=>0];if(!$tenant)return $default;
 $b=rows('SELECT display_name,accent,(logo_content IS NOT NULL) AS has_logo FROM hd_branding WHERE tenant_id=?',[(int)$tenant['id']])[0]??[];
 return ['display_name'=>($b['display_name']??'')!==''?$b['display_name']:$default['display_name'],'accent'=>isset(hd_brand_palette()[$b['accent']??''])?$b['accent']:$default['accent'],'has_logo'=>(int)($b['has_logo']??0)];
}
function hd_brand_upload_limit(): int {return min(524288,hd_effective_upload_limit());}
function hd_brand_logo_validate(?array $upload): ?array {
 $file=hd_validate_attachment($upload);
 if($file!==null){$image=@getimagesizefromstring($file['content']);if(strlen($file['content'])>hd_brand_upload_limit()||!in_array($file['mime'],['image/png','image/jpeg','image/webp'],true)||!$image||$image[0]>2000||$image[1]>2000||($image['mime']??'')!==$file['mime'])throw new DomainException('Logotipo inválido. Envie PNG, JPG ou WebP de até 512 KB e 2000 x 2000 pixels.');}
 return $file;
}
function hd_brand_save(array $u,array $tenant,string $mode,array $data): void {
 if(!hd_brand_allowed($u,$mode))throw new DomainException('Acesso negado.');[$name,$color]=hd_brand_fields($data);$file=hd_brand_logo_validate($_FILES['logo']??null);
 $tid=(int)$tenant['id'];$p=db();$p->beginTransaction();hd_one("SELECT id FROM tenants WHERE id=? AND status='active' FOR UPDATE",[$tid]);
 hd_lock_actor($u,$tid);
 $p->prepare('INSERT INTO hd_branding(tenant_id,display_name,accent) VALUES(?,?,?) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),accent=VALUES(accent)')->execute([$tid,$name,$color]);
 if($file){$q=$p->prepare('UPDATE hd_branding SET logo_mime=?,logo_content=? WHERE tenant_id=?');$q->bindValue(1,$file['mime']);$q->bindValue(2,$file['content'],PDO::PARAM_LOB);$q->bindValue(3,$tid,PDO::PARAM_INT);$q->execute();}
 elseif(($data['remove_logo']??'')==='1')$p->prepare('UPDATE hd_branding SET logo_mime=NULL,logo_content=NULL WHERE tenant_id=?')->execute([$tid]);
 audit($u,'branding.save');$p->commit();
}
function hd_password_check(string $hash,array $data): string {
 $current=$data['current_password']??null;$new=$data['new_password']??null;$confirm=$data['confirm_password']??null;
 if(!is_string($current)||strlen($current)>1024||!password_verify($current,$hash))throw new DomainException('Senha atual incorreta.');
 if(!is_string($new)||!is_string($confirm)||strlen($new)<12||strlen($new)>72||str_contains($new,"\0")||$new!==$confirm||password_verify($new,$hash))throw new DomainException('Use uma nova senha de 12 a 72 bytes, diferente da atual, e confirme corretamente.');
 return $new;
}
function hd_password_save(array $u,array $data): string {
 $p=db();$now=time();$key=hd_login_limit_key('password-change:'.$u['id'],'account');if(!hd_login_reserve($p,$key,$now))throw new DomainException('Muitas tentativas. Tente novamente em alguns minutos.');
 $new=hd_password_check($u['password_hash'],$data);$hash=password_hash($new,PASSWORD_DEFAULT);
 $p->beginTransaction();$q=$p->prepare("UPDATE users SET password_hash=? WHERE id=? AND BINARY password_hash=? AND status='active'");$q->execute([$hash,$u['id'],$u['password_hash']]);if($q->rowCount()!==1)throw new DomainException('A conta foi alterada. Entre novamente.');audit($u,'profile.password');hd_login_clear($p,$key,$now);$p->commit();return $hash;
}
