<?php

/**
 * Builds the workbook and drawing parts together. Excel shapes and connectors
 * are serialized as DrawingML objects so the diagram remains editable.
 */
final class WorkflowExcel
{
  private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
  private const OFFICE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
  private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';
  private const XDR = 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing';
  private const DRAWING = 'http://schemas.openxmlformats.org/drawingml/2006/main';
  private const TYPE = 'application/vnd.openxmlformats-officedocument.';
  private const LABELS = [
    'start' => 'Mulai', 'event' => 'Event Antara', 'end' => 'Selesai', 'task' => 'Aktivitas',
    'user' => 'Tugas Pengguna', 'service' => 'Tugas Layanan', 'exclusive' => 'Gateway Eksklusif',
    'parallel' => 'Gateway Paralel', 'inclusive' => 'Gateway Inklusif', 'subprocess' => 'Subproses', 'pool' => 'Pool', 'lane' => 'Lajur',
    'group' => 'Grup', 'annotation' => 'Anotasi', 'artifact' => 'Artefak',
    'Transition' => 'Alur Urutan', 'MessageFlow' => 'Alur Pesan', 'Association' => 'Asosiasi',
  ];

  public static function export(string $title, array $canvases): string
  {
    $parts = [];
    $sheets = [];
    $contents = ['/xl/workbook.xml' => self::TYPE.'spreadsheetml.sheet.main+xml'];
    $elements = [['Diagram', 'ID', 'Nama', 'Tipe', 'X', 'Y', 'Dokumentasi']];
    $flows = [['Diagram', 'ID', 'Nama', 'Tipe', 'Dari', 'Ke', 'Kondisi', 'ID Sumber', 'ID Tujuan']];
    $next = 1;
    foreach ($canvases as $canvas) {
      $index = $next++;
      $sheets[] = $index === 1 ? 'Diagram' : 'Diagram '.$index;
      $name = count($canvases) === 1 ? $title : $canvas['title'];
      $visible = array_values(array_filter($canvas['bands'], static fn ($band) => $band['visible']));
      $objects = array_merge($visible, $canvas['nodes']);
      $drawing = new self($objects, $canvas['edges']);
      $parts["xl/drawings/drawing$index.xml"] = $drawing->drawing($visible, $canvas['nodes'], $canvas['edges']);
      $parts["xl/worksheets/sheet$index.xml"] = self::worksheet([[$name]], true);
      $parts["xl/worksheets/_rels/sheet$index.xml.rels"] = self::rels([['drawing', "../drawings/drawing$index.xml"]]);
      $contents["/xl/drawings/drawing$index.xml"] = self::TYPE.'drawing+xml';
      $byId = array_column($objects, 'name', 'id');
      foreach ($objects as $item) {
        [$x, $y, $width, $height] = $item['box'];
        $elements[] = [$name, $item['id'], $item['name'], self::LABELS[$item['kind']] ?? $item['kind'],
          $x + $width / 2, $y + $height / 2, $item['docs'] ?? ''];
      }
      foreach ($canvas['edges'] as $edge) {
        $flows[] = [$name, $edge['id'], $edge['name'], self::LABELS[$edge['kind']] ?? $edge['kind'],
          $byId[$edge['from']] ?? '', $byId[$edge['to']] ?? '', $edge['condition'], $edge['from'], $edge['to']];
      }
    }
    foreach (['Elemen' => $elements, 'Alur' => $flows] as $name => $rows) {
      $sheets[] = $name;
      $parts['xl/worksheets/sheet'.$next++.'.xml'] = self::worksheet($rows, false);
    }

    $relationships = $sheetList = [];
    foreach ($sheets as $offset => $name) {
      $n = $offset + 1;
      $sheetList[] = '<sheet name="'.$name.'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
      $relationships[] = ['worksheet', "worksheets/sheet$n.xml"];
      $contents["/xl/worksheets/sheet$n.xml"] = self::TYPE.'spreadsheetml.worksheet+xml';
    }
    $parts['xl/workbook.xml'] = '<workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::OFFICE
      .'"><bookViews><workbookView activeTab="0"/></bookViews><sheets>'.implode($sheetList).'</sheets></workbook>';
    $parts['xl/_rels/workbook.xml.rels'] = self::rels($relationships);
    $parts['_rels/.rels'] = self::rels([['officeDocument', 'xl/workbook.xml']]);
    $types = '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
      .'<Default Extension="xml" ContentType="application/xml"/>';
    foreach ($contents as $part => $type) $types .= '<Override PartName="'.$part.'" ContentType="'.$type.'"/>';
    $parts['[Content_Types].xml'] = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'.$types.'</Types>';
    return self::zip($parts);
  }

  private array $objects;
  private array $ids;
  private int $nextId;
  private float $x = 0;
  private float $y = 0;
  private float $scale = 1;

  private function __construct(array $objects, array $edges)
  {
    $this->objects = array_column($objects, null, 'id');
    $this->ids = [];
    $right = $bottom = 300;
    foreach ($objects as $index => $item) {
      $this->ids[$item['id']] = $index + 1;
      [$x, $y, $width, $height] = $item['box'];
      $this->x = min($this->x, $x - 45);
      $this->y = min($this->y, $y - 30);
      $right = max($right, $x + $width + 45);
      $bottom = max($bottom, $y + $height + 35);
    }
    foreach ($edges as $edge) {
      foreach ($edge['points'] as [$x, $y]) {
        $this->x = min($this->x, $x - 45);
        $this->y = min($this->y, $y - 30);
        $right = max($right, $x + 45);
        $bottom = max($bottom, $y + 35);
      }
    }
    $this->nextId = count($objects) + 1;
    $this->scale = min(1, 2300 / max($right - $this->x, $bottom - $this->y));
  }

  private function drawing(array $bands, array $nodes, array $edges): string
  {
    $items = [];
    foreach ($bands as $band) {
      [$x, $y, $width, $height] = $band['box'];
      $items[] = $this->shape($this->ids[$band['id']], $band['name'], $band['box'], 'rect',
        $band['kind'] === 'pool' ? 'F4F8FD' : 'FFFFFF', '8FA8C1');
      if ($band['name'] !== '') {
        $items[] = $this->shape($this->nextId++, 'Label '.$band['name'], [$x, $y, min(42, $width / 2), $height],
          'rect', 'DCEAF6', '8FA8C1', $band['name'], true);
      }
    }
    foreach ($nodes as $node) {
      if ($node['kind'] === 'group') $items[] = $this->shape($this->ids[$node['id']], $node['name'],
        $node['box'], 'rect', null, '8FA8C1', $node['name'], false, true);
    }
    foreach ($edges as $edge) {
      if (isset($this->objects[$edge['from']], $this->objects[$edge['to']])) {
        array_push($items, ...$this->connector($edge));
      }
    }
    foreach ($nodes as $node) {
      if ($node['kind'] === 'group') continue;
      $kind = $node['kind'];
      $type = match ($kind) {
        'start', 'event', 'end' => 'ellipse',
        'exclusive', 'parallel', 'inclusive' => 'diamond',
        'artifact' => 'foldedCorner',
        'annotation' => 'rect',
        default => 'roundRect',
      };
      $fill = isset($node['fill']) ? substr($node['fill'], 1) : match ($kind) {
        'start', 'event' => 'E4F6ED', 'end' => 'FFEDEB',
        'exclusive', 'parallel', 'inclusive' => 'FFF2DB', default => 'FFFFFF',
      };
      $stroke = isset($node['stroke']) ? substr($node['stroke'], 1) : '31577B';
      $outside = in_array($type, ['ellipse', 'diamond'], true);
      $text = match ($kind) { 'exclusive' => '×', 'parallel' => '+', 'inclusive' => '○', default => $outside ? '' : $node['name'] };
      $items[] = $this->shape($this->ids[$node['id']], $node['name'] ?: (self::LABELS[$kind] ?? 'Elemen'),
        $node['box'], $type, $fill, $stroke, $text, false, false, $kind);
      if ($outside && $node['name'] !== '') {
        [$x, $y, $w, $h] = $node['box'];
        $width = max(70, min(186, mb_strlen($node['name']) * 7));
        $items[] = $this->shape($this->nextId++, 'Label '.$node['name'], [$x + ($w - $width) / 2, $y + $h + 2, $width, 27],
          'rect', null, null, $node['name']);
      }
    }
    return '<xdr:wsDr xmlns:xdr="'.self::XDR.'" xmlns:a="'.self::DRAWING.'">'.implode($items).'</xdr:wsDr>';
  }

  private function shape(int $id, string $name, array $box, string $geometry, ?string $fill, ?string $stroke,
    string $text = '', bool $rotate = false, bool $dash = false, string $kind = ''): string
  {
    $fillXml = $fill ? self::color($fill) : '<a:noFill/>';
    $line = $stroke ? self::line($stroke, $kind === 'end' ? 32000 : 14500, $dash ? 'dash' : '',
      '', '', $kind === 'event') : '<a:ln><a:noFill/></a:ln>';
    $body = $text === '' ? '' : $this->text($text, $rotate);
    return $this->anchor($box, '<xdr:sp><xdr:nvSpPr><xdr:cNvPr id="'.$id.'" name="'.self::xml($name, 240)
      .'"/><xdr:cNvSpPr/></xdr:nvSpPr><xdr:spPr>'.$this->transform($box)
      .'<a:prstGeom prst="'.$geometry.'"><a:avLst/></a:prstGeom>'.$fillXml.$line.'</xdr:spPr>'.$body.'</xdr:sp>');
  }

  private function connector(array $edge): array
  {
    $from = $this->objects[$edge['from']]['box'];
    $to = $this->objects[$edge['to']]['box'];
    $route = $edge['points'];
    if (count($route) < 2) {
      [$ax, $ay, $aw, $ah] = $from;
      [$bx, $by, $bw, $bh] = $to;
      $right = $bx >= $ax;
      $route = [[$right ? $ax + $aw : $ax, $ay + $ah / 2], [$right ? $bx : $bx + $bw, $by + $bh / 2]];
    }
    $first = $route[0];
    $last = $route[count($route) - 1];
    $xs = array_column($route, 0);
    $ys = array_column($route, 1);
    $box = [min($xs), min($ys), max(1, max($xs) - min($xs)), max(1, max($ys) - min($ys))];
    $preset = match (count($route)) { 2 => 'straightConnector1', 3 => 'bentConnector2', default => 'bentConnector3' };
    $type = $edge['kind'];
    $dash = match ($type) { 'Association' => 'sysDot', 'MessageFlow' => 'dash', default => '' };
    $tail = match ($type) { 'Association' => (($edge['direction'] ?? '') === 'To' || ($edge['direction'] ?? '') === 'Both') ? 'arrow' : '',
      'MessageFlow' => 'arrow', default => 'triangle' };
    $head = $type === 'MessageFlow' ? 'oval' : (($edge['direction'] ?? '') === 'From' || ($edge['direction'] ?? '') === 'Both' ? 'arrow' : '');
    $stroke = $edge['stroke'] ? substr($edge['stroke'], 1) : '46627E';
    $start = '<a:stCxn id="'.$this->ids[$edge['from']].'" idx="'.self::site($first, $from).'"/>';
    $end = '<a:endCxn id="'.$this->ids[$edge['to']].'" idx="'.self::site($last, $to).'"/>';
    $xml = '<xdr:cxnSp><xdr:nvCxnSpPr><xdr:cNvPr id="'.$this->nextId++.'" name="'.self::xml($edge['name'] ?: self::LABELS[$type], 240)
      .'"/><xdr:cNvCxnSpPr>'.$start.$end.'</xdr:cNvCxnSpPr></xdr:nvCxnSpPr><xdr:spPr>'
      .$this->transform($box, $first[0] > $last[0], $first[1] > $last[1])
      .'<a:prstGeom prst="'.$preset.'"><a:avLst/></a:prstGeom><a:noFill/>'.self::line($stroke, 12500, $dash, $head, $tail)
      .'</xdr:spPr></xdr:cxnSp>';
    $items = [$this->anchor($box, $xml)];
    if ($edge['name'] !== '') {
      $longest = -1;
      $center = $first;
      for ($i = 1; $i < count($route); $i++) {
        [$x, $y] = $route[$i - 1];
        [$nx, $ny] = $route[$i];
        $distance = hypot($nx - $x, $ny - $y);
        if ($distance > $longest) {
          $longest = $distance;
          $center = [($nx + $x) / 2, ($ny + $y) / 2];
        }
      }
      $width = max(62, min(160, mb_strlen($edge['name']) * 8));
      $items[] = $this->shape($this->nextId++, 'Label '.$edge['name'], [$center[0] - $width / 2, $center[1] - 21, $width, 19],
        'rect', null, null, $edge['name']);
    }
    return $items;
  }

  private static function site(array $point, array $box): int
  {
    [$x, $y, $width, $height] = $box;
    $horizontal = ($point[0] - $x) / $width - .5;
    $vertical = ($point[1] - $y) / $height - .5;
    if (abs($horizontal) > abs($vertical)) return $horizontal < 0 ? 1 : 3;
    return $vertical < 0 ? 0 : 2;
  }

  private function position(array $box): array
  {
    [$x, $y, $w, $h] = $box;
    $scale = $this->scale * 9525;
    return [max(0, (int)round(($x - $this->x) * $scale)), 465000 + max(0, (int)round(($y - $this->y) * $scale)),
      max(1, (int)round($w * $scale)), max(1, (int)round($h * $scale))];
  }

  private function anchor(array $box, string $body): string
  {
    [$x, $y, $cx, $cy] = $this->position($box);
    return '<xdr:absoluteAnchor><xdr:pos x="'.$x.'" y="'.$y.'"/><xdr:ext cx="'.$cx.'" cy="'.$cy.'"/>'
      .$body.'<xdr:clientData/></xdr:absoluteAnchor>';
  }

  private function transform(array $box, bool $flipX = false, bool $flipY = false): string
  {
    [$x, $y, $cx, $cy] = $this->position($box);
    return '<a:xfrm'.($flipX ? ' flipH="1"' : '').($flipY ? ' flipV="1"' : '').'><a:off x="'.$x.'" y="'.$y
      .'"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm>';
  }

  private function text(string $value, bool $rotate): string
  {
    $size = max(650, (int)round(1000 * $this->scale));
    $paragraphs = [];
    foreach (explode("\n", mb_substr($value, 0, 4000)) as $line) {
      $paragraphs[] = '<a:p><a:pPr algn="ctr"/><a:r><a:rPr sz="'.$size.'">'.self::color('1C3650')
        .'<a:latin typeface="Aptos"/></a:rPr><a:t>'.self::xml($line).'</a:t></a:r></a:p>';
    }
    return '<xdr:txBody><a:bodyPr wrap="square" anchor="ctr" lIns="12700" rIns="12700" tIns="0" bIns="0"'
      .($rotate ? ' vert="vert270"' : '').'/><a:lstStyle/>'.implode($paragraphs).'</xdr:txBody>';
  }

  private static function color(string $color): string
  {
    return '<a:solidFill><a:srgbClr val="'.strtoupper($color).'"/></a:solidFill>';
  }

  private static function line(string $color, int $width, string $dash, string $head = '', string $tail = '', bool $double = false): string
  {
    return '<a:ln w="'.$width.'"'.($double ? ' cmpd="dbl"' : '').'>'.self::color($color)
      .($dash ? '<a:prstDash val="'.$dash.'"/>' : '').($head ? '<a:headEnd type="'.$head.'"/>' : '')
      .($tail ? '<a:tailEnd type="'.$tail.'"/>' : '').'</a:ln>';
  }

  private static function worksheet(array $rows, bool $diagram): string
  {
    $data = [];
    foreach ($rows as $index => $row) {
      $number = $index + 1;
      $cells = [];
      foreach ($row as $column => $value) {
        $ref = chr(65 + $column).$number;
        $cells[] = is_float($value) || is_int($value)
          ? '<c r="'.$ref.'"><v>'.$value.'</v></c>'
          : '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.self::xml($value, 32767).'</t></is></c>';
      }
      $data[] = '<row r="'.$number.'">'.implode($cells).'</row>';
    }
    $view = $diagram ? '<sheetView showGridLines="0" workbookViewId="0"/>'
      : '<sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView>';
    $cols = $diagram ? '<col min="1" max="1" width="58" customWidth="1"/>'
      : '<col min="1" max="3" width="32" customWidth="1"/><col min="4" max="9" width="25" customWidth="1"/>';
    return '<worksheet xmlns="'.self::MAIN.'" xmlns:r="'.self::OFFICE.'"><sheetViews>'.$view.'</sheetViews><cols>'
      .$cols.'</cols><sheetData>'.implode($data).'</sheetData>'.($diagram ? '<drawing r:id="rId1"/>' : '').'</worksheet>';
  }

  private static function rels(array $targets): string
  {
    $result = [];
    foreach ($targets as $index => [$type, $target]) {
      $result[] = '<Relationship Id="rId'.($index + 1).'" Type="'.self::OFFICE.'/'.$type.'" Target="'.$target.'"/>';
    }
    return '<Relationships xmlns="'.self::PACKAGE.'">'.implode($result).'</Relationships>';
  }

  private static function xml(string $text, int $limit = 32767): string
  {
    return htmlspecialchars(mb_substr($text, 0, $limit), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
  }

  private static function zip(array $parts): string
  {
    $file = tempnam(sys_get_temp_dir(), 'alur-xlsx-');
    if ($file === false) throw new RuntimeException('Penyimpanan sementara untuk Excel tidak tersedia.');
    $zip = new ZipArchive();
    $open = false;
    try {
      if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Gagal membuat arsip Excel.');
      $open = true;
      foreach ($parts as $name => $xml) {
        if (!$zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml)) {
          throw new RuntimeException('Gagal menulis komponen Excel.');
        }
      }
      $closed = $zip->close();
      $open = false;
      $bytes = $closed ? file_get_contents($file) : false;
      if ($bytes === false) throw new RuntimeException('Ekspor Excel gagal disimpan.');
      return $bytes;
    } finally {
      if ($open) {
        $zip->unchangeAll();
        $zip->close();
      }
      unlink($file);
    }
  }
}
