<?php
// Render the actual included PHP view in an isolated lexical scope, with the real
// bootstrap and CSRF class. Only the database read is substituted; no MySQL needed.
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/../app/tenant.php';
require __DIR__.'/../app/helpdesk.php';
require __DIR__.'/../app/console.php';
function rows(string $sql, array $params=[]): array {
    if ($sql !== 'SELECT * FROM hd_sla_policies WHERE tenant_id=?' || $params !== [2]) {
        throw new RuntimeException('Unexpected query or tenant');
    }
    return [['priority'=>'high','first_minutes'=>30,'resolution_minutes'=>480,'enabled'=>1]];
}
function check(bool $ok,string $label): void {
    if (!$ok) { fwrite(STDERR,"[FAIL] $label\n"); exit(1); }
    echo "[OK] $label\n";
}
set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
$role=$argv[1]??'super_admin';
if (!in_array($role,['admin','super_admin'],true)) exit(2);
$_SESSION=[]; $_GET=[]; $_POST=[];
$mode='team';$u=['role'=>$role,'id'=>7];$page='sla';$global=false;
$base='http://rshelpdesk.test';$tenant=['id'=>2,'slug'=>'rs-connect-2'];$url=workspace_url($base,$tenant,$mode);
ob_start();
try { require __DIR__.'/../app/console_view.php'; $html=ob_get_clean(); }
catch(Throwable $ex) { ob_end_clean(); fwrite(STDERR,"[FAIL] render SLA: ".$ex->getMessage()."\n"); exit(1); }
check(str_contains($html,'Políticas por prioridade')&&str_contains($html,'Salvar políticas'),'Renderização real do formulário SLA: '.$role);
check(str_contains($html,'action="http://rshelpdesk.test/rs-connect-2/equipe?page=sla"'),'Destino do formulário mantém empresa');
check(preg_match('/name="_token" value="([a-f0-9]{64})"/',$html,$match)===1,'Token CSRF real renderizado');
check(\App\Core\Csrf::validate($match[1]),'Token emitido válido na sessão');
check(!\App\Core\Csrf::validate('inválido')&&!\App\Core\Csrf::validate(null),'Token incorreto ou ausente rejeitado');
check(str_contains($html,'name="action" value="sla.save"'),'Ação de gravação preservada');
foreach(console_priorities() as $priority) {
    check(str_contains($html,'name="policy['.$priority.'][first]"')&&str_contains($html,'name="policy['.$priority.'][resolution]"')&&str_contains($html,'name="policy['.$priority.'][enabled]"'),'Campos de prioridade: '.$priority);
}
check(str_contains($html,'name="policy[high][first]" value="30"')&&str_contains($html,'name="policy[high][resolution]" value="480"')&&str_contains($html,'name="policy[high][enabled]" value="1" checked'),'Política existente renderizada');
check(str_contains($html,'name="policy[low][enabled]" value="1" >'),'Política inexistente desativada');
echo "12 verificações de renderização SLA OK ($role; leitura simulada, sem MySQL)\n";
