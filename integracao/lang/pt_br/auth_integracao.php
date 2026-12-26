<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Brazilian Portuguese strings for the Partner platforms authentication plugin.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['accountdismiss'] = 'Dispensar';
$string['accountrelink'] = 'Vincular a nova conta da origem';
$string['accountrelinkconfirm'] = 'Vincular a {$a} a conta da origem que tentou entrar? Ela passa a acessar este cadastro, os cursos e as notas. Antes de confirmar, verifique com a Plataforma de origem se é a mesma pessoa.';
$string['accountrelinked'] = 'Conta vinculada. A pessoa já pode entrar de novo.';
$string['accountreview'] = 'Seu cadastro neste Moodle precisa de revisão antes da entrada. Procure o suporte deste site.';
$string['accountsactive'] = 'Ativa';
$string['accountsblocked'] = 'Bloqueada pela origem';
$string['accountsconfirmed'] = 'Última confirmação da origem';
$string['accountscount'] = 'Contas: {$a}';
$string['accountslocal'] = 'Suspensa neste Moodle';
$string['accountsnone'] = 'Ninguém entrou por esta parceria ainda.';
$string['accountsperson'] = 'Pessoa';
$string['accountsrecheck'] = 'Conferir na próxima entrada';
$string['accountssearch'] = 'Buscar por nome, e-mail ou usuário';
$string['accountsstatus'] = 'Situação';
$string['accountunlink'] = 'Desvincular';
$string['accountunlinkconfirm'] = 'Desvincular {$a} desta parceria? O acesso atual pela parceria termina. O cadastro, os cursos e as notas continuam. Se esta for a última parceria da conta, ela volta ao login manual, e a pessoa pode criar uma senha em "Esqueceu o seu usuário ou senha?".';
$string['accountunlinked'] = 'Conta desvinculada.';
$string['accountunlinkedmanual'] = 'Conta desvinculada. Ela agora usa o login manual: a pessoa precisa criar uma senha. Se ela não deve mais ter acesso, suspenda a conta.';
$string['addpartner'] = 'Adicionar plataforma parceira';
$string['affiliationrequired'] = 'Não foi possível mapear o seu vínculo institucional para este primeiro acesso.';
$string['allowquery'] = 'Este Moodle é origem';
$string['allowquery_help'] = 'Os usuários deste Moodle entram nesta parceira com a conta que têm aqui. Habilita a aba "Como origem".';
$string['authorizationcontinue'] = 'Continuar para o login na plataforma parceira';
$string['authorizationdeclined'] = 'Você recusou o compartilhamento dos seus dados.';
$string['authorizationexpired'] = 'A solicitação de entrada é inválida ou expirou. Inicie novamente neste Moodle.';
$string['authorizationlimit'] = 'Esta integração tem muitas solicitações de entrada pendentes. Tente novamente em instantes.';
$string['authorizationretry'] = 'Aguarde um instante antes de iniciar outra solicitação de entrada.';
$string['authorizeaccount'] = 'Você está conectado como';
$string['authorizeaccountid'] = 'Identificador da sua conta na plataforma de origem';
$string['authorizechanged'] = 'Os dados a compartilhar mudaram. Confira a lista atualizada.';
$string['authorizeconsent'] = 'A plataforma {$a} solicitou os dados autorizados nesta parceria para sua entrada.';
$string['authorizecontinue'] = 'Autorizar e continuar';
$string['authorizedecline'] = 'Recusar e voltar';
$string['authorizeempty'] = 'Não preenchido';
$string['authorizefields'] = 'Dados a compartilhar';
$string['authorizeheading'] = 'Autorizar entrada na plataforma parceira';
$string['authorizeineligible'] = 'Sua conta não está autorizada a entrar pela parceria.';
$string['authorizerequestinvalid'] = 'Solicitação de entrada inválida ou expirada. Inicie novamente no Moodle parceiro.';
$string['authorizestatuschecks'] = 'A plataforma de destino pode consultar a situação desta conta para verificar se a sessão institucional pode continuar ativa.';
$string['authorizeswitch'] = 'Não é você? Usar outra conta';
$string['backtopartners'] = 'Voltar para plataformas parceiras';
$string['baseurl'] = 'URL base do Moodle';
$string['canquery'] = 'Este Moodle é destino';
$string['canquery_help'] = 'Os usuários desta parceira entram neste Moodle com a conta que têm lá. Habilita a aba "Como destino" e as opções abaixo.';
$string['cataloguecount'] = 'Ver os campos publicados pela origem ({$a})';
$string['cataloguefieldname'] = 'Campo';
$string['cataloguefieldoptions'] = 'Opções configuradas';
$string['cataloguefieldtype'] = 'Tipo';
$string['completeprofileheading'] = 'Concluir dados cadastrais';
$string['completeprofileintro'] = 'Suas credenciais na plataforma parceira foram confirmadas. Preencha os dados abaixo para '
    . 'concluir seu acesso neste Moodle.';
$string['connectionauthrequired'] = 'Habilite Plataformas parceiras em Gerenciar autenticação antes de gerar um convite.';
$string['connectioncode'] = 'Código de convite de uso único';
$string['connectioncodeinfo'] = 'Envie este código de convite por canal seguro ao administrador do Moodle de destino. Ele '
    . 'vale por 10 minutos, é de uso único e está vinculado à solicitação recebida.';
$string['connectiondenied'] = 'A conexão institucional está indisponível ou sem autorização.';
$string['connectiondisconnect'] = 'Remover conexão salva com a origem';
$string['connectiondisconnectconfirm'] = 'Remover a conexão com {$a}? Todos os que entraram por esta parceria perdem o acesso agora, no site e no aplicativo. Para usar de novo, será preciso refazer o pareamento.';
$string['connectioneditserviceuser'] = 'Editar perfil da conta técnica';
$string['connectionhttpsrequired'] = 'Configure este Moodle com uma URL base HTTPS antes de parear.';
$string['connectionhttpstatus'] = 'O endpoint REST da origem respondeu com HTTP {$a}. Confira o endereço e a disponibilidade '
    . 'do REST.';
$string['connectioninvalidtoken'] = 'A origem recusou a credencial REST. Gere uma nova solicitação e um novo convite caso '
    . 'tenha expirado, sido usado ou revogado.';
$string['connectionissue'] = 'Gerar código de convite';
$string['connectionlocal'] = 'Este Moodle não concluiu a operação (código {$a}). Consulte o log do servidor.';
$string['connectionlocalprofile'] = 'O perfil da conta técnica deste Moodle está incompleto. Preencha os campos '
    . 'obrigatórios antes de gerar um convite.';
$string['connectionlocalurl'] = 'URL base deste Moodle';
$string['connectionnetwork'] = 'Falha na comunicação HTTPS com a origem (cURL {$a}). Confira DNS, regras de firewall e '
    . 'certificados TLS.';
$string['connectionpair'] = 'Confirmar pareamento';
$string['connectionpaired'] = 'Pareada';
$string['connectionpartnerurl'] = 'URL cadastrada para o parceiro';
$string['connectionrefresh'] = 'Consultar campos da origem';
$string['connectionremote'] = 'A origem não concluiu a solicitação. Confira o endereço, a autorização e a configuração do REST.';
$string['connectionremoteaccess'] = 'A origem recusou o acesso ao serviço. Confira a autorização da parceria e a conta técnica.';
$string['connectionremotepolicy'] = 'A origem bloqueou a conta técnica pela política do site (sitepolicynotagreed).';
$string['connectionremoteprofile'] = 'A origem exige perfil completo da conta técnica (usernotfullysetup).';
$string['connectionrepairequired'] = 'Esta conexão pode consultar o catálogo de campos. Refaça o pareamento para '
    . 'habilitar a entrada institucional.';
$string['connectionrequestcode'] = 'Código de solicitação de pareamento';
$string['connectionrequestgenerate'] = 'Gerar solicitação de pareamento';
$string['connectionrequestinfo'] = 'Copie este código de solicitação e envie ao administrador da plataforma de origem para '
    . 'que ele gere o convite correspondente.';
$string['connectionrestconsent'] = 'Esta ação altera a configuração global deste Moodle. O plugin poderá então provisionar '
    . 'o serviço restrito e a conta técnica da integração.';
$string['connectionrestenable'] = 'Ativar Serviços web e REST neste Moodle';
$string['connectionrestenabled'] = 'Os Serviços web e o REST estão ativos neste Moodle.';
$string['connectionrestlocked'] = 'Os Serviços web ou o REST estão desativados no config.php. Solicite ao administrador do '
    . 'servidor a revisão da configuração global para publicar dados.';
$string['connectionrestrequired'] = 'A plataforma de origem precisa dos Serviços web e do REST para publicar dados.';
$string['connectionrevoke'] = 'Revogar acesso nesta origem';
$string['connectionrevokeconfirm'] = 'Revogar o acesso de {$a}? As pessoas deste Moodle não poderão mais entrar lá com a conta daqui. Para usar de novo, será preciso refazer o pareamento.';
$string['connectionservicesinvalid'] = 'Confira a atualização do plugin em Notificações. Os serviços restritos de pareamento '
    . 'e catálogo precisam estar ativos.';
$string['connectionunpaired'] = 'Aguardando pareamento';
$string['copycode'] = 'Copiar código';
$string['cpfformatboth'] = 'Com ou sem pontuação';
$string['cpfformatdigits'] = 'Somente 11 dígitos';
$string['cpfformatformatted'] = 'Com pontuação (000.000.000-00)';
$string['defaultlocalaffiliation'] = 'Regra de preenchimento do vínculo';
$string['deletepartner'] = 'Excluir plataforma parceira';
$string['deletepartnerconfirm'] = 'Tem certeza de que deseja excluir a plataforma parceira "{$a}" e revogar suas credenciais?';
$string['destinationintro'] = 'Nesta parceria, este Moodle é o destino: os usuários da plataforma parceira entram aqui com a conta que têm lá. Passo a passo:';
$string['destinationstep1'] = 'Gere a solicitação de pareamento e envie o código ao administrador da origem.';
$string['destinationstep2'] = 'Cole o convite recebido da origem e confirme o pareamento.';
$string['destinationstep3'] = 'Consulte os campos publicados pela origem.';
$string['destinationstep4'] = 'Na tabela de mapeamento, escolha o que preenche cada campo deste Moodle e salve.';
$string['duplicateurl'] = 'Já existe uma plataforma parceira com essa URL do Moodle.';
$string['eventaccesswithdrawn'] = 'Acesso institucional encerrado';
$string['eventaccountlinked'] = 'Conta vinculada a uma parceira';
$string['eventaccountrelinked'] = 'Conta vinculada a outra conta da origem';
$string['eventaccountunlinked'] = 'Conta desvinculada de uma parceira';
$string['eventintegrationdeleted'] = 'Plataforma parceira excluída';
$string['eventintegrationmoved'] = 'Endereço da plataforma parceira alterado';
$string['eventintegrationpaired'] = 'Plataformas parceiras pareadas';
$string['eventintegrationrevoked'] = 'Integração institucional revogada';
$string['eventintegrationsaved'] = 'Plataforma parceira salva';
$string['eventloginrefused'] = 'Entrada por parceira recusada';
$string['eventmappingupdated'] = 'Mapeamento de campos da parceira alterado';
$string['eventoriginchanged'] = 'Origem institucional alterada';
$string['eventprofileshared'] = 'Dados do perfil enviados a uma parceira';
$string['eventpublicationupdated'] = 'Campos e coortes publicados alterados';
$string['eventsessionsrevoked'] = 'Sessões institucionais encerradas';
$string['flowdestination'] = 'As pessoas entram em';
$string['flowlocal'] = 'Este Moodle';
$string['flowsource'] = 'As pessoas vêm de';
$string['healthbody'] = 'A verificação das sessões abertas por {$a->name} falhou {$a->fails} vezes seguidas. As pessoas mantêm o acesso até a origem voltar a responder ou até o prazo definido na aba de limites. Verifique a conexão e a credencial desta parceria.';
$string['healthsubject'] = 'A plataforma parceira {$a->name} não está respondendo';
$string['identifiersourcemissing'] = 'Na linha marcada para reconhecer a pessoa, escolha o campo da origem ou "Pedir à pessoa no primeiro acesso".';
$string['identifiertype'] = 'Tipo de identificador pessoal';
$string['identifiertype_br_cpf'] = 'CPF (Brasil)';
$string['identifiertype_help'] = 'Como o identificador pessoal trocado por esta integração é validado. "Qualquer texto" aceita o valor como foi digitado. "CPF (Brasil)" confere os dois dígitos verificadores do CPF. As integrações existentes continuam com a validação de CPF.';
$string['identifiertype_none'] = 'Qualquer texto (sem validação)';
$string['institutionalcataloguefields'] = 'Campos publicados pela origem';
$string['institutionalcatalogueready'] = 'Catálogo da origem atualizado.';
$string['institutionalconsultation'] = 'Consultar catálogo da origem e equivalências';
$string['institutionalnofields'] = 'A origem não publicou campos personalizados. Você pode configurar o preenchimento local '
    . 'abaixo.';
$string['institutionaloff'] = 'Habilite esta direção na aba Dados da parceria para configurá-la aqui.';
$string['institutionaloptions'] = 'Equivalências de vínculo';
$string['institutionaloptionssave'] = 'Salvar equivalências';
$string['institutionalpairingdetails'] = 'Configurar ou renovar o pareamento';
$string['institutionalpairinginvite'] = 'Emitir convite de pareamento';
$string['institutionalpublication'] = 'Disponibilizar campos e coortes elegíveis';
$string['institutionalsaved'] = 'Configuração da parceria salva.';
$string['invalidbaseurl'] = 'Informe a URL base do Moodle em HTTPS, sem credenciais, parâmetros ou fragmento.';
$string['invalidlocalaffiliation'] = 'Selecione uma opção válida de vínculo para continuar.';
$string['invalidlocalcpf'] = 'Informe um CPF válido com 11 dígitos verificados.';
$string['invalidname'] = 'Informe um nome de plataforma de até 255 caracteres.';
$string['invalidtargetaffiliation'] = 'Escolha um campo de perfil local do tipo menu que permita a mesma opção para vários '
    . 'usuários.';
$string['invalidtargetcpf'] = 'Escolha um campo de texto curto com espaço para o formato de CPF da parceria e '
    . 'oculto ou visível apenas para o usuário.';
$string['invitationchallengemismatch'] = 'Este convite não corresponde à última solicitação de pareamento gerada neste '
    . 'Moodle. Gere uma nova solicitação e um novo convite.';
$string['invitationdestinationmismatch'] = 'O convite foi emitido para outra URL de destino. Cadastre na origem a URL base '
    . 'exata deste Moodle.';
$string['invitationinvalid'] = 'O código de convite está incompleto ou inválido. Copie o código inteiro gerado na origem.';
$string['invitationoriginmismatch'] = 'O convite veio de outra URL do Moodle. Use um convite emitido pelo parceiro '
    . 'cadastrado aqui.';
$string['limitsrange'] = 'Informe um número inteiro de 0 a {$a}. Zero desativa o limite.';
$string['limitssaved'] = 'Limites salvos.';
$string['localaccountconfirmationheading'] = 'Confirme sua conta existente';
$string['localaccountconfirmationinfo'] = 'Continue para vincular sua conta existente à instituição. Se a sua conta usa senha local, os próximos acessos serão pela instituição.';
$string['localaccountconfirmationrequired'] = 'Confirme a conta existente antes de vinculá-la à instituição.';
$string['localaffiliationconfig'] = 'Regra local para o vínculo';
$string['localaffiliationfield'] = 'Vínculo nesta plataforma';
$string['localcompletionexpired'] = 'Sua sessão de validação expirou antes da conclusão. Entre novamente.';
$string['localcompletionrequired'] = 'É necessário complementar seus dados cadastrais para concluir o acesso.';
$string['localcpffield'] = 'CPF';
$string['mappingalwayssent'] = 'Sempre enviado pela origem';
$string['mappingchanged'] = 'As definições dos campos mudaram durante a edição. Recarregue a página e revise as seleções.';
$string['mappingcolumndefault'] = 'Valor padrão';
$string['mappingcolumnfallback'] = 'Se a origem não enviar';
$string['mappingcolumnlocal'] = 'Campo neste Moodle';
$string['mappingcolumnsource'] = 'Campo da origem';
$string['mappingequivalencesdone'] = 'Revisar equivalências das opções';
$string['mappingequivalencesof'] = 'Equivalências: {$a}';
$string['mappingequivalencespending'] = 'Definir equivalências das opções (pendente)';
$string['mappingfallbackmissing'] = 'Na linha "{$a}", escolha o que fazer se a origem não enviar.';
$string['mappingidentifiercheckbox'] = 'Reconhecer a pessoa por este campo';
$string['mappingidentifierfallback'] = 'A entrada é recusada se a origem enviar este campo vazio ou inválido. Para pedir à pessoa, escolha "Não enviado pela origem".';
$string['mappingidentifierineligible'] = 'O campo "{$a->field}" não pode reconhecer a pessoa. Nas configurações do campo de perfil, deixe-o oculto ou visível só para o próprio usuário, com tamanho máximo de pelo menos {$a->min} caracteres.';
$string['mappingidentifiermultiple'] = 'Marque só um campo para reconhecer a pessoa.';
$string['mappingidentifierrefuse'] = 'Recusar a entrada';
$string['mappinginvalid'] = 'Selecione os campos correspondentes na origem e no destino e revise as equivalências.';
$string['mappingnotsent'] = 'Não enviado pela origem';
$string['mappingoriginrequired'] = 'Antes de salvar o mapeamento, escolha "Origem institucional neste Moodle" na aba Dados da parceria.';
$string['mappingrequired'] = 'Obrigatório';
$string['mappingreview'] = 'Revise as equivalências: um campo ou opção mapeada mudou ou ainda está sem correspondência.';
$string['mappingrowinvalid'] = 'Revise a linha "{$a}": um campo de lista precisa de uma lista da origem, o valor padrão precisa ser válido e um campo obrigatório precisa de um campo da origem, de um valor padrão ou de coleta neste Moodle.';
$string['mappingsave'] = 'Salvar mapeamento';
$string['mappingtableintro'] = 'Para cada campo deste Moodle, escolha o campo correspondente enviado pela origem. Um campo de texto aceita qualquer campo da origem. Um campo de lista aceita uma lista da origem, ligada opção por opção em "Definir equivalências das opções", ou um valor padrão para todos. Se a origem não enviar, use um valor padrão ou peça que a pessoa preencha neste Moodle no primeiro acesso. Nome, sobrenome e e-mail são sempre enviados pela origem. A pessoa é reconhecida pela conta na origem e, no primeiro acesso, pelo e-mail. Marque "Reconhecer a pessoa por este campo" em um campo como o CPF para também encontrar a conta já existente por ele e impedir contas duplicadas.';
$string['maxpendingrange'] = 'Informe um número inteiro de {$a->min} a {$a->max}.';
$string['maxunconfirmedrange'] = 'Informe um número de horas de 0 a {$a}. Zero mantém o acesso sem prazo.';
$string['messageprovider:integrationhealth'] = 'Alertas de saúde da integração institucional';
$string['messageprovider:profilecompletion'] = 'Atualizações do perfil institucional';
$string['movecurrent'] = 'Endereço atual';
$string['movedone'] = 'Endereço alterado. Refaça o pareamento para liberar a entrada.';
$string['moveintro'] = 'Use quando a plataforma parceira mudou de endereço. As contas vinculadas, os campos publicados e o mapeamento são mantidos.';
$string['movelink'] = 'Mudar o endereço desta plataforma';
$string['movenew'] = 'Novo endereço';
$string['movesamesite'] = 'O novo endereço é o mesmo Moodle, com as mesmas contas de usuário';
$string['movesamesiterequired'] = 'Confirme que é o mesmo Moodle. Se for outro Moodle, cadastre outra plataforma parceira.';
$string['movesubmit'] = 'Mudar endereço';
$string['movewarning'] = 'As sessões atuais terminam e será preciso refazer o pareamento. Na próxima entrada, cada pessoa precisa ter o mesmo e-mail ou identificador da conta vinculada; se não tiver, a entrada fica para a sua revisão.';
$string['nocohortsavailable'] = 'Crie ao menos uma coorte neste Moodle para definir quais usuários estão autorizados nesta '
    . 'parceria.';
$string['nopartners'] = 'Nenhuma plataforma parceira foi cadastrada.';
$string['origincpfmissing'] = 'O perfil da origem não retornou um CPF válido no campo configurado.';
$string['originidentifierinvalid'] = 'A Plataforma de origem enviou o seu identificador pessoal vazio ou inválido. Peça a ela que corrija o seu cadastro.';
$string['origininvalidresponse'] = 'A plataforma de origem retornou uma resposta REST inválida.';
$string['originloginrejected'] = 'A plataforma de origem recusou as credenciais.';
$string['originnotincohort'] = 'Sua conta na plataforma de origem não pertence a um grupo elegível para esta parceria.';
$string['originpassword'] = 'Senha da plataforma parceira';
$string['originprofilechoice'] = 'Origem institucional neste Moodle';
$string['originprofilechoice_help'] = 'Selecione um campo de lista bloqueado para o usuário e a opção a gravar após '
    . 'uma entrada válida por esta parceria. Deixe em branco para pular este campo.';
$string['originprofileincomplete'] = 'A origem não retornou uma conta confirmada e ativa com os campos de perfil exigidos.';
$string['originprofileinvalid'] = 'Escolha uma opção válida de um campo de lista bloqueado e distinto do campo de vínculo.';
$string['originsuspended'] = 'Acesso não autorizado: sua conta não está ativa na sua plataforma de origem. Procure a '
    . 'administração da plataforma de origem.';
$string['originunavailable'] = 'A plataforma de origem está temporariamente indisponível.';
$string['originusername'] = 'E-mail ou usuário da plataforma parceira';
$string['pairingflowhint'] = 'Depois de salvar, use as abas "Como origem" e "Como destino" para parear as plataformas e escolher os campos compartilhados.';
$string['partnerdeleted'] = 'Plataforma parceira excluída.';
$string['partnerdeletehasusers'] = 'Esta plataforma parceira não pode ser excluída porque há contas vinculadas a ela. Para preservar o histórico acadêmico, desligue "Este Moodle é destino" na aba Dados da parceria.';
$string['partnerdisabled'] = 'A consulta a esta plataforma parceira está desativada.';
$string['partnerloginfailed'] = 'Não foi possível entrar. Tente de novo; se repetir, procure o suporte deste site.';
$string['partnerloginhttps'] = 'O login por plataformas parceiras requer HTTPS neste Moodle.';
$string['partnername'] = 'Nome da plataforma';
$string['partnernorole'] = 'Nenhum papel habilitado';
$string['partnernotpaired'] = 'Esta plataforma parceira ainda não concluiu o pareamento REST.';
$string['partnerroles'] = 'Papel deste Moodle e situação';
$string['partnersaved'] = 'Plataforma salva.';
$string['partnerurlhasusers'] = 'Esta parceria tem contas vinculadas. Use esta página para mudar o endereço e mantê-las.';
$string['pkcedestinationinstructions'] = '1) Clique em "Gerar solicitação de pareamento" e envie o código ao administrador '
    . 'da origem. 2) Cole o código de convite retornado pela origem e clique em "Confirmar pareamento". Todas as chamadas '
    . 'HTTPS partem apenas deste Moodle para a origem.';
$string['pkceorigininstructions'] = 'Cole o código de solicitação recebido do administrador do destino para gerar um convite de uso único, válido por 10 minutos.';
$string['pluginname'] = 'Plataformas parceiras';
$string['privacy:metadata:authorize'] = 'Autorizações temporárias de entrada por uma parceria.';
$string['privacy:metadata:authorize:expiresat'] = 'Prazo da autorização de entrada.';
$string['privacy:metadata:authorize:partnerid'] = 'Parceria que solicitou a autorização.';
$string['privacy:metadata:authorize:serviceuserid'] = 'Conta técnica da parceria.';
$string['privacy:metadata:authorize:userid'] = 'Conta que confirmou a autorização de entrada.';
$string['privacy:metadata:connection'] = 'Conta técnica restrita de Web Service provisionada por plataforma parceira.';
$string['privacy:metadata:connection:serviceuserid'] = 'ID do usuário da conta técnica restrita de Web Service REST.';
$string['privacy:metadata:fieldstate'] = 'Procedência e revisão de um campo de perfil preenchido pela integração.';
$string['privacy:metadata:fieldstate:fieldid'] = 'O campo de perfil na plataforma de destino.';
$string['privacy:metadata:fieldstate:method'] = 'Como o valor do campo de perfil foi obtido.';
$string['privacy:metadata:fieldstate:notified'] = 'Indica se o Moodle enviou o aviso sobre o preenchimento do perfil.';
$string['privacy:metadata:fieldstate:pending'] = 'Indica se o usuário deve preencher o campo novamente.';
$string['privacy:metadata:fieldstate:rulehash'] = 'A revisão da regra do campo.';
$string['privacy:metadata:fieldstate:timemodified'] = 'Quando o estado do campo foi alterado.';
$string['privacy:metadata:fieldstate:valueproof'] = 'Prova protegida de que o valor veio do padrão configurado.';
$string['privacy:metadata:identindex'] = 'Um hash irreversível do identificador pessoal de cada usuário, usado apenas para recusar identificadores duplicados.';
$string['privacy:metadata:identindex:fieldid'] = 'O campo de perfil local que guarda o identificador.';
$string['privacy:metadata:identindex:hash'] = 'Um hash SHA-256 do identificador; o identificador em si não é guardado aqui.';
$string['privacy:metadata:identity'] = 'Vínculo entre a conta local no Moodle e a identidade verificada na plataforma parceira.';
$string['privacy:metadata:identity:affiliationautodeclared'] = 'Se o vínculo foi informado pelo próprio usuário.';
$string['privacy:metadata:identity:originkey'] = 'Resumo criptográfico usado para reconhecer a identidade verificada nos '
    . 'próximos acessos.';
$string['privacy:metadata:identity:originsuspended'] = 'Indica se a suspensão local decorreu de inatividade informada pela '
    . 'plataforma de origem.';
$string['privacy:metadata:identity:partnerid'] = 'ID do cadastro da plataforma parceira associada à conta.';
$string['privacy:metadata:identity:recheck'] = 'Indica se a conta deve ser conferida de novo na próxima entrada.';
$string['privacy:metadata:identity:statuschecked'] = 'Data e hora da última tentativa de verificar a situação da conta na origem.';
$string['privacy:metadata:identity:statusconfirmed'] = 'Quando a Plataforma de origem confirmou a conta pela última vez.';
$string['privacy:metadata:identity:statusproof'] = 'Prova protegida para verificar a situação da conta na origem.';
$string['privacy:metadata:identity:userid'] = 'ID do usuário local no Moodle.';
$string['privacy:metadata:lastorigin'] = 'A instituição usada no último login institucional bem-sucedido.';
$string['privacy:metadata:lastorigin:timemodified'] = 'Data e hora do último acesso institucional registrado.';
$string['privacy:metadata:partner'] = 'Dados do perfil entregues à plataforma parceira depois que a pessoa autoriza a entrada.';
$string['privacy:metadata:partner:customfields'] = 'Campos de perfil solicitados e autorizados na parceria.';
$string['privacy:metadata:partner:email'] = 'E-mail usado para cadastrar ou atualizar a conta no parceiro.';
$string['privacy:metadata:partner:firstname'] = 'Nome informado para cadastrar ou atualizar a conta no parceiro.';
$string['privacy:metadata:partner:lastname'] = 'Sobrenome informado para cadastrar ou atualizar a conta no parceiro.';
$string['privacy:metadata:partner:subject'] = 'Identificador estável usado no parceiro para reconhecer uma conta existente.';
$string['privacy:metadata:partner:username'] = 'Nome de usuário da conta.';
$string['privacy:metadata:review'] = 'Entradas recusadas que aguardam um administrador.';
$string['privacy:metadata:review:attempts'] = 'Quantidade de tentativas recusadas.';
$string['privacy:metadata:review:otheruserid'] = 'Outra conta em conflito com a entrada.';
$string['privacy:metadata:review:reason'] = 'Motivo da recusa.';
$string['privacy:metadata:review:timemodified'] = 'Quando ocorreu a última tentativa.';
$string['privacy:metadata:review:userid'] = 'Conta que a entrada usaria.';
$string['privacy:metadata:session'] = 'Referências para encerrar sessões iniciadas pela integração.';
$string['privacy:metadata:session:identityid'] = 'A identidade de origem vinculada à sessão.';
$string['privacy:metadata:session:sessionhash'] = 'Uma referência protegida da sessão.';
$string['privacy:metadata:session:timecreated'] = 'Data e hora de início da sessão associada.';
$string['privacy:metadata:user'] = 'A conta Moodle e os campos personalizados de perfil configurados para CPF e vínculo.';
$string['profilecompletioninvalid'] = 'Informe um valor válido para este campo.';
$string['profilecpfidentifier'] = 'Validar como CPF brasileiro';
$string['profiledefaultvalue'] = 'Valor padrão';
$string['profilefallback'] = 'Quando a origem não fornece um valor utilizável';
$string['profilefallbackdeclare'] = 'Pedir à pessoa no primeiro acesso';
$string['profilefallbackdefault'] = 'Aplicar valor padrão';
$string['profilefallbackignore'] = 'Preservar o valor atual';
$string['profilemapping'] = 'Mapeamento de campos';
$string['profilemappingrequired'] = 'Configure uma regra para o campo obrigatório {$a} antes de ativar esta integração.';
$string['profilemappingsave'] = 'Salvar regra do campo';
$string['profilematchheading'] = 'Opções deste Moodle';
$string['profilematchintro'] = 'Em cada opção deste Moodle, marque os valores da origem que correspondem a ela. Cada valor da origem só pode ser marcado em uma opção.';
$string['profileoptionduplicate'] = 'Cada valor da origem só pode ser marcado em uma opção deste Moodle.';
$string['profilependingbody'] = 'Sua instituição atualizou as regras de perfil. No próximo acesso institucional, o Moodle poderá solicitar o preenchimento de alguns campos.';
$string['profilependingsubject'] = 'Atualização do perfil institucional';
$string['profilesource'] = 'Campo da plataforma de origem';
$string['profiletarget'] = 'Campo da plataforma de destino';
$string['profileunmappedvalues'] = 'Algumas opções da origem ainda não têm correspondência no destino.';
$string['promptuserfirstlogin'] = 'Solicitar ao usuário no primeiro acesso';
$string['publicationcohortrequired'] = 'Selecione ao menos uma coorte elegível para autorizar o acesso de usuários desta origem.';
$string['publicationcohorts'] = 'Coortes elegíveis';
$string['publicationcohorts_help'] = 'Só membros destas coortes podem entrar na plataforma parceira com a conta que têm aqui. Digite para buscar.';
$string['publicationfields'] = 'Campos compartilhados com a parceira (opcional)';
$string['publicationfields_help'] = 'Além de nome, sobrenome e e-mail, que são sempre enviados, a parceira recebe só os campos escolhidos aqui. Digite para buscar.';
$string['publicationinvalid'] = 'Um dos campos ou coortes selecionados deixou de existir.';
$string['publicationnone'] = 'Nada selecionado';
$string['publicationrequired'] = 'Salve ao menos uma coorte elegível antes de gerar um código de convite.';
$string['publicationsave'] = 'Salvar disponibilização';
$string['requestcodeinvalid'] = 'O código de solicitação de pareamento está incompleto ou inválido. Copie o código inteiro '
    . 'gerado no destino.';
$string['requestdestinationmismatch'] = 'Este código de solicitação pertence a outra URL de destino diferente da cadastrada '
    . 'nesta parceria.';
$string['requestmissingorexpired'] = 'Gere primeiro uma solicitação de pareamento neste Moodle (ela vale por 60 minutos).';
$string['requestoriginmismatch'] = 'Este código de solicitação aponta para outra URL de origem diferente da URL base deste '
    . 'Moodle.';
$string['reviewattempts'] = 'Tentativas: {$a->attempts}. Última: {$a->time}';
$string['reviewcount'] = 'Para revisar: {$a}';
$string['reviewdismissed'] = 'Item retirado da lista. Ele volta se a pessoa for recusada de novo.';
$string['reviewgone'] = 'Este item mudou ou não existe mais. Confira a lista atualizada.';
$string['reviewheading'] = 'Entradas recusadas para revisar';
$string['reviewhelp_accountconflict'] = 'Outra conta já usa o mesmo e-mail, usuário ou identificador. Corrija ou exclua a conta duplicada.';
$string['reviewhelp_accountinactive'] = 'A conta está suspensa, não confirmada ou bloqueada por erros de senha. Reative-a se a pessoa deve ter acesso.';
$string['reviewhelp_authmethod'] = 'Administradores do site e contas com outro método de login, como LDAP ou OAuth 2, não podem ser vinculados. Mude o método só se a conta deve usar a parceria.';
$string['reviewhelp_identifierchanged'] = 'A origem enviou um identificador diferente do que está guardado aqui. Se foi a origem que corrigiu, atualize o campo no cadastro da pessoa; se não, peça a correção à origem.';
$string['reviewhelp_movedmismatch'] = 'Depois da mudança de endereço, a conta da origem não tem mais o e-mail ou o identificador deste cadastro. Vincule só se confirmar que é a mesma pessoa.';
$string['reviewhelp_other'] = 'A entrada não correspondeu à conta esperada. Peça à pessoa que comece de novo e confira o cadastro se repetir.';
$string['reviewhelp_otheroriginaccount'] = 'Este cadastro já está vinculado a outra conta da origem. Isso acontece quando a origem exclui e recria a conta da mesma pessoa.';
$string['reviewhelp_severalaccounts'] = 'O e-mail aponta para uma conta e o identificador ou um campo único aponta para outra. Corrija os cadastros para que só uma corresponda.';
$string['reviewintro'] = 'Estas pessoas foram recusadas porque a conta precisa de uma decisão. O item sai da lista quando a pessoa consegue entrar.';
$string['reviewprofile'] = 'Abrir cadastro: {$a}';
$string['reviewreason_accountconflict'] = 'Outra conta usa os mesmos dados';
$string['reviewreason_accountinactive'] = 'A conta não está ativa neste Moodle';
$string['reviewreason_authmethod'] = 'A conta não pode ser vinculada a uma parceria';
$string['reviewreason_identifierchanged'] = 'O identificador mudou';
$string['reviewreason_movedmismatch'] = 'A conta não confere depois da mudança de endereço';
$string['reviewreason_other'] = 'A entrada não correspondeu à conta';
$string['reviewreason_otheroriginaccount'] = 'Uma nova conta da origem tentou usar este cadastro';
$string['reviewreason_severalaccounts'] = 'Mais de uma conta corresponde à pessoa';
$string['selectpartner'] = 'Selecione uma plataforma parceira para continuar.';
$string['servicerolename'] = 'Conta REST institucional';
$string['sessionterminationfailed'] = 'O Moodle não conseguiu encerrar todas as sessões desta integração. Tente novamente.';
$string['settingmaxpending'] = 'Autorizações pendentes por integração';
$string['settingmaxpending_desc'] = 'Vale quando este Moodle é a origem: quantas entradas de uma parceira podem aguardar autorização ao mesmo tempo.';
$string['settingmaxunconfirmed'] = 'Prazo máximo sem confirmação (horas)';
$string['settingmaxunconfirmed_desc'] = 'Vale quando este Moodle é o destino: se a origem parar de responder, o acesso pela parceria termina depois deste tempo sem confirmação. Zero mantém o acesso sem prazo.';
$string['settingstartlimitip'] = 'Inícios de login por endereço';
$string['settingstartlimitip_desc'] = 'Número máximo de inícios de login institucional a partir de um endereço IP em cinco minutos. Zero desativa o limite.';
$string['settingstartlimitpartner'] = 'Inícios de login por integração';
$string['settingstartlimitpartner_desc'] = 'Número máximo de inícios de login institucional para uma integração em um minuto. Zero desativa o limite.';
$string['settingtokenlifetime'] = 'Validade da credencial (dias)';
$string['settingtokenlifetime_desc'] = 'Validade, em dias, da credencial de substituição emitida a cada rotação: de 60 a 3650, ou -1 para credenciais que não expiram.';
$string['sourceaffiliation'] = 'Campo de vínculo na origem';
$string['sourcecpf'] = 'Campo de CPF na origem';
$string['sourcecpfformat'] = 'Formato de CPF aceito da origem';
$string['sourceintro'] = 'Nesta parceria, este Moodle é a origem: os usuários daqui entram na plataforma parceira com a conta que têm aqui. Passo a passo:';
$string['sourcestep1'] = 'Escolha os campos e as coortes elegíveis e salve a publicação.';
$string['sourcestep2'] = 'Cole o código de solicitação enviado pelo administrador do destino e gere o convite.';
$string['sourcestep3'] = 'Envie o convite ao administrador do destino. Ele vale por 10 minutos e só pode ser usado uma vez.';
$string['startratelimited'] = 'Muitas tentativas de entrada. Aguarde alguns minutos e tente novamente.';
$string['statusfailing'] = 'Verificação falhando';
$string['statuspairedquery'] = 'Destino: pareado';
$string['statuspublished'] = 'Origem: pareada';
$string['statusunpairedpublish'] = 'Origem: aguardando pareamento';
$string['statusunpairedquery'] = 'Destino: aguardando pareamento';
$string['stepcurrent'] = 'Próximo passo';
$string['stepdone'] = 'Concluído';
$string['stepsdone'] = 'Configuração concluída.';
$string['tabaccounts'] = 'Contas vinculadas';
$string['tabdestination'] = 'Como destino';
$string['tabgeneral'] = 'Dados da parceria';
$string['tablimits'] = 'Limites e validade da credencial';
$string['tabplatforms'] = 'Plataformas parceiras';
$string['tabsource'] = 'Como origem';
$string['targetcpfformat'] = 'Formato de CPF gravado neste Moodle';
$string['taskcheckactivesessions'] = 'Verificar sessões institucionais ativas';
$string['taskcheckstatusunavailable'] = 'A situação de uma sessão institucional não pôde ser verificada na plataforma de origem.';
$string['taskclearauthorize'] = 'Excluir autorizações de entrada expiradas';
$string['tasknotifyprofilecompletion'] = 'Avisar usuários sobre preenchimento pendente no perfil institucional';
$string['taskrebuildidentifierindex'] = 'Reconstruir o índice de identificadores pessoais';
$string['taskrotatecredentials'] = 'Rotacionar as credenciais mantidas para as Plataformas de origem';
$string['taskrotationfailed'] = 'Não foi possível rotacionar a credencial de uma Plataforma de origem.';
$string['taskrotationunsupported'] = 'Uma Plataforma de origem ainda não oferece rotação de credencial.';
$string['testagain'] = 'Testar novamente';
$string['testdetails'] = 'Detalhes técnicos';
$string['testok'] = 'Conectado. Campos publicados pela origem: {$a}.';
$string['testpartner'] = 'Testar conexão';
$string['testpartnerintro'] = 'Verifica se este Moodle consegue consultar o catálogo da plataforma parceira. A consulta '
    . 'dispensa credenciais de usuário e preserva o catálogo salvo e as contas.';
$string['tokenlifetimerange'] = 'Informe um número de dias de 60 a {$a}, ou -1 para credenciais que não expiram.';
