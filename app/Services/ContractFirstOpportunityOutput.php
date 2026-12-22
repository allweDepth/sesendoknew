<?php
require_once __DIR__.'/OfficialLetterheadPdfService.php';
require_once __DIR__.'/PageSetupService.php';
require_once __DIR__.'/ContractFirstOpportunityWord.php';

final class ContractFirstOpportunityOutput
{
    public function render(string $kind, string $format, array $row, array $official, array $vendor, array $user, array $schedule): string
    {
        $user = OfficialLetterheadPdfService::forContract($user, $official);
        $setup = array_replace(PageSetupService::current($user), ContractPrintSettingsService::get((int)$official['id']));
        $setup['header_enabled'] = false;
        $setup['margin_bottom'] = max(15, $setup['margin_bottom']);
        $blocks = ContractFirstOpportunityForms::model($kind,$row,$official,$vendor,$user,$schedule);
        $title = ContractFirstOpportunityForms::catalog()[$kind]['title'];
        $provider = $kind === 'ks03';
        $letterhead = $provider ? [
            'nama_opd'=>($vendor['nama_perusahaan'] ?? '') ?: $row['profil']['pihak_kedua'],
            'alamat'=>$vendor['alamat'] ?? '',
        ] : OfficialLetterheadPdfService::settings($user) + [
            'nama_pemerintah'=>$user['nama_pemda'] ?? '', 'nama_opd'=>$user['nama_opd'] ?? '', 'alamat'=>$user['alamat_opd'] ?? '',
        ];
        if ($format === 'word') {
            return (new ContractFirstOpportunityWord())->render($blocks, $setup, $letterhead);
        }

        $pdf = PageSetupService::createPdf($setup);
        PageSetupService::applyPdf($pdf,$setup);
        $pdf->SetTitle($title);
        $pdf->AddPage();
        if ($provider) {
            $pdf->SetFont($setup['font'], 'B', $setup['font_size'] + 3);
            $pdf->MultiCell(0, 6, mb_strtoupper($letterhead['nama_opd']), 0, 'C');
            $pdf->SetFont($setup['font'], '', $setup['font_size']);
            $pdf->MultiCell(0, 5, $letterhead['alamat'], 'B', 'C');
            $pdf->Ln(4);
        } else {
            OfficialLetterheadPdfService::draw($pdf, $user + ['_letterhead_font'=>$setup['font']]);
        }
        return self::pdf($pdf, $blocks, $setup);
    }

    public static function pdf(TCPDF $pdf, array $blocks, array $setup): string
    {
        ProcurementDocumentFormatService::typography($pdf, $setup);
        $font = $setup['font'];
        $size = $setup['font_size'];
        foreach ($blocks as [$type,$value]) {
            switch ($type) {
                case 'page':
                    $pdf->AddPage();
                    break;
                case 'fields':
                    $html = '<table width="100%" cellpadding="1">';
                    foreach ($value as $label=>$text) {
                        $split = mb_strlen($text) > 350 || substr_count($text, "\n") > 5;
                        $html .= '<tr nobr="'.($split ? 'false' : 'true').'"><td width="34%">'.self::escape($label).'</td><td width="3%">:</td>'.
                            '<td width="63%">'.self::escape($text !== '' ? $text : '........................').'</td></tr>';
                    }
                    $pdf->writeHTML($html.'</table>', true, false, true);
                    break;
                case 'table':
                    [$headers,$rows] = $value;
                    $widths = self::columns($headers);
                    $pdf->SetFont($font,'',min(10,$size));
                    $html = '<table width="100%" border="1" cellpadding="3"><thead><tr style="background-color:#eeeeee">';
                    foreach ($headers as $i=>$heading) {
                        $html .= '<th align="center" width="'.$widths[$i].'%"><b>'.self::escape($heading).'</b></th>';
                    }
                    $html .= '</tr></thead>';
                    foreach ($rows as $row) {
                        $html .= '<tr nobr="true">';
                        foreach ($row as $i=>$text) {
                            $align = in_array($headers[$i], ['No.','Status'], true) ? 'center' : 'left';
                            $html .= '<td align="'.$align.'" width="'.$widths[$i].'%">'.self::escape($text).'</td>';
                        }
                        $html .= '</tr>';
                    }
                    $pdf->writeHTML($html.'</table>', true, false, true);
                    $pdf->SetFont($font,'',$size);
                    break;
                case 'list':
                    [$style,$items] = $value;
                    $margins = $pdf->getMargins();
                    $width = $pdf->getPageWidth() - $margins['left'] - $margins['right'];
                    foreach (array_values($items) as $index=>$item) {
                        $number = $index + 1;
                        $marker = match ($style) {'bullet'=>'•','alpha'=>chr(97+$index).'.','article'=>'('.$number.')', default=>$number.'.'};
                        self::keep($pdf, $pdf->getStringHeight($width-8,$item) + 2);
                        $pdf->Cell(8,0,$marker);
                        self::paragraph($pdf, $item, 'J', $width-8);
                    }
                    break;
                case 'signatures':
                    $pdf->Ln(3);
                    $single = count($value) === 1;
                    $columns = array_map(static fn($speaker)=>[
                        'heading'=>self::escape($speaker[0]),'name'=>$speaker[1] ?: '........................','details'=>self::escape($speaker[2]),
                    ], $value);
                    if ($single) array_unshift($columns, ['heading'=>'','name'=>'','details'=>'']);
                    self::keep($pdf, 34);
                    $pdf->writeHTML(ProcurementDocumentFormatService::signatureColumns($columns), true, false, true);
                    break;
                default:
                    $bold = in_array($type,['h','title','article'],true);
                    if ($bold) {
                        self::keep($pdf, 19);
                        $pdf->SetFont($font,'B', $type === 'title' ? $size + 2 : $size);
                    }
                    $alignment = match ($type) {
                        'p'=>'J', 'center','article','title'=>'C', 'right'=>'R', default=>'L',
                    };
                    self::paragraph($pdf,$value,$alignment);
                    if ($bold) $pdf->SetFont($font,'',$size);
            }
        }
        return $pdf->Output('', 'S');
    }

    private static function keep(TCPDF $pdf, float $height): void
    {
        if ($pdf->GetY() + $height > $pdf->getPageHeight() - $pdf->getBreakMargin()) $pdf->AddPage();
    }

    private static function paragraph(TCPDF $pdf, string $value, string $alignment, float $width = 0): void
    {
        if ($alignment !== 'J') {
            $pdf->MultiCell($width,0,$value,0,$alignment);
        } else {
            $x = $pdf->GetX();
            foreach (preg_split('/\R/u', $value) as $paragraph) {
                if (trim($paragraph) !== '') {
                    $pdf->MultiCell($width,0,rtrim($paragraph)."\n",0,'J',false,1,$x);
                }
            }
        }
        $pdf->Ln(1.5);
    }

    public static function columns(array $headers): array
    {
        return match (true) {
            $headers[0] === 'No.'=>[8,45,11,36],
            $headers[0] === 'Aspek analisis'=>[34,33,33],
            $headers[0] === 'Parameter'=>[35,21,23,21],
            $headers[0] === 'Pemeriksaan'=>[50,13,37],
            count($headers) === 2=>[40,60],
            count($headers) === 5=>[24,19,19,19,19],
            default=>[23,16,16,16,13,16],
        };
    }

    private static function escape(string $text): string
    {
        return nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
    }
}
