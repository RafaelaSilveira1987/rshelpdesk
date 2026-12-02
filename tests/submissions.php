<?php
require __DIR__.'/../app/submission.php';
$n=0;function check($ok,$msg){global $n;if(!$ok)throw new RuntimeException($msg);echo "[OK] $msg\n";$n++;}
$key=str_repeat('a',32);check(hd_submission_key($key)===$key,'Chave válida');foreach([null,'',str_repeat('a',31),str_repeat('A',32),[],str_repeat('g',32)] as $bad){try{hd_submission_key($bad);throw new RuntimeException('Aceitou chave inválida');}catch(DomainException){check(true,'Chave inválida rejeitada');}}
$d=['subject'=>'Teste','category_id'=>'1','priority'=>'normal','body'=>'Mensagem'];$file=['name'=>'x.png','mime'=>'image/png','content'=>'test'];$hash=hd_submission_hash('portal','ticket.create',$d,$file);
check($hash===hd_submission_hash('portal','ticket.create',$d+['_token'=>'other','_submission'=>'other'],$file),'Hash ignora CSRF e chave');
check($hash!==hd_submission_hash('portal','ticket.create',$d,['content'=>'other']+$file),'Arquivo diferente');
check($hash!==hd_submission_hash('portal','ticket.create',['body'=>'Outra']+$d,$file),'Texto diferente');
check($hash!==hd_submission_hash('team','ticket.create',$d,$file),'Modo diferente');
check($hash!==hd_submission_hash('portal','ticket.reply',$d,$file),'Ação diferente');
$r=['ticket_id'=>7,'action'=>'ticket.create','payload_hash'=>$hash];check(hd_submission_match($r,'ticket.create',$hash)===7,'Reutiliza protocolo original');
foreach([['ticket.note',$hash],['ticket.create',str_repeat('0',64)]] as [$a,$h]){try{hd_submission_match($r,$a,$h);throw new RuntimeException('Conflito aceito');}catch(DomainException){check(true,'Conflito de conteúdo rejeitado');}}
check(hd_submission_scope(['id'=>1],['id'=>2],'portal',5)==='2:1:portal:5','Escopo de navegador');
check(hd_submission_scope(['id'=>2],['id'=>2],'portal',5)!==hd_submission_scope(['id'=>1],['id'=>2],'portal',5),'Separação de usuários');
check(hd_submission_scope(['id'=>1],['id'=>3],'portal',5)!==hd_submission_scope(['id'=>1],['id'=>2],'portal',5),'Separação de empresas');
echo "$n verificações de confirmação OK (sem MySQL).\n";
