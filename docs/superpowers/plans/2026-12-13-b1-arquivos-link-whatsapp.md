# Arquivos do escaneamento e link para o WhatsApp · plano

> **Execução:** o Claude executa nesta sessão, com testes e um commit por tarefa.

**Desenho:** seção 7 de `docs/superpowers/specs/2026-12-13-gestao-portal-asaas-whatsapp-design.md`.

1. **Tabelas e biblioteca (`app/arquivos.php`):**
   - tabelas `arquivos`, `links_download` e `downloads` em `db_migrar_gestao`;
   - funções de envio em partes:
     - `upload_iniciar` confere tipo e tamanho;
     - `upload_parte` só aceita a parte na ordem certa;
     - `upload_concluir` confere o tamanho, calcula o sha256 e move o arquivo;
   - `arquivo_excluir`, `arquivos_limpar_vencidos`;
   - `link_gerar` (código aleatório, guarda o hash), `link_validar`, `link_cancelar`, `download_registrar`;
   - `mensagem_whatsapp_arquivos`.

   Testes PHP:
   - tipo e tamanho recusados;
   - parte fora de ordem recusada;
   - arquivo montado igual ao original;
   - link vencido ou cancelado recusado;
   - código errado recusado;
   - o hash é gravado no banco, e o código em texto, não;
   - a limpeza apaga o arquivo vencido;
   - a mensagem tem as iniciais do paciente e os scan bodies.
2. **Painel:**
   - `admin/arquivos.php` com as ações de envio e exclusão, e os links;
   - cartão na ficha do atendimento com a área para arrastar arquivos e a barra de progresso (`painel.js`);
   - lista de arquivos e bloco do link com os botões Copiar e WhatsApp da clínica e do dentista;
   - registro de downloads.
3. **Página pública `/arquivos/`:**
   - `index.php` (lista de arquivos) e `baixar.php` (envia o arquivo aos poucos, com o nome original);
   - `noindex` e `no-referrer`.
4. **Testes de navegador (`tests/gestao.js`):**
   - enviar um arquivo de 5 MB (3 partes);
   - gerar o link (o status vira "arquivos enviados");
   - abrir o link sem login e baixar: o conteúdo é igual ao original;
   - cancelar o link: depois disso ele mostra "link indisponível";
   - abrir sem código ou com código errado.
5. **Versão e publicação:** sobe a versão (sem publicar sem autorização).
