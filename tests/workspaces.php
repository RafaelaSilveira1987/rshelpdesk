<?php
require __DIR__.'/../app/tenant.php';
$checks=0;
function check($condition,$name){global $checks;if(!$condition){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "[OK] $name\n";$checks++;}
$tenant=['slug'=>'rs-connect-1'];
check(workspace_url('http://rshelpdesk.test',$tenant,'team','users')==='http://rshelpdesk.test/rs-connect-1/equipe?page=users','Gerenciar ambiente leva diretamente a usuários');
check(workspace_url('https://example.test/helpdesk',$tenant,'portal')==='https://example.test/helpdesk/rs-connect-1','Portal respeita subdiretório');
check(workspace_url('http://rshelpdesk.test',null,'global','companies')==='http://rshelpdesk.test/admin?page=companies','Retorno global');
foreach(['admin','technician','requester'] as $role)check(!isset(workspace_pages('global',$role)['companies']),"Empresas globais bloqueadas: $role");
foreach(['super_admin','admin'] as $role)check(isset(workspace_pages('team',$role)['users'],workspace_pages('team',$role)['audit']),"Gestão local disponível: $role");
foreach(['technician','requester'] as $role)check(!isset(workspace_pages('team',$role)['users'])&&!isset(workspace_pages('team',$role)['audit']),"Gestão local restrita: $role");
check(workspace_pages('portal','requester')===['overview'=>'Visão geral','tickets'=>'Meus chamados','inbox'=>'Notificações','profile'=>'Meu perfil'],'Portal sem gestão administrativa');
check(manageable_roles('admin')===['technician','requester'],'Admin não promove nem altera outro admin');
check(manageable_roles('technician')===[]&&manageable_roles('requester')===[],'Perfis operacionais não gerenciam vínculos');
check(in_array('admin',manageable_roles('super_admin'),true),'Superadmin gerencia administradores');
echo "$checks verificações de navegação e regras OK\n";
