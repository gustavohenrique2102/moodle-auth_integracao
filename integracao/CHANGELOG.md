# Histórico de alterações

## 0.4.0 RC

- Aplicativo Moodle: quando a origem bloqueia a pessoa ou a parceria é encerrada, o destino também remove o acesso pelo aplicativo. Quem usa somente o aplicativo passa a ser verificado. Tokens criados por administradores não são alterados.
- Limites de entrada: os padrões passam a 300 inícios por endereço em cinco minutos e 600 por integração por minuto, para turmas atrás do mesmo endereço. O total de autorizações pendentes na origem passa de 100 para 1000 e pode ser configurado.
- Contas vinculadas: nova aba com pesquisa, última confirmação, desvinculação e entradas recusadas com o motivo. Uma conta recriada na origem pode ser vinculada novamente.
- Mudança de endereço do parceiro sem perder os vínculos. Na próxima entrada, a pessoa é conferida por e-mail ou identificador.
- Autorização: a tela mostra a conta conectada, os valores que serão enviados e a opção de usar outra conta.
- Verificação de situação: um comprovante recusado não interrompe mais a verificação das outras pessoas.
- Tempo máximo sem confirmação: se a origem parar de responder, o acesso termina após 24 horas sem confirmação. O valor pode ser configurado; zero desativa.
- Auditoria: novos eventos para pareamento, configuração, compartilhamento, entradas recusadas, contas e encerramento de acesso.
- Telas: faixa de origem e destino, situação de cada etapa, botão de copiar códigos, confirmação antes de revogar ou desconectar, resultado de teste em linguagem simples e coluna de contas na lista.

## 0.3.0 RC

- Rotação de credencial recuperável: se a resposta de uma rotação se perde, a Plataforma de destino pede de novo com a credencial anterior, o que só é aceito enquanto a nova nunca foi usada. Logo após guardar a nova credencial, o destino a usa uma vez, fechando essa janela.
- Índice de identificadores: a reconstrução roda numa única transação, e trocar o campo ou o tipo do identificador agenda uma reconstrução para o próximo cron, sem esperar a tarefa noturna.
- Verificação de sessões: cada execução gasta no máximo 60 segundos em consultas remotas, e uma Plataforma de origem que falha deixa as demais identidades dela para a execução seguinte, sem atrasar as outras integrações.
- A aba de limites aceita apenas os valores documentados: inícios de login de 0 a 10000 e validade da credencial de 60 a 3650 dias, ou -1 para não expirar.
- Documentação: como retirar o plugin sem deixar contas sem acesso, e o lote de 50 identidades por execução.
- Corrige o salvamento da publicação quando nenhum campo (ou nenhuma coorte) fica selecionado.
- Revisão visual de todas as telas: a lista de parceiras mostra o papel deste Moodle e a situação em selos, com ações por papel; o formulário da parceira esconde opções de destino quando este Moodle não é destino; o pareamento ganhou selo de situação e uma seção própria na aba de origem; a tabela de mapeamento e a lista viram cartões no celular; o editor de equivalências só aparece para campos de menu; a tela de escolha da parceira no login ficou com o botão principal destacado e o seletor em largura total.
- A configuração da parceria tem uma aba para cada papel deste Moodle: "Como origem" (publicação de campos e coortes e emissão do convite) e "Como destino" (pareamento, catálogo e mapeamento). Cada aba só aparece quando a direção está habilitada e traz o passo a passo daquele papel.
- Mapeamento de campos em uma tabela única na Plataforma de destino: cada campo deste Moodle tem uma linha com o campo correspondente da origem, o que fazer se a origem não enviar (deixar como está, valor padrão ou pedir à pessoa no primeiro acesso) e o valor padrão. Nome, sobrenome e e-mail aparecem como sempre enviados pela origem; o documento de identificação e o vínculo são linhas da mesma tabela e aceitam "coletar neste Moodle". A tela explica por que um campo de texto não pode guardar o documento, e os erros indicam a linha a revisar. As equivalências de opções continuam em um segundo passo.
- Segurança: a rotação de credencial só aceita o token mais novo, enviado no corpo do POST; um token já substituído (em período de graça) não consegue emitir outro. O seletor público de integrações e o formulário de conclusão local escapam os rótulos. Os limites de início de login e a validade da credencial ficam numa aba "Limites e validade da credencial" dentro de Plataformas parceiras.
- A tela de configuração institucional deixa de montar HTML em um único arquivo: as ações vivem em `institutional_actions`, a exibição em `output\renderer` com modelos Mustache (`integration_status`, `consent`), e os formulários de publicação e pareamento usam `moodleform`. A tela de consentimento também usa modelo Mustache. Sem mudança de comportamento.
- Rotação de credencial: a Plataforma de destino substitui a credencial da origem a cada 30 dias pela nova função `auth_integracao_rotate_token`. O novo token vale 90 dias (configuração `tokenlifetime`, mínimo 60) e o anterior continua válido por 3 dias. Origens em versões anteriores continuam com o token permanente. Os comprovantes de situação passam a ser ligados à geração do pareamento, e não ao token; comprovantes emitidos antes da 0.3.0 deixam de valer após a primeira rotação até o próximo login do usuário.
- Refatoração interna sem mudança de comportamento: `connection` foi dividida em `pairing`, `mapping_store` e `credentials`, e o provisionamento de contas em `account_resolver`, `affiliation_resolver` e `account_writer`.
- O identificador pessoal passa a ter tipo por integração: "CPF (Brasil)" ou "Qualquer texto". Integrações existentes continuam validando CPF; novas integrações começam em "Qualquer texto". A comparação de duplicidade usa o validador do tipo.
- Limita o início de login por endereço IP (10 em 5 minutos) e por integração (60 por minuto), via cache. Os limites podem ser alterados pela configuração do plugin (`startlimitip`, `startlimitpartner`; zero desativa).
- Solicitações de autorização ainda não abertas expiram em 2 minutos, liberando vagas do limite de pendentes; a primeira visita à página de autorização estende a validade para 10 minutos.
- A consulta de situação aceita o token apenas no corpo do POST, nunca na URL.
- Avisa os administradores quando a verificação de sessões de uma integração falha cinco vezes seguidas (no máximo uma mensagem por hora).
- Verifica até 50 identidades por execução do cron, em vez de 10.
- Registra eventos de auditoria ao revogar uma integração e ao encerrar sessões institucionais, sem dados pessoais.

## 0.2.6 BETA

- Adiciona mapeamento configurável de campos nativos e personalizados, incluindo integrações sem CPF.
- Exige comprovação da conta local ao associar uma nova identidade a um cadastro existente.
- Exige ativação explícita de REST na plataforma de origem e mostra os dados antes da autorização.
- Aplica limite a autorizações pendentes por integração e expande a cobertura da Privacy API.
- Registra a instituição do último login, preserva a procedência dos campos e solicita atualização quando uma regra passa a exigir autodeclaração.
- Encerra sessões rastreadas ao desconectar a integração no destino ou confirmar suspensão ou inelegibilidade na origem. A verificação depende do cron e da comunicação REST.

A revogação na origem bloqueia novas autorizações e reduz a credencial anterior a uma consulta de situação por até sete dias. O destino confirma a revogação pelo cron e encerra as sessões rastreadas. Sessões abertas antes do upgrade passam a ser rastreadas após um novo login institucional.

## 0.2.5

- Organiza pareamento, catálogo, mapeamento de campos e equivalências em etapas visuais e melhora a disposição em telas estreitas.
- Aplica a cor secundária do tema aos botões de entrada por plataforma parceira.

## 0.2.4

- Permite escolher uma opção de lista para registrar a origem institucional no perfil de destino por parceria.
- Acrescenta teste com o despachante REST nativo para verificar a recusa da listagem de usuários pela credencial da parceria.

## 0.2.3

- Abre a lista de parcerias do plugin pelo link **Configurações** em **Gerenciar autenticação**.

## 0.2.2

- Vincula a conta local ao identificador estável da origem. Confirma o CPF protegido na origem antes de migrar automaticamente um vínculo legado.
- Limita a leitura de respostas REST e espaça novas tentativas de autorização na mesma sessão.
- Exige POST para excluir a parceria e impede o carregamento do login e do consentimento em frames.
- Ajusta os formulários, as tabelas e o consentimento para telas estreitas com componentes do Moodle.

## 0.2.1

- Abre o login nativo do Moodle de origem, incluindo MFA e bloqueio por tentativas. O destino recebe uma autorização de uso único para consultar os campos solicitados e publicados.
- Mantém as credenciais antigas restritas ao catálogo. Um novo pareamento autoriza acesso a perfis individuais.
- Preserva as suspensões locais e recusa novas entradas quando a conta não está autorizada na origem.
- Migra equivalências cadastradas, permite escolher formatos de CPF por parceria e registra o vínculo autodeclarado.
- Verifica o cadastro da conta técnica antes de emitir o convite e mantém a validação de contexto do Moodle.

## 0.2.0

- Substitui o pareamento com callback reverso pelo fluxo unidirecional em 3 passos (PKCE): o Moodle que consulta inicia todas as chamadas HTTPS e recebe a credencial restrita na mesma conexão.
- Remove `pairing_check.php` e retira completamente o cliente e as referências ao serviço Moodle Mobile (`moodle_mobile_app`).
- Adiciona a função REST nativa `auth_integracao_authenticate` na origem, exigindo participação nas coortes elegíveis configuradas pela parceria antes de ler ou retornar CPF, e-mail, nome ou vínculo.
- Protege a conta técnica restrita contra bloqueios de política do site (`policyagreed = 1`) e campos de perfil obrigatórios em chamadas REST não interativas, reaproveitando o papel técnico em reinstalações.
- Unifica na navegação de **Plataformas parceiras** as abas *Geral*, *Pareamento, catálogo e equivalências* e *Testar conexão*, além de exclusão protegida quando não há usuários vinculados.
- Valida os dígitos verificadores do CPF, formata o CPF conforme a capacidade do campo local (`000.000.000-00`), preserva o ID local das contas criadas por versões anteriores e permite coleta local no primeiro acesso quando a origem não coleta CPF ou vínculo.
- Sincroniza suspensões e reativações originadas na plataforma parceira sem sobrescrever suspensões manuais aplicadas por administradores locais.
- Adiciona limpeza completa na desinstalação (`db/uninstall.php`) e amplia a cobertura da Privacy API e dos testes automatizados PHPUnit e Behat.

## 0.1.0-dev.18

- Detalha falhas HTTP, de rede (cURL) e de autorização REST no pareamento e no log do servidor sem expor credenciais.

## 0.1.0-dev.17

- Habilita os Serviços web e o protocolo REST ao instalar ou atualizar o plugin, preservando protocolos existentes e configurações impostas pelo Moodle.
- Cria a conta técnica e autoriza os serviços restritos da parceria ao salvar uma disponibilização com campos e coortes.

## 0.1.0-dev.16

- Separa os erros de código incompleto, origem incorreta e destino incorreto no pareamento.
- Exibe os endereços da parceria e verifica a habilitação do REST e o escopo dos serviços institucionais na origem.

## 0.1.0-dev.15

- Amplia a compatibilidade do plugin para Moodle 5.0 e 5.1 e inclui as duas séries nos testes automatizados.
- Envia parâmetros REST com o separador esperado pelo servidor, inclusive nas versões que usam `&amp;` como padrão do PHP.

## 0.1.0-dev.14

- Configura pareamento institucional, publicação e consulta em direções independentes na aba Parcerias.
- Consulta definições e opções autorizadas do perfil e grava as equivalências locais de CPF e vínculo para a parceria.

## 0.1.0-dev.13

- Usa a API atual de criação e atualização de contas no Moodle 5.3 e mantém a compatibilidade com o Moodle 5.2.

## 0.1.0-dev.12

- Configura equivalências de vínculo institucional por parceria e atualiza o campo de perfil da mesma conta.
- Exige um vínculo mapeado para criar conta quando a parceria configura equivalências.

## 0.1.0-dev.11

- Usa o e-mail como nome de usuário quando compatível com o Moodle e migra a conta no próximo login válido.
- Valida a seleção de plataforma antes de consultar as credenciais.
