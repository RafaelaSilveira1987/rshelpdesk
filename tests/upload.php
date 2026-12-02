<?php
require __DIR__.'/../app/helpdesk.php';
$count=0;
function check(bool $ok,string $msg):void{global $count;if(!$ok){fwrite(STDERR,"[FAIL] $msg\n");exit(1);}echo "[OK] $msg\n";$count++;}
foreach(['2M'=>2097152,'8m'=>8388608,'512K'=>524288,'100'=>100,'0'=>PHP_INT_MAX,'-1'=>PHP_INT_MAX] as $v=>$bytes)check(hd_ini_bytes((string)$v)===$bytes,'Limite PHP '.$v);
check(hd_effective_upload_limit()<=HD_ATTACHMENT_MAX,'Limite máximo de 5 MiB');
check(hd_validate_attachment(null)===null,'Sem anexo');
check(hd_validate_attachment(['error'=>UPLOAD_ERR_NO_FILE])===null,'Anexo opcional');
foreach([UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE,UPLOAD_ERR_PARTIAL,UPLOAD_ERR_NO_TMP_DIR,UPLOAD_ERR_CANT_WRITE,UPLOAD_ERR_EXTENSION] as $code){try{hd_validate_attachment(['error'=>$code]);check(false,'Falha '.$code);}catch(DomainException $e){check($e->getMessage()===hd_upload_error($code),'Erro de upload '.$code);}}
try{hd_validate_attachment(['error'=>UPLOAD_ERR_OK,'tmp_name'=>__FILE__]);check(false,'Arquivo local');}catch(DomainException $e){check(str_contains($e->getMessage(),'inválido'),'Rejeita arquivo que não veio de HTTP');}
$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_X_HELPDESK_UPLOAD']='1';check(hd_upload_requested(),'Protocolo de resposta JSON');$_SERVER['REQUEST_METHOD']='GET';check(!hd_upload_requested(),'Não altera GET');
echo "$count verificações de upload OK (sem MySQL).\n";
