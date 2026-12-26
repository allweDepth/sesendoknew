<?php

require_once __DIR__.'/RenstraExportService.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class RenstraWorkbookService
{
    public const KINDS = [
        'utama'=>'IKU', 'kunci'=>'IKK', 'tambahan'=>'Indikator Tambahan',
        'geografi'=>'Geografi', 'demografi'=>'Demografi',
        'geografi_demografi'=>'Geografi dan Demografi', 'lainnya'=>'Indikator Lainnya',
    ];
    public const GUIDE = 'Panduan Impor Renstra';
    public const IKU_GUIDE = 'Panduan Impor Indikator';

    private const TARGETS = ['baseline','target_t1','target_t2','target_t3','target_t4','target_t5','target_akhir'];
    private const IDENTIFIERS = [
        'Misi'=>'nama_misi','Tujuan'=>'nama_tujuan','Sasaran'=>'nama_sasaran',
        'Indikator Sasaran'=>'nama_indikator','Program'=>'kode_program',
        'Indikator Program'=>'nama_indikator','Kegiatan'=>'kode_kegiatan',
        'Sub Kegiatan'=>'master_sub_kegiatan_id','Indikator Kinerja OPD'=>'kode_iku',
    ];
    private const SHEETS = [
        'Visi'=>['renstra_neo', [], ['periode_id','visi','status']],
        'Misi'=>['misi_renstra_neo', ['renstra_id'=>'Visi'], ['nama_misi']],
        'Tujuan'=>['tujuan_renstra_neo', ['misi_id'=>'Misi'], ['kode_tujuan','nama_tujuan']],
        'Sasaran'=>['sasaran_renstra_neo', ['tujuan_id'=>'Tujuan'], ['kode_sasaran','nama_sasaran']],
        'Indikator Sasaran'=>['indikator_sasaran_renstra_neo', ['sasaran_id'=>'Sasaran'], ['nama_indikator','satuan',...self::TARGETS]],
        'Program'=>['program_renstra_neo', ['sasaran_id'=>'Sasaran'], ['kode_program','uraian']],
        'Indikator Program'=>['indikator_program_renstra_neo', ['program_id'=>'Program'], ['nama_indikator','satuan',...self::TARGETS]],
        'Kegiatan'=>['kegiatan_renstra_neo', ['program_id'=>'Program'], ['kode_kegiatan','uraian']],
        'Sub Kegiatan'=>['sub_kegiatan_renstra_neo', ['kegiatan_renstra_id'=>'Kegiatan'],
            ['master_sub_kegiatan_id','lokasi','kelompok_sasaran','indikator_keluaran','satuan','baseline',
             'target_t1','anggaran_t1','target_t2','anggaran_t2','target_t3','anggaran_t3',
             'target_t4','anggaran_t4','target_t5','anggaran_t5','target_akhir']],
        'Indikator Kinerja OPD'=>['iku_opd', ['renstra_id'=>'Visi','sasaran_renstra_id'=>'Sasaran','program_renstra_id'=>'Program'],
            ['kode_iku','jenis_indikator','nama_indikator','satuan','polaritas','frekuensi_pengukuran',
             ...self::TARGETS,'definisi_operasional','formula_perhitungan','sumber_data',
             'penanggung_jawab_pegawai_id','penanggung_jawab_struktur_id','status','nomor_penetapan','tanggal_penetapan']],
    ];

    public function __construct(private DB $db, private array $user)
    {
        if (empty($user['kd_wilayah']) || empty($user['kd_opd']) || empty($user['tahun'])) {
            throw new InvalidArgumentException('Pilih wilayah dan OPD sebelum mengelola template Renstra.');
        }
    }

    public static function supports(string $profile): bool
    {
        return in_array($profile,array_column(self::SHEETS,0),true);
    }

    private function assertIndicatorReady(array $header, array $rows): void
    {
        if (($header['status'] ?? '') !== 'aktif' || !empty($header['disable'])) {
            throw new InvalidArgumentException('Aktifkan Renstra yang mencakup tahun aktif sebelum mengimpor Indikator Kinerja.');
        }
        $missing = [];
        foreach (self::SHEETS as $name=>[$profile]) {
            if ($profile !== 'iku_opd' && !array_filter($rows[$name] ?? [],static fn($row) => empty($row['disable']))) {
                $missing[] = $name;
            }
        }
        if ($missing) {
            throw new InvalidArgumentException('Lengkapi lembar Renstra sebelum mengimpor Indikator Kinerja: '.implode(', ',$missing).'.');
        }
    }

    public function indicatorImportRequirements(): void
    {
        $header = $this->activeRenstra(true);
        $this->assertIndicatorReady($header,$this->scopedRows($header));
    }

    public function prepareStandaloneIndicator(array $payload): array
    {
        $header = $this->activeRenstra();
        $data = $this->scopedRows($header);
        $this->assertIndicatorReady($header,$data);
        return $this->resolveIndicator($payload,$header,$data);
    }

    private function resolveIndicator(array $payload, array $header, array $data, array $existing = []): array
    {
        $payload['renstra_id'] = (int)$header['id'];
        $normalize = static fn($value) => mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$value)));
        $name = $normalize($payload['nama_indikator'] ?? $existing['nama_indikator'] ?? '');
        $lookups = [
            ['sasaran_renstra_id','sasaran_renstra','Sasaran','Indikator Sasaran','sasaran_id','kode_sasaran','nama_sasaran'],
            ['program_renstra_id','program_renstra','Program','Indikator Program','program_id','kode_program','uraian'],
        ];
        foreach ($lookups as [$field,$input,$level,$indicators,$relation,$code,$label]) {
            $selection = $normalize($payload[$input] ?? '');
            unset($payload[$input]);
            if ($selection !== '') {
                $matches = [];
                foreach ($data[$level] as $id=>$candidate) {
                    if (in_array($selection,[
                        $normalize($candidate[$label]),$normalize($candidate[$code] ?? ''),
                        $normalize(($candidate[$code] ?? '').' — '.$candidate[$label]),
                    ],true)) $matches[] = $id;
                }
                if (count($matches)!==1) throw new InvalidArgumentException("Referensi $level tidak unik atau tidak ditemukan di Renstra aktif.");
                $payload[$field] = $matches[0];
                continue;
            }
            if (!empty($payload[$field])) {
                if (!isset($data[$level][$payload[$field]])) throw new InvalidArgumentException("Referensi $level di luar Renstra aktif.");
                continue;
            }
            if (!empty($existing[$field])) continue;
            $matches = [];
            foreach ($data[$indicators] as $candidate) {
                if ($name !== '' && $name === $normalize($candidate['nama_indikator'])) $matches[] = (int)$candidate[$relation];
            }
            $matches = array_values(array_unique($matches));
            if (count($matches)===1) $payload[$field] = $matches[0];
        }
        $program = $payload['program_renstra_id'] ?? $existing['program_renstra_id'] ?? null;
        if (!$program && $name !== '' && $this->user['kd_wilayah']==='76.01'
            && $this->user['kd_opd']==='1.03.0.00.0.00.01.0000' && (int)($header['periode_mulai'] ?? 0)===2026) {
            $catalog = require __DIR__.'/../../database/seeds/pupr_renstra_indicator_catalog.php';
            $catalogMatches = array_values(array_filter($catalog,static fn($item) => $normalize($item['indikator'])===$name));
            $programCode = count($catalogMatches)===1 ? ($catalogMatches[0]['program_code'] ?? null) : null;
            $programs = $programCode ? array_filter($data['Program'],static fn($item) => $item['kode_program']===$programCode) : [];
            if (count($programs)===1) {
                $program = (int)array_key_first($programs);
                $payload['program_renstra_id'] = $program;
            }
        }
        if (isset($data['Program'][$program ?? 0]) && empty($payload['sasaran_renstra_id']) && empty($existing['sasaran_renstra_id'])) {
            $payload['sasaran_renstra_id'] = (int)$data['Program'][$program]['sasaran_id'];
        }
        return $payload;
    }

    private function activeRenstra(bool $lock = false): array
    {
        return $this->db->query(
            'SELECT r.*, p.periode_mulai, p.periode_selesai
             FROM renstra_neo r JOIN periode_rpjmd p ON p.id=r.periode_id
             WHERE r.kd_wilayah=? AND r.kd_opd=? AND r.is_deleted=0 AND ? BETWEEN p.periode_mulai AND p.periode_selesai
             ORDER BY (r.status=\'aktif\') DESC,r.id DESC LIMIT 1'.($lock ? ' FOR UPDATE' : ''),
            [$this->user['kd_wilayah'],$this->user['kd_opd'],(int)($this->user['tahun'] ?? 0)]
        )->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function columns(array $parents, array $fields): array
    {
        return ['referensi',...array_keys($parents),...$fields,'keterangan'];
    }

    private function sheetColumns(string $profile,array $parents,array $fields): array
    {
        return $profile === 'iku_opd'
            ? $this->columns(['sasaran_renstra'=>'Sasaran','program_renstra'=>'Program'],$fields)
            : $this->columns($parents,$fields);
    }

    private function scopedRows(array $header): array
    {
        $data = ['Visi'=>empty($header) ? [] : [(int)$header['id']=>$header]];
        foreach (array_slice(self::SHEETS, 1, null, true) as $name=>[$table,$parents]) {
            $field = array_key_first($parents);
            $ids = array_keys($data[$parents[$field]]);
            if (!$ids) {
                $data[$name] = [];
                continue;
            }
            $scope = '';
            if ($table === 'iku_opd') {
                $table = 'iku_opd_neo';
                $scope = ' AND kd_wilayah=? AND kd_opd=?';
            }
            $params = $scope ? [...$ids,$this->user['kd_wilayah'],$this->user['kd_opd']] : $ids;
            $marks = implode(',',array_fill(0,count($ids),'?'));
            $rows = $this->db->query(
                "SELECT * FROM `$table` WHERE `$field` IN ($marks) AND is_deleted=0$scope ORDER BY id",
                $params
            )->fetchAll(PDO::FETCH_ASSOC);
            $data[$name] = array_column($rows,null,'id');
        }
        return $data;
    }

    public function workbook(?string $kind = null): Spreadsheet
    {
        if ($kind !== null && $kind !== 'semua' && !isset(self::KINDS[$kind])) {
            throw new InvalidArgumentException('Jenis indikator tidak dikenal.');
        }
        $header = $this->activeRenstra();
        $data = $this->scopedRows($header);
        $book = new Spreadsheet();
        $guide = $book->getActiveSheet()->setTitle($kind === null ? self::GUIDE : self::IKU_GUIDE);
        $guide->fromArray([
            [$kind === null ? 'Template Renstra' : 'Template Indikator Kinerja OPD'],
            ['OPD', $this->user['kd_opd']],
            ['Periode', $header ? $header['periode_mulai'].'–'.$header['periode_selesai'] : 'Tahun aktif '.$this->user['tahun']],
            ['Cara mengisi', 'Edit data di lembar yang sesuai. Pertahankan nama lembar dan header pada baris pertama.'],
            ['Data yang sudah ada', 'Pertahankan REFERENSI untuk memperbarui baris. Sel kosong mempertahankan nilai lama. Menghapus baris Excel tidak menghapus data di seSendok.'],
            ['Menambah data', 'Gunakan referensi baru seperti BARU-01. Isi kolom induk dengan referensi baris induk. Referensi induk boleh berasal dari data aktif atau lembar lain di buku kerja.'],
            ['Indikator kinerja', 'Lengkapi dan aktifkan Renstra terlebih dahulu. Aplikasi memilih Renstra sesuai tahun aktif dan mencocokkan nama indikator. Jika perlu, pilih nama sasaran atau kode program dari lembar referensi.'],
            ['Target', 'TARGET_T1 sampai TARGET_T5 mengikuti tahun pertama sampai kelima pada periode Renstra. Isikan persentase sebagai angka, misalnya 23,65 untuk 23,65%.'],
            ['Impor', 'Unggah buku kerja ini melalui sidebar Impor. Buku kerja diproses sebagai satu kesatuan.'],
        ], null, 'A1', true);
        $guide->getColumnDimension('A')->setWidth(26);
        $guide->getColumnDimension('B')->setWidth(95);
        $guide->getStyle('A1:B9')->getAlignment()->setWrapText(true)->setVertical('top');
        $guide->mergeCells('A1:B1');
        $this->band($guide,'A1:B1');
        $guide->getStyle('A1')->getFont()->setSize(18);
        $guide->getRowDimension(1)->setRowHeight(36);
        for ($row=4; $row<=9; $row++) $guide->getRowDimension($row)->setRowHeight(38);

        $definitions = $kind === null ? self::SHEETS : array_slice(self::SHEETS,-1,null,true);
        foreach ($definitions as $name=>[$table,$parents,$fields]) {
            $columns = $this->sheetColumns($table,$parents,$fields);
            $sheet = $book->createSheet()->setTitle($name);
            $sheet->fromArray(array_map('strtoupper',$columns),null,'A1',true);
            $number = 2;
            foreach ($data[$name] as $record) {
                if ($kind !== null && $kind !== 'semua' && $record['jenis_indikator'] !== $kind) continue;
                foreach ($columns as $index=>$field) {
                    $value = $field === 'referensi' ? $record['id'] : ($record[$field] ?? null);
                    if ($table === 'iku_opd' && $field === 'sasaran_renstra') {
                        $value = $data['Sasaran'][$record['sasaran_renstra_id'] ?? 0]['nama_sasaran'] ?? null;
                    }
                    if ($table === 'iku_opd' && $field === 'program_renstra') {
                        $program = $data['Program'][$record['program_renstra_id'] ?? 0] ?? null;
                        $value = $program ? trim($program['kode_program'].' — '.$program['uraian']) : null;
                    }
                    if ($value === null) continue;
                    $type = in_array($field,self::TARGETS,true) || str_starts_with($field,'anggaran_')
                        ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING;
                    $sheet->setCellValueExplicit([$index+1,$number],$value,$type);
                }
                $number++;
            }
            $last = Coordinate::stringFromColumnIndex(count($columns));
            $this->band($sheet,"A1:{$last}1");
            $sheet->getRowDimension(1)->setRowHeight(34);
            foreach ($columns as $index=>$field) {
                $letter = Coordinate::stringFromColumnIndex($index+1);
                $width = preg_match('/nama|uraian|visi|indikator_keluaran|keterangan|definisi|formula/', $field) ? 44 : 21;
                $sheet->getColumnDimension($letter)->setWidth($width);
                if (preg_match('/^kode_|^referensi$|_id$/',$field)) {
                    $sheet->getStyle("{$letter}2:{$letter}".max(25,$number))->getNumberFormat()->setFormatCode('@');
                }
                if ($field === 'jenis_indikator') {
                    $validation = $sheet->getCell($letter.'2')->getDataValidation();
                    $validation->setType('list')->setShowDropDown(true)->setShowErrorMessage(true)
                        ->setError('Pilih jenis indikator dari daftar.')->setFormula1('"'.implode(',',array_keys(self::KINDS)).'"')
                        ->setSqref($letter.'2:'.$letter.max(250,$number));
                    if ($kind !== null && $kind !== 'semua') $sheet->setCellValue($letter.$number,$kind);
                }
                if ($table==='iku_opd' && in_array($field,['penanggung_jawab_pegawai_id','penanggung_jawab_struktur_id'],true)) {
                    $sheet->getColumnDimension($letter)->setVisible(false);
                }
            }
            $sheet->getStyle("A1:{$last}".max($number,2))->getAlignment()->setWrapText(true)->setVertical('top');
            $sheet->freezePane('B2');
            $sheet->setAutoFilter("A1:{$last}".max($number-1,1));
            for ($row=2;$row<$number;$row++) {
                $sheet->getRowDimension($row)->setRowHeight(42);
                if ($row%2===0) {
                    $sheet->getStyle("A$row:$last$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EDF5FA');
                }
            }
        }
        if ($header) {
            $reference = $book->createSheet()->setTitle('Referensi Sasaran Program');
            $reference->fromArray(['REFERENSI','LEMBAR','NAMA DATA'],null,'A1',true);
            $row = 2;
            foreach (['Sasaran'=>'nama_sasaran','Program'=>'uraian'] as $sheetName=>$field) {
                foreach ($data[$sheetName] as $id=>$record) $reference->fromArray([$id,$sheetName,$record[$field]],null,'A'.$row++,true);
            }
            $this->band($reference,'A1:C1');
            $reference->getColumnDimension('A')->setWidth(16);
            $reference->getColumnDimension('B')->setWidth(18);
            $reference->getColumnDimension('C')->setWidth(88);
            $reference->freezePane('A2');
            if ($kind === null) {
                [$columns,$rows] = (new RenstraExportService($this->user))->strategyTable($header);
                $targets = $book->createSheet()->setTitle('Referensi Target Renstra');
                $targets->fromArray(array_column($columns,0),null,'A1',true);
                if ($rows) $targets->fromArray($rows,null,'A2',true);
                $last = Coordinate::stringFromColumnIndex(count($columns));
                $this->band($targets,'A1:'.$last.'1');
                $targets->freezePane('F2');
                foreach (array_values($columns) as $index=>[$label,$width]) {
                    $letter = Coordinate::stringFromColumnIndex($index+1);
                    $targets->getColumnDimension($letter)->setWidth(max(12,$width*2.7));
                }
                $targets->getStyle('A1:'.$last.(count($rows)+1))->getAlignment()->setWrapText(true)->setVertical('top');
                $targets->getRowDimension(1)->setRowHeight(32);
                for ($row=2;$row<=count($rows)+1;$row++) $targets->getRowDimension($row)->setRowHeight(45);
            }
        }
        return $book;
    }

    private function band(Worksheet $sheet,string $range): void
    {
        $sheet->setShowGridlines(false);
        $sheet->getStyle($range)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('174A68');
    }

    public function import(Spreadsheet $book, callable $save): string
    {
        $full = $book->getSheetByName(self::GUIDE) !== null;
        $header = $this->activeRenstra(true);
        $data = $this->scopedRows($header);
        $references = [];
        foreach ($data as $name=>$rows) foreach ($rows as $id=>$row) $references[$name][$id] = $id;
        $definitions = $full ? self::SHEETS : array_slice(self::SHEETS,-1,null,true);
        if (!$full) $this->assertIndicatorReady($header,$data);
        $total = $changed = 0;
        foreach ($definitions as $name=>[$table,$parents,$fields]) {
            $sheet = $book->getSheetByName($name);
            if (!$sheet) throw new InvalidArgumentException("Lembar $name tidak ditemukan.");
            $columns = $this->sheetColumns($table,$parents,$fields);
            if ($table === 'iku_opd' && strtolower(trim((string)$sheet->getCell('B1')->getValue()))==='renstra_id') {
                $columns = $this->columns($parents,$fields);
            }
            foreach ($columns as $index=>$field) {
                if (strtolower(trim((string)$sheet->getCell([$index+1,1])->getValue())) !== $field) {
                    throw new InvalidArgumentException("Header $field pada lembar $name tidak cocok dengan template.");
                }
            }
            $seen = [];
            for ($number=2,$last=$sheet->getHighestDataRow();$number<=$last;$number++) {
                try {
                    $payload = $this->readRow($sheet,$columns,$number);
                    if (!$payload || ($table === 'iku_opd' && array_keys($payload) === ['jenis_indikator'])) continue;
                    $reference = $payload['referensi'] ?? null;
                    unset($payload['referensi']);
                    $reference = $reference === null ? null : (string)$reference;
                    $id = null;
                    if ($reference !== null && ctype_digit($reference)) {
                        $id = (int)$reference;
                        if (!isset($data[$name][$id])) throw new InvalidArgumentException('Referensi data di luar Renstra yang dikelola.');
                    } elseif ($reference !== null && !preg_match('/^BARU-[a-z0-9_-]+$/i',$reference)) {
                        throw new InvalidArgumentException('Referensi baru harus berbentuk BARU-01.');
                    }
                    if ($reference !== null && isset($seen[$reference])) throw new InvalidArgumentException('Referensi muncul lebih dari sekali.');
                    if ($reference !== null) $seen[$reference] = true;
                    if ($table === 'iku_opd' && isset($payload['jenis_indikator']) && !isset(self::KINDS[$payload['jenis_indikator']])) {
                        throw new InvalidArgumentException('Jenis indikator tidak dikenal. Gunakan daftar pilihan di template.');
                    }
                    if ($table === 'renstra_neo') {
                        $period = $payload['periode_id'] ?? $header['periode_id'] ?? null;
                        if ($header && ($id === null || (int)$period !== (int)$header['periode_id'])) {
                            throw new InvalidArgumentException('Periode pada Renstra yang sudah ada tidak dapat diganti melalui template.');
                        }
                        if (!$header && !$this->db->query(
                            'SELECT id FROM periode_rpjmd WHERE id=? AND kd_wilayah=? AND ? BETWEEN periode_mulai AND periode_selesai',
                            [$period,$this->user['kd_wilayah'],$this->user['tahun']]
                        )->fetchColumn()) throw new InvalidArgumentException('Periode RPJMD harus mencakup tahun aktif.');
                    }
                    foreach ($table === 'iku_opd' ? [] : $parents as $field=>$parent) {
                        if (!isset($payload[$field]) && $id !== null) continue;
                        $ref = $payload[$field] ?? ($field === 'renstra_id' && $table === 'iku_opd' ? ($header['id'] ?? null) : null);
                        if ($ref === null && in_array($field,['program_renstra_id','sasaran_renstra_id'],true)) continue;
                        if (!isset($references[$parent][$ref ?? ''])) throw new InvalidArgumentException("Referensi induk $field tidak ditemukan pada lembar $parent.");
                        $payload[$field] = $references[$parent][$ref];
                    }
                    if ($table === 'iku_opd') {
                        $this->assertIndicatorReady($header,$data);
                        $payload = $this->resolveIndicator($payload,$header,$data,$id === null ? [] : $data[$name][$id]);
                    }
                    $total++;
                    if ($id === null && isset(self::IDENTIFIERS[$name])) {
                        $identifier = self::IDENTIFIERS[$name];
                        $parentField = array_key_first($parents);
                        foreach ($data[$name] as $existingId=>$existing) {
                            if (empty($payload[$identifier])
                                || strcasecmp((string)$payload[$identifier],(string)($existing[$identifier] ?? '')) !== 0
                                || (string)($payload[$parentField] ?? '') !== (string)$existing[$parentField]) continue;
                            if ($this->hasChanges($payload,$existing)) {
                                throw new InvalidArgumentException("Data dengan $identifier yang sama sudah ada. Pakai referensi dari template terbaru untuk memperbaruinya.");
                            }
                            $id = $existingId;
                            if ($reference !== null) $references[$name][$reference] = $id;
                            break;
                        }
                    }
                    if ($id !== null && !$this->hasChanges($payload,$data[$name][$id])) continue;
                    $newId = $save($table,$payload,$id,$number);
                    if ($table === 'renstra_neo') {
                        $header = array_replace($header,$payload,['id'=>$newId,'periode_id'=>$period]);
                    }
                    $data[$name][$newId] = array_replace($data[$name][$newId] ?? [],$payload);
                    if ($reference !== null) $references[$name][$reference] = $newId;
                    $changed++;
                } catch (Throwable $error) {
                    throw new InvalidArgumentException("Lembar $name, baris $number. ".$error->getMessage(),0,$error);
                }
            }
        }
        if (!$total) throw new InvalidArgumentException('Tidak ada baris data yang dapat diimpor.');
        return json_encode([
            'success'=>true,'message'=>"Impor selesai. $changed dari $total baris disimpan.",
            'meta'=>['total'=>$total,'berhasil'=>$changed,'gagal'=>0],'data'=>[],
        ],JSON_UNESCAPED_UNICODE);
    }

    private function hasChanges(array $payload,array $record): bool
    {
        foreach ($payload as $field=>$value) {
            $before = $record[$field] ?? null;
            if ((in_array($field,self::TARGETS,true) || str_starts_with($field,'anggaran_')) && is_numeric($before) && is_numeric($value)) {
                if ((float)$before !== (float)$value) return true;
            } elseif ((string)$before !== (string)$value) {
                return true;
            }
        }
        return false;
    }

    private function readRow(Worksheet $sheet,array $columns,int $row): array
    {
        $values = [];
        foreach ($columns as $index=>$field) {
            $cell = $sheet->getCell([$index+1,$row]);
            if ($cell->isFormula()) throw new InvalidArgumentException("Isi $field dengan nilai, bukan formula.");
            $value = $cell->getValue();
            if ($value === null || $value === '') continue;
            if ($field === 'tanggal_penetapan' && is_numeric($value)
                && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                $value = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$value)->format('Y-m-d');
            }
            $values[$field] = is_string($value) ? trim($value) : $value;
        }
        return $values;
    }
}
