<?php

final class ContractFirstOpportunityWord
{
    private const NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const DRAW = 'http://schemas.openxmlformats.org/drawingml/2006/';
    private const LISTS = [
        'bullet'=>['bullet','•'],
        'decimal'=>['decimal','%1.'],
        'alpha'=>['lowerLetter','%1.'],
        'article'=>['decimal','(%1)'],
    ];

    private int $bodyWidth;
    private array $numbering = [];
    private array $media = [];

    public function render(array $blocks, array $setup, array $kop): string
    {
        $this->numbering = $this->media = [];
        $page = PageSetupService::createPdf($setup);
        $width = $page->getPageWidth();
        $height = $page->getPageHeight();
        $landscape = PageSetupService::orientation($setup) === 'L';
        $twip = static fn(float $mm): int=>(int)round($mm * 1440 / 25.4);
        $margins = [];
        foreach (['top','right','bottom','left'] as $side) $margins[$side] = $twip($setup['margin_'.$side]);
        $this->bodyWidth = $twip($width) - $margins['left'] - $margins['right'];

        $body = $this->letterhead($kop);
        foreach ($blocks as $index=>[$type,$value]) {
            $keepWithSignature = ($blocks[$index+1][0] ?? '') === 'signatures';
            $body .= match ($type) {
                'fields'=>$this->fields($value,$keepWithSignature),
                'table'=>$this->table($value[0], $value[1]),
                'list'=>$this->list($value[0], $value[1]),
                'signatures'=>$this->signatures($value),
                'page'=>'<w:p><w:r><w:br w:type="page"/></w:r></w:p>',
                'h'=>$this->paragraph($value,'left',true,'<w:keepNext/><w:keepLines/>'),
                'title','article'=>$this->paragraph($value,'center',true,'<w:keepNext/><w:keepLines/>'),
                'center','right','left'=>$this->paragraph($value,$type,false,'<w:keepNext/>'),
                default=>implode('', array_map(fn($line)=>$this->paragraph($line,'both'), preg_split('/\R/u',$value))),
            };
        }
        $marginXml = '';
        foreach ($margins as $side=>$size) $marginXml .= ' w:'.$side.'="'.$size.'"';
        $section = '<w:sectPr><w:pgSz w:w="'.$twip($width).'" w:h="'.$twip($height).'"'.
            ($landscape ? ' w:orient="landscape"' : '').'/><w:pgMar'.$marginXml.' w:header="0" w:footer="0" w:gutter="0"/></w:sectPr>';
        $document = '<w:document xmlns:w="'.self::NS.'" xmlns:r="'.self::REL.'" xmlns:wp="'.self::DRAW.'wordprocessingDrawing"'.
            ' xmlns:a="'.self::DRAW.'main" xmlns:pic="'.self::DRAW.'picture"><w:body>'.$body.$section.'</w:body></w:document>';
        return $this->package($document, $this->styles($setup));
    }

    private function letterhead(array $kop): string
    {
        if (!empty($kop['gunakan_gambar_kop'])) {
            $picture = $this->picture($kop['gambar_kop'] ?? '', $this->bodyWidth);
            if ($picture !== '') return '<w:p>'.$picture.'</w:p>';
        }
        $text = '';
        foreach (['nama_pemerintah','nama_opd'] as $key) {
            if (!empty($kop[$key])) $text .= $this->paragraph(mb_strtoupper($kop[$key]),'center',true,'<w:keepNext/>',true,$key === 'nama_opd' ? 28 : 22);
        }
        $contact = implode(' · ',array_filter(array_map(static fn($key)=>$kop[$key] ?? '',
            ['alamat','telepon','email','website','kode_pos'])));
        if ($contact !== '') $text .= $this->paragraph($contact,'center',false,'<w:keepNext/>',true,18);
        $left = $this->picture($kop['logo_kiri'] ?? '', 1020);
        $right = $this->picture($kop['logo_kanan'] ?? '', 1020);
        $color = ltrim((string)($kop['warna_garis'] ?? ''),'#');
        $color = preg_match('/^[0-9a-fA-F]{6}$/D', $color) ? $color : '000000';
        $rule = '<w:p><w:pPr><w:keepNext/><w:pBdr><w:bottom w:val="double" w:sz="6" w:space="1" w:color="'.
            $color.'"/></w:pBdr><w:spacing w:before="0" w:after="110" w:line="50" w:lineRule="exact"/></w:pPr></w:p>';
        if ($left === '' && $right === '') return $text.$rule;
        return $this->grid([14,72,14], [[
            '<w:p>'.$left.'</w:p>', $text, '<w:p>'.$right.'</w:p>',
        ]], false).$rule;
    }

    private function picture(string $file, int $width): string
    {
        $path = OfficialLetterheadPdfService::imagePath($file);
        if ($path === null) return '';
        $info = getimagesize($path);
        $ext = match ($info[2] ?? 0) {IMAGETYPE_PNG=>'png', IMAGETYPE_JPEG=>'jpg', IMAGETYPE_GIF=>'gif', default=>''};
        if ($ext === '' || !$info[0] || !$info[1]) return '';
        $id = count($this->media) + 1;
        $name = "kop-$id.$ext";
        $this->media[$name] = $path;
        $cx = $width * 635;
        $cy = (int)round($cx * $info[1] / $info[0]);
        return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="'.$cx.'" cy="'.$cy.'"/>'.
            '<wp:docPr id="'.$id.'" name="Kop '.$id.'"/><a:graphic><a:graphicData uri="'.self::DRAW.'picture"><pic:pic>'.
            '<pic:nvPicPr><pic:cNvPr id="'.$id.'" name="'.$name.'"/><pic:cNvPicPr/></pic:nvPicPr>'.
            '<pic:blipFill><a:blip r:embed="pic'.$id.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'.
            '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm>'.
            '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    }

    private function paragraph(
        string $text, string $align = 'left', bool $bold = false, string $properties = '', bool $compact = false, int $size = 0
    ): string {
        $font = ($bold ? '<w:b/>' : '').($size ? '<w:sz w:val="'.$size.'"/>' : '');
        $lines = explode("\n",str_replace(["\r\n","\r"],"\n",$text));
        $runs = [];
        foreach ($lines as $line) $runs[] = '<w:t xml:space="preserve">'.self::escape($line).'</w:t>';
        $spacing = $compact ? '<w:spacing w:before="0" w:after="15" w:line="240" w:lineRule="auto"/>' : '';
        return '<w:p><w:pPr>'.$properties.$spacing.'<w:jc w:val="'.$align.'"/></w:pPr><w:r>'.
            ($font ? '<w:rPr>'.$font.'</w:rPr>' : '').implode('<w:br/>',$runs).'</w:r></w:p>';
    }

    private function fields(array $values, bool $keepWithSignature): string
    {
        $rows = [];
        $keep = $keepWithSignature ? '<w:keepNext/>' : '';
        foreach ($values as $label=>$value) {
            $rows[] = [
                $this->paragraph($label,'left',false,$keep,true),
                $this->paragraph(':','left',false,$keep,true),
                $this->paragraph($value !== '' ? $value : '........................','left',false,$keep,true),
            ];
        }
        return $this->grid([34,3,63],$rows,false).($keepWithSignature ? '' : $this->spacer());
    }

    private function table(array $headers, array $rows): string
    {
        $content = [array_map(fn($heading)=>$this->paragraph($heading,'center',true,'',true,18),$headers)];
        foreach ($rows as $row) {
            $cells = [];
            foreach ($row as $i=>$value) {
                $align = in_array($headers[$i], ['No.','Status'], true) ? 'center' : 'left';
                $cells[] = $this->paragraph($value,$align,false,'',true,18);
            }
            $content[] = $cells;
        }
        return $this->grid(ContractFirstOpportunityOutput::columns($headers),$content,true,true).$this->spacer();
    }

    private function grid(array $percent, array $rows, bool $borders, bool $header = false): string
    {
        $widths = array_map(fn($value)=>(int)round($value * $this->bodyWidth / 100),$percent);
        $grid = '<w:tbl><w:tblPr><w:tblW w:w="'.$this->bodyWidth.'" w:type="dxa"/>';
        if ($borders) {
            $grid .= '<w:tblBorders>';
            foreach (['top','left','bottom','right','insideH','insideV'] as $edge) $grid .= '<w:'.$edge.' w:val="single" w:sz="4"/>';
            $grid .= '</w:tblBorders>';
        }
        $margin = $borders ? 65 : 20;
        $grid .= '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="35" w:type="dxa"/><w:left w:w="'.$margin.'" w:type="dxa"/>'.
            '<w:bottom w:w="35" w:type="dxa"/><w:right w:w="'.$margin.'" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
        foreach ($widths as $width) $grid .= '<w:gridCol w:w="'.$width.'"/>';
        $grid .= '</w:tblGrid>';
        foreach ($rows as $i=>$row) {
            $isHeader = $header && $i === 0;
            $grid .= '<w:tr><w:trPr><w:cantSplit/>'.($isHeader ? '<w:tblHeader/>' : '').'</w:trPr>';
            foreach ($row as $col=>$content) {
                $grid .= '<w:tc><w:tcPr><w:tcW w:w="'.$widths[$col].'" w:type="dxa"/>'.
                    ($isHeader ? '<w:shd w:val="clear" w:fill="EEEEEE"/>' : '').'</w:tcPr>'.$content.'</w:tc>';
            }
            $grid .= '</w:tr>';
        }
        return $grid.'</w:tbl>';
    }

    private function spacer(): string
    {
        return '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="90" w:lineRule="exact"/></w:pPr></w:p>';
    }

    private function signatures(array $signatures): string
    {
        $cells = [];
        foreach ($signatures as [$role,$name,$nip]) {
            $cells[] = $this->paragraph($role,'center',false,'',true).
                '<w:p><w:pPr><w:spacing w:after="0" w:line="950" w:lineRule="exact"/></w:pPr></w:p>'.
                $this->paragraph($name ?: '........................','center',true,'',true).
                ($nip ? $this->paragraph($nip,'center',false,'',true) : '');
        }
        if (count($cells) === 1) array_unshift($cells,'<w:p/>');
        return $this->grid(array_fill(0,count($cells),100/count($cells)),[$cells],false);
    }

    private function list(string $style, array $items): string
    {
        $id = count($this->numbering) + 1;
        $this->numbering[$id] = array_search($style,array_keys(self::LISTS),true);
        $xml = '';
        $properties = '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="'.$id.'"/></w:numPr>';
        foreach ($items as $item) $xml .= $this->paragraph($item,'both',false,$properties);
        return $xml;
    }

    private function numbering(): string
    {
        $xml = '<w:numbering xmlns:w="'.self::NS.'">';
        foreach (array_values(self::LISTS) as $i=>[$format,$symbol]) {
            $xml .= '<w:abstractNum w:abstractNumId="'.$i.'"><w:multiLevelType w:val="singleLevel"/>'.
                '<w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="'.$format.'"/><w:lvlText w:val="'.$symbol.'"/>'.
                '<w:lvlJc w:val="left"/><w:pPr><w:tabs><w:tab w:val="num" w:pos="450"/></w:tabs>'.
                '<w:ind w:left="450" w:hanging="450"/></w:pPr></w:lvl></w:abstractNum>';
        }
        foreach ($this->numbering as $id=>$abstract) {
            $xml .= '<w:num w:numId="'.$id.'"><w:abstractNumId w:val="'.$abstract.'"/><w:lvlOverride w:ilvl="0">'.
                '<w:startOverride w:val="1"/></w:lvlOverride></w:num>';
        }
        return $xml.'</w:numbering>';
    }

    private function styles(array $setup): string
    {
        $font = match ($setup['font']) {'times'=>'Times New Roman','courier'=>'Courier New',default=>'Arial'};
        return '<w:styles xmlns:w="'.self::NS.'"><w:docDefaults><w:rPrDefault><w:rPr>'.
            '<w:rFonts w:ascii="'.$font.'" w:hAnsi="'.$font.'"/><w:sz w:val="'.(int)round($setup['font_size']*2).'"/>'.
            '<w:lang w:val="id-ID"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:widowControl/>'.
            '<w:spacing w:before="'.(int)round($setup['paragraph_before']*20).'" w:after="'.(int)round($setup['paragraph_after']*20).
            '" w:line="'.(int)round($setup['line_spacing']*240).'" w:lineRule="auto"/>'.
            '</w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal">'.
            '<w:name w:val="Normal"/></w:style></w:styles>';
    }

    private function package(string $document, string $styles): string
    {
        $files = ['document'=>$document,'styles'=>$styles,'numbering'=>$this->numbering()];
        $types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'.
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'.
            '<Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>'.
            '<Default Extension="jpg" ContentType="image/jpeg"/><Default Extension="gif" ContentType="image/gif"/>';
        foreach (['document'=>'document.main','styles'=>'styles','numbering'=>'numbering'] as $name=>$type) {
            $types .= '<Override PartName="/word/'.$name.'.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.'.$type.'+xml"/>';
        }
        $rels = static fn(string $items)=>'<Relationships xmlns="'.self::PACKAGE.'">'.$items.'</Relationships>';
        $link = static fn(string $id,string $type,string $target)=>'<Relationship Id="'.$id.'" Type="'.self::REL.'/'.$type.'" Target="'.$target.'"/>';
        $documentRels = $link('style','styles','styles.xml').$link('num','numbering','numbering.xml');
        $temp = tempnam(sys_get_temp_dir(),'ks-word-');
        if ($temp === false) throw new RuntimeException('Berkas Word tidak dapat disiapkan.');
        $zip = new ZipArchive();
        try {
            if ($zip->open($temp,ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Berkas Word tidak dapat dibuat.');
            $zip->addFromString('[Content_Types].xml', $types.'</Types>');
            $zip->addFromString('_rels/.rels', $rels($link('doc','officeDocument','word/document.xml')));
            foreach ($files as $name=>$xml) $zip->addFromString('word/'.$name.'.xml','<?xml version="1.0" encoding="UTF-8"?>'.$xml);
            $image = 0;
            foreach ($this->media as $name=>$path) {
                $target = 'media/'.$name;
                $documentRels .= $link('pic'.(++$image),'image',$target);
                $zip->addFile($path,'word/'.$target);
            }
            $zip->addFromString('word/_rels/document.xml.rels',$rels($documentRels));
            if (!$zip->close()) throw new RuntimeException('Berkas Word tidak dapat disimpan.');
            $bytes = file_get_contents($temp);
            if ($bytes === false) throw new RuntimeException('Berkas Word tidak dapat dibaca.');
            return $bytes;
        } finally {
            unlink($temp);
        }
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
    }
}
