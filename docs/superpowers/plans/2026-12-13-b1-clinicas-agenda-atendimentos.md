# Gestão — Etapa B1: clínicas, agenda e atendimentos · plano de implementação

> **Execução:** o próprio Claude executa nesta sessão (regra do `CLAUDE.md`), com um commit por tarefa e testes em cada uma. Os passos estão marcados com `- [ ]`.

**Objetivo:** dar ao painel `/admin/` o cadastro de clínicas, dentistas e laboratórios e a agenda de atendimentos, com status e componentes por implante (scan body e TiBase). Também deve ser possível transformar um orçamento recebido em atendimento. A B1 é a base das etapas seguintes:
- B2: WhatsApp;
- B3: Asaas;
- B4: portal das clínicas;
- B5: estoque e financeiro.

**Desenho aprovado:** `docs/superpowers/specs/2026-12-13-gestao-portal-asaas-whatsapp-design.md`

**Arquitetura:**
- Usa o mesmo padrão do painel atual: PHP 8 com PDO SQLite, código em `app/` e páginas em `admin/`.
- Sem JS inline (o CSP continua como está), com CSRF em todo POST.
- As tabelas novas entram em `db_migrar()` com `CREATE TABLE IF NOT EXISTS`, o que é seguro para o banco já em produção.

## Restrições globais

- **Dinheiro:** em centavos, como inteiro.
- **Datas:** `Y-m-d H:i:s`, fuso America/Sao_Paulo.
- **LGPD:**
  - O atendimento guarda só as **iniciais ou o primeiro nome** do paciente (campo `paciente_ref`, até 30 caracteres). Não há campo para nome completo, CPF ou telefone do paciente.
  - A clínica tem o campo `whatsapp_consentimento` (data e hora do aceite). A B2 só envia mensagem quando esse campo está preenchido.
- **Funcionalidades atuais intactas:** o orçamento público, o painel atual, `tests/regressao.js`, `tests/admin.js` e os testes PHP (hoje 100/100) continuam passando.
- **Auditoria:** criar, editar, mudar status e converter um orçamento geram `auditar()`.
- **Fora da B1:** WhatsApp, cobrança, upload de arquivos, portal e estoque. Os status `arquivos_enviados`, `faturado` e `pago` já existem, mas nesta etapa só mudam à mão.

## Tabelas novas (Tarefa 1)

| Tabela | Campos principais |
|---|---|
| `clinicas` | id, nome, tipo (`clinica`/`dentista`/`laboratorio`), documento (CNPJ ou CPF, só dígitos), razao_social, email, telefone, endereco, cidade, regiao (as mesmas do orçamento), parceira (0/1), dia_vencimento (padrão 10), nf_tomador (`cnpj`/`cpf`), whatsapp_consentimento, obs, ativo, criado_em, atualizado_em |
| `dentistas` | id, clinica_id → clinicas, nome, cro, telefone, email, ativo |
| `laboratorios` | id, nome, telefone, email, obs, ativo. É o laboratório que recebe os arquivos; pode ser diferente da clínica. |
| `atendimentos` | id, numero (`ATD-AAAA-00001`, único), clinica_id, dentista_id, laboratorio_id, orcamento_id (pode ser vazio; **único** quando preenchido), paciente_ref, data_hora, endereco, status, valor_centavos, obs, criado_em, atualizado_em |
| `atendimento_itens` | id, atendimento_id, dente, marca_implante, conexao, plataforma, scan_body, tibase, mesma_marca (0/1, calculado), obs |
| `atendimento_eventos` | id, atendimento_id, admin_id, de_status, para_status, nota, criado_em (linha do tempo) |

Índices em `atendimentos(data_hora)`, `atendimentos(clinica_id)` e `atendimentos(status)`.

**Status e transições** (`app/atendimentos.php`):

```
agendado → confirmado → realizado → arquivos_enviados → faturado → pago
    ↘ cancelado (a partir de agendado ou confirmado)    ↘ remarcado volta para agendado com data nova
```

- Uma transição fora do mapa é recusada.
- O status `pago` só é usado pela B3 (Asaas) ou à mão, com uma nota obrigatória.

---

## Tarefa 1 — Esquema do banco

**Arquivos:** `app/base.php`, `tests/php/gestao-esquema.test.php`

- [ ] Acrescentar as 6 tabelas e os índices ao `db_migrar()`.
- [ ] Teste:
  - um banco novo tem as tabelas;
  - rodar `db_migrar()` duas vezes não dá erro;
  - um banco com orçamentos antigos não perde nenhuma linha.
- [ ] `php tests/php/executar.php` passa → commit `gestão B1: tabelas de clínicas e atendimentos`.

## Tarefa 1b — Login master

**Arquivos:** `app/base.php`, `app/auth.php`, `app/painel.php`, `admin/administradores.php`, `admin/instalar.php`, `tests/php/master.test.php`

- [ ] Criar a constante `GRSCAN_MASTER_EMAIL = 'grscan@implantstore.com.br'`. O e-mail não é segredo; a senha nunca entra no repositório.
- [ ] Acrescentar a coluna `admins.master` (0/1) no `db_migrar()`.
  - A migração marca como master o administrador com esse e-mail.
  - Se ele ainda não existir, a instalação (`/admin/instalar.php`) já vem preenchida com esse e-mail e cria a conta como master. O dono define a senha e ativa o autenticador (TOTP) no primeiro acesso.
- [ ] Criar `exigir_master()`, que só o master passa:
  - **Administradores:** criar, desativar e reativar a equipe;
  - **Preços;**
  - **Configurações**, que nas etapas B2 e B3 recebem as chaves do WhatsApp e do Asaas.

  O restante do painel (agenda, atendimentos, clínicas, orçamentos) fica aberto a toda a equipe.
- [ ] O master não pode ser desativado nem perder a marca de master pelo painel.
- [ ] A navegação mostra os itens do master só para ele, e o cabeçalho mostra o selo "master".
- [ ] Testes:
  - a migração marca o e-mail certo;
  - um administrador comum recebe 403 em Administradores e Preços;
  - o master não pode ser desativado.

  O `tests/admin.js` passa a instalar com esse e-mail.
- [ ] Commit `painel: login master grscan@implantstore.com.br`.

## Tarefa 2 — Cadastro de clínicas, dentistas e laboratórios (lógica)

**Arquivos:** `app/clinicas.php`, `tests/php/clinicas.test.php`

- [ ] Criar `clinica_validar(array $d): array` (lista de erros) e `clinica_salvar(array $d, ?int $id, int $adminId): int`:
  - nome obrigatório;
  - CNPJ e CPF conferidos pelos dígitos verificadores;
  - documento único entre as clínicas ativas;
  - e-mail válido;
  - telefone normalizado para `55DDDNNNNNNNNN`;
  - `dia_vencimento` entre 1 e 28;
  - `nf_tomador` coerente com o documento: 14 dígitos dá `cnpj`, 11 dígitos dá `cpf`.
- [ ] Marcar o consentimento do WhatsApp grava data e hora (`whatsapp_consentimento`). Desmarcar apaga o campo. As duas ações ficam na auditoria.
- [ ] Criar `dentista_salvar`, `laboratorio_salvar` e as listas `clinicas_listar(busca, ativo)` e `dentistas_da_clinica(id)`.
- [ ] Testes:
  - CNPJ válido e inválido, e CPF válido e inválido;
  - documento duplicado é recusado;
  - telefone normalizado;
  - dia 31 é recusado;
  - consentimento gravado e apagado;
  - edição muda `atualizado_em`;
  - a auditoria registra.
- [ ] Commit `gestão B1: cadastro de clínicas, dentistas e laboratórios`.

## Tarefa 3 — Atendimentos e componentes (lógica)

**Arquivos:** `app/atendimentos.php`, `tests/php/atendimentos.test.php`

- [ ] `atendimento_criar(array $d, int $adminId): int`:
  - número sequencial por ano;
  - exige clínica ativa e data e hora válidas;
  - `paciente_ref` com até 30 caracteres, recusando algo com cara de nome completo (3 palavras ou mais) ou com dígitos de CPF/telefone.
- [ ] `atendimento_itens_salvar(int $id, array $itens)`:
  - um item por implante;
  - `mesma_marca` = 1 quando a marca do scan body e a do TiBase batem com a marca do implante (comparação sem acento e sem maiúsculas; "Singular" conta como marca própria);
  - quando não batem, o item fica marcado e a tela mostra o aviso "componente de outra marca: confirmar com a clínica".
- [ ] `atendimento_mudar_status(int $id, string $para, int $adminId, string $nota = '')`:
  - segue o mapa de transições;
  - grava em `atendimento_eventos`;
  - `remarcado` pede uma data nova;
  - `pago` à mão exige nota.
- [ ] `atendimento_de_orcamento(int $orcamentoId, array $extra, int $adminId)`:
  - usa a clínica e o dentista do orçamento: acha a clínica pelo e-mail ou pelo telefone, ou cria uma nova com os dados do orçamento, com a tela de conferência mostrada antes de gravar;
  - copia valor, dentes e observações;
  - um orçamento vira **no máximo um** atendimento (a segunda tentativa devolve o existente);
  - o orçamento passa para o status `convertido`.
- [ ] `agenda_listar(de, ate, status?, clinica?)`, ordenada por data e hora.
- [ ] Testes:
  - número sequencial;
  - transições válidas e inválidas;
  - remarcar sem data é recusado;
  - "pago" sem nota é recusado;
  - aviso de marca diferente (Singular em implante Neodent dá 0; Neodent em Neodent dá 1);
  - conversão de orçamento: cria a clínica, não duplica, muda o status do orçamento;
  - `paciente_ref` com nome completo ou CPF é recusado;
  - a agenda filtra por período.
- [ ] Commit `gestão B1: atendimentos, status e componentes por implante`.

## Tarefa 4 — Telas de clínicas no painel

**Arquivos:**
- `admin/clinicas.php` (lista com busca, formulário de criar e editar, dentistas da clínica);
- `admin/laboratorios.php`;
- `app/painel.php`: a navegação ganha **Agenda**, **Atendimentos** e **Clínicas** (Laboratórios fica como link dentro de Clínicas);
- `admin/painel.css`.

- [ ] Os formulários usam POST com `csrf_campo()` e redirecionam depois de salvar.
- [ ] Os erros aparecem com `aviso()` e o que foi digitado continua no formulário.
- [ ] A ficha da clínica mostra:
  - os dados;
  - os dentistas;
  - os últimos atendimentos;
  - a caixa "Autoriza mensagens no WhatsApp", com a data do aceite.
- [ ] Commit `gestão B1: telas de clínicas e laboratórios`.

## Tarefa 5 — Agenda e atendimentos no painel

**Arquivos:** `admin/agenda.php`, `admin/atendimentos.php`, `admin/painel.css`, `admin/painel.js` (só comportamento, sem inline)

- [ ] **Agenda:**
  - visão de **semana**, com setas para a anterior e a próxima e um botão "hoje";
  - cada dia em coluna, com hora, clínica, iniciais do paciente e um selo de status colorido;
  - no celular, vira uma lista por dia.
- [ ] **Atendimentos:** lista com filtros (período, status, clínica) e botão "Novo atendimento".
- [ ] **Ficha do atendimento:**
  - dados;
  - tabela de implantes (dente, marca, conexão, plataforma, scan body, TiBase), com "+ implante" adicionando linhas via `painel.js`;
  - aviso dourado nos itens de outra marca;
  - botões só das transições permitidas a partir do status atual;
  - linha do tempo dos eventos.
- [ ] A página inicial do painel (`admin/index.php`) ganha o cartão "Hoje e amanhã", com os atendimentos desses dois dias.
- [ ] Commit `gestão B1: agenda e ficha de atendimento`.

## Tarefa 6 — Orçamento → atendimento

**Arquivos:** `admin/orcamentos.php`, `admin/atendimentos.php`

- [ ] No detalhe do orçamento, o botão **"Converter em atendimento"** abre o formulário já preenchido com:
  - a clínica encontrada (ou "nova clínica será criada", com os dados);
  - o dentista;
  - o valor;
  - os dentes.

  Falta só preencher data e hora e as iniciais do paciente.
- [ ] Um orçamento já convertido mostra o link "Atendimento ATD-…" no lugar do botão. A lista de orçamentos mostra o status `convertido`.
- [ ] Commit `gestão B1: converter orçamento em atendimento`.

## Tarefa 6b — Botão de acesso à área restrita no site

**Arquivos:** `index.html`, `styles.css`, `entrar/index.html` (nova), `.htaccess` se for preciso

- [ ] No cabeçalho do site, um botão discreto **"Entrar"** com ícone de cadeado, ao lado do WhatsApp. No celular ele fica dentro do menu, abaixo dos botões de agendar e orçamento.
- [ ] No rodapé, o link **"Área restrita"**.
- [ ] Os dois levam a `/entrar/`, uma página preta e dourada com dois cartões:
  - **Equipe GR Scan**, que leva a `/admin/entrar.php`;
  - **Clínicas parceiras**, que mostra "Portal das clínicas em breve — fale conosco no WhatsApp" até a B4. Na B4, passa a levar a `/clinica/entrar.php`.
- [ ] `/entrar/` fica com `noindex` e fora do `sitemap.xml`.
- [ ] Teste: em `tests/regressao.js`, o botão aparece em 1280 px e no menu em 390 px, e os links abrem a tela de login.
- [ ] Commit `site: botão Entrar e página de área restrita`.

## Tarefa 7 — Testes de navegador

**Arquivos:** `tests/gestao.js` (novo; sobe o próprio `php -S` com banco temporário, como o `tests/admin.js`)

- [ ] O fluxo testado:
  1. instalar e entrar (TOTP);
  2. criar uma clínica com CNPJ inválido (erro) e depois com CNPJ válido;
  3. adicionar um dentista;
  4. marcar o consentimento;
  5. criar um atendimento com 2 implantes, um deles de outra marca (o aviso aparece);
  6. passar por confirmado e realizado;
  7. tentar uma transição inválida (o botão não aparece);
  8. ver a agenda da semana (o atendimento aparece no dia certo);
  9. enviar um orçamento pelo site, converter em atendimento e não conseguir converter de novo.
- [ ] Também testados:
  - sem login, todas as páginas novas redirecionam para entrar;
  - POST sem CSRF dá 400;
  - nenhum erro de JS ou de CSP no console;
  - capturas em 1280 px e 390 px.
- [ ] Rodar também `tests/admin.js`, `tests/regressao.js` e os testes PHP: tudo verde.
- [ ] Commit `gestão B1: testes de navegador`.

## Tarefa 8 — Versão e pacote de entrega

- [ ] Versão **2.5** em `index.html` (meta, `data-data`, `data-resumo` "Gestão: clínicas, agenda e atendimentos"), em `styles.css`, em `script.js`, nos `?v=` e no `CHANGELOG.md`.
- [ ] O `.zip` leva só os arquivos alterados e novos (`app/`, `admin/`, `index.html`, `styles.css`, `script.js`, `CHANGELOG.md`), com as instruções de substituição no `public_html`. O banco migra sozinho no primeiro acesso, sem apagar nada.
- [ ] Commit `versão 2.5`. **Sem push para o branch de produção sem autorização.** Depois de publicar, conferir em `/?versao`.

---

## Verificação final

- `GRSCAN_DADOS=$(mktemp -d) php tests/php/executar.php` → tudo passa.
- `node tests/gestao.js`, `node tests/admin.js` e `node tests/regressao.js` → tudo passa.
- Revisar o diff: nenhuma chave, nenhum nome completo de paciente, nenhum JS inline.
