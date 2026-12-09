# Plano de melhoria para produção

A revisão de referência é a 0.3.0 RC, commit dee9a21784607b3dea8784988518a6a4a78b4158.

## 1. Validar acesso e revogação

- Homologar primeiro a atualização nas origens. O destino exige prova de status em todo novo login institucional. A origem da versão auditada já emite a prova quando solicitada.
- Identificar contas antigas vinculadas pelo nome remoto. A migração exige uma sessão autenticada na conta local. Contas sem meio utilizável de acesso exigem recuperação administrativa individual após a verificação do titular.
- Testar suspensão, saída de coorte, desativação e desconexão. Simular falha do armazenamento de sessão e verificar que a tarefa retoma a revogação e preserva sessões abertas depois do novo pareamento.
- Medir o intervalo entre perda de elegibilidade e encerramento de sessão. O cron consulta até 50 provas por requisição e até 250 identidades por origem em cada execução. Origens indisponíveis têm backoff próprio. Dimensionar pelo prazo exigido e pelas sessões simultâneas reais.
- Durante a transição, revisar sessões abertas em versões sem prova de status. Exigir novo login quando necessário para atender à política de revogação.

## 2. Validar atualização e desempenho

- Ensaiar a migração sobre uma cópia representativa. Ela reconstrói o índice de identificadores com HMAC derivado da chave do Moodle. Preservar essa chave em backup separado do dump do banco. Medir a duração e os bloqueios do rebuild integral.
- Executar a matriz de CI com PHPUnit, Behat, PostgreSQL e MariaDB. Medir p95 e p99 do login, concorrência entre parceiros, filas e taxa de falha. A pesquisa de candidatos agora filtra no banco. A consulta ainda pode examinar registros no banco, e o lock de escrita das contas continua compartilhado.
- Se o volume exigir, implementar um índice persistente para os demais campos mapeados e migrar o rebuild para lotes com reconciliação concorrente.

## 3. Homologar operação e acessibilidade

- Para instalações com lista restrita de origens, configurar `$CFG->auth_integracao_allowed_origins` no config.php como uma lista de URLs base HTTPS separadas por vírgula. Aplicar a política também no proxy ou firewall e manter os controles de URL do Moodle.
- Testar Boost em tela estreita com teclado e leitor de tela. Conferir cabeçalhos da tabela, formulários, consentimento e rolagem horizontal.
- Acompanhar idade da última verificação, pendências de revogação e duração das tarefas. Priorizar métricas agregadas, paralelização por parceiro e processamento em lotes da rotação de credenciais na próxima iteração.
