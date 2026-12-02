<?php
require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/tenant.php';
$count=0;
function identity_ok(bool $condition,string $label): void {global $count;if(!$condition)throw new RuntimeException($label);++$count;echo "[OK] $label\n";}
function render_identity(string $mode, bool $hasLogo, string $base='/helpdesk'): string {
    $tenant=$mode==='global'?null:['id'=>2,'name'=>'Empresa cadastral','slug'=>'empresa'];
    $brand=['has_logo'=>$hasLogo,'display_name'=>'Empresa & Marca'];
    ob_start();require __DIR__.'/../app/login_identity.php';return ob_get_clean();
}
foreach(['','/helpdesk'] as $base){
    $html=render_identity('portal',true,$base);
    identity_ok(str_contains($html,'class="portal-logo"')&&!str_contains($html,'class="eyebrow"'),'Portal com logo: somente imagem ('.$base.')');
    identity_ok(str_contains($html,'src="'.$base.'/empresa?brand_logo=1"'),'URL da logo preservada ('.$base.')');
    identity_ok(str_contains($html,'alt="Empresa &amp; Marca"'),'Nome acessível e escapado ('.$base.')');
    $html=render_identity('portal',false,$base);
    identity_ok(str_contains($html,'class="eyebrow">Empresa &amp; Marca</span>')&&!str_contains($html,'class="portal-logo"'),'Portal sem logo: nome de exibição ('.$base.')');
}
$html=render_identity('team',true);
identity_ok(str_contains($html,'Empresa cadastral · ACESSO DA EQUIPE')&&!str_contains($html,'portal-logo'),'Cabeçalho da equipe preservado');
$html=render_identity('global',true);
identity_ok(str_contains($html,'ADMINISTRAÇÃO GLOBAL · ADMINISTRAÇÃO')&&!str_contains($html,'portal-logo'),'Cabeçalho global preservado');
identity_ok(str_contains(file_get_contents(__DIR__.'/../public/index.php'),"require __DIR__.'/../app/login_identity.php'"),'Template integrado ao login real');
echo "$count verificações de identidade OK (sem MySQL).\n";
