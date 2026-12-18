# Plano — nota fiscal (PDF) pelo WhatsApp a partir da cobrança (2.24)

Desenho aprovado: `docs/superpowers/specs/2026-12-18-nota-pdf-whatsapp-design.md`.
Uma versão só (2.24). Testes em SQLite e MySQL antes de publicar.

## Etapa 1 — Dados e funções (`app/base.php`, `app/asaas.php`)
1. `cobrancas`: colunas `nf_arquivo TEXT DEFAULT ''` e `nf_enviada_em TEXT DEFAULT ''` (`db_coluna_garantir`).
2. `nf_pdf_guardar(int $cobrancaId, string $tmp, string $numero)`: confere tamanho (≤ 5 MB) e assinatura `%PDF`;
   grava em `pasta_dados()/notas/AAAA-MM/cob-<id>-<aleatório>.pdf`; apaga o anterior; grava `nf_arquivo` e
   `nf_numero` (se digitado); manda a novidade "Nota fiscal nº X disponível" ao portal. Devolve erro ou null.
3. `nf_pdf_caminho(array $c)`: caminho completo ou null (arquivo sumido = null).
4. `cobranca_destinos_nf(array $c)`: `['dentista' => [número, saudação, nome], 'clinica' => [...]]`, só os que têm
   número; padrão = dentista do caso, senão clínica.
5. `nf_pdf_enviar(int $cobrancaId, string $para, ?int $adminId)`: monta a legenda pelo modelo `nf`
   (`{nf}` = "nº X" quando não há link do Asaas), envia com `wa_enviar_arquivo` (nome `nota-fiscal-<nº>.pdf`),
   grava `nf_enviada_em` e audita. Devolve [enviado, aviso].
6. `cobranca_whatsapp(..., 'nf')`: se houver PDF guardado, usa o envio do PDF.
7. Lixeira: excluir clínica de vez apaga os PDFs das cobranças dela.
8. Testes PHP (`tests/php/asaas.test.php`): só PDF válido; troca apaga o anterior; destino dentista × clínica;
   envio com WhatsApp falso grava a mensagem do tipo documento; novidade no portal.

## Etapa 2 — Painel (`admin/cobrancas.php`)
1. Cartão "Nota fiscal (PDF)" na ficha: `#nf-pdf-form` (enctype multipart) com `#nf-arquivo`, `#nf-numero`,
   rádios `#nf-para-dentista` / `#nf-para-clinica` com o número, botão `#nf-enviar`.
2. Ações POST: `nf_pdf` (guarda e envia), `nf_pdf_reenviar`. Avisos de sucesso/erro.
3. Com PDF guardado: `#nf-baixar` (GET `cobrancas.php?nf_pdf=ID`, só admin) e "Reenviar"; data do último envio.
4. `cob_nf()` mostra "NF nº X (PDF)" quando há arquivo.
5. Teste Playwright (em `tests/asaas.js`): subir PDF → enviar → aviso; baixar devolve `application/pdf`.

## Etapa 3 — Portal (`app/portal.php`, `clinica/`)
1. `portal_nf()`: com PDF guardado, texto "NF nº X" e link `nota.php?id=ID`.
2. `clinica/nota.php`: `portal_exigir('responsavel','secretaria')`, `portal_cobranca(id, clínica)`, 404 senão;
   entrega o PDF (`Content-Disposition: attachment`), audita o download.
3. Teste Playwright (em `tests/portal.js`): Baixar no extrato; clínica B recebe 404; dentista 404.

## Etapa 4 — Versão e publicação
CHANGELOG 2.24, `versao.sh 2.23 2.24`, bateria completa (`tudo.sh`), commit, PR para produção, conferir `/?versao`.
