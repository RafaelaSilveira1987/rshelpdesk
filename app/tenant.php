<?php
function portal_slug(string $name): string { $s=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name); return trim(preg_replace('/[^a-z0-9]+/','-',strtolower($s?:'')),'-') ?: 'empresa'; }
function portal_role(string $role,string $mode): bool {return $mode==='portal'?$role==='requester':($mode==='team'&&in_array($role,['admin','technician'],true));}
function workspace_pages(string $mode,string $role): array {
    if($mode==='global'&&$role==='super_admin') return ['overview'=>'Visão geral','tickets'=>'Central de chamados','queues'=>'Filas de atendimento','productivity'=>'Produtividade','companies'=>'Empresas','users'=>'Usuários','teams'=>'Equipes','categories'=>'Classificações','sla'=>'SLA e prazos','reports'=>'Relatórios','notifications'=>'Alertas operacionais','audit'=>'Auditoria','settings'=>'Configurações','inbox'=>'Notificações','profile'=>'Meu perfil'];
    if($mode==='team'&&in_array($role,['super_admin','admin'],true)) return ['overview'=>'Visão geral','tickets'=>'Chamados','teams'=>'Equipes / filas','categories'=>'Classificações','users'=>'Usuários','sla'=>'SLA e prazos','notifications'=>'Alertas operacionais','audit'=>'Auditoria','branding'=>'Personalizar portal','inbox'=>'Notificações','profile'=>'Meu perfil'];
    if($mode==='team'&&$role==='technician') return ['overview'=>'Visão geral','tickets'=>'Fila e meus chamados','inbox'=>'Notificações','profile'=>'Meu perfil'];
    if($mode==='portal'&&$role==='requester') return ['overview'=>'Visão geral','tickets'=>'Meus chamados','inbox'=>'Notificações','profile'=>'Meu perfil'];
    return ['overview'=>'Visão geral'];
}
function workspace_url(string $base,?array $tenant=null,string $mode='global',string $page='overview'): string {
    $url=rtrim($base,'/').($tenant?'/'.rawurlencode($tenant['slug']).($mode==='team'?'/equipe':''):'/admin');
    return $url.($page==='overview'?'':'?page='.rawurlencode($page));
}
function manageable_roles(string $role): array {return match($role){'super_admin'=>['admin','technician','requester'],'admin'=>['technician','requester'],default=>[]};}
