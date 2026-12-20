<?php
/* Base dos PDFs das guias: arquivo válido, acentos e quebra de página */
require_once __DIR__ . '/../../app/guias-pdf.php';
putenv('GRSCAN_PDF_SEM_COMPRESSAO=1');

$p = new GuiaPDF();
$y = $p->cabecalho('Comprovante de agendamento', 'Gerada em 20/12/2026', 7, 'GR7KQ2M9XHT4');
$y = $p->campos([['Paciente', 'Maria da Conceição', 90], ['Visita', 'Coleta – manhã', 90]], $y);
$y = $p->tabela(['Dente', 'Scan body'], [40, 140], array_fill(0, 60, ['15', 'Neodent GM Scan Body']), $y + 4);
$pdf = $p->Output('S');
afirmar(str_starts_with($pdf, '%PDF-'), 'pdf: arquivo começa com %PDF-');
afirmar(str_contains($pdf, "Concei\xE7\xE3o"), 'pdf: acentos convertidos para Windows-1252');
afirmar(str_contains($pdf, 'Coleta - manh'), 'pdf: travessão vira hífen');
afirmar(str_contains($pdf, 'N' . "\xBA" . ' 000007'), 'pdf: Nº com 6 dígitos');
afirmar(str_contains($pdf, 'GR7KQ2M9XHT4'), 'pdf: código de rastreio impresso');
afirmar(preg_match_all('#/Type /Page\b#', $pdf) >= 2, 'pdf: tabela longa quebra a página e continua');
$p2 = new GuiaPDF(['empresa' => 'GR SCAN LTDA', 'documento' => '12.345.678/0001-90']);
$p2->cabecalho('Teste', '', 1, 'GR2222222222');
$pdf2 = $p2->Output('S');
afirmar(str_contains($pdf2, 'GR SCAN LTDA') && str_contains($pdf2, 'CNPJ 12.345.678/0001-90'), 'pdf: dados da empresa configuráveis no cabeçalho');
$m = guia_qr_matriz(GUIA_URL_RASTREIO . 'GR7KQ2M9XHT4');
afirmar(count($m) === strlen($m[0]) && count($m) >= 21 && substr($m[0], 0, 7) === '1111111', 'qr: matriz quadrada com o padrão de posição no canto');
putenv('GRSCAN_PDF_SEM_COMPRESSAO');
