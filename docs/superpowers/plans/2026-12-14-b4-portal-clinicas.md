# Plano — B4 Portal das clínicas (no MySQL)

Desenho: `docs/superpowers/specs/2026-12-14-b4-portal-clinicas-design.md` (aprovado em 14/12/2026).
Cada etapa vai ao ar sozinha, com versão +0,1. Cada etapa só sobe depois de passar nos testes:

- suíte PHP (`tests/php/executar.php`) no **SQLite e no MySQL**;
- Playwright do que mudou, no computador e no celular (390 px);
- regressão do site.

Cada etapa tem um commit.

## Etapa 0 — MySQL (2.17)
1. `db()` usa `banco.php`:
   - com a conexão do MySQL gravada e ativa, usa o MySQL; senão, o SQLite;
   - `db_migrar()` fica portátil (`db_ddl`, `db_colunas`, `db_coluna_garantir`);
   - as sementes não rodam no banco de destino durante a cópia.
2. Rodar a suíte PHP com `GRSCAN_MYSQL` apontando para o MariaDB local e corrigir o que for diferente (ordenação, tipos, `ON CONFLICT`, maiúsculas e minúsculas).
3. Página `admin/banco.php` (master), no menu Sistema → Banco de dados. Passos:
   - mostra o banco em uso e as contagens;
   - formulário (servidor `localhost`, porta, banco, usuário e senha) → **Testar conexão**;
   - **Copiar os dados**, com tabela origem × destino tabela por tabela;
   - **Ligar o MySQL**, só se as contagens baterem;
   - **Voltar ao SQLite**, como reserva.
   - A senha vai para `grscan-dados/banco.php` (fora do Git e do `public_html`, permissão 600), nunca aparece de volta na tela e nunca vai para o registro de auditoria.
4. Testes:
   - `tests/php/banco.test.php`: tradução do SQL, DDL, cópia e contagens;
   - Playwright da página: testar → copiar → ligar → o painel segue funcionando no MySQL → voltar.
5. Versão 2.17, CHANGELOG e publicação. **Depois de publicar, você digita a conexão na página e liga.**

## Etapa 1 — Entrada e equipe (2.18)
1. Tabelas `portal_usuarios`, `portal_convites`, `portal_codigos`, `portal_novidades`, `portal_emails`, em `db_migrar`.
2. `app/portal.php`:
   - sessão `grscan_clinica` (cookie só em `/clinica/`);
   - `portal_exigir(papel...)`, `portal_clinica_id()`, `portal_dentista_id()`;
   - convite: token de 7 dias, guardado só o hash;
   - código de 6 dígitos (10 min, 5 tentativas) por WhatsApp/e-mail;
   - senha com `password_hash`;
   - recuperar senha;
   - auditoria com "portal: nome".
3. Layout:
   - `layout_sidebar()` compartilhado (o painel passa a usá-lo, sem mudança visual);
   - `clinica/portal.css` (o visual premium das prévias, com o login escuro);
   - `clinica/portal.js` (menu, abas do login e máscaras).
4. Páginas:
   - `clinica/entrar.php`, `convite.php`, `recuperar.php`, `sair.php`;
   - `index.php` (início vazio por enquanto);
   - `equipe.php` (convidar, papel, remover, reenviar).
5. Painel:
   - `admin/acessos.php` (Operação → Acessos do portal);
   - seção "Acesso ao portal" na ficha da clínica;
   - cartão "Clínicas parceiras" do `/entrar` ligado ao portal.
6. Testes:
   - convite → senha → entrar;
   - código;
   - papel errado barrado;
   - clínica A não vê nada da B (404);
   - celular sem rolagem lateral.

## Etapa 2 — Casos e arquivos (2.19)
1. Início completo: cartões, casos recentes e novidades.
2. `casos.php` (busca e filtros) e `caso.php`:
   - linha do tempo;
   - itens;
   - arquivos;
   - reenviar ao laboratório;
   - "falar sobre este caso".
3. `baixar.php`: confere a clínica e o papel, registra o download em `downloads` e reaproveita os arquivos de `app/arquivos.php`.
4. Novidades gravadas nos pontos do `wa_auto` (agendado, escaneado, arquivos) e no webhook do Asaas. Sininho no topo.
5. Testes: o papel Dentista só vê os próprios casos; download de outra clínica dá 404.

## Etapa 3 — Financeiro (2.20)
1. `financeiro.php`:
   - em aberto (Pagar = link do Asaas, Copiar Pix);
   - pagas (Baixar NF);
   - extrato do mês e CSV;
   - faixa "dados para a nota fiscal".
2. O papel Dentista não acessa (404). Testes com o Asaas falso.

## Etapa 4 — Pedir escaneamento (2.21)
1. `pedir.php`, em 3 passos:
   - horários livres (`ag_horarios_livres`), ou dia e período sem o Google;
   - dentista, iniciais, implantes e laboratório;
   - resumo com o valor estimado.
   - Cria o atendimento `pre_agendado`.
2. Painel:
   - Confirmar (→ agendado + WhatsApp) / Recusar na ficha;
   - alerta no Início;
   - borda tracejada na agenda.
3. Novidade "agendamento confirmado". Testes do fluxo completo.

## Etapa 5 — Cadastro e avisos (2.22)
1. `clinica.php`:
   - dados da clínica (mesma validação e CEP/CNPJ do painel);
   - dentistas;
   - laboratórios.
2. `avisos.php`: preferência de e-mail (nenhum / a cada novidade / resumo diário).
3. Fila `portal_emails` enviada pelo cron; resumo diário às 18h.
4. Link do portal no fim das mensagens automáticas do WhatsApp (pode ser desligado por modelo).
5. Testes e publicação.

## Depois
Etapa de segurança dedicada (2FA opcional, limites, revisão de sessão, testes de invasão entre clínicas) e retomada da IA do WhatsApp (Ana).
