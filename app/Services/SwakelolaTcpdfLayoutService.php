<?php
require_once __DIR__.'/PageSetupService.php';
require_once __DIR__.'/ProcurementFixedPdfService.php';

/** Editable Word layout metadata rendered directly by TCPDF, never a cached Word PDF. */
final class SwakelolaTcpdfLayoutService
{
    private static function model(string $code):array
    {
        if(!preg_match('/^SW_[A-Z0-9_]+$/D',$code))return [];
        $file=dirname(__DIR__,2).'/resources/procurement/swakelola/layout/'.$code.'.json.gz';
        return is_file($file)?json_decode(gzdecode(file_get_contents($file)),true,512,JSON_THROW_ON_ERROR):[];
    }

    public static function reference(array $document):array
    {
        $data=is_string($document['data_isian']??null)?json_decode($document['data_isian'],true):($document['data_isian']??[]);
        if(($data['swakelola_layout']['engine']??'')==='TCPDF')return [];
        $directory=(string)($data['swakelola_word']['directory']??'');
        if($directory!==''&&preg_match('~^'.(int)($document['kontrak_id']??0).'/[A-Za-z0-9_-]+$~D',$directory)){
            $base=realpath(dirname(__DIR__,2).'/storage/swakelola-word');$path=realpath($base.'/'.$directory.'/layout.json');
            if($base&&$path&&str_starts_with($path,$base.DIRECTORY_SEPARATOR))return json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        }
        return self::model((string)($document['kode_dokumen']??$document['kode']??''));
    }

    /** Keep user text and manual widths; attach defaults only where no format was saved. */
    public static function decorate(string $code,array $blocks,?array $reference=null):array
    {
        $ref=$reference??self::model($code);$source=$ref['blocks']??[];
        $byPath=[];$byText=[];
        $index=function(array $items)use(&$index,&$byPath,&$byText){foreach($items as$b){
            if(isset($b['source_path']))$byPath[$b['source_path']]=$b;
            if($b['type']==='paragraph')$byText[trim($b['text'])]??=$b;
            else foreach($b['rows']as$row)foreach($row as$c)$index($c['blocks']);
        }};$index($source);
        $walk=function(array $items,array $refs=[])use(&$walk,$byPath,$byText):array{
            $mapped=count(array_filter($items,static fn($b)=>isset($b['source_path'])||isset($b['word_path'])||isset($b['word_format'])||isset($b['word_table'])))>0;
            foreach($items as$i=>&$b){
                $path=$b['source_path']??(isset($b['word_path'])?implode('.',$b['word_path']):null);
                $r=($path!==null?($byPath[$path]??null):null)??(!$mapped?($refs[$i]??null):null);
                if(!$r||$r['type']!==$b['type'])$r=$b['type']==='paragraph'?($byText[trim($b['text'])]??[]):[];
                if(!$r){
                    if($b['type']==='table')foreach($b['rows']as&$row)foreach($row as&$cell)$cell['blocks']=$walk($cell['blocks']);unset($row,$cell);
                    continue;
                }
                if($b['type']==='paragraph'){
                    if(!isset($b['word_format'])&&isset($r['word_format'])){
                        $b['word_format']=$r['word_format'];
                        // The old importer marked a whole paragraph bold if any word was bold.
                        if(($b['bold']??false)===($r['bold']??false)&&!isset($b['style']))$b['bold']=$r['word_format']['bold']??false;
                    }
                    $b['source_path']??=$r['source_path']??null;
                }else{
                    $hadLayout=isset($b['word_table']);$b['word_table']??=$r['word_table']??[];$b['source_path']??=$r['source_path']??null;
                    // Manual column_widths always take precedence, including after row/column edits.
                    if(empty($b['column_widths']))$b['column_widths']=$r['column_widths']??[];
                    if(!isset($b['borderless']))$b['borderless']=$r['borderless']??false;
                    foreach($b['rows']as$ri=>&$row)foreach($row as$ci=>&$cell){
                        $rc=$r['rows'][$ri][$ci]??[];$cell['word_cell']??=$hadLayout?[]:($rc['word_cell']??[]);
                        $cell['blocks']=$walk($cell['blocks'],$rc['blocks']??[]);
                    }unset($row,$cell);
                }
            }unset($b);return$items;
        };
        return $walk($blocks,$source);
    }

    private static function font(string $name):string
    {
        $n=strtolower($name);
        if(str_contains($n,'helvetica neue'))return 'helveticaneue';
        if(str_contains($n,'antiqua')||str_contains($n,'gentium'))return 'bookantiqua';
        if(str_contains($n,'times'))return 'timesnewroman';
        if(str_contains($n,'courier'))return 'courier';
        if(str_contains($n,'dejavu')||str_contains($n,'symbol')||str_contains($n,'wingding'))return 'dejavusans';
        return 'arial_tata_naskah';
    }
    private static function escape(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private static function fmt(array $b):array
    {
        $f=($b['word_format']??[])+['font'=>'Arial','size'=>11,'before'=>0,'after'=>0,'line_height'=>1,'bold'=>false,'italic'=>false,'underline'=>false,'left'=>0,'right'=>0,'first'=>0];
        if(isset($b['style']))foreach(['bold','italic','underline']as$key)$f[$key]=in_array($key,$b['style'],true);
        return$f;
    }
    private static function span(string $text,array $f):string
    {
        $size=max(6,min(40,(float)($f['size']??11)));$style='font-family:'.self::font($f['font']??'Arial').';font-size:'.$size.'pt;';
        if(preg_match('/^[0-9a-f]{6}$/i',$f['color']??''))$style.='color:#'.$f['color'].';';
        if(!empty($f['bold']))$style.='font-weight:bold;';if(!empty($f['italic']))$style.='font-style:italic;';if(!empty($f['underline']))$style.='text-decoration:underline;';
        $text=self::escape($text);
        $text=preg_replace('/[\x{2190}-\x{21ff}\x{25a0}-\x{25ff}\x{2610}-\x{2612}]/u','<span style="font-family:dejavusans">$0</span>',$text);
        $text=str_replace(["\t","\n"],['&#160;&#160;&#160;','<br />'],$text);
        return'<span style="'.$style.'">'.$text.'</span>';
    }
    private static function paragraph(array $b,float $widthMm=160,bool $signatureSpace=false,bool $inCell=false):string
    {
        $f=self::fmt($b);$text=(string)$b['text'];if(trim($text)==='')return '<p style="font-size:'.($signatureSpace?max(8,min(12,(float)$f['size'])):6).'pt;line-height:'.($signatureSpace?max(1,min(1.5,(float)$f['line_height'])):1).'">&#160;</p>';
        $align=match($b['align']??'left'){'both','justify'=>'justify','center'=>'center','right'=>'right',default=>'left'};
        $prefix=$f['prefix']??'';$marker='';
        if($prefix!==''&&str_starts_with($text,$prefix)&&preg_match('/^(?:[A-Za-z0-9]+(?:\.[A-Za-z0-9]+)*[.)]?|\([A-Za-z0-9]+\)|[•●▪◦–-])\s*$/u',trim($prefix)))$marker=$prefix;
        elseif(preg_match('/^((?:[0-9]+(?:\.[0-9]+)*[.)]?|[a-zA-Z][.)]|[ivxlcdmIVXLCDM]+[.)]|\([a-zA-Z0-9]+\)|[•●▪◦])\s+)/u',$text,$m))$marker=$m[1];
        if(!$inCell){
            // Imported Word prose often carries the indent of an obsolete table or text box.
            $f['left']=$marker===''?0:min(18,max(0,(float)$f['left']));
            if(empty($b['letter_body']))$f['first']=min(0,(float)$f['first']);
            $f['right']=0;
            if(!in_array($align,['center','right'],true)&&!str_contains($text,"\n")&&
                (mb_strlen(trim($text))>=75||preg_match('/[.!?]$/u',rtrim($text)))){
                $align='justify';
                $f['line_height']=max(1.16,(float)$f['line_height']);
                $f['after']=max(5,(float)$f['after']);
            }
        }elseif($align==='justify'){
            $align='left';
        }
        $base='font-family:'.self::font($f['font']).';font-size:'.max(6,min(40,(float)$f['size'])).'pt;line-height:'.max(0.9,min(2.5,(float)$f['line_height'])).';';
        $hanging=$marker!==''?max(14,-(float)$f['first'],mb_strlen(trim($marker))*max(3.5,(float)$f['size']*0.6)+(float)$f['size']*0.25):0;
        $left=max(0,(float)$f['left']+((float)$f['first']<0?(float)$f['first']:0));$right=max(0,(float)$f['right']);
        $widthPt=max(80,$widthMm/25.4*72);$limit=$widthPt*0.7;if($left+$right+$hanging>$limit){$left=0;$right=0;$hanging=min($hanging,25);}
        $body='';
        if(isset($f['runs_text'])&&$text===$f['runs_text']&&!isset($b['style'])&&!empty($f['runs'])){
            if($marker===''&&$prefix!=='')$body=self::span($prefix,$f);
            $strip=$marker!==''&&$prefix!==$marker?mb_strlen($marker):0;
            $runs=[];foreach($f['runs']as$r){$style=$r;unset($style['text']);$last=count($runs)-1;$previous=$last>=0?$runs[$last]:[];unset($previous['text']);if($last>=0&&$previous===$style)$runs[$last]['text'].=$r['text'];else$runs[]=$r;}
            foreach($runs as$r){$value=$r['text'];if($strip>0){$length=mb_strlen($value);$value=mb_substr($value,min($strip,$length));$strip=max(0,$strip-$length);}$body.=self::span($value,$r);}
        }else $body=self::span($marker!==''?mb_substr($text,mb_strlen($marker)):$text,$f);
        // Short bold labels already live in their own grid column. Avoid a second,
        // nested four-column grid squeezing words such as "Pengadaan" in narrow cells.
        if($inCell&&!empty($f['bold'])&&$marker!==''&&$widthMm<65)return '<p align="'.$align.'" style="'.$base.'">'.self::span($text,$f).'</p>';
        $indent=$marker===''&&(float)$f['first']>0?'text-indent:'.min(110,(float)$f['first']).'pt;':'';
        $body='<p align="'.$align.'" style="'.$base.$indent.'">'.$body.'</p>';
        $gap=static function(float $pt):string{return $pt>0?'<tr><td colspan="4" style="font-size:'.$pt.'pt;line-height:1;">&#160;</td></tr>':'';};
        $html='<table border="0" cellpadding="0" cellspacing="0" width="100%" nested="true">'.$gap(min(24,max(0,(float)$f['before']))).'<tr>';
        $pct=static fn(float $pt)=>max(0.1,$pt/$widthPt*100);
        $html.='<td width="'.$pct($left).'%"></td><td width="'.$pct($hanging).'%" style="'.$base.'">'.($marker!==''?self::span(trim($marker),$f):'').'</td>';
        $bodyWidth=100-$pct($left)-$pct($hanging)-$pct($right);
        $html.='<td width="'.$bodyWidth.'%" style="'.$base.'">'.$body.'</td><td width="'.$pct($right).'%"></td></tr>'.$gap(min(24,max(0,(float)$f['after']))).'</table>';
        return$html;
    }
    private static function plain(array $blocks):string
    {
        $parts=[];foreach($blocks as$b){if($b['type']==='paragraph')$parts[]=$b['text'];else foreach($b['rows']as$r)foreach($r as$c)$parts[]=self::plain($c['blocks']);}return implode(' ',$parts);
    }
    private static function signature(array $b):bool
    {
        if($b['type']!=='table')return false;
        if(!empty($b['signature_group']))return true;
        $text=self::plain([$b]);
        return count($b['rows'])<=2&&mb_strlen($text)<1400&&preg_match('/tanda tangan|\bttd\b|untuk dan atas nama|ditetapkan oleh|tim pengawas|ketua tim|pejabat pembuat komitmen|pimpinan pelaksana/iu',$text);
    }
    private static function keepWithNext(array $b):bool
    {
        if($b['type']!=='paragraph')return false;$f=self::fmt($b);$text=trim($b['text']);
        return !empty($f['keep_next'])||(!empty($f['bold'])&&$text!==''&&mb_strlen($text)<180&&str_word_count($text)<20&&!preg_match('/[.;:]$/u',$text));
    }
    private static function signatureCell(array $cell):bool
    {
        $text=self::plain($cell['blocks']);
        return mb_strlen($text)<700&&preg_match('/pejabat pembuat komitmen|pimpinan pelaksana|ketua.*(?:lembaga|tim|pelaksana)|tim persiapan|tim pengawas/iu',$text);
    }

    private static function letterMetadata(array $table):bool
    {
        $labels=[];
        foreach($table['rows'] as $row){
            if(isset($row[0],$row[1])&&trim(self::plain($row[1]['blocks']))===':'){
                $labels[]=mb_strtolower(trim(self::plain($row[0]['blocks'])));
            }
        }
        return in_array('nomor',$labels,true)&&(in_array('perihal',$labels,true)||in_array('hal',$labels,true));
    }

    private static function printingBlocks(array $blocks):array
    {
        return array_values(array_filter($blocks,static fn(array $block):bool =>
            $block['type']!=='paragraph'||
            !preg_match('/^\s*(?:[A-Z]\.\s*)?(?:RANCANGAN\s+[-–—]\s+\S|DRAFT?(?:\s*$|\s+[-–—]\s+\S)|(?:CONTOH\s*)+\s*$)/iu',$block['text'])
        ));
    }

    private static function shortGrid(array $table):bool
    {
        $count=count($table['rows']);
        return $count>=2&&$count<=4&&mb_strlen(self::plain([$table]))<=1050;
    }

    private static function normalizeRecipient(array $rows):array
    {
        $recipient=null;$looseLabel=false;
        foreach($rows as $ri=>$row)foreach($row as $ci=>$cell)foreach($cell['blocks'] as $bi=>$block){
            if($block['type']!=='paragraph')continue;
            if(preg_match('/^\s*Kepada(?:\s|$)/iu',$block['text']))$recipient??=[$ri,$ci,$bi];
            if(preg_match('/^\s*Yth\.?\s*$/iu',$block['text']))$looseLabel=[$ri,$ci,$bi];
        }
        if($recipient!==null&&$looseLabel!==false){
            [$ri,$ci,$bi]=$recipient;
            $b=&$rows[$ri][$ci]['blocks'][$bi];
            $b['text']=preg_replace('/^\s*Kepada/iu','Yth.',$b['text']);
            unset($b);
            $rows[$ri][$ci]['blocks']=array_values(array_filter($rows[$ri][$ci]['blocks'],static fn(array $block):bool=>
                $block['type']!=='paragraph'||trim($block['text'])!==''
            ));
            [$ri,$ci,$bi]=$looseLabel;
            $rows[$ri][$ci]['blocks'][$bi]['text']='';
        }
        foreach($rows as $row)foreach($row as $cell)if(!empty($cell['word_cell']['vmerge']))return $rows;
        return array_values(array_filter($rows,static fn(array $row):bool=>trim(self::plain([['type'=>'table','rows'=>[$row]]]))!==''));
    }

    public static function html(array $blocks,array $context=[],bool $cell=false):string
    {
        $html='';$empty=0;$previousAfter=0;$last=count($blocks)-1;
        // Ignore trailing source page breaks/empty paragraphs instead of creating blank pages.
        while($last>=0&&$blocks[$last]['type']==='paragraph'&&trim($blocks[$last]['text'])==='')$last--;
        foreach($blocks as$i=>$b){if($i>$last)break;
            if($b['type']==='paragraph'){
                if(trim($b['text'])===''){if(++$empty>(!empty($context['_signature_space'])?5:2))continue;}else$empty=0;
                if(preg_match('/^\s*\[(?:Kop Surat|Logo)[^\]]*\]\s*$/iu',$b['text'])){
                    if(str_contains(mb_strtolower($b['text']),'logo'))continue;
                    $b['text']=$context['nama_opd']??'';$b['align']='center';$b['style']=['bold'];
                }
                $f=self::fmt($b);$b['word_format']=array_replace($f,['before'=>max(0,(float)$f['before']-$previousAfter)]);$previousAfter=(float)$f['after'];$html.=self::paragraph($b,(float)($context['_content_width_mm']??160),!empty($context['_signature_space']),$cell);continue;
            }
            $empty=0;$previousAfter=0;
            if(($b['layout']??'')==='spk_signature'){
                $columns=[];
                foreach($b['rows'][0] as $cell){
                    $parts=array_column($cell['blocks'],'text');
                    $columns[]=[
                        'heading'=>nl2br(self::escape($parts[0]??''),false),
                        'name'=>$parts[1]??'',
                        'details'=>implode('<br>',array_map([self::class,'escape'],array_slice($parts,2))),
                    ];
                }
                $html.='<p style="font-size:9pt;">&#160;</p><div style="font-family:arial_tata_naskah;font-size:11pt;">'.
                    ProcurementDocumentFormatService::signatureColumns($columns).'</div>';
                continue;
            }
            $widths=$b['column_widths']??[];$columns=max(array_map(fn($row)=>array_sum(array_column($row,'colspan')),$b['rows'])?:[1]);
            if(count($widths)!==$columns||array_sum($widths)<=0)$widths=array_fill(0,$columns,100/$columns);
            $total=array_sum($widths);$widths=array_map(fn($v)=>max(0.2,(float)$v)/$total*100,$widths);
            $table=$b['word_table']??[];
            $letterMetadata=self::letterMetadata($b);
            $oneSignatureRow=count($b['rows'])===1||
                (count($b['rows'])===2&&trim(self::plain([['type'=>'table','rows'=>[$b['rows'][1]]]]))==='');
            $letterSignature=$oneSignatureRow&&self::signature($b)&&
                !preg_match('/\b(?:no\.|kolom|tanda tangan)\b/iu',self::plain([$b]));
            $presentationOnly=$letterMetadata||$letterSignature;
            $borderless=($b['borderless']??false)||$presentationOnly;
            if($letterMetadata)$b['rows']=self::normalizeRecipient($b['rows']);
            if($letterSignature&&!$cell){
                $html.='<p style="font-size:9pt;line-height:1;">&#160;</p>';
                if($columns===1){
                    $widths=[53,47];
                    foreach($b['rows'] as &$row)array_unshift($row,['colspan'=>1,'blocks'=>[]]);
                    unset($row);
                }
            }
            $style='border-collapse:collapse;';
            $keepGrid=!$borderless&&self::shortGrid($b);
            $html.='<table cellpadding="'.($borderless?'0':'2').'" cellspacing="0" border="0" width="100%" style="'.$style.'"'.(self::signature($b)||$keepGrid?' nobr="true"':'').'>';
            $active=[];$skip=[];$spans=[];
            foreach($b['rows']as$ri=>$row){$col=0;foreach($row as$ci=>$c){$n=(int)($c['colspan']??1);$merge=$c['word_cell']['vmerge']??null;
                if($merge==='continue'&&isset($active[$col])){[$sr,$sc]=$active[$col];$spans[$sr][$sc]=($spans[$sr][$sc]??1)+1;$skip[$ri][$ci]=true;}elseif($merge==='restart')$active[$col]=[$ri,$ci];else unset($active[$col]);$col+=$n;}}
            foreach($b['rows']as$ri=>$row){
                $rowText=self::plain([['type'=>'table','rows'=>[$row]]]);$html.='<tr'.((!$borderless||self::signature($b))?' nobr="true"':'').'>'; $col=0;
                foreach($row as$ci=>$c){$span=max(1,(int)($c['colspan']??1));$width=array_sum(array_slice($widths,$col,$span));$col+=$span;if(isset($skip[$ri][$ci]))continue;
                    $cs='vertical-align:'.(($c['word_cell']['valign']??'top')==='center'?'middle':($c['word_cell']['valign']??'top')).';';
                    $borders=($table['borders']??[]);$borders=array_replace($borders,$c['word_cell']['borders']??[]);
                    if(!$presentationOnly)foreach(['top','bottom','left','right']as$edge){$v=$borders[$edge]??($borderless?['style'=>'none']:['style'=>'single','size'=>0.5,'color'=>'000000']);if(!in_array($v['style'],['none','nil'],true))$cs.='border-'.$edge.':'.max(0.25,(float)($v['size']??0.5)).'pt solid #'.(preg_match('/^[0-9a-f]{6}$/i',$v['color']??'')?$v['color']:'000000').';';}
                    $html.='<td width="'.$width.'%" colspan="'.$span.'"'.(isset($spans[$ri][$ci])?' rowspan="'.$spans[$ri][$ci].'"':'').' style="'.$cs.'">'.self::html($c['blocks'],array_replace($context,['_content_width_mm'=>($context['_content_width_mm']??160)*$width/100,'_signature_space'=>self::signature($b)||self::signatureCell($c)]),true).'</td>';
                }$html.='</tr>';
            }$html.='</table>';
        }
        return$html;
    }

    private static function makePdf(array $d,array $setup,array $page):TCPDF
    {
        $data=is_string($d['data_isian']??null)?json_decode($d['data_isian'],true):($d['data_isian']??[]);
        // Paper, margins, header and footer follow the OPD Page Setup.
        $pdf=PageSetupService::createPdf($setup,$d['orientasi']??'P');PageSetupService::applyPdf($pdf,$setup);$pdf->setCellPaddings(0,0,0,0);$pdf->setCellHeightRatio(1.0);
        $fontdir=dirname(__DIR__,2).'/resources/fonts/swakelola/';foreach([''=>'helveticaneue','B'=>'helveticaneueb','I'=>'helveticaneuei','BI'=>'helveticaneuebi']as$style=>$file)$pdf->AddFont('helveticaneue',$style,$fontdir.$file.'.php');
        foreach(json_decode(file_get_contents($fontdir.'families.json'),true)as$family=>$files){$alias=$family==='Book Antiqua'?'bookantiqua':'timesnewroman';foreach($files as$style=>$file)$pdf->AddFont($alias,$style,$fontdir.$file.'.php');}
        $pdf->SetTitle($d['judul']??'Dokumen Swakelola');$pdf->SetCreator('seSendok — TCPDF');$pdf->setFontSubsetting(true);$pdf->SetFont('arial_tata_naskah','',11);$pdf->setHtmlVSpace(['p'=>[0=>['h'=>0,'n'=>0],1=>['h'=>0,'n'=>0]]]);return$pdf;
    }
    private static function flowContainer(array $b):bool
    {
        if(!empty($b['keep_together']))return false;
        if($b['type']!=='table'||empty($b['rows'])||count(array_filter($b['rows'],static fn($row)=>count($row)!==1)))return false;
        foreach($b['rows']as$row)foreach($row[0]['blocks']as$child)if($child['type']==='table')return true;
        return mb_strlen(self::plain([$b]))>1200;
    }
    private static function writeContainer(TCPDF $pdf,array $b,array $context):void
    {
        // A Word frame is a flowing container, not one enormous unbreakable TCPDF row.
        // Keeping paragraphs as independent blocks avoids nested-table overlap on page breaks.
        $blocks=[];foreach($b['rows']as$row)foreach($row as$cell)array_push($blocks,...$cell['blocks']);
        $m=$pdf->getMargins();$frame=!($b['borderless']??false);$startPage=$pdf->getPage();$startY=$pdf->GetY();
        $pdf->SetMargins($m['left']+1,$m['top'],$m['right']+1);$pdf->SetXY($m['left']+1,$startY+1);
        self::write($pdf,$blocks,array_replace($context,['_content_width_mm'=>($context['_content_width_mm']??160)-2]));
        $endPage=$pdf->getPage();$endY=$pdf->GetY()+1;$pdf->SetMargins($m['left'],$m['top'],$m['right'],true);
        if($frame){
            for($page=$startPage;$page<=$endPage;$page++){$pdf->setPage($page);$top=$page===$startPage?$startY:$m['top'];$bottom=$page===$endPage?$endY:$pdf->getPageHeight()-$pdf->getBreakMargin();$pdf->SetLineWidth(0.15);$pdf->Rect($m['left'],$top,$pdf->getPageWidth()-$m['left']-$m['right'],max(0.1,$bottom-$top));}
        }
        $pdf->setPage($endPage);$pdf->SetXY($m['left'],$endY);
    }
    private static function writeSections(TCPDF $pdf,array $b,array $context):void
    {
        $m=$pdf->getMargins();$w=$pdf->getPageWidth()-$m['left']-$m['right'];
        $widths=$b['column_widths']??[28,72];$labelW=$w*(float)$widths[0]/max(1,array_sum($widths));$gap=3;
        foreach($b['rows']as$row){
            if($pdf->GetY()>$pdf->getPageHeight()-$pdf->getBreakMargin()-30)$pdf->AddPage();
            $page=$pdf->getPage();$y=$pdf->GetY();
            // Measure/draw the narrow heading independently. The body flows normally over pages.
            $label=self::html($row[0]['blocks'],array_replace($context,['_content_width_mm'=>$labelW-$gap]));
            $pdf->writeHTMLCell($labelW-$gap,0,$m['left'],$y,$label,0,1,false,true,'',true);$labelEnd=$pdf->GetY();
            $pdf->setPage($page);$pdf->SetMargins($m['left']+$labelW,$m['top'],$m['right'],true);$pdf->SetXY($m['left']+$labelW,$y);
            self::write($pdf,$row[1]['blocks'],array_replace($context,['_content_width_mm'=>$w-$labelW,'_flow_left_mm'=>$m['left']+$labelW,'_flow_right_mm'=>$m['right']]));
            $endPage=$pdf->getPage();$endY=$pdf->GetY();$pdf->SetMargins($m['left'],$m['top'],$m['right'],true);
            $pdf->SetXY($m['left'],($endPage===$page?max($labelEnd,$endY):$endY)+3);
        }
    }
    private static function write(TCPDF $pdf,array $blocks,array $context):void
    {
        // Keep signatures with the closing paragraph, while allowing long contract bodies to flow.
        $previousAfter=0;
        for($i=0;$i<count($blocks);$i++){
            if(($blocks[$i]['layout']??'')==='kak_sections'){self::writeSections($pdf,$blocks[$i],$context);$previousAfter=0;continue;}
            if(!empty($blocks[$i]['official_letterhead'])){
                OfficialLetterheadPdfService::draw($pdf,$context);$previousAfter=0;continue;
            }
            if(!empty($blocks[$i]['organization_logo'])){
                self::organizationLetterhead($pdf,$blocks[$i]);
                $previousAfter=0;
                continue;
            }
            $heading=$blocks[$i];$hf=$heading['word_format']??[];
            if(!empty($hf['page_break_before'])&&$pdf->GetY()>$pdf->getMargins()['top']+1){
                $pdf->AddPage();
                $previousAfter=0;
            }
            if(self::keepWithNext($heading)){
                $next=$i+1;while(isset($blocks[$next])&&$blocks[$next]['type']==='paragraph'&&trim($blocks[$next]['text'])==='')$next++;
                if(isset($blocks[$next])&&$blocks[$next]['type']==='table'){
                    $sample=$blocks[$next];
                    if(!self::shortGrid($sample))$sample['rows']=array_slice($sample['rows'],0,2);
                    $probe=clone $pdf;$start=$probe->getPage();$y=$probe->GetY();
                    $probe->writeHTML('<table border="0" cellpadding="0" nobr="true"><tr><td>'.self::html([$heading,$sample],$context).'</td></tr></table>',true,false,true,false,'');
                    if($probe->getPage()>$start&&$y>$pdf->getMargins()['top']+1)$pdf->AddPage();unset($probe);
                }
            }
            $b=$blocks[$i];if($b['type']==='paragraph'){$f=self::fmt($b);$b['word_format']=array_replace($f,['before'=>max(0,(float)$f['before']-$previousAfter)]);$previousAfter=(float)$f['after'];}else $previousAfter=0;if($b['type']==='paragraph'&&trim($b['text'])===''){
                // Only explicit, small ink space; no inherited empty row/paragraph height.
                $n=1;while(isset($blocks[$i+1])&&$blocks[$i+1]['type']==='paragraph'&&trim($blocks[$i+1]['text'])===''){$i++;$n++;}
                if($i<count($blocks)-1)$pdf->Ln(min(5,$n*2));continue;
            }
            if(self::flowContainer($b)){self::writeContainer($pdf,$b,$context);$previousAfter=0;continue;}
            if(isset($context['_flow_left_mm'])&&$b['type']==='table'&&count($b['rows'])>1&&empty($context['_flow_grid_chunk'])){
                $chunks=[array_slice($b['rows'],0,2)];foreach(array_slice($b['rows'],2)as$row)$chunks[]=[$row];
                foreach($chunks as$rows){$part=$b;$part['rows']=$rows;self::write($pdf,[$part],array_replace($context,['_flow_grid_chunk'=>true]));}
                continue;
            }
            if($b['type']==='table'&&count($b['rows'])>1){
                $header=self::plain([['type'=>'table','rows'=>[$b['rows'][0]]]]);
                if(mb_strlen($header)<240&&preg_match('/\b(?:No\.?|Unsur Evaluasi|Kriteria|Uraian|Volume|Jabatan|Nama|Tanggal)\b/iu',$header)){
                    // Probe the first two rows on a clone: never leave a grid header alone.
                    $sample=$b;
                    if(!self::shortGrid($sample))$sample['rows']=array_slice($b['rows'],0,2);
                    $probe=clone $pdf;$start=$probe->getPage();$y=$probe->GetY();
                    $probe->writeHTML(self::html([$sample],$context),true,false,true,false,'');
                    $m=$pdf->getMargins();
                    if($probe->getPage()>$start&&$y>$m['top']+1)$pdf->AddPage();
                    unset($probe);
                }
            }
            $group=[$b];$j=$i+1;
            // Word's keep-with-next applies to headings, not to an entire chapter.
            if(self::keepWithNext($b)){
                while(isset($blocks[$j])&&$j-$i<8){
                    $next=$blocks[$j];
                    if($next['type']!=='paragraph'||mb_strlen($next['text'])>2200)break;
                    $group[]=$next;$j++;
                    if(trim($next['text'])!==''&&!self::keepWithNext($next))break;
                }
                if(count($group)>1)$i=$j-1;
            }
            $next=$blocks[$j]??null;
            if($b['type']==='paragraph'&&(preg_match('/\bdemikian\b/iu',$b['text'])||($next&&self::signature($next)))){
                while(isset($blocks[$j])){$next=$blocks[$j];
                    // Word may contain many empty spacer paragraphs before signatures.
                    // Scan past all of them without losing the closing/signature association.
                    if($next['type']==='paragraph'&&trim($next['text'])===''){if(count($group)<3)$group[]=$next;$j++;continue;}
                    if(self::signature($next)){$group[]=$next;$i=$j;break;}
                    break;
                }
            }
            $html=self::html($group,$context);
            // TCPDF may repeat part of a nested paragraph row when it splits at a page edge.
            // Ordinary paragraphs fit a fresh OPD page; keep each intact, oversized text may flow.
            if(count($group)>1||!empty($context['_flow_grid_chunk'])||($b['type']==='paragraph'&&mb_strlen($b['text'])<4500))$html='<table border="0" cellpadding="0" width="100%" nobr="true"><tr><td>'.$html.'</td></tr></table>';
            if(isset($context['_flow_left_mm'])){
                $left=(float)$context['_flow_left_mm'];$right=(float)$context['_flow_right_mm'];$top=$pdf->getMargins()['top'];
                $pdf->SetMargins($left,$top,$right,true);$pdf->SetX($left);
                $probe=clone $pdf;$page=$probe->getPage();$y=$probe->GetY();$probe->writeHTML($html,true,false,true,false,'');
                if($probe->getPage()>$page&&$y>$top+1){$pdf->AddPage();$pdf->SetMargins($left,$top,$right,true);$pdf->SetX($left);}unset($probe);
            }elseif(count($group)>1){
                // Nested nobr tables can still move only the signature table in TCPDF.
                // Preflight the whole group so its closing paragraph moves with it.
                $probe=clone $pdf;$page=$probe->getPage();$y=$probe->GetY();$probe->writeHTML($html,true,false,true,false,'');
                if($probe->getPage()>$page&&$y>$pdf->getMargins()['top']+1)$pdf->AddPage();unset($probe);
            }
            $pdf->writeHTML($html,empty($context['_flow_grid_chunk']),false,true,false,'');
        }
    }
    private static function organizationLetterhead(TCPDF $pdf,array $block):void
    {
        $m=$pdf->getMargins();
        $width=$pdf->getPageWidth()-$m['left']-$m['right'];
        $y=$pdf->GetY();
        $file=(string)$block['organization_logo'];
        $path=preg_match('/^[a-z0-9-]+\.png$/D',$file)
            ?OfficialLetterheadPdfService::imagePath('public/assets/img/swakelola/'.$file):null;
        $logoWidth=$path?min(31,$width/4):0;
        if($path)OfficialLetterheadPdfService::image($pdf,$path,$m['left'],$y,$logoWidth);
        $textLeft=$m['left']+($logoWidth?$logoWidth+4:0);
        $textWidth=$width-($textLeft-$m['left']);
        [$name,$address]=array_pad(explode("\n",$block['text'],2),2,'');
        $pdf->SetFont('arial_tata_naskah','B',13);
        $pdf->MultiCell($textWidth,6,$name,0,'C',false,1,$textLeft,$y+1);
        $pdf->SetFont('arial_tata_naskah','',9);
        $pdf->MultiCell($textWidth,5,$address,0,'C',false,1,$textLeft);
        $ruleY=max($pdf->GetY()+2,$y+18);
        $pdf->SetLineWidth(.35);
        $pdf->Line($m['left'],$ruleY,$m['left']+$width,$ruleY);
        $pdf->SetXY($m['left'],$ruleY+5);
        $pdf->SetFont('arial_tata_naskah','',11);
    }

    private static function scheduledDocument(array $document):array
    {
        $data=$document['data_isian']??[];
        if(is_string($data))$data=json_decode($data,true)??[];
        return $data['jadwal_dokumen']??[];
    }

    private static function standardParagraph(string $text,string $align='left',bool $bold=false,int $size=11):array
    {
        return ['type'=>'paragraph','text'=>$text,'align'=>$align,'style'=>$bold?['bold']:[],
            'word_format'=>['font'=>'Arial','size'=>$size,'line_height'=>1.14,'after'=>4]];
    }

    private static function outerFrameContent(array $blocks):array
    {
        $flat=[];
        foreach($blocks as $block){
            if(self::flowContainer($block)&&empty($block['layout'])){
                foreach($block['rows'] as $row)array_push($flat,...$row[0]['blocks']);
            }else{
                $flat[]=$block;
            }
        }
        return $flat;
    }

    private static function standardizedSignature(array $block,array $contract):?array
    {
        if(!self::signature($block)||count($block['rows'][0])<2)return null;
        $cells=[];
        foreach($block['rows'][0] as $cell){
            $parts=[];
            foreach($cell['blocks'] as $b){
                if($b['type']!=='paragraph')return null;
                if(trim($b['text'])!=='')$parts[]=trim($b['text']);
            }
            if(!$parts)continue;
            $identity=null;
            foreach($parts as $index=>$line){
                if(preg_match('/^(?:Pejabat Pembuat Komitmen|Pejabat Penandatangan Kontrak|(?:Tim|Ketua|Pimpinan) (?:Tim )?(?:Pelaksana|Persiapan|Pengawas))\b/iu',$line)){
                    $identity=$index;
                    break;
                }
            }
            if($identity===null)return null;
            $heading=implode("\n",array_slice($parts,0,$identity+1));
            $name=$parts[$identity+1]??'';
            $details=array_slice($parts,$identity+2);
            if(preg_match('/Pejabat (?:Pembuat Komitmen|Penandatangan Kontrak)/iu',$parts[$identity])){
                $name=$contract['nama_ppk_resmi']??$name;
                $nip=trim((string)($contract['nip_ppk_resmi']??''));
                $rank=trim((string)($contract['pangkat_ppk']??''));
                if($nip!=='')$details=array_values(array_filter($details,static fn(string $line):bool=>!preg_match('/^NIP\b/i',$line)));
                if($rank!=='')$details=array_values(array_filter($details,static fn(string $line):bool=>
                    mb_strtolower($line)!==mb_strtolower($rank)&&!preg_match('/^(?:Pembina|Penata|Pengatur|Juru)\b.*\b[IV]+\s*\//iu',$line)));
                $details=array_merge(array_filter([$nip!==''?'NIP '.$nip:'',$rank]),$details);
            }
            $cells[]=['colspan'=>1,'blocks'=>array_map(static fn(string $line):array=>self::standardParagraph($line,'center'),[$heading,$name,...$details])];
        }
        if(count($cells)!==2)return null;
        return ['type'=>'table','layout'=>'spk_signature','signature_group'=>true,'borderless'=>true,
            'column_widths'=>[50,50],'rows'=>[$cells]];
    }

    private static function officialMinutes(array $blocks,array $document,array $contract,string $date):array
    {
        $titlePosition=null;
        foreach(array_slice($blocks,0,12,true) as $index=>$block){
            if($block['type']==='paragraph'&&preg_match('/^BERITA ACARA\b/iu',trim($block['text']))){
                $titlePosition=$index;
                break;
            }
        }
        if($titlePosition===null)return $blocks;
        $title=mb_strtoupper(trim(preg_replace('/\s+/u',' ',$blocks[$titlePosition]['text'])));
        $header=self::standardParagraph('');
        $header['official_letterhead']=true;
        $result=[$header,self::standardParagraph($title,'center',true,13)];
        $number=trim((string)($document['nomor_dokumen']??''));
        if($number!=='')$result[]=self::standardParagraph('Nomor '.$number,'center',false,10);
        if($date!=='')$result[]=self::standardParagraph($date,'center',false,10);
        $identity=[];
        $flushIdentity=static function()use(&$identity,&$result):void{
            if(!$identity)return;
            $result[]=['type'=>'table','borderless'=>true,'column_widths'=>[28,3,69],'rows'=>$identity];
            $identity=[];
        };
        $closingSignature=null;
        $content=array_slice($blocks,$titlePosition+1);
        foreach($content as $i=>$b){
            if($b['type']==='table'){
                $flushIdentity();
                $signature=self::standardizedSignature($b,$contract);
                if($signature&&count($content)-$i<=4){$closingSignature=$signature;continue;}
                $result[]=$signature??$b;
                continue;
            }
            $text=trim($b['text']);
            if($text===''||($number!==''&&preg_match('/^Nomor\s*:?\s*'.preg_quote($number,'/').'[.\s]*$/iu',$text)))continue;
            if(preg_match('/^(Paket Pengadaan|Instansi Penanggung Jawab Anggaran|Tahun Anggaran|Sasaran\/Output)\s*:\s*(\S.*)$/isu',$text,$matches)){
                $label=match(mb_strtolower($matches[1])){
                    'sasaran/output'=>'Keluaran',
                    'instansi penanggung jawab anggaran'=>'Instansi',
                    default=>$matches[1],
                };
                $identity[]=array_map(static fn(string $value):array=>['colspan'=>1,'blocks'=>[self::standardParagraph($value)]],
                    [$label,':',$matches[2]]);
                continue;
            }
            $flushIdentity();
            if(preg_match('/^Rancangan\s+(rapat|reviu|negosiasi)\b/iu',$text)){
                $text=preg_replace('/^Rancangan\s+/iu','Berita acara ini memuat pokok ',$text);
                $text=preg_replace('/\s+untuk:\s*$/iu',' untuk paket berikut.',$text);
            }
            $text=preg_replace('/^Skema pembayaran dalam rancangan\.\s*/iu','Ketentuan pembayaran. ',$text);
            $b['text']=$text;
            $b['align']=($b['align']??'')==='center'?'center':'justify';
            $b['word_format']=array_replace(self::fmt($b),['before'=>0,'after'=>5,'first'=>0,'left'=>0,'right'=>0,'line_height'=>1.14]);
            $result[]=$b;
        }
        $flushIdentity();
        if($closingSignature)$result[]=$closingSignature;
        return $result;
    }

    private static function documentBlocks(array $section,array $document,array $reference,array $contract,bool $firstSection):array
    {
        $blocks=is_string($section['isi'])?json_decode($section['isi'],true,512,JSON_THROW_ON_ERROR):$section['isi'];
        $blocks=self::printingBlocks(self::outerFrameContent(self::decorate($document['kode_dokumen']??'',$blocks,$reference)));
        if(!$firstSection)return $blocks;
        $schedule=self::scheduledDocument($document);
        $date=(string)($document['tanggal_dokumen']??'');
        $value=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        $months=['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        $display=$value&&$value->format('Y-m-d')===$date?$value->format('j').' '.$months[(int)$value->format('n')-1].' '.$value->format('Y'):'';
        $planned=($schedule['sumber']??(($document['status']??'DRAFT')==='DRAFT'?'rencana':'tercatat'))==='rencana';
        $dateLabel=$display!==''?($planned?'Tanggal rencana: ':'Tanggal dokumen: ').$display:'';
        $minutes=self::officialMinutes($blocks,$document,$contract,$dateLabel);
        if($minutes!==$blocks)return $minutes;
        $companyCode=preg_match('/^SW_III_(?:02_(?:03|04|05|09|10)|05_0[123])$/D',(string)($document['kode_dokumen']??''));
        $company=trim((string)($contract['nama_penyedia_resmi']??$contract['nama_penyedia']??''));
        if($companyCode&&mb_strtolower($company)==='lembaga cendekia cipta buana'&&empty($blocks[0]['organization_logo'])){
            foreach(array_slice($blocks,0,4,true) as $i=>$block){
                if($block['type']!=='paragraph')continue;
                if(str_starts_with(mb_strtolower(trim($block['text'])),mb_strtolower($company))){
                    unset($blocks[$i]);
                    break;
                }
            }
            $heading=self::standardParagraph(mb_strtoupper($company)."\n".($contract['alamat_penyedia']??''),'center');
            $heading['organization_logo']='cendekia-cipta-buana.png';
            array_unshift($blocks,$heading);
        }
        if($display==='')return $blocks;
        foreach($blocks as &$block){
            if(!empty($block['letter_date'])){
                $place=trim((string)($block['letter_place']??''));
                if($place===''&&preg_match('/^([^,\n]+),/u',$block['text'],$matches))$place=$matches[1];
                $block['text']=($place!==''?$place.', ':'').$display.($planned?' (rencana)':'');
                return $blocks;
            }
        }
        unset($block);
        if(!$schedule)return $blocks;
        $afterHeading=!empty($blocks[0]['official_letterhead'])||!empty($blocks[0]['organization_logo']);
        array_splice($blocks,$afterHeading?1:0,0,[[
            'type'=>'paragraph','align'=>'right','text'=>$dateLabel,
            'word_format'=>['size'=>9,'after'=>3],
        ]]);
        return $blocks;
    }

    private static function writeSchedule(TCPDF $pdf,array $documents,array $contract):void
    {
        $pdf->AddPage();
        $font='arial_tata_naskah';
        $pdf->SetFont($font,'B',12);
        $pdf->MultiCell(0,6,'JADWAL DAN KELENGKAPAN DOKUMEN SWAKELOLA',0,'C');
        $pdf->SetFont($font,'',10);
        $pdf->MultiCell(0,5,(string)($contract['uraian_kontrak']??''),0,'C');
        $pdf->Ln(3);
        $pdf->setCellHeightRatio(1.08);
        $pdf->SetFont($font,'',8.2);
        $headings=['No.','Nama Dokumen','Hari / Tanggal','Nomor','Keterangan'];
        $widths=[5,44,18,20,13];
        $cell=static function(string $text,int $column)use($widths):string{
            $align=in_array($column,[0,4],true)?' align="center"':'';
            return '<td width="'.$widths[$column].'%"'.$align.'>'.self::escape($text).'</td>';
        };
        $html='<table width="100%" border="1" cellpadding="1.4"><thead><tr style="font-weight:bold;">';
        foreach($headings as $i=>$heading)$html.=$cell($heading,$i);
        $html.='</tr></thead><tbody>';
        $days=['Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'];
        $months=['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        $package=(string)($contract['uraian_kontrak']??'');
        foreach($documents as $i=>$d){
            $title=(string)($d['judul']??$d['nama_master']??'');
            if($package!==''&&str_ends_with($title,' — '.$package))$title=mb_substr($title,0,-mb_strlen(' — '.$package));
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',(string)($d['tanggal_dokumen']??''));
            $when=$date?$days[(int)$date->format('N')-1].', '.$date->format('j').' '.$months[(int)$date->format('n')-1].' '.$date->format('Y'):'Belum diisi';
            $number=trim((string)($d['nomor_dokumen']??''))?:'—';
            $html.='<tr nobr="true">';
            foreach([(string)($i+1),$title,$when,$number,'Ada'] as $column=>$value)$html.=$cell($value,$column);
            $html.='</tr>';
        }
        $pdf->writeHTML($html.'</tbody></table>',true,false,true,false,'');
        $pdf->Ln(2);
        $pdf->MultiCell(0,4,'Keterangan “Ada” menunjukkan dokumen tersimpan di seSendok.',0,'L');
        if(!empty($contract['nama_ppk_resmi'])){
            $nip=trim((string)($contract['nip_ppk_resmi']??''));
            $rank=trim((string)($contract['pangkat_ppk']??''));
            $details=implode('<br>',array_filter([$nip!==''?'NIP '.self::escape($nip):'',self::escape($rank)]));
            $pdf->Ln(1);
            $pdf->writeHTML(ProcurementDocumentFormatService::signatureColumns([
                ['heading'=>'','name'=>''],
                ['heading'=>'Pejabat Pembuat Komitmen','name'=>$contract['nama_ppk_resmi'],'details'=>$details],
            ]),true,false,true,false,'');
        }
    }

    public static function renderBundle(array $documents,array $c,array $user,array $setup,bool $includeSchedule=false):string
    {
        if(!$documents)throw new InvalidArgumentException('Belum ada dokumen Swakelola.');
        $first=$documents[0];$pdf=self::makePdf($first,$setup,[]);
        $pdf->SetTitle('Swakelola - '.($c['uraian_kontrak']??''));
        (new ProcurementFixedPdfService($user))->cover($pdf,$c,$setup);
        if($includeSchedule){
            $chronological=$documents;
            usort($chronological,static fn(array $a,array $b):int=>
                [empty($a['tanggal_dokumen']),$a['tanggal_dokumen']??'',$a['kode_dokumen']]<=>
                [empty($b['tanggal_dokumen']),$b['tanggal_dokumen']??'',$b['kode_dokumen']]);
            self::writeSchedule($pdf,$chronological,$c);
            if(array_filter($documents,[self::class,'scheduledDocument']))$documents=$chronological;
        }
        foreach($documents as$d){
            // Each document starts with the same TCPDF state as an individual print.
            PageSetupService::applyPdf($pdf,$setup);$pdf->setCellPaddings(0,0,0,0);$pdf->setCellHeightRatio(1.0);$pdf->SetFont('arial_tata_naskah','',11);
            $pdf->AddPage();$m=$pdf->getMargins();$context=$user+['_content_width_mm'=>$pdf->getPageWidth()-$m['left']-$m['right']];$ref=self::reference($d);
            foreach(array_values($d['sections']) as $i=>$section)self::write($pdf,self::documentBlocks($section,$d,$ref,$c,$i===0),$context);
        }
        return$pdf->Output('','S');
    }
    public static function render(array $d,array $c,array $user,array $setup):string
    {
        $ref=self::reference($d);$pdf=self::makePdf($d,$setup,$ref['page']??[]);$pdf->AddPage();$m=$pdf->getMargins();$user['_content_width_mm']=$pdf->getPageWidth()-$m['left']-$m['right'];
        foreach(array_values($d['sections']) as $i=>$section)self::write($pdf,self::documentBlocks($section,$d,$ref,$c,$i===0),$user);
        return$pdf->Output('','S');
    }
}
