<?php
// Exclusivo para homologação local da v1.0.9.2. Não altera o guard dos testes originais.
function hd_local_qa_database(): PDO {
    if (PHP_SAPI !== 'cli' || !in_array('--backup-confirmado', $_SERVER['argv'] ?? [], true)) {
        throw new RuntimeException('Execute somente via CLI, após backup completo, com --backup-confirmado.');
    }
    $env = strtolower((string) \App\Core\Env::get('APP_ENV', 'local'));
    $host = strtolower((string) \App\Core\Env::get('DB_HOST', '127.0.0.1'));
    $url = (string) \App\Core\Env::get('APP_URL', '');
    $name = (string) \App\Core\Env::get('DB_DATABASE', 'rs_helpdesk');
    if ($env !== 'local' || !in_array($host, ['127.0.0.1','localhost','::1'], true) || parse_url($url, PHP_URL_HOST) !== 'rshelpdesk.test' || $name !== 'rs_helpdesk') {
        throw new RuntimeException('Bloqueado: exige APP_ENV local, MySQL local, APP_URL rshelpdesk.test e DB_DATABASE rs_helpdesk.');
    }
    $p = db();
    if ($p->query('SELECT DATABASE()')->fetchColumn() !== 'rs_helpdesk') {
        throw new RuntimeException('Banco selecionado incorreto.');
    }
    echo "[INFO] Homologação local em rs_helpdesk; somente registros fictícios.\n";
    return $p;
}
