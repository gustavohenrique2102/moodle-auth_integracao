# Plataformas parceiras para Moodle (`auth_integracao`)

[![Moodle Plugin CI](https://github.com/gustavohenrique2102/moodle-auth_integracao/actions/workflows/moodle-ci.yml/badge.svg?branch=main)](https://github.com/gustavohenrique2102/moodle-auth_integracao/actions/workflows/moodle-ci.yml)
[![Release](https://img.shields.io/github/v/release/gustavohenrique2102/moodle-auth_integracao?include_prereleases&label=release)](https://github.com/gustavohenrique2102/moodle-auth_integracao/releases)
[![Moodle 5.0–5.3](https://img.shields.io/badge/Moodle-5.0%E2%80%935.3-f98012?logo=moodle&logoColor=white)](#requisitos)
[![PHP 8.2–8.4](https://img.shields.io/badge/PHP-8.2%E2%80%938.4-777bb4?logo=php&logoColor=white)](#requisitos)
[![Bancos testados](https://img.shields.io/badge/testado%20em-PostgreSQL%20%7C%20MariaDB-336791)](.github/workflows/moodle-ci.yml)
[![Cobertura](https://img.shields.io/endpoint?url=https%3A%2F%2Fraw.githubusercontent.com%2Fgustavohenrique2102%2Fmoodle-auth_integracao%2Fbadges%2Fcoverage-badge.json)](.github/workflows/moodle-ci.yml)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/gustavohenrique2102/moodle-auth_integracao/badge)](https://scorecard.dev/viewer/?uri=github.com/gustavohenrique2102/moodle-auth_integracao)
[![Licença GPL v3](https://img.shields.io/badge/licen%C3%A7a-GPL%20v3-blue)](LICENSE)

**Versão 0.3.0 RC** · [English](integracao/README.en.md)

Plugin de autenticação que permite a uma pessoa entrar em um Moodle parceiro **com a conta que ela já tem no Moodle da própria instituição**, sem criar nova senha e sem que a senha saia da instituição de origem.

| | |
|---|---|
| ![Botão de login da plataforma parceira](docs/screenshots/08-partner-login.png) | ![Tela de consentimento](docs/screenshots/09-consent-screen.png) |

## Para que serve

Instituições que oferecem cursos umas às outras costumam ter o mesmo problema: o aluno da instituição A precisa estudar no Moodle da instituição B e acaba com uma segunda conta, uma segunda senha e um cadastro redigitado à mão.

Com o plugin instalado nos dois Moodles:

- a pessoa clica em **Plataformas parceiras** na tela de login do Moodle B, escolhe a instituição A e faz login **no Moodle A**, com as regras e o MFA de lá;
- o Moodle A mostra exatamente quais dados serão compartilhados e pede o consentimento da pessoa, que pode recusar;
- o Moodle B cria a conta (ou vincula a uma conta existente, com confirmação) e preenche o perfil com os dados autorizados;
- se a pessoa for suspensa ou deixar de ser elegível no Moodle A, as sessões abertas no Moodle B são encerradas.

Cada instituição continua dona dos seus dados e da sua configuração. Não há servidor central, serviço pago ou conta externa: só os dois Moodles.

## Conceitos

| Termo | Significado |
|---|---|
| **Plataforma de origem** | O Moodle onde a pessoa já tem conta. Ele autentica, decide quem é elegível e quais campos publica. |
| **Plataforma de destino** | O Moodle onde a pessoa quer entrar. Ele consulta a origem, cria ou vincula a conta e decide como gravar cada campo. |
| **Integração** | O cadastro de uma plataforma parceira. Um mesmo Moodle pode ser origem para uma parceira, destino para outra, ou as duas coisas com a mesma parceira. |
| **Pareamento** | A troca de códigos entre os dois administradores que cria a credencial técnica da Integração. Não exige que a origem consiga acessar o destino pela rede. |

## O que o plugin faz

**Na Plataforma de origem**
- Publica apenas os campos de perfil escolhidos pelo administrador (nome, sobrenome e e-mail são sempre enviados).
- Limita o acesso às **coortes elegíveis**: quem não está nelas não consegue entrar no destino.
- Usa o login nativo do Moodle, inclusive MFA e políticas de senha.
- Cria uma conta técnica com serviço REST restrito às operações do plugin, sem login interativo.

**Na Plataforma de destino**
- Botão **Plataformas parceiras** na tela de login padrão, mostrado só quando há uma Integração pareada e mapeada.
- Tabela de mapeamento: para cada campo deste Moodle, escolha o campo correspondente da origem, um valor padrão ou "pedir à pessoa no primeiro acesso".
- Equivalência de opções para campos de menu (por exemplo, "Servidor" na origem → "Staff" no destino).
- Identificador pessoal opcional (CPF com validação dos dígitos, ou qualquer texto), usado para evitar contas duplicadas.
- Vinculação segura a contas existentes: a pessoa precisa provar que controla a conta local antes do vínculo.
- Verificação periódica da situação na origem e encerramento das sessões de quem foi suspenso ou perdeu a elegibilidade.

**Segurança**
- Fluxo de autorização com PKCE, código de uso único e consentimento explícito.
- Credencial técnica com rotação automática a cada 30 dias.
- Limites de tentativas de início de login por endereço IP e por Integração.
- Comunicação somente por HTTPS com certificado válido e sem seguir redirecionamentos.
- Privacy API do Moodle (exportação e exclusão de dados pessoais) e eventos de auditoria.

## Requisitos

- Moodle 5.0, 5.1, 5.2 ou 5.3 nos dois lados, com o plugin instalado nos dois.
- PHP 8.2 a 8.4, conforme a versão do Moodle.
- HTTPS com certificado válido. A Plataforma de destino precisa alcançar `https://<origem>/webservice/rest/server.php`.
- Cron do Moodle em funcionamento (rotação de credenciais, verificação de sessões e manutenção).

## Instalação

Faça nos dois Moodles.

1. Baixe o ZIP da [página de releases](../../releases) ou gere a partir deste repositório:
   ```sh
   zip -r auth_integracao.zip integracao -x 'integracao/tests/*'
   ```
2. Instale em **Administração do site → Plugins → Instalar plugins**, ou copie a pasta `integracao` para `auth/integracao` e acesse **Administração do site → Notificações**.
3. Habilite em **Administração do site → Plugins → Autenticação → Gerenciar autenticação**.

## Configuração passo a passo

Toda a configuração fica em **Administração do site → Plugins → Autenticação → Plataformas parceiras**.

### 1. Cadastrar a parceira (nos dois Moodles)

Em **Adicionar plataforma parceira**, informe o nome e a URL HTTPS do outro Moodle e marque o papel deste Moodle:

| Opção | Quando marcar |
|---|---|
| **Este Moodle é origem** | As pessoas deste Moodle vão entrar no Moodle parceiro. |
| **Este Moodle é destino** | As pessoas do Moodle parceiro vão entrar neste Moodle. |
| **Tipo de identificador pessoal** (destino) | "CPF (Brasil)" valida os dígitos verificadores; "Qualquer texto" aceita matrícula, documento estrangeiro etc. |
| **Origem institucional neste Moodle** (destino) | Campo de perfil opcional que guarda de qual instituição a pessoa veio no último acesso. |

### 2. Na origem: aba "Como origem"

1. Escolha os **campos compartilhados** e as **coortes elegíveis** e salve a publicação.
2. Aguarde o código de solicitação enviado pelo administrador do destino, cole-o e clique em **Gerar código de convite**.
3. Envie o convite ao administrador do destino. Ele vale **10 minutos** e funciona **uma única vez**.

### 3. No destino: aba "Como destino"

1. Clique em **Gerar solicitação de pareamento** e envie o código ao administrador da origem.
2. Cole o código de convite recebido e clique em **Confirmar pareamento**.
3. Clique em **Consultar campos da origem**.
4. Preencha a **tabela de mapeamento**: para cada campo deste Moodle, escolha o campo da origem e o que fazer quando a origem não enviar valor (manter, valor padrão ou pedir à pessoa). Salve.

Com o mapeamento salvo, o botão **Plataformas parceiras** passa a aparecer na tela de login do destino.

### 4. Testar

- Aba **Testar conexão** (no destino): confere se a credencial lê o catálogo da origem, sem usar dados de usuários.
- Faça um login de teste com uma conta da origem que esteja numa coorte elegível.

### Limites e validade da credencial

Aba dentro de *Plataformas parceiras*:

| Configuração | Padrão | Valores aceitos |
|---|---|---|
| Inícios de login por endereço IP (em 5 minutos) | 10 | 0 a 10000; 0 desativa |
| Inícios de login por Integração (por minuto) | 60 | 0 a 10000; 0 desativa |
| Validade da credencial (dias) | 90 | 60 a 3650, ou -1 para não expirar |

## Dados compartilhados

A origem envia apenas a **interseção** entre o que ela publica e o que o destino mapeia, e somente depois do consentimento da pessoa. Nome, sobrenome e e-mail sempre fazem parte do perfil mínimo. Cada instituição deve registrar a finalidade e a base legal do compartilhamento conforme a sua política de privacidade (LGPD ou equivalente).

## Atualização e remoção

- Atualização a partir da 0.2.x e cuidados de upgrade: [docs/UPGRADING.md](docs/UPGRADING.md).
- **Antes de desinstalar**, troque o método de autenticação das contas criadas pelo plugin, senão elas ficam sem forma de login. Passo a passo em [docs/UPGRADING.md](docs/UPGRADING.md#removing-the-plugin).

## Mais documentação

- [Roteiro de homologação (checklist de testes)](docs/HOMOLOGACAO.md)
- [Arquitetura e fluxo técnico](docs/ARCHITECTURE.md)
- [Política de segurança e relato de vulnerabilidades](docs/SECURITY.md)
- [Histórico de versões](integracao/CHANGELOG.md)
- Capturas de todas as telas em [docs/screenshots](docs/screenshots)

## Suporte

- Dúvidas e defeitos: abra uma [issue](../../issues), sem dados pessoais nem URLs de instalações reais.
- Vulnerabilidades: relate em particular pela aba **Security → Advisories → Report a vulnerability**.

## Licença

GNU GPL v3 ou posterior. Veja [LICENSE](LICENSE).
