<?php
/* ============================================================
   GR Scan — base dos PDFs das guias e comprovantes (FPDF + QR Code)
   Visual aprovado na prévia de 20/12/2026: símbolo dourado, Nº em dourado, QR com o código de rastreio.
   Tudo é desenhado aqui no servidor: nenhuma imagem ou serviço externo.
   ============================================================ */
declare(strict_types=1);
require_once __DIR__ . '/vendor/fpdf/fpdf.php';
require_once __DIR__ . '/vendor/qrcode/qrcode.php';

const GUIA_TINTA = [36, 29, 18];
const GUIA_OURO = [168, 116, 28];
const GUIA_SUAVE = [125, 112, 92];
const GUIA_LINHA = [220, 212, 196];
const GUIA_FUNDO = [250, 246, 238];
const GUIA_URL_RASTREIO = 'https://grscan.implantstore.com.br/guia/?c=';

/* Dados da GR Scan no cabeçalho/rodapé (os da tela Sistema → Guias substituem estes) */
const GUIA_EMPRESA_PADRAO = [
    'empresa' => 'GR SCAN',
    'descricao' => 'Escaneamento intraoral iTero® · Rio de Janeiro',
    'telefone' => '(21) 99211-4630',
    'site' => 'grscan.implantstore.com.br',
    'documento' => '',
    'endereco' => '',
    'aviso_agendamento' => "Precisa remarcar? Fale com a GR Scan pelo WhatsApp (21) 99211-4630 com até 24 h de antecedência.\nNo dia, deixe o paciente e os componentes prontos no horário marcado.",
    'texto_recebimento' => 'Recebi(emos) o serviço acima · nome e assinatura',
];

class GuiaPDF extends FPDF {
    public string $rodapeTxt = '';
    public array $empresa;

    public function __construct(array $empresa = []) {
        parent::__construct('P', 'mm', 'A4');
        $this->empresa = array_merge(GUIA_EMPRESA_PADRAO, array_filter($empresa, fn($v) => $v !== null));
        $this->AliasNbPages();
        $this->SetMargins(15, 15, 15);
        $this->SetAutoPageBreak(true, 18);
        if (getenv('GRSCAN_PDF_SEM_COMPRESSAO')) $this->SetCompression(false);
        $this->SetCreator('GR Scan');
        $this->AddPage();
    }

    /* UTF-8 → Windows-1252 (fontes padrão do PDF). Caracteres sem equivalente viram o mais próximo. */
    public function t(string $s): string {
        $s = strtr($s, ['•' => '-', '–' => '-', '—' => '-', '→' => '>', '✂' => '', '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '…' => '...']);
        $r = @iconv('UTF-8', 'windows-1252//TRANSLIT', $s);
        return $r === false ? (string)preg_replace('/[^\x20-\x7E\n]/', '?', $s) : $r;
    }

    public function cor(array $c, string $o = 'T'): void {
        if ($o === 'T') $this->SetTextColor(...$c);
        elseif ($o === 'D') $this->SetDrawColor(...$c);
        else $this->SetFillColor(...$c);
    }

    public function Footer(): void {
        if ($this->rodapeTxt === '') return;
        $this->SetY(-12); $this->SetFont('Helvetica', '', 7); $this->cor(GUIA_SUAVE);
        $this->Cell(150, 4, $this->t($this->rodapeTxt), 0, 0, 'L');
        $this->Cell(30, 4, $this->t('Página ' . $this->PageNo() . '/{nb}'), 0, 0, 'R');
    }

    /* QR Code desenhado com retângulos (correção M, margem de 2 módulos) */
    public function qr(string $txt, float $x, float $y, float $lado): void {
        $q = QRCode::getMinimumQRCode($txt, QR_ERROR_CORRECT_LEVEL_M);
        $n = $q->getModuleCount(); $m = $lado / ($n + 4);
        $this->SetFillColor(255, 255, 255); $this->Rect($x, $y, $lado, $lado, 'F');
        $this->SetFillColor(0, 0, 0);
        for ($r = 0; $r < $n; $r++) for ($c = 0; $c < $n; $c++)
            if ($q->isDark($r, $c)) $this->Rect($x + ($c + 2) * $m, $y + ($r + 2) * $m, $m + 0.01, $m + 0.01, 'F');
    }

    /* Cabeçalho: marca à esquerda, título e Nº à direita, QR + código no canto. Devolve o Y livre embaixo. */
    public function cabecalho(string $titulo, string $sub, int $num, string $codigo, float $y0 = 12, float $qrLado = 26): float {
        $e = $this->empresa;
        $this->Image(__DIR__ . '/img/guia-simbolo.png', 15, $y0, 14);
        $this->SetXY(31, $y0 + 1); $this->SetFont('Helvetica', 'B', 15); $this->cor(GUIA_TINTA); $this->Cell(62, 6, $this->t($e['empresa']));
        $this->SetFont('Helvetica', '', 7.5); $this->cor(GUIA_SUAVE);
        $linhas = array_values(array_filter([$e['descricao'], implode(' · ', array_filter([$e['site'], $e['telefone']])),
            implode(' · ', array_filter([$e['documento'] !== '' ? 'CNPJ ' . $e['documento'] : '', $e['endereco']]))]));
        foreach (array_slice($linhas, 0, 3) as $i => $l) { $this->SetXY(31, $y0 + 7.5 + $i * 3.5); $this->Cell(62, 3.6, $this->t($l)); }
        $xq = 195 - $qrLado;
        $this->qr(GUIA_URL_RASTREIO . $codigo, $xq, $y0 - 2, $qrLado);
        $this->SetXY($xq - 2, $y0 - 2 + $qrLado - 0.5); $this->SetFont('Courier', 'B', 8); $this->cor(GUIA_TINTA);
        $this->Cell($qrLado + 4, 3.5, $codigo, 0, 0, 'C');
        $w = $xq - 4 - 95;
        $this->SetXY(95, $y0); $this->SetFont('Helvetica', 'B', 13); $this->cor(GUIA_TINTA); $this->Cell($w, 6, $this->t($titulo), 0, 2, 'R');
        $this->SetFont('Helvetica', 'B', 12); $this->cor(GUIA_OURO); $this->Cell($w, 6, $this->t('Nº ' . guia_numero_fmt($num)), 0, 2, 'R');
        $this->SetFont('Helvetica', '', 7.5); $this->cor(GUIA_SUAVE); $this->Cell($w, 3.6, $this->t($sub), 0, 2, 'R');
        $y = $y0 + max(17, $qrLado + 1.5);
        $this->cor(GUIA_OURO, 'D'); $this->SetLineWidth(0.5); $this->Line(15, $y, 195, $y); $this->SetLineWidth(0.2);
        return $y + 4;
    }

    public function secao(string $t, float $y): float {
        $y = $this->garantir($y, 16);
        $this->SetXY(15, $y); $this->SetFont('Helvetica', 'B', 7.5); $this->cor(GUIA_OURO);
        $this->Cell(180, 4, $this->t(mb_strtoupper($t)), 0, 1);
        return $y + 5;
    }

    /* Nova página se não couber $alt mm a partir de $y */
    public function garantir(float $y, float $alt): float {
        if (!$this->AutoPageBreak || $y + $alt <= 279) return $y;
        $this->AddPage();
        return 15;
    }

    /* Linha de caixas rotuladas: [[rótulo, valor, largura], ...]; o valor encolhe a fonte se não couber */
    public function campos(array $cols, float $y, float $x0 = 15, float $h = 11): float {
        $y = $this->garantir($y, $h);
        $x = $x0; $this->cor(GUIA_LINHA, 'D');
        foreach ($cols as [$rot, $val, $w]) {
            $this->Rect($x, $y, $w, $h);
            $this->SetXY($x + 2, $y + 1.2); $this->SetFont('Helvetica', '', 6.8); $this->cor(GUIA_SUAVE); $this->Cell($w - 4, 3, $this->t($rot));
            $v = $this->t((string)$val); $tam = 9.5;
            $this->SetFont('Helvetica', 'B', $tam);
            while ($tam > 6.5 && $this->GetStringWidth($v) > $w - 4) { $tam -= 0.5; $this->SetFont('Helvetica', 'B', $tam); }
            $this->SetXY($x + 2, $y + 4.8); $this->cor(GUIA_TINTA); $this->Cell($w - 4, 5, $v);
            $x += $w;
        }
        return $y + $h;
    }

    /* Tabela com cabeçalho repetido nas quebras de página; textos longos são cortados com "..." */
    public function tabela(array $cab, array $larg, array $linhas, float $y, array $alin = []): float {
        $desenhaCab = function (float $y) use ($cab, $larg, $alin): float {
            $this->SetXY(15, $y); $this->SetFont('Helvetica', 'B', 7.5); $this->cor(GUIA_FUNDO, 'F'); $this->cor(GUIA_TINTA); $this->cor(GUIA_LINHA, 'D');
            foreach ($cab as $i => $c) $this->Cell($larg[$i], 6.5, $this->t($c), 'TB', 0, $alin[$i] ?? 'L', true);
            return $y + 6.5;
        };
        $y = $desenhaCab($this->garantir($y, 13));
        foreach ($linhas as $ln) {
            if ($y > 272) { $this->AddPage(); $y = $desenhaCab(15); }
            $this->SetXY(15, $y); $this->SetFont('Helvetica', '', 8.5); $this->cor(GUIA_TINTA);
            foreach ($ln as $i => $v) $this->Cell($larg[$i], 6.5, $this->cortar($this->t((string)$v), $larg[$i] - 2), 'B', 0, $alin[$i] ?? 'L');
            $y += 6.5;
        }
        return $y;
    }

    public function cortar(string $s, float $w): string {
        if ($this->GetStringWidth($s) <= $w) return $s;
        while ($s !== '' && $this->GetStringWidth($s . '...') > $w) $s = substr($s, 0, -1);
        return rtrim($s) . '...';
    }

    public function texto(string $s, float $y, float $tam = 9, string $estilo = '', float $x = 15, float $w = 180): float {
        $y = $this->garantir($y, 10);
        $this->SetXY($x, $y); $this->SetFont('Helvetica', $estilo, $tam); $this->cor(GUIA_TINTA);
        $this->MultiCell($w, $tam * 0.48, $this->t($s));
        return $this->GetY();
    }

    /* Quadro de aviso com fundo claro */
    public function aviso(string $s, float $y): float {
        $y = $this->garantir($y, 18);
        $this->SetFont('Helvetica', '', 8.5);
        $linhas = max(1, count(explode("\n", $s)) + (int)floor($this->GetStringWidth($this->t($s)) / 170));
        $h = 6 + $linhas * 4.1;
        $this->SetFillColor(...GUIA_FUNDO); $this->Rect(15, $y, 180, $h, 'F');
        $this->texto($s, $y + 3, 8.5, '', 19, 172);
        return $y + $h;
    }

    public function assinatura(string $rot, float $x, float $y, float $w): void {
        $this->cor(GUIA_TINTA, 'D'); $this->Line($x, $y, $x + $w, $y);
        $this->SetXY($x, $y + 0.8); $this->SetFont('Helvetica', '', 7); $this->cor(GUIA_SUAVE); $this->Cell($w, 3.5, $this->t($rot), 0, 0, 'C');
    }
}

function guia_numero_fmt(int $n): string { return str_pad((string)$n, 6, '0', STR_PAD_LEFT); }

/* Matriz do QR (para testes): linhas de "0"/"1" */
function guia_qr_matriz(string $txt): array {
    $q = QRCode::getMinimumQRCode($txt, QR_ERROR_CORRECT_LEVEL_M);
    $n = $q->getModuleCount(); $out = [];
    for ($r = 0; $r < $n; $r++) { $l = ''; for ($c = 0; $c < $n; $c++) $l .= $q->isDark($r, $c) ? '1' : '0'; $out[] = $l; }
    return $out;
}
