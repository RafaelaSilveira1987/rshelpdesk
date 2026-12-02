<?php
require __DIR__.'/../app/bootstrap.php';
if(PHP_SAPI!=='cli') exit(1);
foreach(explode(';',file_get_contents(__DIR__.'/../database/001.sql')) as $sql) if(trim($sql)!=='') db()->exec($sql);
require __DIR__."/migrate.php";
if(db()->query("SELECT COUNT(*) FROM users WHERE role='super_admin'")->fetchColumn()>0) exit("Administrador já existe.\n");
echo 'Email: '; $email=strtolower(trim(fgets(STDIN))); echo 'Senha inicial (12 a 72 bytes; entrada visível): '; $password=trim(fgets(STDIN));
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||(strlen($password)<12||strlen($password)>72)) {fwrite(STDERR,"Dados inválidos. Execute novamente.\n");exit(1);}
db()->prepare("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'super_admin')")->execute(['Administrador',$email,password_hash($password,PASSWORD_DEFAULT)]); echo "Instalação concluída.\n";
