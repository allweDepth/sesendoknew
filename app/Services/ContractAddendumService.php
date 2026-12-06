<?php
require_once __DIR__.'/ContractAccessService.php';
require_once __DIR__.'/ContractAddendumPolicy.php';
require_once __DIR__.'/ContractAddendumEffectiveService.php';

final class ContractAddendumService
{
    private const MANAGERS = ['super_admin','admin_wilayah','admin_opd','kepala_opd','pa_kpa','ppk'];
    private const FINALIZERS = ['super_admin','kepala_opd','pa_kpa','ppk'];
    private const JSON_FIELDS = ['profil','rab_awal','rab_sebelum','rab_usulan','rab_negosiasi','perubahan'];
    private DB $db;
    private ContractAddendumEffectiveService $effective;

    public function __construct(private array $user)
    {
        $this->db = DB::getInstance();
        $this->effective = new ContractAddendumEffectiveService($this->db);
    }

    private function contract(int $id, bool $write = false): array
    {
        $region = (string)($this->user['kd_wilayah'] ?? '');
        $year = (int)($this->user['tahun'] ?? 0);
        $opd = (string)($this->user['kd_opd'] ?? '');
        $sql = 'SELECT * FROM kontrak_neo WHERE id=? AND kd_wilayah=? AND tahun=? AND is_deleted=0';
        $params = [$id,$region,$year];
        if ($opd !== '' && $opd !== '0') {
            $sql .= ' AND kd_opd=?';
            $params[] = $opd;
        }
        $contract = $this->db->query($sql . ($write ? ' FOR UPDATE' : ''), $params)->fetch();
        if (!$contract || $region === '' || $year < 2000) {
            throw new InvalidArgumentException('Kontrak tidak ditemukan dalam lingkup pengguna.');
        }
        ContractAccessService::assert($this->user, $contract);
        if ($write && !$this->canManage($contract)) {
            throw new ContractAssignmentAccessDenied('Akun ini hanya dapat melihat addendum.');
        }
        return $contract;
    }

    private function canManage(array $contract): bool
    {
        return in_array($this->user['type_user'] ?? '', self::MANAGERS, true)
            && ContractAccessService::canInput($this->user, $contract);
    }

    private function canFinalize(): bool
    {
        return in_array($this->user['type_user'] ?? '', self::FINALIZERS, true);
    }

    private function row(int $contractId, int $id): array
    {
        $row = $this->db->query('SELECT * FROM kontrak_addendum_neo WHERE kontrak_id=? AND id=?', [$contractId,$id])->fetch();
        if (!$row) throw new InvalidArgumentException('Addendum tidak ditemukan.');
        foreach (self::JSON_FIELDS as $field) {
            if ($row[$field] !== null) $row[$field] = json_decode($row[$field], true, 512, JSON_THROW_ON_ERROR);
        }
        return $row;
    }

    public function read(int $contractId, int $id = 0): array
    {
        $contract = $this->contract($contractId);
        $list = $this->db->query('SELECT id,urutan,nomor,tanggal,status,nilai_final FROM kontrak_addendum_neo WHERE kontrak_id=? ORDER BY urutan DESC', [$contractId])->fetchAll();
        $id = $id ?: (int)($list[0]['id'] ?? 0);
        $row = $id ? $this->row($contractId, $id) : null;
        $profile = $row['profil'] ?? ContractAddendumPolicy::profile($contract);
        $changes = $row['perubahan'] ?? [];
        $after = $row ? $this->amount($row, $row['rab_negosiasi'] ?? null) : 0;
        $files = $id ? $this->files($id) : [];
        $current = $this->effective->current($contractId);
        $lastFinal = current(array_filter($list, static fn($item) => $item['status'] === 'FINAL'));
        return [
            'profil'=>$profile, 'daftar'=>$list, 'addendum'=>$row, 'files'=>$files,
            'jenis'=>ContractAddendumPolicy::CHANGES,
            'checklist'=>$row ? ContractAddendumPolicy::checklist($profile, $changes, (float)$row['nilai_awal'], (float)$row['nilai_sebelum'], $after) : [],
            'alokasi'=>$row ? $this->effective->items($contract) : [],
            'berlaku'=>$current,
            'sinkronisasi_tertunda'=>$lastFinal && (int)$lastFinal['id'] !== (int)($current['id'] ?? 0) ? (int)$lastFinal['id'] : null,
            'nilai_setelah'=>$after, 'can_edit'=>$this->canManage($contract),
            'can_finalize'=>$this->canManage($contract) && $this->canFinalize(),
        ];
    }

    private function files(int $id): array
    {
        return $this->db->query('SELECT id,kategori,judul,nama_file,ukuran,tgl_update FROM kontrak_addendum_file_neo WHERE addendum_id=? ORDER BY id', [$id])->fetchAll();
    }

    public function mutate(int $contractId, array $input, ?array $upload): int
    {
        $this->db->begin();
        try {
            $contract = $this->contract($contractId, true);
            $action = (string)($input['action'] ?? '');
            if ($action === 'create') {
                $id = $this->create($contract, $input);
            } else {
                $row = $this->row($contractId, (int)($input['id'] ?? 0));
                $id = (int)$row['id'];
                $reportReceipt = $action === 'file-save' && ($input['kategori'] ?? '') === 'kppn'
                    && empty($input['file_id']) && !empty($row['perubahan']['apbn']);
                if ($row['status'] !== 'DRAF' && !$reportReceipt && $action !== 'apply-legacy') {
                    throw new InvalidArgumentException('Addendum final bersifat arsip.');
                }
                if ((int)($input['versi'] ?? 0) !== (int)$row['versi']) {
                    throw new InvalidArgumentException('Draf berubah. Muat ulang addendum sebelum menyimpan.');
                }
                $update = match ($action) {
                    'allocation' => $this->saveAllocation($row, $input['alokasi'] ?? null),
                    'apply-legacy' => $this->applyLegacy($contract, $row, $input['alokasi'] ?? []),
                    'save' => $this->saveChanges($row, $input),
                    'proposal' => $this->saveProposal($row, $input),
                    'negotiation' => $this->saveNegotiation($row, $input),
                    'file-save' => $this->saveFile($row, $input, $upload),
                    'file-delete' => $this->deleteFile($id, (int)($input['file_id'] ?? 0)),
                    'finalize' => $this->finalize($contract, $row),
                    'delete' => [],
                    default => throw new InvalidArgumentException('Aksi addendum tidak tersedia.'),
                };
                if ($action === 'delete') {
                    $this->db->query('DELETE FROM kontrak_addendum_neo WHERE id=?', [$id]);
                    $id = 0;
                } elseif ($action !== 'apply-legacy') {
                    $update['versi'] = (int)$row['versi'] + 1;
                    $update['username_update'] = $this->user['username'];
                    $this->db->update('kontrak_addendum_neo', $update, 'WHERE id=?', [$id]);
                }
            }
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    private function create(array $contract, array $input): int
    {
        $id = (int)$contract['id'];
        $profile = ContractAddendumPolicy::profile($contract);
        if (!in_array($profile['form'], ['SPK','SURAT_PERJANJIAN','PERJANJIAN_SWAKELOLA','SURAT_PESANAN'], true)) {
            throw new InvalidArgumentException('Bentuk dokumen kontrak ini belum mendukung addendum.');
        }
        if (!$profile['nomor'] || !$profile['tanggal'] || !isset($contract['nilai_kontrak'])) {
            throw new InvalidArgumentException('Lengkapi nomor, tanggal, dan nilai kontrak awal.');
        }
        $latest = $this->db->query('SELECT id,status FROM kontrak_addendum_neo WHERE kontrak_id=? ORDER BY urutan DESC LIMIT 1', [$id])->fetch();
        if (($latest['status'] ?? '') === 'DRAF') throw new InvalidArgumentException('Selesaikan draf sebelumnya terlebih dahulu.');
        $previous = $latest ? $this->row($id, (int)$latest['id']) : null;
        if ($previous && (int)($this->effective->current($id)['id'] ?? 0) !== (int)$previous['id']) {
            throw new InvalidArgumentException('Terapkan addendum final terakhir ke anggaran dan realisasi sebelum membuat addendum berikutnya.');
        }
        $original = $previous['rab_awal'] ?? $this->db->query(
            "SELECT nomor,uraian,satuan,vol_negoisasi AS volume,harga_sat_negoisasi AS harga,COALESCE(pajak,0) AS pajak,
                    COALESCE(jumlah_negoisasi,ROUND(vol_negoisasi*harga_sat_negoisasi*(1+COALESCE(pajak,0)/100),2)) AS jumlah
             FROM rab_paket_neo WHERE kontrak_id=? AND is_deleted=0 AND COALESCE(type,'')<>'KETERANGAN'
             AND vol_negoisasi>0 AND harga_sat_negoisasi>=0 ORDER BY COALESCE(NULLIF(urutan,0),id),id", [$id]
        )->fetchAll();
        $start = $previous['rab_negosiasi'] ?? $previous['rab_sebelum'] ?? $original;
        $number = $this->string($input['nomor'] ?? '', 150, true);
        $date = $this->date($input['tanggal'] ?? '');
        if ($date < ($previous['tanggal'] ?? $profile['tanggal'])) {
            throw new InvalidArgumentException('Tanggal addendum mendahului dokumen sebelumnya.');
        }
        $this->assertNewNumber($id, $number, 0);
        $this->db->query('INSERT INTO kontrak_addendum_neo
            (kontrak_id,urutan,nomor,tanggal,nilai_awal,nilai_sebelum,profil,rab_awal,rab_sebelum,rab_usulan,perubahan,username_insert,username_update)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $id, (int)($previous['urutan'] ?? 0)+1, $number, $date,
            $previous['nilai_awal'] ?? $contract['nilai_kontrak'], $previous['nilai_final'] ?? $contract['nilai_kontrak'],
            $this->encode($previous['profil'] ?? $profile), $this->encode($original), $this->encode($start), $this->encode($start),
            '{}', $this->user['username'], $this->user['username'],
        ]);
        return (int)$this->db->lastInsertId();
    }

    private function saveChanges(array $row, array $input): array
    {
        $types = $input['jenis'] ?? [];
        if (!is_array($types) || array_diff($types, array_keys(ContractAddendumPolicy::CHANGES))) {
            throw new InvalidArgumentException('Jenis perubahan tidak valid.');
        }
        $changes = ['jenis'=>array_values(array_unique($types))];
        foreach (['alasan','pasal','sebelum','sesudah','verifikator','dasar_khusus','alasan_item_baru'] as $field) {
            $changes[$field] = $this->string($input[$field] ?? '', 6000);
        }
        foreach (['jaminan','syarat','pelaksanaan','kahar','darurat','kesempatan','apbn','escrow','eskalasi','kompetisi'] as $flag) {
            $changes[$flag] = !empty($input[$flag]);
        }
        $changes['tanggal_selesai'] = in_array('jadwal',$changes['jenis'],true) && !empty($input['tanggal_selesai'])
            ? $this->date($input['tanggal_selesai']) : '';
        $date = $this->date($input['tanggal'] ?? '');
        $previous = $this->db->query('SELECT tanggal FROM kontrak_addendum_neo WHERE kontrak_id=? AND urutan=?',
            [$row['kontrak_id'],(int)$row['urutan']-1])->fetchColumn();
        if ($date < ($previous ?: $row['profil']['tanggal'])) throw new InvalidArgumentException('Tanggal addendum mendahului dokumen sebelumnya.');
        $number = $this->string($input['nomor'] ?? '', 150, true);
        $this->assertNewNumber((int)$row['kontrak_id'], $number, (int)$row['id']);
        $changes['alokasi_anggaran'] = $row['perubahan']['alokasi_anggaran'] ?? [];
        $update = ['nomor'=>$number,'tanggal'=>$date,'perubahan'=>$this->encode($changes)];
        if (!ContractAddendumPolicy::negotiation($changes)) $update['rab_negosiasi'] = null;
        return $update;
    }

    private function assertNewNumber(int $contractId, string $number, int $exceptId): void
    {
        if ($this->db->query('SELECT id FROM kontrak_addendum_neo WHERE kontrak_id=? AND nomor=? AND id<>?',
            [$contractId,$number,$exceptId])->fetchColumn()) {
            throw new InvalidArgumentException('Nomor addendum sudah digunakan pada kontrak ini.');
        }
    }

    private function saveProposal(array $row, array $input): array
    {
        if (!ContractAddendumPolicy::negotiation($row['perubahan'])) throw new InvalidArgumentException('Tandai perubahan teknis atau biaya di Ringkasan.');
        return ['rab_usulan'=>$this->encode($this->rab($input['rows'] ?? null)), 'rab_negosiasi'=>null];
    }

    private function saveNegotiation(array $row, array $input): array
    {
        if (!ContractAddendumPolicy::negotiation($row['perubahan'])) throw new InvalidArgumentException('Tandai perubahan teknis atau biaya di Ringkasan.');
        return ['rab_negosiasi'=>$this->encode($this->rab($input['rows'] ?? null))];
    }

    private function rab(mixed $rows): array
    {
        if (!is_array($rows) || count($rows) > 2000) throw new InvalidArgumentException('RAB mendukung paling banyak 2.000 baris.');
        $validated = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) throw new InvalidArgumentException('Format baris RAB tidak valid.');
            $clean = [
                'nomor'=>$this->string($row['nomor'] ?? '', 255, true),
                'uraian'=>$this->string($row['uraian'] ?? '', 400, true),
                'satuan'=>$this->string($row['satuan'] ?? '', 50, true),
            ];
            foreach (['volume'=>1000000000,'harga'=>100000000000000,'pajak'=>100] as $key=>$max) {
                $value = $row[$key] ?? null;
                if (!is_numeric($value) || !is_finite((float)$value) || $value < 0 || $value > $max) {
                    throw new InvalidArgumentException('Angka pada baris RAB '.($index+1).' tidak valid.');
                }
                $clean[$key] = (float)$value;
            }
            $clean['jumlah'] = round($clean['volume']*$clean['harga']*(1+$clean['pajak']/100), 2);
            if ($clean['jumlah'] > 1000000000000000) throw new InvalidArgumentException('Jumlah pada satu baris RAB terlalu besar.');
            $validated[] = $clean;
        }
        return $validated;
    }

    private function amount(array $row, ?array $final): float
    {
        if ($final === null) return (float)$row['nilai_sebelum'];
        if (!$row['rab_sebelum']) return ContractAddendumPolicy::total($final);
        return round((float)$row['nilai_sebelum']
            + ContractAddendumPolicy::total($final) - ContractAddendumPolicy::total($row['rab_sebelum']), 2);
    }

    private function finalize(array $contract, array $row): array
    {
        if (!$this->canFinalize()) throw new ContractAssignmentAccessDenied('Finalisasi tersedia untuk PA/KPA, Kepala OPD, PPK, atau Super Admin.');
        $changes = $row['perubahan'];
        foreach (['jenis','alasan','pasal','sebelum','sesudah'] as $field) {
            if (empty($changes[$field])) throw new InvalidArgumentException('Lengkapi jenis, alasan, rujukan klausul, dan isi sebelum serta sesudah perubahan.');
        }
        if (!$row['profil']['swakelola'] && empty($changes['kompetisi'])) {
            throw new InvalidArgumentException('Konfirmasikan bahwa perubahan tidak memengaruhi substansi kompetisi.');
        }
        if ((!empty($changes['escrow']) && !in_array('administrasi',$changes['jenis'],true))
            || (!empty($changes['eskalasi']) && !in_array('nilai',$changes['jenis'],true))) {
            throw new InvalidArgumentException('Pilih perubahan administratif untuk rekening penampungan atau perubahan nilai untuk penyesuaian harga.');
        }
        $negotiation = ContractAddendumPolicy::negotiation($changes);
        if (in_array('personel', $changes['jenis'], true) && empty($changes['verifikator'])) {
            throw new InvalidArgumentException('Isi verifikator kesetaraan personel, alat, atau barang pengganti.');
        }
        if ($negotiation && (!$row['rab_negosiasi'] || empty($changes['verifikator']))) {
            throw new InvalidArgumentException('Simpan RAB hasil negosiasi dan isi verifikator teknis terlebih dahulu.');
        }
        $end = $contract['tanggal_selesai'];
        $lastEnd = $this->db->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(perubahan,'$.tanggal_selesai')) FROM kontrak_addendum_neo WHERE kontrak_id=? AND status='FINAL' AND JSON_UNQUOTE(JSON_EXTRACT(perubahan,'$.tanggal_selesai'))<>'' ORDER BY urutan DESC LIMIT 1", [$row['kontrak_id']])->fetchColumn();
        if ($lastEnd) $end = $lastEnd;
        $scheduleChanged = in_array('jadwal', $changes['jenis'], true);
        if (!empty($changes['kesempatan']) && (!$scheduleChanged || array_diff($changes['jenis'], ['jadwal']))) {
            throw new InvalidArgumentException('Pemberian kesempatan hanya untuk penyelesaian pekerjaan dengan perubahan jadwal dan denda.');
        }
        if ($scheduleChanged && (empty($changes['tanggal_selesai']) || $changes['tanggal_selesai'] < $row['tanggal'])) {
            throw new InvalidArgumentException('Isi tanggal selesai revisi yang berlaku sejak addendum.');
        }
        if ($end && $row['tanggal'] > $end) {
            if (empty($changes['kesempatan']) || !$scheduleChanged || array_diff($changes['jenis'], ['jadwal'])) {
                throw new InvalidArgumentException('Setelah masa pelaksanaan, gunakan pemberian kesempatan yang tetap dikenakan denda untuk perubahan jadwal saja.');
            }
        }
        if (($changes['kesempatan'] || $changes['kahar'] || $changes['darurat']) && !$changes['dasar_khusus']) {
            throw new InvalidArgumentException('Cantumkan dasar dan nomor penetapan untuk keadaan khusus.');
        }
        $initial = (float)$row['nilai_awal'];
        $before = (float)$row['nilai_sebelum'];
        $after = $this->amount($row, $row['rab_negosiasi']);
        $baseItems = [];
        foreach ($row['rab_sebelum'] as $item) {
            $baseItems[$this->itemKey($item)] = true;
        }
        foreach ($row['rab_negosiasi'] ?? [] as $item) {
            if (!isset($baseItems[$this->itemKey($item)]) && empty($changes['alasan_item_baru'])) {
                throw new InvalidArgumentException('Cantumkan dasar kewajaran harga satuan untuk item baru.');
            }
        }
        if ($after < 0) throw new InvalidArgumentException('Nilai setelah addendum tidak boleh negatif.');
        if ($after > $before && ContractAddendumPolicy::aboveLimit($initial, $after) && ($row['profil']['swakelola'] || !$changes['darurat'])) {
            throw new InvalidArgumentException('Kenaikan kumulatif melebihi 10% dari nilai awal. Untuk kontrak penyedia, pengecualian memerlukan keadaan darurat dan persetujuan PA.');
        }
        $checklist = ContractAddendumPolicy::checklist($row['profil'], $changes, $initial, $before, $after);
        $present = array_column($this->files((int)$row['id']), 'kategori');
        foreach ($checklist as $key=>[$label,$required]) {
            if ($required && !in_array($key,$present,true)) throw new InvalidArgumentException('Berkas wajib belum diunggah. '.$label.'.');
        }
        $changes['alokasi_anggaran'] = $this->effective->apply($contract,$row,$after,$this->user);
        return ['status'=>'FINAL','nilai_final'=>$after,'perubahan'=>$this->encode($changes),'tgl_final'=>date('Y-m-d H:i:s')];
    }

    private function saveAllocation(array $row, mixed $allocation): array
    {
        if (!is_array($allocation)) throw new InvalidArgumentException('Pembagian alokasi tidak valid.');
        foreach ($allocation as $id=>$amount) {
            if ((int)$id <= 0 || !is_numeric($amount) || !is_finite((float)$amount) || $amount <= 0) {
                throw new InvalidArgumentException('Isi nilai positif untuk setiap uraian anggaran.');
            }
        }
        $changes = $row['perubahan'];
        $changes['alokasi_anggaran'] = $allocation;
        return ['perubahan'=>$this->encode($changes)];
    }

    private function applyLegacy(array $contract, array $row, mixed $allocation): array
    {
        if (!$this->canFinalize()) throw new ContractAssignmentAccessDenied('Penerapan addendum hanya tersedia untuk akun yang dapat melakukan finalisasi.');
        $latest = $this->db->query("SELECT id FROM kontrak_addendum_neo WHERE kontrak_id=? AND status='FINAL' ORDER BY urutan DESC LIMIT 1 FOR UPDATE",
            [$contract['id']])->fetchColumn();
        if ($row['status'] !== 'FINAL' || (int)$row['id'] !== (int)$latest || !is_array($allocation)) {
            throw new InvalidArgumentException('Hanya addendum final terakhir yang dapat diterapkan.');
        }
        $this->effective->apply($contract,$row,(float)$row['nilai_final'],$this->user,$allocation ?: null);
        return [];
    }

    private function saveFile(array $row, array $input, ?array $file): array
    {
        $files = ContractAddendumPolicy::checklist($row['profil'], $row['perubahan'], (float)$row['nilai_awal'],
            (float)$row['nilai_sebelum'], $this->amount($row, $row['rab_negosiasi']));
        $category = (string)($input['kategori'] ?? '');
        if (!isset($files[$category])) throw new InvalidArgumentException('Kategori lampiran tidak tersedia.');
        $id = (int)($input['file_id'] ?? 0);
        $values = ['kategori'=>$category,'judul'=>$this->string($input['judul'] ?? '',180,true),'username_update'=>$this->user['username']];
        if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] < 1 || $file['size'] > 2*1024*1024 || !is_uploaded_file($file['tmp_name'])) {
                throw new InvalidArgumentException('Unggah file hingga 2 MB.');
            }
            $original = basename(str_replace('\\','/', (string)$file['name']));
            $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            $allowed = [
                'pdf'=>['application/pdf'], 'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'png'=>['image/png'],
                'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
                'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            ];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if ($mime === 'application/zip' && in_array($extension,['docx','xlsx'],true)) {
                $archive = new ZipArchive();
                if ($archive->open($file['tmp_name'], ZipArchive::RDONLY) === true) {
                    $mainPart = $extension === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
                    if ($archive->locateName('[Content_Types].xml') !== false && $archive->locateName($mainPart) !== false) {
                        $mime = $allowed[$extension][0];
                    }
                    $archive->close();
                }
            }
            if (!in_array($mime, $allowed[$extension] ?? [], true) || ($category === 'addendum_ttd' && $extension !== 'pdf')) {
                throw new InvalidArgumentException('Gunakan PDF, JPG, PNG, DOCX, atau XLSX. Addendum bertanda tangan harus PDF.');
            }
            $content = file_get_contents($file['tmp_name']);
            if ($content === false) throw new InvalidArgumentException('File gagal dibaca.');
            $values += ['nama_file'=>$this->string($original,255,true),'mime'=>$mime,'ukuran'=>strlen($content),'isi'=>$content];
        } elseif (!$id) {
            throw new InvalidArgumentException('Pilih file untuk diunggah.');
        }
        if ($id) {
            $current = $this->file((int)$row['id'], $id, false);
            if ($category === 'addendum_ttd' && ($values['mime'] ?? $current['mime']) !== 'application/pdf') {
                throw new InvalidArgumentException('Addendum bertanda tangan harus PDF.');
            }
            $this->db->update('kontrak_addendum_file_neo', $values, 'WHERE id=? AND addendum_id=?', [$id,$row['id']]);
        } else {
            $this->db->insert('kontrak_addendum_file_neo', $values + ['addendum_id'=>$row['id']]);
        }
        return [];
    }

    private function deleteFile(int $id, int $file): array
    {
        $this->file($id, $file, false);
        $this->db->query('DELETE FROM kontrak_addendum_file_neo WHERE id=? AND addendum_id=?', [$file,$id]);
        return [];
    }

    public function download(int $contract, int $id, int $file): array
    {
        $this->contract($contract);
        $this->row($contract,$id);
        return $this->file($id,$file,true);
    }

    private function file(int $id, int $file, bool $content): array
    {
        $fields = $content ? 'nama_file,mime,isi' : 'mime';
        $data = $this->db->query("SELECT $fields FROM kontrak_addendum_file_neo WHERE id=? AND addendum_id=?", [$file,$id])->fetch();
        if (!$data) throw new InvalidArgumentException('Lampiran tidak ditemukan.');
        return $data;
    }

    private function itemKey(array $item): string
    {
        return $this->encode([$item['nomor'], $item['uraian'], $item['satuan']]);
    }

    private function string(mixed $value, int $length, bool $required = false): string
    {
        $string = is_string($value) ? trim($value) : '';
        if (mb_strlen($string) > $length || ($required && $string === '')) {
            throw new InvalidArgumentException('Isi kolom wajib dan periksa panjang teks.');
        }
        return $string;
    }

    private function date(mixed $value): string
    {
        $value = $this->string($value, 10, true);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        if (!$date || $date->format('Y-m-d') !== $value || (int)$date->format('Y') < 2000) {
            throw new InvalidArgumentException('Gunakan tanggal yang valid.');
        }
        return $value;
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
}
