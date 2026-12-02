<?php use App\Core\Csrf; ?>
<section class="public-access">
<?php if($publicAccess==='') : ?>
<h2>Como podemos ajudar?</h2><p class="muted">Solicite suporte sem cadastro prévio ou acompanhe seus chamados pelo e-mail.</p>
<a class="btn primary full public-cta" href="<?=e($url.'?access=new')?>">Abrir chamado <span>→</span></a><a class="btn secondary full public-cta" href="<?=e($url.'?access=follow')?>">Acompanhar chamados</a>
<?php if($publicMode==='hybrid'):?><hr class="public-divider"><p class="hint">Já tem senha? Acesse sua conta abaixo.</p><?php endif;?>
<?php elseif($publicAccess==='verify'): ?>
<h2>Confirme seu e-mail.</h2><p class="muted">Digite o código de oito dígitos enviado ao seu endereço. Ele expira em 10 minutos e vale apenas neste navegador.</p>
<?php $reference=(string)($_SESSION['public_challenge']['reference']??''); if($reference!==''):?><p class="hint">Referência do e-mail: <strong><?=e($reference)?></strong></p><?php endif;?>
<?php if($error):?><p class="alert" role="alert"><?=e($error)?></p><?php endif;?>
<form method="post" action="<?=e($url.'?access=verify')?>"><?=Csrf::input()?><input type="hidden" name="action" value="public.verify"><input type="hidden" name="reference" value="<?=e($reference)?>"><label for="public-code">Código de acesso</label><input id="public-code" name="code" type="text" autocomplete="one-time-code" inputmode="numeric" maxlength="8" pattern="[0-9]{8}" required><button class="primary full">Confirmar e continuar</button></form>
<p class="help"><a href="<?=e($url.'?access='.(($_SESSION['public_challenge']['intent']??'new')==='follow'?'follow':'new'))?>">Solicitar outro código</a> · <a href="<?=e($url)?>">Voltar</a></p>
<?php else: ?>
<h2><?=$publicAccess==='new'?'Abra sua solicitação.':'Acompanhe seus chamados.'?></h2><p class="muted">Primeiro confirme seu e-mail. Não será necessário criar uma senha.</p>
<?php if($error):?><p class="alert" role="alert"><?=e($error)?></p><?php endif;?>
<form method="post" action="<?=e($url.'?access='.$publicAccess)?>"><?=Csrf::input()?><input type="hidden" name="action" value="public.request"><input type="hidden" name="intent" value="<?=e($publicAccess)?>"><?php if($publicAccess==='new'):?><label for="public-name">Nome completo</label><input id="public-name" name="name" maxlength="150" autocomplete="name" required><?php endif;?><label for="public-email">E-mail para contato</label><input id="public-email" type="email" name="email" maxlength="190" autocomplete="email" required><p class="hint">Seu nome e e-mail serão usados para identificar e acompanhar seu atendimento nesta empresa.</p><button class="primary full">Enviar código de confirmação</button></form><p class="help"><a href="<?=e($url)?>">Voltar à central</a></p>
<?php endif;?>
</section>
