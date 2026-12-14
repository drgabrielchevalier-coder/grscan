# Plano — IA de resposta no WhatsApp (atendente Ana)

O desenho aprovado está em `docs/superpowers/specs/2026-12-14-ia-whatsapp-design.md`. Cada etapa tem testes e um
commit próprio.

1. **Banco e configuração**
   - Criar a tabela `ia_config`, com chave cifrada, modelo, ligado, nome "Ana", ritmo, horas de pausa, instruções
     e "só fora do horário".
   - Criar a tabela `ia_uso` (log por chamada).
   - Em `wa_conversas`, adicionar `ia_estado` ('ativa'|'atendente'), `ia_motivo`, `ia_pausa_ate`, `ia_trava_em` e
     `ia_seguidas`.
   - Adicionar ao atendimento o status `pre_agendado`, com as transições → agendado|cancelado.
2. **`app/ia.php`, o núcleo**
   - Cliente da OpenAI (Responses API com function calling e `previous_response_id`). A URL pode ser trocada por
     `GRSCAN_OPENAI_URL` nos testes.
   - Decide se responde:
     - ligada, chave presente, conversa ativa e sem pausa;
     - última mensagem de entrada de texto;
     - limite de respostas seguidas;
     - opção de horário.
   - Instruções da Ana: persona, regras e contexto do contato.
   - Ferramentas:
     - `precos`: tabela pública;
     - `horarios_livres`: agenda do site, ou falso nos testes;
     - `meus_atendimentos`: só a clínica vinculada;
     - `pre_agendar`: cria a clínica nova se o número não for cadastrado e liga a conversa a ela;
     - `chamar_atendente`.
   - Envio humanizado:
     - marca como lida;
     - espera de leitura;
     - presença "digitando" e `delay` no `sendText`;
     - divide em até 3 mensagens;
     - mensagens marcadas `gatilho = 'ia'`.
   - Trava por conversa (`ia_trava_em`) contra resposta dupla; o cron retoma.
3. **Ligação com o WhatsApp**
   - O webhook, depois de responder 200 (`fastcgi_finish_request`), chama `ia_atender_conversa`. Antes, espera o
     cliente terminar de digitar (janela de agrupamento).
   - Mensagem enviada por você (painel ou celular) pausa a IA na conversa.
   - O cron chama `ia_rotina()`.
4. **Painel**
   - `admin/ia-config.php` (master), com chave, modelo, ligado, nome, ritmo, pausa, instruções, "testar com uma
     pergunta" e uso.
   - Item no menu Sistema.
   - Conversas: selo "Ana (IA)", estado "IA ativa"/"com atendente" com botão para trocar, e filtro
     "Precisam de você".
5. **Pré-agendamento**
   - Situação "Pré-agendado (IA)" na ficha, com Confirmar (dispara a confirmação automática) e Recusar.
   - Destaque na agenda e aviso no Início.
6. **Testes**
   - OpenAI falsa (`tests/openai-falsa.php`, com roteiro por arquivo).
   - `tests/php/ia.test.php`.
   - Casos novos em `tests/whatsapp.js`.
   - Todas as suítes.
7. **Versão 2.17, CHANGELOG e publicação.** Conferir `/?versao`.
