<?php
// Upload policy shared by HTML, HTTP validation and storage. Limits come from the active PHP SAPI.
const HD_ATTACHMENT_MAX = 5 * 1024 * 1024;
function hd_ini_bytes(string $value): int {
    $value=trim($value);
    if($value==='-1'||$value==='0')return PHP_INT_MAX;
    if(!preg_match('/^(\d+)\s*([KMG]?)$/i',$value,$m))return 0;
    $factor=match(strtoupper($m[2])){'K'=>1024,'M'=>1048576,'G'=>1073741824,default=>1};
    return (int)min(PHP_INT_MAX,(float)$m[1]*$factor);
}
function hd_effective_upload_limit(): int {
    if(!filter_var(ini_get('file_uploads'),FILTER_VALIDATE_BOOL))return 0;
    $post=hd_ini_bytes((string)ini_get('post_max_size'));
    $upload=hd_ini_bytes((string)ini_get('upload_max_filesize'));
    return max(0,min(HD_ATTACHMENT_MAX,$upload,$post-131072));
}
function hd_upload_label(): string {return str_replace('.',',',(string)round(hd_effective_upload_limit()/1048576,2)).' MB';}
function hd_upload_error(int $code): string {
    return match($code){
      UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE=>'O anexo excede o limite de envio do servidor ('.hd_upload_label().'). Escolha um arquivo menor.',
      UPLOAD_ERR_PARTIAL=>'O envio do anexo foi interrompido. Selecione o arquivo novamente.',
      UPLOAD_ERR_NO_TMP_DIR,UPLOAD_ERR_CANT_WRITE,UPLOAD_ERR_EXTENSION=>'O servidor não conseguiu receber o anexo. Contate o administrador.',
      default=>'Falha no envio do anexo. Tente novamente.'};
}
function hd_validate_attachment(?array $f): ?array {
    if($f===null||($f['error']??null)===UPLOAD_ERR_NO_FILE)return null;
    $code=$f['error']??-1;
    if(!is_int($code)||$code!==UPLOAD_ERR_OK)throw new DomainException(hd_upload_error(is_int($code)?$code:-1));
    $tmp=$f['tmp_name']??null;
    if(!is_string($tmp)||!is_uploaded_file($tmp))throw new DomainException('Arquivo de upload inválido.');
    $size=filesize($tmp);
    if(!$size||$size>hd_effective_upload_limit())throw new DomainException('Anexo inválido ou acima do limite de '.hd_upload_label().'.');
    if(!class_exists('finfo'))throw new DomainException('Validação de arquivos indisponível no servidor. Contate o administrador.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if(!is_string($mime)||!hd_attachment_type($mime))throw new DomainException('Envie apenas PNG, JPG, WebP ou PDF.');
    $ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','application/pdf'=>'pdf'][$mime];
    $name=preg_replace('/[^a-zA-Z0-9_-]/','_',pathinfo(basename((string)($f['name']??'anexo')),PATHINFO_FILENAME));
    $content=file_get_contents($tmp);
    if($content===false||strlen($content)!==$size)throw new DomainException('Não foi possível ler o anexo.');
    return ['name'=>substr($name?:'anexo',0,100).'.'.$ext,'mime'=>$mime,'content'=>$content];
}
function hd_upload_requested(): bool {return ($_SERVER['REQUEST_METHOD']??'')==='POST'&&($_SERVER['HTTP_X_HELPDESK_UPLOAD']??'')==='1';}
function hd_upload_response(int $status,array $data): never {
    http_response_code($status);header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
