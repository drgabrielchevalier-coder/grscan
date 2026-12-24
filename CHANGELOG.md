# Registro de alterações — GR Scan

## 2.29 — 24/12/2026 — Agenda só de segunda a sexta
- O sábado saiu do expediente (`agenda-config.php`): site e atendente virtual do WhatsApp só oferecem horários de segunda a sexta.
- No portal, "Prefiro que a GR Scan sugira" recusa sábado e domingo.

## 2.28 — 24/12/2026 — Visual claro e Ver em 3D
- **Visual claro** (fundo branco, dourado mantido) na página inicial, em `entrar/`, em `convite/`, no portal e na página de arquivos.
  O estilo novo fica em `claro.css` + `claro.js` (página inicial, por cima de `styles.css` e `script.js`) e em `clinica/portal-claro.css` (portal, por cima de `portal.css`).
- **Ver em 3D:** botão no link público dos arquivos e no caso do portal, para STL, PLY, OBJ e ZIP. Usa `app/visualizador.php`, `arquivos/ver.php`, `clinica/ver.php` e a pasta `visualizador/`. Mesma conferência de acesso do download; abrir em 3D não conta como download.
- Letra DM Sans no próprio site (`assets/fontes/`) e símbolo para fundo branco (`assets/simbolo-fundo-branco.png`).
- O painel da equipe (`admin/`) e o banco de dados não mudaram.

## 2.27 — 20/12/2026 — Guias e comprovantes em PDF, com QR Code de rastreio
- **Quatro guias em PDF**, geradas pelo painel:
  - **comprovante de agendamento** e **comprovante de escaneamento**, no cartão **Guias e comprovantes** da ficha do caso;
  - **guia do motoboy** (entrega ou coleta), também no caso: uma folha A4 com 2 vias (GR Scan e cliente), sem paciente e sem valores;
  - **extrato do período**, na ficha da clínica: atendimentos, cobranças e totais (pago, a vencer, vencido e saldo em aberto), com filtro por dentista.
- **Tudo editável antes de gerar:** o formulário já vem com os dados do caso e o que mudar ali vale só para aquela guia.
  A guia guarda uma cópia dos dados, então editar o caso depois não muda uma guia já gerada.
- **Código e QR Code de rastreio** (como no Prótea): cada guia tem um código `GR` + 10 caracteres e um QR que abre
  `grscan.implantstore.com.br/guia/?c=…`. A página mostra só tipo, nº, data, caso, clínica e situação (válida,
  substituída ou cancelada); nunca paciente, valores, telefone, endereço ou itens. Os detalhes pedem login.
- **Rastrear guia** no início do painel e na lista de atendimentos: digite o código ou cole o link lido do QR.
- **Enviar no WhatsApp:** o PDF vai como documento para o dentista do caso ou para a clínica, com o código de rastreio.
  O texto fica em WhatsApp → Mensagens automáticas ("Guia ou comprovante em PDF").
- **Portal da clínica:** os comprovantes aparecem no caso e os extratos enviados no Financeiro. A guia do motoboy não vai para o portal.
- **Cadastros:**
  - laboratórios com CEP (busca o endereço), número, complemento, bairro, cidade, UF e contato;
  - "Descrição do valor" no atendimento;
  - em Sistema → Guias (só master): nome, telefone, site, CNPJ, endereço e textos que saem nas guias, com prévia do PDF.
- **Banco de dados:** tabelas novas `guias` e `guias_config` e colunas novas em `laboratorios` e `atendimentos`. São criadas sozinhas na primeira abertura do painel.

## 2.26 — 19/12/2026 — Correção da CSP do painel
- A CSP básica que a 2.25 pôs no `.htaccess` substituía, no servidor, a CSP rígida que o painel e o portal mandam pelo PHP.
  Agora a CSP do site público vai numa meta tag do `index.html` e o painel/portal voltam a usar só a CSP rígida.
  O bloqueio de embutir o site em outra página continua pelo `X-Frame-Options: DENY`.

## 2.25 — 18/12/2026 — Auditoria de segurança
- **Tentativas de entrada:**
  - erros de senha ou código (painel e portal) ficam no histórico, com o IP e o login mascarado;
  - depois de 10 erros do mesmo IP em 15 minutos, esse IP fica bloqueado por 15 minutos (a conta não é travada);
  - o início do painel avisa quando há 5 ou mais erros nas últimas 24 h;
  - pedidos de nova senha e de código: no máximo 5 por hora por IP.
- **Links de nova senha** (painel e portal) valem 15 minutos (antes 30), continuam de uso único.
- **Diagnóstico da agenda** saiu da página pública `disponibilidade.php?diagnostico=1`, que mostrava a conta de serviço e a contagem de compromissos para qualquer visitante. Agora fica em Sistema → Diagnóstico da agenda, só para o master. A consulta pública de horários tem limite de 30 por IP a cada 10 minutos.
- **Arquivos enviados:** o servidor confere o conteúdo real e não só a extensão. Vale para os escaneamentos e para os anexos do WhatsApp. ZIP, PDF, JPG e PNG precisam ter a assinatura certa. STL, PLY e OBJ não podem ser programa nem script.
- **Cabeçalhos do site:**
  - `X-Frame-Options: DENY`;
  - HSTS com `includeSubDomains`;
  - CSP básica (`frame-ancestors 'none'`, `object-src 'none'`, `form-action 'self'`, `upgrade-insecure-requests`);
  - arquivos e pastas ocultos (`.git`, `.claude`…) bloqueados pelo próprio `.htaccess`.
- **PHP em produção:** `.user.ini` com `display_errors` desligado e `expose_php` off. O sistema também desliga a exibição de erros por conta própria.

## 2.24 — 18/12/2026 — Nota fiscal em PDF enviada pelo WhatsApp a partir da cobrança
- Ficha da cobrança, cartão **Nota fiscal (PDF)**: para a nota emitida fora do painel (Portal Nacional ou tela do
  Asaas), suba o PDF (DANFSe), informe o nº (opcional), escolha **Dentista do caso** ou **Clínica** e clique em
  **Enviar nota no WhatsApp**. O PDF vai como documento, com a mensagem do modelo "Nota fiscal emitida".
- O PDF fica guardado fora do site público: **Baixar**, **Reenviar** e **trocar o PDF** na ficha; a lista mostra
  "NF nº X (PDF)". Só aceita PDF de verdade, até 5 MB.
- Se o WhatsApp estiver desconectado, o PDF fica guardado e o painel avisa para reenviar depois.
- Portal da clínica: no Financeiro, **Baixar** a nota (Responsável e Secretaria; só a própria clínica) e a novidade
  "Nota fiscal nº X disponível".
- "Enviar a nota no WhatsApp" das notas do Asaas passa a mandar o PDF guardado, quando houver.

## 2.23 — 15/12/2026 — Nota fiscal: rotina não repete nota recusada
- A rotina automática (a cada 30 min) **não tenta mais emitir de novo** uma nota recusada pelo Asaas ou pela
  prefeitura: cada tentativa criava outra nota com erro no Asaas. Ela só refaz as notas que nunca saíram (por
  exemplo, barradas por cadastro incompleto da clínica). A nota recusada é reemitida no painel, em "Emitir nota fiscal",
  depois de corrigir a configuração.

## 2.22 — 15/12/2026 — Painel: confirmar o pedido cria o evento no Google Agenda
- Ao **Confirmar pedido** (pré-agendado → agendado), o painel cria no Google Agenda o **escaneamento** (com caso,
  clínica, dentista, iniciais do paciente e link do painel) e o **deslocamento de ida e volta**, como o agendamento do
  site. Assim o horário sai da página de reservas e do portal na hora.
- **Remarcar** o atendimento refaz os eventos na data nova; **cancelar** apaga os eventos.
- O painel avisa o resultado ("criados no Google Agenda" ou, se o Google falhar, para ajustar à mão) e a ficha mostra
  "Google Agenda: na agenda".

## 2.21 — 15/12/2026 — Portal: horários do pedido vêm do Google Agenda
- **Pedir escaneamento:** os horários livres agora são os do **Google Agenda**, com o mesmo cálculo do agendamento do
  site: expediente menos os compromissos, já contando o **deslocamento de Xerém até o endereço da clínica**
  (antes era uma grade fixa que não batia com a agenda). Continuam fora os horários a menos de 90 minutos de um
  escaneamento já no sistema (pedido, agendado ou confirmado).
- Se a agenda do Google não responder, o portal não inventa horários: a clínica escolhe dia e período e a GR Scan
  confirma o horário.
- "Prefiro que a GR Scan sugira": sábado de manhã passa a ser aceito (como no expediente); domingo e sábado à tarde não.

## 2.20 — 15/12/2026 — Portal das clínicas: financeiro e pedido de escaneamento (etapas 3 e 4)
- **Financeiro** no portal (Responsável e Secretaria; o papel Dentista não acessa):
  - **Em aberto:** cada cobrança com **Pagar** (página do Asaas: Pix, boleto ou cartão) e **Pix** (QR Code e
    código copia e cola, com botão Copiar). Vencidas aparecem marcadas.
  - **Extrato do mês** (últimos 4 meses) com forma de pagamento, situação e **nota fiscal para baixar**; exporta em
    **CSV** (abre direto no Excel).
  - Cartões: em aberto, pago no mês e casos no mês (quantos ainda sem cobrança).
  - Faixa "Dados para a nota fiscal" quando falta CEP, endereço ou documento no cadastro da clínica.
- Início: o cartão "Em aberto para pagar" abre o Financeiro.
- Novidades financeiras: nova cobrança, pagamento recebido (inclusive mensalidade) e nota fiscal emitida.
- **Pedir escaneamento** no portal, em 3 passos:
  1. **Quando:** horários livres da agenda nos próximos 8 dias úteis (um horário some se já houver escaneamento a
     menos de 90 minutos), ou "prefiro que a GR Scan sugira" com dia e período (manhã ou tarde).
  2. **O quê:** dentista (o papel Dentista pede sempre para si), paciente só com iniciais (LGPD), procedimento,
     nº de implantes, laboratório e observação.
  3. **Confirmar:** resumo e **valor estimado** pela tabela de preços vigente (escaneamento + deslocamento da região).
  - O pedido vira um atendimento **pré-agendado**; a clínica vê o caso na hora e recebe a novidade.
- Painel: aviso "N pedidos de escaneamento aguardam confirmação" no Início; na ficha, botões **Confirmar pedido**
  (vira Agendado, avisa a clínica no portal e manda a confirmação pelo WhatsApp) e **Recusar pedido**.
- Início do portal: "+ Pedir escaneamento" abre o pedido (antes abria o WhatsApp). Nenhum item do menu fica mais
  "em breve".

## 2.19 — 15/12/2026 — Portal das clínicas: casos, arquivos e novidades (etapa 2)
- **Casos** no portal: lista com busca (nº do caso ou iniciais do paciente), filtros (em andamento, arquivos prontos,
  concluídos, cancelados), filtro por dentista e páginas de 30. O papel Dentista vê só os próprios casos.
- **Ficha do caso:** situação, andamento (linha do tempo), componentes (scan body e TiBase) e os **arquivos para
  baixar**. Cada download fica registrado. "Enviar ao laboratório" abre o WhatsApp com um link de download que vale
  30 dias; "Falar sobre este caso" abre o WhatsApp da GR Scan com o número do caso.
- **Novidades e sininho:** a clínica é avisada quando um caso é agendado, confirmado, remarcado, realizado, quando os
  arquivos ficam prontos e quando sai cobrança, pagamento ou nota fiscal. O sininho mostra quantas são novas; o
  Início mostra as últimas. O papel Dentista não vê as novidades financeiras.
- Início: os cartões "Casos em andamento" e "Arquivos prontos" abrem a lista já filtrada.
- Lixeira: a exclusão definitiva de uma clínica também apaga os acessos e as novidades do portal dela.

## 2.18 — 14/12/2026 — Portal das clínicas: entrada e equipe (etapa 1)
- Novo **portal das clínicas** em `/clinica` (cartão "Clínicas parceiras" da Área restrita agora abre o portal):
  - **Entrar** com e-mail e senha, ou **com um código de 6 números** que chega no WhatsApp (ou no e-mail).
    O código vale 10 minutos e 5 tentativas. "Esqueci a senha" manda um link que vale 30 minutos.
  - **Convite:** a pessoa recebe um link (WhatsApp e e-mail, vale 7 dias), cria a senha e já entra.
  - **Início:** próximo escaneamento, casos em andamento, arquivos prontos, valor em aberto e casos recentes.
  - **Clínica e equipe** (só a pessoa Responsável): convidar, editar, bloquear e remover pessoas. A clínica
    nunca fica sem um Responsável ativo.
  - 3 papéis: **Responsável** (tudo), **Secretaria** (sem a equipe) e **Dentista** (só os próprios casos, sem
    financeiro). Página fora do papel responde "não encontrada". Uma clínica nunca vê os dados de outra.
  - Casos, Pedir escaneamento e Financeiro aparecem como "em breve" (próximas etapas).
- Painel: novo item **Operação → Acessos do portal** (indicadores, lista, convidar, reenviar, bloquear, remover)
  e seção **Acesso ao portal** na ficha da clínica.
- Agenda: o status "Pré-agendado (IA)" passou a se chamar só **Pré-agendado**.

## 2.17 — 14/12/2026 — Banco de dados MySQL (etapa 0 do portal das clínicas)
- Nova página **Sistema → Banco de dados** (só o master), em 3 passos:
  1. **Conexão:** servidor `localhost`, porta, nome do banco, usuário e senha do MySQL da Hostinger. A página testa antes de salvar.
     A senha fica num arquivo fora do site (`grscan-dados/banco.php`, só o dono lê) e nunca volta para a tela.
  2. **Copiar os dados** (ensaio): copia tudo e mostra a conferência tabela por tabela (SQLite × MySQL).
  3. **Ligar o MySQL:** copia de novo na hora, com o banco travado para não perder nada, confere e só então troca.
     Se algo não bater, nada muda.
- **Voltar ao SQLite** fica disponível para emergência, com confirmação. O arquivo antigo continua guardado como cópia de segurança.
- O sistema inteiro (painel, orçamento do site, WhatsApp, Asaas e rotinas) funciona igual nos dois bancos.
  Todos os testes rodam nos dois.
- Agenda: novo status **Pré-agendado**, com borda tracejada, para os pedidos que vão chegar pelo portal e pela atendente virtual.

## 2.16 — 14/12/2026 — Início do painel: recebido no mês e data dos preços
- O cartão "Valor orçado no mês" virou **Recebido no mês**. Ele soma as cobranças pagas no mês (pelo Asaas ou
  registradas por fora) e os atendimentos marcados como "Pago" no mês que não têm cobrança, sem contar duas vezes.
  O cartão abre as cobranças pagas.
- O cartão "versão N" virou **Preços atualizados em** e mostra a data da tabela vigente. Ele abre a tabela de preços.

## 2.15 — 14/12/2026 — Editar dentista
- Na ficha da clínica, cada dentista tem o botão **Editar**: os dados (nome, CRO, WhatsApp, e-mail) vão para o
  formulário, que vira "Salvar alterações" (com "Cancelar"). Com erro, o que foi digitado continua na tela.

## 2.14 — 14/12/2026 — Login sem bloqueio de 15 minutos
- A pedido do dono do site, saiu o bloqueio de 15 minutos depois de erros, no login, no código do autenticador,
  no "Esqueci minha senha" e na instalação. Agora cada erro só demora 1 segundo para responder, o que impede um robô
  de testar milhares de senhas. O código do aplicativo autenticador continua obrigatório.

## 2.13 — 14/12/2026 — CEP com endereço automático, CNPJ da Receita e "Esqueci minha senha"
- **Cadastro da clínica:**
  - escolha **pessoa jurídica (CNPJ)** ou **pessoa física (CPF)**, com máscara e validação de cada um;
  - **CEP** que busca rua, bairro, cidade e UF sozinho (BrasilAPI, com o ViaCEP de reserva);
  - campos separados de número e complemento;
  - o **CNPJ** traz a razão social, o e-mail, o endereço e a situação na Receita Federal.

  As consultas são feitas pelo servidor do site.
- **Nota fiscal:** o cliente no Asaas passa a receber o endereço completo (CEP, rua, número, complemento e bairro),
  que a prefeitura exige. Se faltar algo no cadastro, o painel avisa o que é antes de pedir a nota, e a ficha da clínica
  mostra o que falta.
- **Esqueci minha senha** na tela de entrar:
  - o link chega por e-mail, vale por 30 minutos e só uma vez;
  - para trocar a senha, o painel continua pedindo o código do aplicativo autenticador;
  - o link sempre aponta para o domínio do site;
  - o banco guarda só o hash do código.

## 2.12 — 14/12/2026 — Nota de pagamento recebido por fora, WhatsApp mais simples e clique duplo
- **Nota fiscal de pagamento recebido fora do Asaas** (dinheiro, Pix direto na conta, transferência): em Cobranças,
  "Já recebi por fora · registrar e emitir nota", e na ficha do atendimento o botão "Já recebi por fora · emitir
  nota". Nada é cobrado da clínica: o recebimento fica registrado, o atendimento passa a "Pago" e a nota sai pelo
  Asaas em nome da clínica. Cobranças pagas sem nota ganham o botão "Emitir nota" direto na ficha.
- **WhatsApp do link de arquivos:** um só jeito de enviar. Com o WhatsApp conectado: escolha Dentista ou Clínica e
  "Enviar pelo WhatsApp". Sem o WhatsApp conectado: "Abrir no WhatsApp" (abre a conversa com a mensagem pronta).
- **Proteção contra clique duplo:** depois de clicar, o botão trava por 10 segundos; e o servidor recusa a mesma
  cobrança (mesma clínica, atendimento e valor) ou a mesma mensagem para o mesmo número repetida em menos de 30 s.

## 2.11 — 13/12/2026 — Cobranças e nota fiscal pelo Asaas, Pix no WhatsApp e capa do link de arquivos
- **Sistema → Asaas** (só o master): chave de API do Asaas (conferida antes de salvar, cifrada no servidor, fora do
  Git; produção ou sandbox pelo começo da chave), webhook cadastrado sozinho e dados da nota fiscal (serviço municipal,
  descrição, ISS 6%, emitir sozinha ao confirmar o pagamento). Mesma conta do Prótea: tudo da GR Scan é marcado com
  `grscan-` e a descrição começa com "GR Scan —".
- **Comercial → Cobranças e NF:**
  - resumo (a receber, vencido, recebido no mês), filtros e nova cobrança: Pix, boleto, cartão ou o cliente escolhe;
  - em cada cobrança: QR Code Pix e copia e cola, link de pagamento, boleto, envio pelo WhatsApp, atualizar,
    receber por fora, cancelar, emitir e abrir a nota fiscal;
  - **assinaturas mensais de valor fixo** por clínica (criar, alterar o valor, cancelar). O Asaas gera a mensalidade
    todo mês e ela aparece sozinha nas cobranças.
- **Pix pelo WhatsApp:** a cobrança vai com a imagem do QR Code e o texto (valor, vencimento, link) e, em seguida, o
  código copia e cola numa mensagem separada. As mensalidades das assinaturas e a nota emitida saem sozinhas para
  clínicas com o aceite de WhatsApp; sem o WhatsApp conectado, um botão abre a conversa no seu WhatsApp com tudo pronto.
- **Ficha do atendimento:** cartão "Cobrança" com o botão "Gerar cobrança" (valor do atendimento já preenchido). O
  pagamento confirmado passa o atendimento a "Pago" e emite a nota.
- Webhook do Asaas (`/webhooks/asaas.php`) com token, sem processar duas vezes o mesmo evento e ignorando o que é do
  Prótea; a rotina do cron também confere as cobranças em aberto e tenta de novo as notas que falharam.
- Capa da prévia: o link de download dos arquivos, quando enviado no WhatsApp, agora mostra uma capa da GR Scan (logotipo e
  "Arquivos do seu escaneamento prontos") no lugar do espaço verde vazio. A prévia tem só texto genérico, sem dados
  do paciente nem do atendimento (LGPD).
- Testes de navegador passam a calcular as datas no fuso de São Paulo.

## 2.10 — 13/12/2026 — WhatsApp da GR Scan no painel (Evolution) e laboratórios do myiTero
- **WhatsApp ligado ao painel** pela Evolution API do VPS (o celular continua funcionando normalmente):
  - **Sistema → WhatsApp · conexão** (só o master): URL e chave da Evolution (a chave fica cifrada no servidor,
    fora do Git), QR Code para conectar, mensagem de teste, desconectar;
  - **Integrações → WhatsApp**: painel de conversas com lista, busca, contador de não lidas no menu, mensagens
    novas e confirmação de leitura sem recarregar, envio de texto (Enter envia) e de arquivo até 16 MB, modelos
    prontos, documentos e fotos recebidos para abrir, nova conversa por dentista, clínica ou número;
  - **mensagens automáticas** (só para clínicas com o aceite de WhatsApp): agendamento, lembrete na véspera (18h),
    remarcação (com a data anterior), cancelamento e arquivos disponíveis ao gerar o link. Os textos são editáveis
    e cada uma pode ser desligada;
  - na **ficha do atendimento**, o cartão WhatsApp envia qualquer modelo na hora (para o dentista ou a clínica),
    abre a conversa e mostra o histórico; os arquivos também podem ir direto pela API;
  - se a Evolution falhar, a mensagem fica na fila e a rotina reenvia (até 3 tentativas); rotina pelo cron da
    Hostinger a cada 10 minutos ou, sem cron, quando alguém abre o painel.
- Corrigido: a mensagem pronta dos arquivos voltava sem o link de download depois da troca de modelos.
- Os três laboratórios conectados no myiTero foram cadastrados automaticamente, uma única vez, com telefone, e-mail e
  endereço: Indent Lab de Prótese Dentária, Mr Laboratorio de Protese Dentaria e Dias Smile Digital Ltda.
- O cadastro de laboratório ganhou o campo **Endereço**, que também aparece na lista.

## 2.9 — 13/12/2026 — Mensagem do WhatsApp mais profissional e correção ao editar atendimento
- Mensagem dos arquivos no WhatsApp reescrita em tom formal:
  - saudação ao dentista (Dr(a).) ou à equipe da clínica;
  - atendimento, data, clínica, paciente (iniciais) e componentes por dente;
  - link com a validade, orientação para conferir os arquivos e assinatura "Equipe GR Scan".
- Sem emojis, que alguns WhatsApp (como o do Windows) mostravam como "�".
- Quando a edição não é salva (por exemplo, o nome completo do paciente é recusado pela LGPD), o aviso aparece
  dentro do formulário "Editar atendimento" e não fica mais escondido no topo da página.
- O aviso verde da ação anterior (ex.: "Link cancelado") não aparece mais junto com um erro.
- Testado: um atendimento em "Arquivos enviados" é editado e a mensagem do WhatsApp sai com os dados novos.

## 2.8 — 13/12/2026 — Excluir dados com lixeira
- **Botão Excluir** para orçamentos, atendimentos, clínicas, dentistas e laboratórios, disponível para todos os
  administradores. Antes de excluir, uma pergunta diz o que vai junto: a clínica leva os dentistas e os atendimentos
  dela; o atendimento leva os arquivos, e o link de download para de abrir.
- **Lixeira** (Sistema → Lixeira):
  - o item fica 30 dias e pode ser restaurado com tudo que saiu junto, ou apagado de vez na hora;
  - depois de 30 dias é apagado sozinho, com os arquivos do escaneamento;
  - logo depois de excluir aparece o botão "Desfazer".
- O que está na lixeira não entra nas listas, na agenda nem nos números da Visão geral. Os números (GRS-…, ATD-…)
  não são reaproveitados, e o histórico (auditoria) é mantido.

## 2.7 — 13/12/2026 — Agenda no modelo do Prótea e arquivos do escaneamento
- **Arquivos do escaneamento** na ficha do atendimento:
  - arrastar ou escolher .zip/.stl/.ply/.obj/.pdf/.jpg/.png, até 500 MB cada;
  - envio em partes de 2 MB, com barra de progresso;
  - os arquivos ficam fora do `public_html` e são apagados sozinhos depois de 90 dias.
- **Link de download sem login** (`/arquivos/?t=…`):
  - vale 30 dias, pode ser cancelado e cada download fica registrado;
  - o banco guarda só o hash do código;
  - botões Copiar e WhatsApp da clínica/dentista com a mensagem pronta (iniciais do paciente e scan bodies);
  - gerar o link passa o atendimento de "Realizado" para "Arquivos enviados".
- Agenda do painel refeita como a do Prótea: cabeçalho, resumo do período (atendimentos, confirmados, a confirmar,
  valor previsto), filtros de status e clínica que se aplicam ao escolher, barra com ← Hoje → e visões Dia, Semana e Mês,
  legenda dos status e cartões com horário, clínica, paciente (iniciais), implantes e selo de status.
- Visão Dia com horários de 07:00 a 20:00 e "+ Horário livre" que já abre o novo atendimento com a data e a hora.
- Fonte Inter (a mesma do Prótea) em todo o painel, hospedada no próprio site. Cores mantidas.

## 2.6 — 13/12/2026 — Painel claro
- Painel (`/admin/`) sem o fundo preto: fundo creme e branco, detalhes em dourado (login, barra lateral, cartões,
  tabelas, agenda e status). O site público continua preto e dourado.

## 2.5 — 13/12/2026 — Gestão: clínicas, agenda, atendimentos e área restrita
- Site: botão **Entrar** (cadeado) no cabeçalho, "Área restrita" no rodapé e no menu do celular, e a página
  `/entrar/` com as opções "Equipe GR Scan" (login do painel) e "Clínicas parceiras" (portal em breve).
- Painel com **barra lateral** no estilo do Prótea (preto e dourado): Operação, Comercial, Integrações e Sistema;
  itens das próximas etapas aparecem como "em breve".
- **Login master** `grscan@implantstore.com.br`: só ele acessa Administradores e Tabela de preços e não pode ser
  desativado. Num banco sem esse e-mail, o administrador ativo mais antigo vira master.
- **Clínicas, dentistas e laboratórios**: CNPJ/CPF conferidos, nota fiscal no documento cadastrado, dia de vencimento
  (padrão 10), parceira e autorização de mensagens no WhatsApp com data.
- **Atendimentos e agenda da semana**: número ATD-AAAA-00001, status agendado → confirmado → realizado → arquivos
  enviados → faturado → pago (ou cancelado), linha do tempo, remarcação, e implantes com marca, conexão, scan body e
  TiBase, com aviso quando o componente é de outra marca. Paciente só com iniciais ou primeiro nome (LGPD).
- **Orçamento → atendimento**: o orçamento do site vira atendimento em um clique (acha ou cria a clínica e o dentista),
  uma única vez; o orçamento fica "convertido".
- Início do painel com o cartão "Hoje e amanhã". O banco é atualizado sozinho no primeiro acesso, sem apagar nada.

## 2.4 — 21/11/2026 — WhatsApp, e-mail e CNPJ
- WhatsApp (21) 99211-4630 e e-mail grscan@implantstore.com.br configurados: os botões de contato, o ícone
  flutuante e o rodapé abrem a conversa e o e-mail; "Enviar pelo WhatsApp" do orçamento vai direto para a GR Scan.
- CNPJ 69.304.216/0001-47 no rodapé e nos dados estruturados (JSON-LD).
- Símbolo ® em todas as menções a iTero (título, descrições, textos, prévia do convite); no texto visível, pequeno e elevado.


## 2.3 — 18/11/2026 — Link de convite para o WhatsApp
- Novo endereço `/convite/?r=<região>` para prospecção: prévia própria no WhatsApp (imagem 1200×630 em preto
  e dourado, título e descrição) e, ao tocar, o orçamento abre com a região da clínica já escolhida.
- Orçamentos vindos do convite ficam marcados como "convite" no painel (selo e filtro "Origem").
- Links por região no `README.md`.


## 2.2 — 18/11/2026 — Aviso para página desatualizada
- Quem estava com o site aberto antes da 2.1 e enviava o formulário antigo recebia "Confirme o aceite do
  aviso de privacidade", sem caixa para marcar. Agora recebe: "O orçamento do site foi atualizado.
  Recarregue a página…".
- Texto do cartão "Solicitar orçamento" atualizado para o orçamento com valores na hora.
- As listas de região e de procedimento mostram só os nomes; os valores aparecem no resumo e no total.
- Resumo do orçamento no mesmo formato do e-mail: coluna "Paciente N", item, valor e linha de Total.


## 2.1 — 18/11/2026 — Orçamento automático e painel
Etapa A do sistema de orçamentos e gestão (desenho em `docs/superpowers/specs/2026-11-18-orcamento-e-gestao-design.md`).

### Orçamento automático (site)
- "Solicitar orçamento" passa a montar o orçamento com preços: região, pacientes, procedimento de cada
  um, implantes, transfers digitais e TiBases (sempre opcionais), desconto por volume, deslocamento uma
  vez por visita e total recalculado na hora. Itens sob avaliação mostram subtotal e aviso de confirmação.
- Envio para a GR Scan com número do orçamento (GRS-AAAA-NNNNN) e e-mail com o detalhamento;
  compartilhamento pelo WhatsApp. O odontograma e os dados de contato continuam no formulário.
- O servidor recalcula tudo com a tabela vigente e guarda a cópia da tabela aplicada em cada orçamento.
- Preços vêm de `precos-publicos.php`, que devolve só campos comerciais.

- Oferta "Deslocamento grátis" com prazo real: aberta e encerrada pelo painel (1 a 24 h ou até data/hora);
  no orçamento, faixa dourada com contagem regressiva pela hora do servidor e a taxa riscada com "GRÁTIS".
  O servidor aplica a oferta de verdade e registra no orçamento; ao terminar, tudo volta ao normal sozinho.

### Painel administrativo (`/admin/`)
- Login com senha e código do aplicativo autenticador (obrigatório), bloqueio após tentativas erradas,
  proteção CSRF, sessão com expiração por inatividade e código de uso único.
- Editor de preços com versões e histórico (quem, quando, o que mudou); vale na hora no site.
- Lista e detalhe dos orçamentos recebidos; cadastro de administradores; registro de auditoria.
- Dados em SQLite fora do `public_html` (`grscan-dados/`); `app/`, testes e bancos bloqueados na web.

### Mudanças de comportamento
- O formulário antigo de orçamento (tipos de trabalho em chips, arcadas, prazo, frequência,
  laboratório, formato) foi substituído; laboratório e formato podem ir nas observações.
- A planilha `orcamentos-grscan.csv` deixa de ser gravada: os orçamentos ficam no banco.


## 2.0 — 10/11/2026 — Linha de Precisão
Etapa 3, primeira entrega: estrutura, navegação, hierarquia, tipografia e organização das seções
na direção "Linha de Precisão". Animações 3D avançadas ficam para a próxima etapa.

### Preservado sem mudança de comportamento
- Formulários de agendamento e orçamento: mesmos campos (`name`), mesmos IDs e mesmo envio para os PHP.
- Três modos de agendamento (horários fixos, Google Agenda com deslocamento, página de reservas do Google).
- Odontograma FDI, links diretos `#agendar` e `#orcamento`, bloco `CONFIG` do `script.js`.
- Mapa de cobertura (municípios do `municipios.geojson`) e os dois modelos 3D de escaneamentos reais.
- Todos os arquivos PHP (nenhuma alteração).

### Estrutura e conteúdo
- Cabeçalho com navegação por seções, menu no celular e indicação da seção atual.
- Hero reorganizado: título, proposta de valor e os dois CTAs aparecem na primeira tela do celular.
- Faixa "Fale com a gente agora para:" (não clicável) substituída por um resumo factual do serviço.
- Nova seção "Como funciona" em 4 passos, usando apenas informações já presentes no site.
- "Como atuamos" virou "Fluxo digital na sua clínica, sem comprar equipamento".
- Seção de agendamento com dois acessos lado a lado: agendar e solicitar orçamento.
- Rodapé com navegação. Aviso sobre o uso dos dados nos dois formulários.
- Sem WhatsApp configurado, os botões "Entrar em contato" passam a dizer "Solicitar orçamento"
  e abrem esse formulário (antes abriam o agendamento com ícone de WhatsApp). Com o número em
  `CONFIG.whatsapp`, voltam a abrir o WhatsApp.

### Visual
- Novo sistema de estilos em camadas (`@layer`), tokens de cor, escala tipográfica 1,25 e corpo mínimo de 16 px.
- Títulos sem caixa alta; cantos inspirados no logotipo (superior direito e inferior esquerdo).
- Removidos: brilho infinito nos botões, anéis orbitais, logo gigante ao fundo, linhas de gráfico decorativas,
  quadro com o logo em Aplicações e pulsação do botão de agenda.
- Ilustrações do bento grid passam a animar uma vez ao aparecer.
- Verde-água reservado para a luz de captura do scanner.

### Desempenho
- Leaflet e decodificador Draco servidos pelo próprio site (`assets/vendor/`).
- Mapa e cena Three.js carregam só quando se aproximam da tela.
- Logo do FAQ em WebP redimensionado (88 KB → 18 KB).
- Cache do navegador e versão nos arquivos CSS/JS.

### SEO, acessibilidade e segurança
- `canonical`, Open Graph completo com imagem absoluta, JSON-LD `ProfessionalService` e `FAQPage`.
- `robots.txt` e `sitemap.xml`.
- Link "Pular para o conteúdo", foco visível em todos os controles, rótulos nos grupos de opções,
  alvos de toque de 44 px ou mais.
- `.htaccess`: bloqueio de `.md` (o README estava público), cabeçalhos de segurança e tipos MIME.

### Testes
- `tests/regressao.js`: 50 verificações funcionais e responsivas (Playwright). PHP interceptado, sem e-mail real.
