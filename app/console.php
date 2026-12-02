<?php
// Global console reads only; operational mutations stay within the tenant routes.
function console_pages(): array {return ['tickets','queues','productivity','users','teams','categories','sla','reports','notifications','settings'];}
function console_allowed(string $mode,string $role,string $page): bool {
 return ($mode==='global'&&$role==='super_admin'&&in_array($page,console_pages(),true))||($mode==='team'&&in_array($role,['super_admin','admin'],true)&&in_array($page,['sla','notifications'],true));
}
function console_filter($raw): ?int {if($raw===null||$raw==='')return null;return hd_id($raw);}
function console_priorities(): array {return ['critical','high','normal','low'];}
function sla_validate($data): array {
 $out=[];foreach(console_priorities() as $priority){$r=$data[$priority]??null;if(!is_array($r))throw new DomainException('Informe todas as prioridades.');$first=filter_var($r['first']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>525600]]);$resolution=filter_var($r['resolution']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>525600]]);if(!$first||!$resolution||$resolution<$first)throw new DomainException('Prazos inválidos: 1 a 525600 minutos; resolução não pode ser menor que primeira resposta.');$out[$priority]=['first'=>$first,'resolution'=>$resolution,'enabled'=>isset($r['enabled'])?1:0];}return $out;
}
function sla_save(array $u,array $tenant,string $mode,array $post): void {
 if($mode!=='team'||!console_allowed($mode,$u['role'],'sla'))throw new DomainException('Acesso negado.');$tid=(int)$tenant['id'];$rules=sla_validate($post['policy']??[]);$p=db();$p->beginTransaction();hd_one("SELECT id FROM tenants WHERE id=? AND status='active' FOR UPDATE",[$tid]);
 hd_lock_actor($u,$tid);
 $q=$p->prepare('INSERT INTO hd_sla_policies(tenant_id,priority,first_minutes,resolution_minutes,enabled) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE first_minutes=VALUES(first_minutes),resolution_minutes=VALUES(resolution_minutes),enabled=VALUES(enabled)');foreach($rules as $key=>$r)$q->execute([$tid,$key,$r['first'],$r['resolution'],$r['enabled']]);audit($u,'sla.save',['policies'=>$rules]);$p->commit();
}
function sla_policies(int $tid): array {$out=[];foreach(rows('SELECT * FROM hd_sla_policies WHERE tenant_id=?',[$tid]) as $r)$out[$r['priority']]=$r;return $out;}
function sla_state(int $due,int $now): string {return $due<=$now?'late':($due-$now<=3600?'near':'ok');}
function sla_label(string $s): string {return ['late'=>'Vencido','near'=>'Vence em até 1 h','ok'=>'No prazo'][$s]??'—';}
function console_scope(?int $tid,string $alias='t'): array {return $tid===null?['1=1',[]]:["$alias.tenant_id=?",[$tid]];}
function console_ticket_rows(?int $tid,string $status,string $search,int $offset): array {
 [$where,$args]=console_scope($tid);if(in_array($status,['open','assigned','waiting_requester','waiting_internal','resolved','closed'],true)){$where.=' AND t.status=?';$args[]=$status;}
 if($search!==''){$where.=' AND (t.subject LIKE ? OR CAST(t.id AS CHAR)=?)';$args[]='%'.$search.'%';$args[]=ltrim($search,'#');}
 $offset=max(0,min(1000000,$offset));return rows("SELECT t.id,t.subject,t.priority,t.status,t.updated_at,x.name AS company,x.slug,x.status AS company_status,g.name AS team_name,a.name AS assignee_name FROM hd_tickets t JOIN tenants x ON x.id=t.tenant_id JOIN hd_teams g ON g.tenant_id=t.tenant_id AND g.id=t.team_id LEFT JOIN users a ON a.id=t.assignee_id WHERE $where ORDER BY t.updated_at DESC,t.id DESC LIMIT 51 OFFSET $offset",$args);
}
function console_directory(string $page,?int $tid): array {
 [$where,$args]=console_scope($tid,'m');
 $sql=match($page){
 'users'=>"SELECT x.name AS company,x.slug,x.status AS company_status,u.name AS item,u.email AS detail,m.role AS kind,m.status AS state,u.status AS account_status FROM company_memberships m JOIN tenants x ON x.id=m.tenant_id JOIN users u ON u.id=m.user_id WHERE $where ORDER BY x.name,u.name",
 'teams','queues'=>"SELECT x.name AS company,x.slug,x.status AS company_status,m.name AS item,m.status AS state,(SELECT COUNT(*) FROM hd_tickets t WHERE t.tenant_id=m.tenant_id AND t.team_id=m.id AND t.status='open') AS queued,(SELECT COUNT(*) FROM hd_tickets t WHERE t.tenant_id=m.tenant_id AND t.team_id=m.id AND t.status IN ('assigned','waiting_requester','waiting_internal')) AS working FROM hd_teams m JOIN tenants x ON x.id=m.tenant_id WHERE $where ORDER BY x.name,m.name",
 'categories'=>"SELECT x.name AS company,x.slug,x.status AS company_status,m.name AS item,g.name AS detail,m.status AS state FROM hd_categories m JOIN tenants x ON x.id=m.tenant_id JOIN hd_teams g ON g.tenant_id=m.tenant_id AND g.id=m.team_id WHERE $where ORDER BY x.name,m.name",
 'productivity'=>"SELECT x.name AS company,x.slug,x.status AS company_status,u.name AS item,m.status AS state,COUNT(t.id) AS total,COALESCE(SUM(t.status IN ('assigned','waiting_requester','waiting_internal')),0) AS working,COALESCE(SUM(t.status IN ('resolved','closed')),0) AS finished FROM company_memberships m JOIN tenants x ON x.id=m.tenant_id JOIN users u ON u.id=m.user_id LEFT JOIN hd_tickets t ON t.tenant_id=m.tenant_id AND t.assignee_id=m.user_id WHERE $where AND m.role='technician' GROUP BY x.name,x.slug,x.status,u.id,u.name,m.status ORDER BY x.name,u.name",
 'sla'=>"SELECT x.name AS company,x.slug,x.status AS company_status,m.priority AS item,m.enabled,m.first_minutes,m.resolution_minutes FROM hd_sla_policies m JOIN tenants x ON x.id=m.tenant_id WHERE $where ORDER BY x.name,FIELD(m.priority,'critical','high','normal','low')",
 default=>throw new DomainException('Página inválida.')};return rows($sql,$args);
}
function console_report(?int $tid): array {$w=$tid===null?'1=1':'x.id=?';$a=$tid===null?[]:[$tid];return rows("SELECT x.name AS company,COUNT(t.id) AS total,COALESCE(SUM(t.status='open'),0) AS queued,COALESCE(SUM(t.status IN ('assigned','waiting_requester','waiting_internal')),0) AS working,COALESCE(SUM(t.status IN ('resolved','closed')),0) AS finished FROM tenants x LEFT JOIN hd_tickets t ON x.id=t.tenant_id WHERE $w GROUP BY x.id,x.name ORDER BY x.name",$a);}
// Active deadlines only. Clock runs continuously from original creation; rules are live, not historical SLA compliance.
function console_sla_alerts(?int $tid): array {[$w,$a]=console_scope($tid);return rows("SELECT t.id,t.subject,t.priority,x.name AS company,x.slug,x.status AS company_status,t.created_at,p.first_minutes,p.resolution_minutes,(SELECT MIN(m.created_at) FROM hd_messages m WHERE m.tenant_id=t.tenant_id AND m.ticket_id=t.id AND m.visibility='public' AND m.author_id<>t.requester_id) AS first_reply FROM hd_tickets t JOIN tenants x ON x.id=t.tenant_id JOIN hd_sla_policies p ON p.tenant_id=t.tenant_id AND p.priority=t.priority AND p.enabled=1 WHERE $w AND x.status='active' AND t.status NOT IN ('resolved','closed') ORDER BY t.created_at,t.id",$a);}
function sla_pending(array $r,int $now): array {$start=strtotime($r['created_at'].' UTC');$out=[];foreach(['first_minutes'=>'Primeira resposta','resolution_minutes'=>'Resolução'] as $key=>$label){if($key==='first_minutes'&&!empty($r['first_reply']))continue;$due=$start+(int)$r[$key]*60;$out[]=['label'=>$label,'due'=>$due,'state'=>sla_state($due,$now)];}return $out;}
