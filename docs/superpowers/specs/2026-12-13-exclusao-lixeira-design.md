# Excluir dados com lixeira de 30 dias: desenho

Pedido: "quero a opção de poder excluir os dados, orçamentos, clínicas, labs...".

Decisões do dono:
- **Lixeira de 30 dias:** o que é excluído pode ser restaurado nesse prazo e depois é apagado de vez.
- **Quem pode excluir:** todos os administradores. Tudo fica no histórico (auditoria).

## O que pode ser excluído

| Item | Onde fica o botão "Excluir" | O que vai junto para a lixeira |
|------|------------------------------|--------------------------------|
| Orçamento | ficha do orçamento | só ele (o atendimento criado a partir dele continua) |
| Atendimento | ficha do atendimento | os arquivos e os links (os links param de abrir na hora) |
| Clínica | ficha da clínica | os dentistas e os atendimentos dela, com arquivos e links |
| Dentista | ficha da clínica, na lista de dentistas | só ele (os atendimentos continuam, mostrando o nome) |
| Laboratório | ficha do laboratório | só ele (os atendimentos continuam, mostrando o nome) |

- **Confirmação:** antes de excluir, uma pergunta diz o que vai junto. Por exemplo: "Excluir a Clínica Sorriso?
  Vão para a lixeira junto: 2 dentistas e 5 atendimentos (3 arquivos)."
- **Desativar continua existindo:** serve para "não atende mais, mas guardo o histórico".

## Lixeira (Sistema → Lixeira)

- **Lista:** mostra cada exclusão com o que foi, o nome ou número, quem excluiu, quando, quantos itens foram junto
  e em quantos dias será apagada de vez.
- **Restaurar:** volta tudo que saiu junto (a clínica volta com os dentistas e atendimentos dela).
  - Um link de download que já estava valendo volta a abrir, se ainda estiver no prazo.
  - Se um laboratório ou dentista excluído ainda aparece num atendimento restaurado, ele continua lá com o nome.
- **Apagar agora:** apaga de vez antes dos 30 dias, com confirmação.
- **Limpeza automática:** depois de 30 dias, o item é apagado de vez do banco, junto com os arquivos do disco. Ela roda
  ao abrir o painel, como a limpeza dos arquivos de 90 dias.

## Como funciona por dentro

- **Marcação:** cada tabela (`orcamentos`, `atendimentos`, `clinicas`, `dentistas`, `laboratorios`) ganha as colunas
  `excluido_em` e `exclusao_id`. Uma tabela nova, `exclusoes`, guarda: id, tipo, item, descrição, quem excluiu, quando
  e quantos itens foram junto.
- **Exclusão:** excluir é uma transação que marca o item e os que vão junto com o mesmo `exclusao_id`.
  Restaurar desmarca todos com esse id.
- **Telas e cálculos:**
  - as listas, a agenda, os números da Visão geral, a busca e a conversão de orçamento ignoram o que está na lixeira;
  - abrir pelo endereço um item excluído mostra "Este item está na lixeira" com o botão Restaurar;
  - um link de download de atendimento excluído mostra "Link indisponível".
- **Apagar de vez:**
  - apaga as linhas e os arquivos do disco;
  - nos registros que continuam, a referência é zerada (por exemplo, o atendimento perde o vínculo com o laboratório
    apagado e guarda o nome dele em texto);
  - o histórico (auditoria) não é apagado.
- **Numeração:** os números (GRS-…, ATD-…) não são reaproveitados.

## Testes

- **PHP:**
  - excluir e restaurar cada tipo;
  - a clínica leva os dentistas e os atendimentos e volta com eles;
  - o link para de abrir e volta a abrir;
  - a limpeza de 30 dias apaga as linhas e os arquivos;
  - a numeração não é repetida.
- **Navegador:**
  - excluir uma clínica pela ficha: ela some da lista e da agenda;
  - restaurar pela lixeira;
  - "Apagar agora".
