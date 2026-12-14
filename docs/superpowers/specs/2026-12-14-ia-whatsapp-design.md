# IA de resposta no WhatsApp da GR Scan — desenho

Data: 14/12/2026 · Situação: **aguardando aprovação**

## Decisões já tomadas (com o dono do site)

| Pergunta | Escolha |
|---|---|
| Papel | **Responde sozinha** e passa para você quando não souber ou o assunto for sensível |
| Alcance | **Informa e pré-agenda**: você confirma o pré-agendamento no painel |
| Provedor | **OpenAI** (Responses API), o mesmo do Prótea; chave própria da GR Scan, digitada no painel |
| Para quem | **Todos**: clientes cadastrados e números novos (leads), sem nunca misturar dados de um com outro |
| Caminho | **IA com ferramentas** (function calling): a IA pede só o dado de que precisa |
| Estilo | **Conversa humanizada**, com tempo de resposta natural e uma **atendente fixa: Ana** |

## Como funciona

1. Chega uma mensagem no webhook da Evolution. O registro continua igual, e o webhook responde 200 na hora.
2. Depois de responder, ainda na mesma requisição (`fastcgi_finish_request`), a IA entra se todas as condições
   abaixo valerem:
   - a IA está ligada;
   - a conversa não está "com atendente";
   - a mensagem é de texto (áudio, imagem e documento passam para você).

   A IA espera cerca de 8 s. Se chegar outra mensagem do mesmo contato nesse intervalo, a última responde por todas,
   para não responder picado. O cron de 10 minutos pega o que tiver ficado sem resposta.
3. A IA recebe três coisas:
   - as instruções da GR Scan;
   - as últimas ~20 mensagens da conversa;
   - quem é o contato: a clínica e o dentista vinculados, ou "número novo".

   Ela pode chamar estas ferramentas:

   | Ferramenta | O que faz |
   |---|---|
   | `precos` | Tabela vigente: procedimentos, regiões e deslocamento, com os valores do site |
   | `horarios_livres(endereco?, cidade?)` | Próximos horários livres da agenda, usando o mesmo cálculo do site. Para cliente, usa o endereço da clínica |
   | `meus_atendimentos` | Só para contato vinculado. Lista os atendimentos da clínica dele: data, situação, se os arquivos estão prontos |
   | `pre_agendar(data_hora, clinica, dentista, paciente_iniciais, implantes, endereco)` | Cria o pré-agendamento |
   | `chamar_atendente(motivo)` | Marca a conversa como "com atendente", avisa no painel e pausa a IA nessa conversa |

4. A resposta sai pelo `wa_enviar_texto`, marcada como "IA". Valem o histórico e a proteção contra repetição.

## Regras de segurança e de tom

- Nunca passa dados de um cliente para outro número. `meus_atendimentos` só lê a clínica vinculada à conversa.
- Paciente só por iniciais (LGPD). A IA não pede nome completo de paciente.
- Não inventa preço, prazo nem desconto. Só usa o que as ferramentas devolvem.
- Não fala de valores devidos, cobranças ou notas: isso passa para você.
- Passa para você nestes casos:
  - reclamação, urgência ou pedido de desconto;
  - assunto clínico;
  - pedido de falar com uma pessoa;
  - quando não sabe a resposta;
  - mídia (áudio, imagem, documento);
  - limite de 6 respostas seguidas da IA sem progresso na mesma conversa.
- **Você assume quando responde.** Se você responder pelo painel ou pelo celular, a IA fica pausada naquela conversa
  por 12 horas (o tempo é ajustável). Na conversa há o botão "Devolver para a IA".
- Tom: veja "Atendente Ana e conversa humanizada" abaixo.

## Atendente Ana e conversa humanizada

- **Sempre a mesma atendente.** Ela se apresenta como "Ana, da GR Scan" no primeiro contato e mantém o mesmo jeito
  em todas as conversas. O nome fica no painel e pode ser trocado.
- **Escreve como gente:**
  - frases curtas e cordiais, sem listas longas nem formatação de robô;
  - chama a pessoa pelo nome ou por "Dr./Dra." quando souber;
  - usa emoji raramente;
  - não repete a saudação a cada mensagem;
  - responde no ritmo da conversa;
  - uma resposta longa sai em 2 ou 3 mensagens curtas, uma depois da outra.
- **Tempo de resposta natural:**
  - **Leitura:** a mensagem do cliente aparece como lida depois de 4 a 15 s, sorteados. Fora do horário comercial,
    um pouco mais.
  - **Digitando:** o WhatsApp do cliente mostra "digitando…" (presença `composing` da Evolution) por um tempo
    proporcional ao tamanho da resposta, de cerca de 3 a 25 s por mensagem, com variação.
  - **Juntar mensagens:** se o cliente mandar várias mensagens seguidas, ela espera ele terminar e responde tudo
    junto.
  - Os tempos ficam no painel, nos modos "rápido", "natural" (padrão) e "calmo".
- **Honestidade:** se a pessoa perguntar diretamente se está falando com um robô ou uma IA, a Ana diz que é a
  assistente virtual da GR Scan e oferece passar para a equipe. Ela não nega. Isso protege a marca e evita problema
  com o Código de Defesa do Consumidor.
- **Técnico:** a espera acontece depois que o webhook já respondeu (`fastcgi_finish_request`), com
  `set_time_limit(180)`. Se a hospedagem cortar o processo, o cron de 10 minutos retoma a conversa sem responder em
  dobro (trava por conversa).

## Pré-agendamento

- É uma nova situação de atendimento, **"Pré-agendado (IA)"**. Ela aparece:
  - na agenda, em destaque tracejado;
  - no Início, no cartão "Hoje e amanhã" e num aviso "N pré-agendamentos para confirmar";
  - na conversa.
- Na ficha há dois botões:
  - **Confirmar**: passa para "Agendado" e dispara a confirmação automática que já existe;
  - **Recusar**: cancela, com um motivo opcional que a IA não envia sozinha.
- Para número novo, o pré-agendamento cria a clínica como "nova (a revisar)" com o nome e a cidade informados. Nada
  sai para o Google Agenda antes da sua confirmação.

## Painel: Sistema → IA do WhatsApp (só master)

- **Chave e modelo:**
  - chave da OpenAI cifrada, como as do Asaas e da Evolution, conferida antes de salvar;
  - modelo com padrão definido na configuração;
  - botão "Testar com uma pergunta".
- **Funcionamento:**
  - liga e desliga a IA;
  - nome da atendente (padrão "Ana");
  - ritmo das respostas: rápido, natural ou calmo;
  - "Responder só fora do horário comercial", opcional, desligado por padrão;
  - horas de pausa depois que você responde.
- **Instruções extras:** um texto livre para o que só você sabe (ex.: "aos sábados só atendemos Barra e Recreio").
  Ele entra nas instruções da IA.
- **Uso:** respostas e gasto estimado por dia, e as últimas falhas.

## Na tela de conversas

- Selo "Ana (IA)" nas mensagens enviadas pela IA. Esse selo só aparece para você; o cliente vê uma conversa normal.
- Selo "com atendente" ou "IA ativa" no topo de cada conversa, com o botão para trocar.
- Filtro "Precisam de você" para as conversas que a IA passou.

## Testes

- Uma OpenAI falsa em `tests/openai-falsa.php` devolve chamadas de ferramenta e textos por roteiro.
- **PHP:**
  - escolhe responder ou não (pausa, mídia, conversa com atendente, limite);
  - cada ferramenta;
  - isolamento entre clientes;
  - criação e confirmação do pré-agendamento;
  - cifra da chave.
- **Navegador:**
  - a configuração;
  - os selos na conversa;
  - devolver para a IA;
  - confirmar o pré-agendamento na ficha;
  - o aviso no Início.

## Fora deste desenho

- Responder áudio por transcrição. Pode vir depois: a OpenAI transcreve, mas cada áudio custa mais.
- A IA marcar direto na agenda sem a sua confirmação.
