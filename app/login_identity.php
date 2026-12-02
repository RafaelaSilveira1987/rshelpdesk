<?php if ($mode === 'portal' && !empty($brand['has_logo'])): ?>
<img class="portal-logo" src="<?=e(workspace_url($base,$tenant,'portal').'?brand_logo=1')?>" alt="<?=e($brand['display_name'])?>">
<?php else: ?>
<span class="eyebrow"><?=e($mode==='portal'?$brand['display_name']:($tenant['name']??'ADMINISTRAÇÃO GLOBAL'))?><?php if($mode!=='portal'):?> · <?= $mode==='team'?'ACESSO DA EQUIPE':'ADMINISTRAÇÃO' ?><?php endif;?></span>
<?php endif; ?>
