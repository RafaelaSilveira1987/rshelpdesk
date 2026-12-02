<?php
require __DIR__.'/../app/tenant.php';
foreach(['admin','technician','requester','super_admin'] as $r){if(portal_role($r,'portal')!==($r==='requester')||portal_role($r,'team')!==in_array($r,['admin','technician'],true))exit(1);}
if(portal_slug('RS Connect')!=='rs-connect')exit(1);echo "9 verificações de portal OK\n";
