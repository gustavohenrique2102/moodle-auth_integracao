# Plataformas parceiras para Moodle (`auth_integracao`)

**Status — RC (0.4.0)**

O `auth_integracao` permite entrar na Plataforma de destino com a conta da Plataforma de origem. As duas plataformas são instalações Moodle com o plugin instalado. A Plataforma de origem autentica o usuário e autoriza o compartilhamento de dados. A Plataforma de destino gerencia o cadastro local e o histórico acadêmico. Cada Instituição configura seu lado da Integração.

## Capturas de tela

Veja `docs/screenshots/` no repositório (seletor de login, consentimento, origem e destino).

## Requisitos

- Moodle 5.0 a 5.3.
- PHP 8.2 a 8.4. Use uma versão do PHP compatível com a versão instalada do Moodle.
- Acesso HTTPS da Plataforma de destino ao serviço REST do Moodle da Plataforma de origem.

## Instalação

1. Copie a pasta `integracao` para `auth/integracao` nos dois Moodles. O nome da pasta dentro do Moodle deve ser `integracao`.
2. Conclua a instalação ou atualização em **Administração do site → Notificações**.
3. Habilite o plugin em **Administração do site → Plugins → Autenticação → Gerenciar autenticação**.
4. Configure a Integração nas duas plataformas. Gere a solicitação de pareamento na Plataforma de destino, emita o convite na Plataforma de origem e confirme no destino.

Para criar o ZIP instalável, execute na raiz do repositório.

```sh
zip -r auth_integracao.zip integracao -x 'integracao/tests/*'
```

## Configuração

1. **Plataformas parceiras** (Administração do site → Plugins → Autenticação → Plataformas parceiras): cadastre cada parceiro, a URL HTTPS e a direção (publicar, consultar ou ambas).
2. **Aba "Como origem"** (aparece quando este Moodle publica usuários): publique os campos de perfil e as coortes elegíveis; cole o código de solicitação do destino para emitir um convite de uso único, válido por 10 minutos.
3. **Aba "Como destino"** (aparece quando este Moodle consulta a parceira): solicite o pareamento, cole o convite, confirme, busque os campos da origem e preencha a tabela de mapeamento, uma linha por campo deste Moodle. Um campo de texto aceita qualquer campo da origem; um campo de lista aceita uma lista da origem, com equivalências, ou um valor padrão. Marque "Reconhecer a pessoa por este campo" no CPF para também encontrar contas já existentes por ele.
4. **Limites e validade da credencial** (aba dentro de *Plataformas parceiras*): tentativas de entrada por endereço e por parceiro, autorizações pendentes, tempo máximo de acesso sem confirmação da origem e validade do token.
5. **Contas vinculadas** (aba do parceiro, no destino): pesquise as pessoas que entram pela parceria, desvincule contas e resolva as entradas recusadas. Uma conta desvinculada mantém os cursos e volta ao acesso manual.
6. **Alterar o endereço desta plataforma** (nos dados da parceria): use quando o parceiro mudar de domínio. As contas e o mapeamento são mantidos e as plataformas são pareadas novamente.

Os relatórios de log do Moodle registram pareamentos, alterações de configuração, compartilhamentos autorizados, entradas recusadas e acessos encerrados, sem valores de perfil.

## Suporte e segurança

- Dúvidas e defeitos: rastreador de issues do repositório.
- Vulnerabilidades: relato privado por GitHub Security Advisories (veja a política de segurança).

## Licença

GNU GPL v3 ou posterior. Veja [LICENSE](LICENSE).

## Documentação

- [Guia em inglês](README.en.md)
- [Arquitetura](../docs/ARCHITECTURE.md), [política de segurança](../docs/SECURITY.md) e [atualização](../docs/UPGRADING.md) no repositório do projeto
- [Licença GPL v3](LICENSE)
