# Roteiro de homologação

Checklist para avaliar o plugin **Plataformas parceiras** (`auth_integracao`) em um par de Moodles de teste antes de liberar para usuários. Marque cada item e anote o resultado. Ao encontrar um defeito, abra uma [issue](https://github.com/gustavohenrique2102/moodle-auth_integracao/issues) com os passos, sem dados pessoais nem URLs de instalações reais.

Nos passos abaixo, **A** é a Plataforma de origem (onde a pessoa já tem conta) e **B** é a Plataforma de destino (onde a pessoa quer entrar).

## 1. Ambiente

- [ ] Dois Moodles de teste (5.0, 5.1, 5.2 ou 5.3), **separados da produção**, com backup do banco antes de começar.
- [ ] Os dois com HTTPS e certificado válido. B consegue acessar `https://A/webservice/rest/server.php`.
- [ ] Cron rodando nos dois (a cada minuto, como recomenda o Moodle).
- [ ] Em A: uma coorte de teste, uma conta **dentro** dela e outra **fora** dela, ambas com e-mail. Se A usar MFA, uma conta com MFA ativo.
- [ ] Em B: uma conta local já existente com o **mesmo e-mail** de uma conta de A, para testar a vinculação.
- [ ] Opcional: um campo de perfil de texto em B para o identificador pessoal (CPF ou matrícula) e um campo de menu para testar equivalências.

## 2. Instalação

- [ ] Instalar o ZIP da [release](https://github.com/gustavohenrique2102/moodle-auth_integracao/releases) nos dois Moodles, sem erros em *Notificações*.
- [ ] Habilitar **Plataformas parceiras** em *Gerenciar autenticação* nos dois.
- [ ] O link **Configurações** ao lado do plugin abre a lista de plataformas parceiras.

## 3. Cadastro e pareamento

- [ ] Em A: cadastrar B e marcar **Este Moodle é origem**. Em B: cadastrar A e marcar **Este Moodle é destino**.
- [ ] Cadastrar a mesma URL duas vezes (com e sem `/` no final) é recusado.
- [ ] Em A, aba **Como origem**: escolher campos e a coorte de teste e salvar.
- [ ] Em B, aba **Como destino**: gerar a solicitação de pareamento; em A, colar e gerar o convite; em B, colar o convite e confirmar. A situação muda para **Pareado** nos dois lados.
- [ ] Um convite usado duas vezes, ou depois de 10 minutos, é recusado.
- [ ] Em B: **Consultar campos da origem** lista os campos publicados por A.
- [ ] Em B: preencher a tabela de mapeamento e salvar. Testar as três opções de "quando a origem não envia": manter, valor padrão e pedir no primeiro acesso.
- [ ] Em B: ligar um campo de texto a um campo da origem de outro tipo (por exemplo, um CPF de plugin) e um campo de lista a uma lista da origem, com equivalências. Marcar "Reconhecer a pessoa por este campo" no CPF e conferir que uma conta já existente com o mesmo CPF é encontrada no primeiro acesso.
- [ ] Em B, aba **Testar conexão**: o diagnóstico termina sem erro.

## 4. Login e consentimento

- [ ] Em B, a tela de login mostra o botão **Plataformas parceiras** só depois do pareamento e do mapeamento.
- [ ] Conta de A **dentro** da coorte: login em A (com MFA, se houver), tela de consentimento lista os dados, ao aceitar entra em B com o perfil preenchido conforme o mapeamento.
- [ ] Na tela de consentimento, **Recusar e voltar** volta para B sem criar conta.
- [ ] Conta de A **fora** da coorte: o acesso é recusado com mensagem clara.
- [ ] Conta de B com o mesmo e-mail: o plugin pede a confirmação da conta existente e só vincula depois dela. O ID do usuário em B não muda (cursos e notas preservados).
- [ ] Campo configurado como "pedir no primeiro acesso": o formulário aparece e o valor é gravado.
- [ ] Identificador pessoal repetido (duas contas com o mesmo CPF ou matrícula): o acesso para em "revisão do suporte", sem escolher uma das contas.
- [ ] Sair e entrar de novo usa a mesma conta em B, sem criar conta duplicada. O consentimento é pedido a cada login.

## 5. Ciclo de vida

- [ ] Suspender em A uma conta que está logada em B: em até alguns minutos (cron), a sessão em B é encerrada e um novo login é recusado.
- [ ] Reativar em A: o login volta a funcionar. Uma suspensão aplicada manualmente em B continua valendo.
- [ ] Tirar a conta da coorte em A: o efeito é o mesmo da suspensão.
- [ ] Em A, **Revogar acesso nesta origem**: B não consegue mais novos logins e encerra as sessões abertas.
- [ ] Com uma sessão aberta em B, desligar o acesso de B a A (firewall ou URL errada): novos logins falham com mensagem clara, a sessão aberta continua, e o administrador de B recebe o alerta de saúde depois de cinco verificações seguidas com falha.
- [ ] Refazer o pareamento depois da revogação: tudo volta a funcionar.

## 6. Rotação da credencial

A rotação acontece a cada 30 dias. Para testar sem esperar, use o terminal do servidor de B.

- [ ] **Rotação normal.** Em B, no banco, zere `remoterotated` da conexão (`UPDATE mdl_auth_integracao_connection SET remoterotated = 0 WHERE partnerid = <id da parceira em B>`), apague a configuração `rotationretry_<id>` do plugin, se existir, e rode:
  ```sh
  php admin/cli/scheduled_task.php --execute='\auth_integracao\task\rotate_credentials'
  ```
  Depois, **Testar conexão** e um login continuam funcionando.
- [ ] **Resposta perdida.** Em A, pegue o token de perfil mais recente da integração com B:
  ```sql
  SELECT t.token FROM mdl_external_tokens t
    JOIN mdl_external_services s ON s.id = t.externalserviceid
   WHERE s.shortname = 'auth_integracao_profile'
     AND (t.validuntil = 0 OR t.validuntil > EXTRACT(EPOCH FROM NOW()))
   ORDER BY t.id DESC LIMIT 1;
  ```
  (No MariaDB/MySQL, troque `EXTRACT(EPOCH FROM NOW())` por `UNIX_TIMESTAMP()`. Com mais de uma integração, filtre também por `t.userid`, o usuário técnico `integracao_service_…` de B.) Peça uma rotação direto, como se a resposta nunca tivesse chegado a B:
  ```sh
  curl -s https://A/webservice/rest/server.php -d wstoken=<token> -d wsfunction=auth_integracao_rotate_token -d moodlewsrestformat=json
  ```
  Em seguida, repita a **rotação normal** em B. Ela deve funcionar, porque o token emitido pelo `curl` nunca foi usado. Login e **Testar conexão** continuam funcionando.

## 7. Administração e interface

- [ ] Aba **Limites e validade da credencial**: valores fora da faixa (por exemplo, `-5` ou `30` dias) são recusados com mensagem; valores válidos são salvos.
- [ ] Muitas tentativas seguidas de iniciar login a partir do mesmo IP são bloqueadas conforme o limite configurado.
- [ ] Excluir uma parceira sem usuários vinculados funciona; com usuários vinculados, a exclusão é impedida.
- [ ] As telas de configuração, o login e o consentimento funcionam no celular, sem rolagem horizontal.
- [ ] As telas aparecem em português e em inglês, conforme o idioma do usuário.

## 8. Privacidade e auditoria

- [ ] *Política de privacidade e dados → Exportar dados* de um usuário vinculado inclui os dados do plugin.
- [ ] *Excluir dados* do usuário remove os registros do plugin.
- [ ] Os eventos de revogação e de encerramento de sessão aparecem nos logs, sem dados pessoais.

## 9. Atualização e remoção

- [ ] Se houver instalação da 0.2.x: atualizar uma cópia dela, seguindo o [guia de atualização](UPGRADING.md). Vínculos e sessões continuam funcionando.
- [ ] Remoção: seguir [Removing the plugin](UPGRADING.md#removing-the-plugin) numa cópia e confirmar que as contas continuam acessíveis com o novo método de autenticação.

## 10. Resultado

| Área | OK | Observações |
|---|---|---|
| Instalação e pareamento | | |
| Login e consentimento | | |
| Ciclo de vida | | |
| Rotação da credencial | | |
| Administração e interface | | |
| Privacidade e auditoria | | |
| Atualização e remoção | | |

Parecer final: ☐ aprovado para produção ☐ aprovado com ressalvas ☐ reprovado
