<?php
declare(strict_types=1);
// CLI-only config generator. The app is never copied to a public document root.
require __DIR__.'/../app/Core/Env.php';
require __DIR__.'/../app/security.php';
$url=(string)\App\Core\Env::get('APP_URL','');
$parts=hd_app_url($url);if(hd_production()&&!$parts['secure'])throw new RuntimeException('APP_URL HTTPS obrigatória.');
$path=$parts['path'];$public='/opt/rshelpdesk/public';
$root=$path===''?$public:'/var/www/html';
echo "<VirtualHost *:80>\nDocumentRoot \"$root\"\nServerName localhost\n";
if($path!=='')echo "Alias \"$path\" \"$public\"\n";
echo "<Directory \"/var/www/html\">\nOptions -Indexes\nAllowOverride None\nRequire all denied\n</Directory>\n";
echo "<Directory \"$public\">\nOptions -Indexes +FollowSymLinks\nAllowOverride None\nRequire all granted\nDirectoryIndex index.php\nRewriteEngine On\nRewriteBase ".($path?:'')."/\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule ^ index.php [L]\n</Directory>\nErrorLog /proc/self/fd/2\nCustomLog /proc/self/fd/1 combined\n</VirtualHost>\n";
