<?php
declare(strict_types=1);
use App\Core\Env;

function hd_production(): bool { return strtolower((string)Env::get('APP_ENV','local'))==='production'; }
function hd_app_url(string $url): array {
    $p=parse_url($url);
    if(!$p || !in_array($p['scheme']??'', ['http','https'],true) || empty($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])) throw new RuntimeException('APP_URL inválida.');
    $path=rtrim($p['path']??'','/');
    if($path!==''&&!preg_match('~^/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D',$path)) throw new RuntimeException('Caminho de APP_URL inválido.');
    return ['path'=>$path,'secure'=>$p['scheme']==='https'];
}
function hd_cookie_options(string $url): array {
    $p=hd_app_url($url);
    return ['lifetime'=>0,'path'=>$p['path']?:'/','secure'=>$p['secure'],'httponly'=>true,'samesite'=>'Lax'];
}
function hd_login_limit_key(string $email,string $remote): string {return hash('sha256',strtolower(trim($email))."\0".$remote);}
function hd_login_window(int $now): int {return intdiv($now,900)*900;}
function hd_login_reserve(PDO $p,string $key,int $now,int $limit=8): bool {
    $window=hd_login_window($now);
    // Atomic reservation serialized by the primary key. Count every attempt, not only failures.
    $p->beginTransaction();
    try {
        $p->prepare('INSERT INTO hd_login_attempts (attempt_key,window_start,attempts) VALUES (?,?,0) ON DUPLICATE KEY UPDATE attempt_key=attempt_key')->execute([$key,$window]);
        $q=$p->prepare('SELECT window_start,attempts FROM hd_login_attempts WHERE attempt_key=? FOR UPDATE');$q->execute([$key]);$row=$q->fetch();
        $n=(int)$row['window_start']===$window?(int)$row['attempts']:0;
        if($n>=max(1,min(300,$limit))){$p->commit();return false;}
        $p->prepare('UPDATE hd_login_attempts SET window_start=?,attempts=? WHERE attempt_key=?')->execute([$window,$n+1,$key]);$p->commit();return true;
    } catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function hd_login_clear(PDO $p,string $key,int $now): void {$p->prepare('DELETE FROM hd_login_attempts WHERE attempt_key=? AND window_start=?')->execute([$key,hd_login_window($now)]);}
function hd_login_cleanup(PDO $p,int $now): void {$p->prepare('DELETE FROM hd_login_attempts WHERE window_start<?')->execute([hd_login_window($now)-86400]);}
