<?php
require __DIR__.'/../app/bootstrap.php';
foreach(['super_admin','admin','technician','requester'] as $role)foreach(['tenant.create','user.create','unknown'] as $action){$expected=$action==='tenant.create'?$role==='super_admin':($action==='user.create'&&in_array($role,['super_admin','admin'],true));if(allowed(['role'=>$role],$action)!==$expected)exit(1);}echo "12 verificações de permissão OK\n";
