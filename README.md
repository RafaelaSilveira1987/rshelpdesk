# RS HelpDesk v1.0.9 — Release Candidate

Base: v1.0.8.3 (envio reportado como ajustado). Notificações persistentes por usuário e empresa; som opcional por navegador; personalização do portal do solicitante; alteração da própria senha. Migration 008 obrigatória. Preserve `.env`, faça backup e consulte [HOMOLOGACAO-v1.0.9.md](HOMOLOGACAO-v1.0.9.md). Não publique antes da homologação e auditoria pré-produção. Histórico anterior preservado abaixo.

---

# RS HelpDesk v1.0.8.2 — Correção do destino HTTP dos anexos

Base: v1.0.8.1. Sem migration nova. Consulte [CORRECAO-v1.0.8.2.md](CORRECAO-v1.0.8.2.md). O envio agora lê o atributo action do formulário sem colisão com o botão name="action". A versão dos assets é 1082. Homologação real de anexos no WAMP pendente.

# RS HelpDesk v1.0.8 — Preparação para implantação

Base: v1.0.7.1. SLA: tela carregou corretamente na homologação WAMP; gravação e regras reais adiadas por não serem necessárias à implantação inicial. Preservado o menu e o fluxo de tickets. Leia [IMPLANTACAO-v1.0.8.md](IMPLANTACAO-v1.0.8.md) antes de atualizar ou publicar.

Atualização WAMP: backup; preserve `.env`; substitua arquivos; `php bin/migrate.php` (006 obrigatória para login); `php bin/preflight.php`; `php tests/deployment.php`; `php tests/login_db.php`. Não execute instalador em banco existente.

Entregue: limitador de tentativas, cookies e erros de produção, exportação CSV dos relatórios e produtividade globais, Dockerfile e configuração Apache por APP_URL. Próximo: homologação do ambiente e implantação piloto; notificações e refinamentos operacionais conforme necessidade. Escalonamento/SLA avançado adiados. 470 testes de regras e views; 10 verificações HTTP Apache; build Docker e banco real pendentes. Histórico abaixo preservado para continuidade.

---

## v1.0.7.1 — Correção do formulário SLA

Corrige a importação de `App\Core\Csrf` em `app/console_view.php`. Sem alteração de banco, permissões, menus ou regras de SLA. Preserve `.env` e faça backup antes de substituir os arquivos. Não é necessário migrar novamente se a migration 005 estiver aplicada.

Testes adicionais: `php tests/sla_view.php` e `php tests/sla_view.php admin` (renderização do template real com leitura simulada, 12 verificações por perfil). A versão original reproduz o erro nesse teste. Validar gravação e persistência de políticas no WAMP.

# Correção v1.0.6.1 — Navegação lateral

Corrige a expansão vertical das linhas do menu (grid com flex:1), substituindo por coluna flex com itens não expansíveis. Corrige também a precedência CSS do menu recolhido e do menu mobile. Perfil e logout permanecem no rodapé, somente a região de navegação rola quando necessário. Cache do CSS atualizado. Sem migration nova. Se a 004 já foi aplicada, basta substituir os arquivos preservando .env e dados/anexos.

# RS HelpDesk v1.0.6 — Professional Operations

**Atualização:** leia [HOMOLOGACAO-v1.0.6.md](HOMOLOGACAO-v1.0.6.md) antes de instalar. Migration 004 obrigatória. O conteúdo abaixo registra o histórico das versões anteriores.

# RS HelpDesk v1.0.0 — fundação experimental
Reaproveitados Env, Database (nome do banco alterado) e Csrf da RS Connect. Auth e Audit foram adaptados em implementação reduzida; QueueController depende de conversas, setores e TenantModuleService, portanto não foi copiado. Nenhum dado de clientes foi importado.

## WAMP
1. Extraia em C:\wamp64\www\rshelpdesk. Configure virtual host rshelpdesk.test com DocumentRoot apontando exclusivamente para public. Adicione 127.0.0.1 rshelpdesk.test ao hosts.
2. Crie banco rs_helpdesk vazio com utf8mb4. Copie .env.example para .env e ajuste credenciais. PHP 8.1+ com pdo_mysql.
3. No PowerShell, na raiz, execute `php bin/install.php` e informe email e senha inicial exclusivos. A senha digitada fica visível no terminal.
4. Abra http://rshelpdesk.test. Crie duas empresas, um administrador para cada, técnicos e solicitantes. Entre com cada conta e confira que admin lista somente usuários da própria empresa e técnicos/solicitantes não têm formulários administrativos. Teste login inválido e logout. Execute `php tests/permissions.php`.
5. Não publicar: faltam testes reais MySQL, limitação de tentativas de login, gestão de senhas, edição/desativação, equipes, tickets, anexos, SLA e integração. Próxima etapa: completar fundação e testar isolamento, CSRF e sessões em WAMP antes de implementar tickets.

## v1.0.1 — atualização visual
Substitua os arquivos do projeto preservando .env e banco existentes. Não execute o instalador novamente. Login dividido, identidade tipográfica provisória, animação CSS com redução de movimento, exibição de senha, menu recolhível, formulários e tabelas responsivos. Backend e schema inalterados. Homologue login válido/inválido, logout, cadastro de empresas e usuários, isolamento por perfil, menu em desktop/mobile e exibição de senha. Módulos de chamados e equipes continuam pendentes. Não publicar em produção.

## v1.0.2 — Navegação modular
Atualize os arquivos preservando .env e o banco. Sem migrations. Visão geral, Empresas e Usuários usam páginas independentes (?page=...). Cadastros retornam ao módulo de origem. Formulários recolhidos por padrão. Testar acesso direto às páginas com cada perfil, cadastro, atualização e menu ativo. Equipes, chamados e segurança adicional permanecem pendentes. Sem homologação MySQL/navegador nesta entrega.

## v1.0.3 — Portais exclusivos
Faça backup do banco e preserve .env. Execute `php bin/migrate.php` antes de acessar. Apache precisa de mod_rewrite e AllowOverride All. Acesse /admin, Empresas, Gerenciar ambiente para cadastrar usuários sem seleção de empresa. O link Abrir portal é exclusivo de solicitantes. Empresas antigas recebem slug com ID; novas recebem slug automático. O vínculo adicional de uma conta existente será implementado por convite seguro posteriormente. Não compartilhe senhas. Não há abertura de tickets nesta versão. Teste com duas empresas, usuários distintos, URL trocada, acesso direto a ?page=users e login em portal incorreto. Não publicar antes de homologação MySQL e revisão de segurança.

## v1.0.4 — Console administrativo
- Atualize os arquivos na raiz do projeto, após backup do código e do banco. Preserve seu `.env`; o ZIP não contém credenciais locais. Não execute o instalador. Se a migration 002 da v1.0.3 já foi aplicada, nenhuma migration nova é necessária.
- Administração global: `/admin`. A página Visão geral mostra contagens reais de empresas e vínculos ativos, acesso rápido aos ambientes e auditoria. Empresas: `/admin?page=companies`.
- Em Empresas, os cartões exibem `Gerenciar ambiente` (vai diretamente a `/<slug>/equipe?page=users`), `Painel da empresa`, `Abrir portal`, copiar endereço, busca, filtro e edição do nome/status. Empresa inativa não aceita acesso; reative na administração global. O slug não muda ao renomear.
- Usuários: cadastros em modal, pesquisa por nome/email, filtro por perfil, e edição de perfil/status do vínculo. A empresa vem exclusivamente do contexto autorizado no servidor. Administradores locais podem gerenciar técnicos e solicitantes; apenas superadministrador pode alterar vínculos de administradores. Não se altera o próprio vínculo. A desativação é local à empresa, não apaga conta nem senha. A identidade global existente continua intacta.
- Auditoria: registros recentes da tabela existente, globais ou filtrados pelo tenant, conforme autorização; datas exibidas em horário de Brasília. Não contém senhas. As operações novas registram alteração e ID no contexto da auditoria.
- Testes: `php tests/permissions.php`, `php tests/portals.php`, `php tests/workspaces.php`. Validação de sintaxe PHP e JS e renderização em Chromium com dados simulados (desktop 1440px e mobile 390px), incluindo modais, filtros e link direto. A validação com banco MySQL real, sessão e gravação de dados no WAMP ainda é necessária.

### Roteiro de homologação 1.0.4
1. Abra `http://rshelpdesk.test/admin` como superadministrador, confira indicadores e atividade recente.
2. Em Empresas, confirme cartão da empresa existente, link do portal e botão Gerenciar ambiente. O botão abre a página de usuários com contexto da empresa, sem seletor de empresa.
3. Cadastre uma empresa de teste; use busca e filtro; renomeie e confira que o link permanece; desative e confira que o portal deixa de abrir. Reative.
4. Cadastre técnico e solicitante de teste na empresa; edite o acesso de um deles, desative, recarregue e tente login no portal correspondente. Reative e confira login. Não use contas reais para esse teste.
5. Entre como administrador local e confirme que não vê empresas globais e não pode editar administradores. Entre como técnico/solicitante e tente abrir `?page=users` e `?page=audit`; acesso deve ser negado. Troque o slug para outra empresa sem vínculo e confirme que não consegue acessar os dados.
6. Confirme que a auditoria global e local registra ações, e que a auditoria local não exibe outras empresas. Teste menu no celular.

### Continuidade
Entregue: console administrativo, navegação explícita, gestão de empresa e vínculo, visualização da auditoria. Pendente: homologação real, equipes/classificações/filas, tickets, comunicação, SLA, convites seguros, white label, proteção contra tentativas de login e recuperação de senha. Não publicar em produção. Próximo passo após validar: equipes, classificações e permissões de fila, depois tickets e atribuições atômicas.

## v1.0.5 — Operações e novo visual
**Atualização da v1.0.4, não reinstalação.** Backup do banco e pasta; preserve `.env`; substitua arquivos; execute `php bin/migrate.php` na raiz (saídas esperadas `Migration 002 OK` e `Migration 003 OK`). A migration 003 cria cinco tabelas com FKs compostas por tenant e não remove dados. Rode novamente em caso de interrupção; CREATE TABLE IF NOT EXISTS permite reexecução. Não publique antes de homologar.

### Entregue
- Interface reformulada: menu claro, acento índigo, indicadores agrupados, distribuição dos chamados e tabelas compactas; login atualizado. Sem dependências externas.
- Superadmin mantém visão global, gestão de empresas/usuários e auditoria. Em Empresas, Gerenciar ambiente leva a Usuários; Painel da empresa abre a operação local. Administrador da empresa gerencia equipes, classificações e tickets de seu tenant.
- Cada equipe corresponde a uma fila. Equipes possuem nome, status e técnicos autorizados (ativos). Classificações configuráveis encaminham novos chamados à equipe escolhida. Alterar classificação não movimenta tickets já existentes; equipe com chamados não resolvidos não pode ser desativada.
- Solicitante entra pelo portal exclusivo, abre chamado com assunto, classificação, prioridade e descrição; acompanha e responde aos próprios chamados. Não seleciona empresa. Protocolo numérico gerado pelo banco.
- Técnico vê chamados sem responsável em suas filas ativas e seus próprios chamados; não vê chamados atribuídos a outros. Assumir usa transação, lock e atualização condicional. Administrador pode atribuir/repassar para técnico ativo da mesma fila ou devolver à fila. Técnico responsável ou administrador pode resolver. Chamados resolvidos ficam somente para leitura.
- Mensagens públicas persistidas e exibidas por chamado; auditoria para novas ações. Sem notas internas, anexos, atualização automática da conversa, notificações, SLA ou transferência entre filas nesta versão. Listas limitadas a 200 itens por visualização; paginação e busca de chamados pendentes. Contagens globais incluem empresas inativas. A vinculação de uma identidade a várias empresas via convite seguro, recuperação de senha e proteção de tentativas de login continuam pendentes.

### Homologação local (banco real)
1. Backup e migration; abra `/admin`, confirme versão 1.0.5 e empresas/usuários existentes. Dashboard mostra contagens reais (zero quando vazio).
2. Em Empresas -> Gerenciar ambiente, crie dois técnicos e dois solicitantes de teste, se necessário. Entre em Equipes / filas, crie Suporte A e Suporte B, cada uma com um técnico diferente; recarregue e confirme persistência. Em Classificações, crie Integrações -> Suporte A e Financeiro -> Suporte B.
3. Copie o link exclusivo da empresa, faça logout ou use outro perfil de navegador e entre como solicitante. Meus chamados -> Abrir chamado; abra dois chamados, um para cada classificação. Confira protocolo, detalhes e descrição. Não há escolha de empresa. Segundo solicitante não pode ler os tickets do primeiro nem alterando `&ticket=ID` na URL.
4. Abra o link da equipe (`/<slug>/equipe`) com técnico A; Fila e meus chamados -> Fila disponível. Veja somente Integrações. Assuma o chamado e confira nome/status; verifique que técnico B não o vê e que outro técnico autorizado na fila não pode assumir após o primeiro. Para testar corrida, dois técnicos da mesma fila em navegadores distintos tentam assumir o mesmo ticket; apenas um deve conseguir.
5. Envie resposta como técnico A e confirme a leitura no portal; responda como solicitante e confirme no técnico. Resolva o chamado e confira que o portal mostra Resolvido e que não aceita novas mensagens. Confira persistência após F5.
6. Como admin local, abra Chamados, atribua outro chamado a técnico autorizado e devolva à fila. Confira que técnico fora da fila não aparece na seleção e que POST manipulado com técnico de outra fila/empresa é rejeitado. Alterar ID do chamado para outro tenant também deve ser rejeitado. Em empresa B, confirme isolamento de usuários, equipes, classificações, fila e conversas. Teste acesso direto a `?page=teams`, `?page=categories`, `?page=users` como técnico/solicitante; deve ser negado.
7. Confira dashboard e auditoria após operações. Teste modais e menu em desktop/mobile. Teste também a desativação de equipe com chamado aberto (deve bloquear) e desativação de classificação (novas solicitações não podem escolhê-la; históricos preservados).

### Testes e limites
`php tests/permissions.php`, `php tests/portals.php`, `php tests/workspaces.php`, `php tests/operations.php` (109 verificações de regras operacionais, não teste de banco). Sintaxe PHP e JS; sete templates renderizados no Chromium com fixtures, modais de equipe/classificação/chamado, menu mobile. O ambiente de entrega não dispõe de pdo_mysql; nenhuma operação de gravação nem migration foi executada contra MySQL. As capturas são demonstração, não dados reais. Os testes de isolamento, persistência e concorrência em MySQL precisam ser executados localmente antes de aprovar a fase.

### Próxima entrega
Após homologar, transferência entre filas, reabertura, notas internas, anexos seguros, pesquisa/paginação, notificações e SLA; endurecimento de autenticação e teste de regressão completo antes de produção.

## v1.0.7 — Global Console & SLA
- Base v1.0.6.1. Backup da pasta e banco, preservar `.env`; executar `php bin/migrate.php` (005), novo login e Ctrl+F5.
- Superadmin: `/admin` com central de chamados, filas, produtividade, empresas, usuários, equipes, classificações, SLA, relatórios, alertas, auditoria e configurações. Seletor de ambiente exclusivamente global/superadmin. As visões globais são de consulta; ações operacionais abrem o ambiente de origem. Empresas inativas aparecem nas consultas, mas não permitem abrir ambiente.
- SLA: administrador da empresa ou superadmin configura por prioridade, em minutos corridos desde a abertura original, desativado inicialmente. Regras atuais recalculam chamados ativos, inclusive antigos/reabertos e prioridades alteradas. Primeira resposta é mensagem pública de outro autor, não nota interna. Alertas são calculados ao carregar a página: vencidos ou até 1h. Não há pausa, histórico de conformidade, envio externo ou escalonamento automático. Indicadores por técnico são do responsável atual, não histórico de produtividade.
- Testes: `php tests/console.php` e as cinco suítes anteriores. Homologar migration e SQL reais no WAMP.

## v1.0.8.1 — Correção de anexos
Consulte [CORRECAO-v1.0.8.1.md](CORRECAO-v1.0.8.1.md). Não requer nova migration.

## v1.0.8.3 — Confirmação e prevenção de duplicidade
Migration 007 obrigatória. Consulte `CORRECAO-v1.0.8.3.md`. Preserve `.env`, banco e cadastros. Prioridade: homologar abertura com anexo e repetição segura antes da implantação.

## v1.0.9.1 — Correção do logotipo
Base v1.0.9. Sem nova migration. Consulte `CORRECAO-v1.0.9.1.md`. Mantém os anexos dos chamados e aplica transporte controlado ao formulário de marca. Homologar persistência e exibição do logo no WAMP antes da auditoria pré-produção.

## v1.0.9.2 — Auditoria pré-produção

Base v1.0.9.1. Reforço de autorização nas consultas de mensagens/anexos e revalidação de credencial nas operações transacionais; diagnóstico de InnoDB e consistência; ajustes do logotipo no login. Sem nova migration para banco já atualizado na 008. Consulte `AUDITORIA-v1.0.9.2.md` para evidências, comandos e gates. Não usar produção antes da homologação SQL e do ambiente de deploy. 635 verificações PHP de regras/contratos e 38 cenários Chromium com fixtures; não equivalem a integração SQL real.

## v1.0.9.3 — Portal público e cadastro automático

Base v1.0.9.2. Migration 009 obrigatória. Portal restrito por padrão; modalidades público/híbrido optativas com confirmação de e-mail e sessão limitada ao portal. Reaproveita fluxo de chamados/anexos/notificações e cadastro global de solicitantes, sem alterar vínculos ou senhas existentes. SMTP TLS central e optativo; configure e teste antes de habilitar. Consulte [HOMOLOGACAO-v1.0.9.3.md](HOMOLOGACAO-v1.0.9.3.md). Envio real de e-mail, SQL e proteção antiabuso na VPS ainda exigem homologação. Não publicar automaticamente.

## v1.0.9.3.1 — Diagnóstico e confirmação de acesso público
Consulte [CORRECAO-v1.0.9.3.1.md](CORRECAO-v1.0.9.3.1.md). Sem nova migration; preserva credenciais e isolamento.

## v1.0.9.3.2 — Cabeçalho do portal
Remove apenas o sufixo PORTAL DO SOLICITANTE e o separador do cabeçalho de acesso do solicitante, preservando nome, logotipo e modos de acesso. Sem migration ou alterações de autenticação. Assets inalterados.

## v1.0.9.3.3 — Identidade condicional no portal

O cabeçalho de acesso do portal mostra somente o logotipo quando cadastrado; sem logotipo, mostra o nome de exibição da empresa. Aplica-se às telas públicas, híbridas e restritas antes do login. A identificação de equipe e administração global permanece inalterada. Sem migration, sem alteração de autenticação ou assets. Teste: `php tests/login_identity.php`.
