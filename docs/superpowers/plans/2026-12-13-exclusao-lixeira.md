# Excluir dados com lixeira de 30 dias: plano

> **Execução:** o Claude executa nesta sessão, com testes e um commit por tarefa.

**Desenho:** `docs/superpowers/specs/2026-12-13-exclusao-lixeira-design.md`.

1. **Banco e biblioteca (`app/lixeira.php`):**
   - colunas `excluido_em` e `exclusao_id` nas tabelas `orcamentos`, `atendimentos`, `clinicas`, `dentistas` e `laboratorios`;
   - tabela `exclusoes`;
   - funções:
     - `lixeira_previa` (o que vai junto);
     - `lixeira_excluir` (transação), `lixeira_restaurar`, `lixeira_apagar`, `lixeira_limpar_vencidos`;
     - `lixeira_listar`.

   Testes PHP de cada tipo.
2. **Filtros:** listas, agenda, Visão geral, busca, conversão de orçamento, prévia de clínica e link de download
   passam a ignorar o que está na lixeira.
3. **Telas:**
   - botão Excluir nas fichas, com a pergunta do que vai junto;
   - página "na lixeira" ao abrir um item excluído;
   - `admin/lixeira.php` com Restaurar e Apagar agora;
   - item Lixeira no menu Sistema.
4. **Testes de navegador (`tests/gestao.js`).**
5. **Versão 2.8 e publicação** (autorizada pelo dono).
