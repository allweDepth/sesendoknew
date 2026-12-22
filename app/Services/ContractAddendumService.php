<?php
require_once __DIR__.'/ContractAccessService.php';
require_once __DIR__.'/ContractAddendumPolicy.php';
require_once __DIR__.'/ContractFirstOpportunityForms.php';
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

    private function supportsFirstOpportunity(array $contract, array $row, array $schedule): bool
    {
        return ($contract['kd_wilayah'] ?? '') === '76.01' && ($contract['kd_opd'] ?? '') === '1.03.0.00.0.00.01.0000'
            && ContractFirstOpportunityForms::eligible($row['profil'], $row['perubahan'], $schedule);
    }

    private function firstOpportunitySelected(array $contract, array $row, array $schedule): bool
    {
        return $this->supportsFirstOpportunity($contract, $row, $schedule)
            && !empty($row['perubahan']['data_dokumen']['sop_pk03']);
    }

    private function coveredByFirstOpportunity(string $kind): bool
    {
        return in_array($kind,['surat','kesanggupan','progres','justek','jadwal','denda_jaminan','kesempatan','addendum'],true);
    }

    public function read(int $contractId, int $id = 0): array
    {
        $contract = $this->contract($contractId);
        $list = $this->db->query('SELECT id,urutan,nomor,tanggal,status,nilai_final FROM kontrak_addendum_neo WHERE kontrak_id=? ORDER BY urutan DESC', [$contractId])->fetchAll();
        $id = $id ?: (int)($list[0]['id'] ?? 0);
        $row = $id ? $this->row($contractId, $id) : null;
        $profile = $row['profil'] ?? ContractAddendumPolicy::profile($contract);
        $changes = $row['perubahan'] ?? [];
        $schedule = $row && !empty($changes['kesempatan']) ? $this->opportunitySchedule($contract, $row) : [];
        $changes['lintas_tahun'] = $schedule['lintas_tahun'] ?? false;
        $after = $row ? $this->amount($row, $row['rab_negosiasi'] ?? null) : 0;
        $files = $id ? $this->files($id) : [];
        $current = $this->effective->current($contractId);
        $lastFinal = current(array_filter($list, static fn($item) => $item['status'] === 'FINAL'));
        $documents = $row ? ContractAddendumPolicy::documents($profile, $changes, (bool)$row['rab_negosiasi']) : [];
        $sopEligible = $row && $this->supportsFirstOpportunity($contract, $row, $schedule);
        $sopSelected = $row && $this->firstOpportunitySelected($contract, $row, $schedule);
        if ($sopSelected) {
            $documents = array_filter($documents, fn($kind)=>!$this->coveredByFirstOpportunity($kind), ARRAY_FILTER_USE_KEY);
        }
        $changes['_pk03'] = $sopSelected;
        $sources = [];
        foreach ($documents as $kind=>$title) {
            $source = ContractAddendumPolicy::documentSource($kind,$profile,$changes);
            if ($source) $sources[$kind] = $source;
        }
        $examples = $this->db->query("SELECT id,judul,mime_type FROM kontrak_dokumen_neo
            WHERE kontrak_id=? AND jenis_dokumen='LAINNYA' AND is_deleted=0
              AND keterangan LIKE 'Contoh simulasi SOP Sesendok.%' ORDER BY id", [$contractId])->fetchAll();
        return [
            'profil'=>$profile, 'daftar'=>$list, 'addendum'=>$row, 'files'=>$files,
            'jenis'=>ContractAddendumPolicy::CHANGES,
            'dokumen'=>$documents,
            'sumber_dokumen'=>$sources,
            'sop_pk03_tersedia'=>$sopEligible,
            'formulir_ks'=>$sopSelected ? ContractFirstOpportunityForms::catalog() : [],
            'alur_ks'=>$sopEligible ? ContractFirstOpportunityForms::workflow() : [],
            'varian_ks'=>$sopSelected ? ContractFirstOpportunityForms::variant($row) : '',
            'ks_edit_akhir'=>$sopSelected && $row['status'] === 'FINAL' && $this->canManage($contract),
            'contoh'=>$examples,
            'rujukan_dokumen'=>ContractAddendumPolicy::documentReferences($documents),
            'tingkat_scm'=>ContractAddendumPolicy::scmStage($profile,$changes),
            'kolom_justek'=>isset($documents['justek']) ? ContractAddendumPolicy::technicalDocumentFields(!empty($changes['kesempatan'])) : [],
            'kolom_dokumen'=>ContractAddendumPolicy::documentFields($documents),
            'aturan_kesempatan'=>ContractAddendumPolicy::OPPORTUNITY_RULES,
            'jadwal_kesempatan'=>$schedule,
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
                $followUp = $row['status'] === 'FINAL' && $this->canMaintainFirstOpportunity($contract,$row,$action,$input);
                if ($row['status'] !== 'DRAF' && !$reportReceipt && !$followUp && $action !== 'apply-legacy') {
                    throw new InvalidArgumentException('Addendum final bersifat arsip.');
                }
                if ((int)($input['versi'] ?? 0) !== (int)$row['versi']) {
                    throw new InvalidArgumentException('Data telah berubah. Muat ulang addendum sebelum menyimpan.');
                }
                $update = match ($action) {
                    'allocation' => $this->saveAllocation($row, $input['alokasi'] ?? null),
                    'apply-legacy' => $this->applyLegacy($contract, $row, $input['alokasi'] ?? []),
                    'save' => $this->saveChanges($row, $input),
                    'document-data' => $this->saveDocumentData($row, $input),
                    'ks-settings' => $this->saveFirstOpportunitySettings($contract, $row, $input),
                    'ks-data' => $this->saveFirstOpportunityData($contract, $row, $input),
                    'proposal' => $this->saveProposal($row, $input),
                    'negotiation' => $this->saveNegotiation($row, $input),
                    'file-save' => $this->saveFile($contract, $row, $input, $upload),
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
        if (($latest['status'] ?? '') === 'DRAF') throw new InvalidArgumentException('Selesaikan penyusunan addendum sebelumnya terlebih dahulu.');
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
        $opportunity = ($input['mode'] ?? '') === 'kesempatan';
        if ($opportunity && $profile['swakelola']) {
            throw new InvalidArgumentException('Pemberian kesempatan ini berlaku untuk kontrak melalui penyedia.');
        }
        $this->db->query('INSERT INTO kontrak_addendum_neo
            (kontrak_id,urutan,nomor,tanggal,nilai_awal,nilai_sebelum,profil,rab_awal,rab_sebelum,rab_usulan,perubahan,username_insert,username_update)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $id, (int)($previous['urutan'] ?? 0)+1, $number, $date,
            $previous['nilai_awal'] ?? $contract['nilai_kontrak'], $previous['nilai_final'] ?? $contract['nilai_kontrak'],
            $this->encode($previous['profil'] ?? $profile), $this->encode($original), $this->encode($start), $this->encode($start),
            $opportunity ? $this->encode(['jenis'=>['jadwal'], 'kesempatan'=>true]) : '{}',
            $this->user['username'], $this->user['username'],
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
        foreach (['jaminan','syarat','pelaksanaan','kahar','darurat','kesempatan','apbn','escrow','eskalasi','kompetisi',
                  'persetujuan','rapat','spmk','scm'] as $flag) {
            $changes[$flag] = !empty($input[$flag]);
        }
        if ($changes['kesempatan'] && ($row['profil']['swakelola'] || $changes['jenis'] !== ['jadwal'] || $changes['kahar'])) {
            throw new InvalidArgumentException('Pemberian kesempatan berlaku untuk penyedia dengan perubahan jadwal karena keterlambatan.');
        }
        if ($changes['scm'] && (!$row['profil']['konstruksi'] || $row['profil']['swakelola'])) {
            throw new InvalidArgumentException('SCM tersedia untuk kontrak pekerjaan konstruksi melalui penyedia.');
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
        $changes['data_dokumen'] = $row['perubahan']['data_dokumen'] ?? [];
        $update = ['nomor'=>$number,'tanggal'=>$date,'perubahan'=>$this->encode($changes)];
        if (!ContractAddendumPolicy::negotiation($changes)) $update['rab_negosiasi'] = null;
        return $update;
    }

    private function saveDocumentData(array $row, array $input): array
    {
        $changes = $row['perubahan'];
        $data = $changes['data_dokumen'] ?? [];
        $documents = ContractAddendumPolicy::documents($row['profil'], $changes, (bool)$row['rab_negosiasi']);
        foreach (ContractAddendumPolicy::documentFields($documents) as $field => [$label, $type]) {
            if (!array_key_exists($field, $input)) continue;
            $value = $this->string($input[$field], $type === 'textarea' ? 6000 : 150);
            if ($type === 'date' && $value !== '') $value = $this->date($value);
            if (in_array($type, ['percent','percent_complete'], true) && $value !== '' &&
                (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $value) || (float)$value > ($type === 'percent' ? 99.99 : 100))) {
                throw new InvalidArgumentException('Periksa rentang persentase pada kolom '.$label.'.');
            }
            $data[$field] = $value;
        }
        if (array_key_exists('tingkat_scm', $input)) {
            $level = $this->string($input['tingkat_scm'], 1, true);
            if (!isset(ContractAddendumPolicy::SCM_STAGES[$level]) || !ContractAddendumPolicy::scmStage($row['profil'],$changes)) {
                throw new InvalidArgumentException('Pilih tingkat SCM yang berlaku untuk paket ini.');
            }
            $data['tingkat_scm'] = (int)$level;
        }
        foreach ($documents as $kind=>$title) {
            if (array_key_exists('catatan_'.$kind, $input)) {
                $data['catatan_'.$kind] = $this->string($input['catatan_'.$kind], 6000);
            }
        }
        if (isset($input['aturan'])) {
            $rule = $this->string($input['aturan'], 30);
            if ($rule !== '' && !isset(ContractAddendumPolicy::OPPORTUNITY_RULES[$rule])) {
                throw new InvalidArgumentException('Pilih ketentuan pemberian kesempatan yang berlaku.');
            }
            $data['aturan'] = $rule;
        }
        $changes['data_dokumen'] = $data;
        return ['perubahan'=>$this->encode($changes)];
    }

    private function canMaintainFirstOpportunity(array $contract, array $row, string $action, array $input): bool
    {
        if (!in_array($action,['ks-data','file-save','file-delete'],true) || empty($row['perubahan']['kesempatan'])
            || !$this->firstOpportunitySelected($contract,$row,$this->opportunitySchedule($contract,$row))) return false;
        if ($action === 'ks-data') return ContractFirstOpportunityForms::followUp((string)($input['kind'] ?? ''));
        $id = (int)($input['file_id'] ?? 0);
        $newCategory = (string)($input['kategori'] ?? '');
        if ($action === 'file-save' && !ContractFirstOpportunityForms::followUp($newCategory)) return false;
        return !$id || ContractFirstOpportunityForms::followUp($this->file((int)$row['id'],$id,false)['kategori']);
    }

    private function saveFirstOpportunitySettings(array $contract, array $row, array $input): array
    {
        if (empty($row['perubahan']['kesempatan'])
            || !$this->supportsFirstOpportunity($contract, $row, $this->opportunitySchedule($contract,$row))) {
            throw new InvalidArgumentException('SOP KS-03 tersedia untuk kesempatan pertama pekerjaan konstruksi DPUPR Kabupaten Pasangkayu.');
        }
        $changes = $row['perubahan'];
        $changes['data_dokumen']['sop_pk03'] = ($input['sop_pk03'] ?? '') === '1';
        return ['perubahan'=>$this->encode($changes)];
    }

    private function saveFirstOpportunityData(array $contract, array $row, array $input): array
    {
        $changes = $row['perubahan'];
        if (empty($changes['kesempatan']) || !$this->firstOpportunitySelected($contract,$row,$this->opportunitySchedule($contract,$row))) {
            throw new InvalidArgumentException('Pilih SOP KS-03 untuk paket ini terlebih dahulu.');
        }
        $kind = $this->string($input['kind'] ?? '', 5, true);
        $changes['data_dokumen']['ks'] = ContractFirstOpportunityForms::save($row,$kind,$input['values'] ?? [],$input['tables'] ?? []);
        return ['perubahan'=>$this->encode($changes)];
    }

    private function opportunitySchedule(array $contract, array $row): array
    {
        if (isset($row['perubahan']['jadwal_kesempatan'])) return $row['perubahan']['jadwal_kesempatan'];
        $previous = $this->db->query("SELECT perubahan FROM kontrak_addendum_neo
            WHERE kontrak_id=? AND status='FINAL' AND urutan<? ORDER BY urutan DESC", [$contract['id'],$row['urutan']])->fetchAll();
        $end = '';
        $stage = 1;
        foreach ($previous as $item) {
            $change = json_decode($item['perubahan'], true, 512, JSON_THROW_ON_ERROR);
            if ($end === '') $end = $change['tanggal_selesai'] ?? '';
            if (!empty($change['kesempatan'])) $stage++;
        }
        $end = $end ?: (string)$contract['tanggal_selesai'];
        $next = $row['perubahan']['tanggal_selesai'] ?? '';
        $days = $end && $next ? (int)(new DateTimeImmutable($end))->diff(new DateTimeImmutable($next))->format('%r%a') : 0;
        return [
            'tahap'=>$stage, 'batas_awal'=>$end, 'hari'=>$days,
            'mulai'=>$end ? (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d') : '',
            'lintas_tahun'=>$days > 0 && substr($end,0,4) !== substr($next,0,4),
        ];
    }

    private function validateOpportunity(array $row, array $schedule, bool $sop): void
    {
        $data = $row['perubahan']['data_dokumen'] ?? [];
        if ($row['profil']['swakelola'] || empty($schedule['batas_awal']) || $schedule['hari'] < 1) {
            throw new InvalidArgumentException('Pemberian kesempatan memerlukan batas pelaksanaan sebelumnya dan tanggal selesai yang lebih akhir.');
        }
        $fields = $sop ? ['aturan','progres'] : ['aturan','tanggal_progres','progres','sisa','analisis','rencana','denda','jaminan_pelaksanaan'];
        foreach ($fields as $field) {
            if (($data[$field] ?? '') === '') {
                throw new InvalidArgumentException('Lengkapi ketentuan, hasil pemeriksaan, penilaian PPK, jadwal, denda, dan jaminan pada Dokumen dan Cetak.');
            }
        }
        if (!$sop && $data['tanggal_progres'] > $row['tanggal']) {
            throw new InvalidArgumentException('Tanggal pemeriksaan progres harus paling lambat pada tanggal adendum.');
        }
        $guaranteeEnd = $data['tanggal_akhir_jaminan'] ?? '';
        if (!$sop && (!empty($row['perubahan']['jaminan']) || $guaranteeEnd !== '') && $guaranteeEnd < $row['perubahan']['tanggal_selesai']) {
            throw new InvalidArgumentException('Masa berlaku jaminan harus mencakup batas akhir pemberian kesempatan.');
        }
        if ($data['aturan'] === 'lkpp_2026') {
            if ($row['tanggal'] > $schedule['batas_awal']) {
                throw new InvalidArgumentException('Menurut ketentuan ini, adendum pemberian kesempatan dibuat sebelum masa pelaksanaan atau kesempatan sebelumnya berakhir.');
            }
            if (($schedule['tahap'] === 1 && $schedule['hari'] > 50) || $schedule['tahap'] > 2) {
                throw new InvalidArgumentException('Ketentuan umum LKPP membatasi kesempatan pertama hingga 50 hari kalender, dengan satu kesempatan kedua berdasarkan kebutuhan.');
            }
        }
        if (!$sop && $schedule['lintas_tahun'] && ($data['dana_lintas_tahun'] ?? '') === '') {
            throw new InvalidArgumentException('Catat sumber dana dan dasar penganggaran untuk sisa pekerjaan lintas tahun.');
        }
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
        if ((!empty($changes['kesempatan']) || !empty($changes['kahar']) || !empty($changes['darurat'])) && empty($changes['dasar_khusus'])) {
            throw new InvalidArgumentException('Cantumkan dasar dan nomor penetapan untuk keadaan khusus.');
        }
        if (!empty($changes['kesempatan'])) {
            $schedule = $this->opportunitySchedule($contract, $row);
            $sop = $this->firstOpportunitySelected($contract,$row,$schedule);
            $this->validateOpportunity($row, $schedule, $sop);
            if ($sop) ContractFirstOpportunityForms::assertAddendum($row,$schedule,ContractFirstOpportunityForms::variant($row));
            $changes['lintas_tahun'] = $schedule['lintas_tahun'];
            $changes['jadwal_kesempatan'] = $schedule;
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
        $checklist = ContractAddendumPolicy::checklist($row['profil'], $changes + ['_pk03'=>$sop ?? false], $initial, $before, $after);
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

    private function saveFile(array $contract, array $row, array $input, ?array $file): array
    {
        $changes = $row['perubahan'];
        if (!empty($changes['kesempatan'])) {
            $schedule = $this->opportunitySchedule($contract, $row);
            $changes['lintas_tahun'] = $schedule['lintas_tahun'];
            $changes['_pk03'] = $this->firstOpportunitySelected($contract,$row,$schedule);
        }
        $files = ContractAddendumPolicy::checklist($row['profil'], $changes, (float)$row['nilai_awal'],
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

    public function documentPdf(int $contractId, int $id, string $kind, bool $forSignature = false, string $format = 'pdf'): string
    {
        $contract = $this->contract($contractId);
        $row = $this->row($contractId, $id);
        $changes = $row['perubahan'];
        $schedule = !empty($changes['kesempatan']) ? $this->opportunitySchedule($contract, $row) : [];
        $ks = ContractFirstOpportunityForms::catalog()[$kind] ?? null;
        $sop = $this->firstOpportunitySelected($contract,$row,$schedule);
        if ($ks) {
            if (!$sop) throw new InvalidArgumentException('Dokumen tidak tersedia.');
            return $this->firstOpportunityDocument($contract,$row,$kind,$ks,$schedule,$forSignature,$format);
        }
        $documents = ContractAddendumPolicy::documents($row['profil'], $changes, (bool)$row['rab_negosiasi']);
        if (!isset($documents[$kind]) || $format === 'word' || ($sop && $this->coveredByFirstOpportunity($kind))) {
            throw new InvalidArgumentException('Dokumen tidak tersedia.');
        }

        require_once __DIR__.'/ContractOfficialService.php';
        require_once __DIR__.'/ContractAddendumPdfService.php';
        $reference = ContractAddendumPolicy::documentReferences($documents)[$kind] ?? null;
        $data = $changes['data_dokumen'] ?? [];
        if ($forSignature) {
            if ($row['status'] !== 'DRAF' || !$this->canManage($contract)) {
                throw new ContractAssignmentAccessDenied('Cetak untuk tanda tangan tersedia untuk pengelola addendum.');
            }
            if ($reference && (empty($data['nomor_'.$reference]) || empty($data['tanggal_'.$reference]))) {
                throw new DomainException('Simpan nomor dan tanggal dokumen sebelum mencetak untuk tanda tangan.');
            }
            if ($kind === 'addendum' && (empty($changes['pasal']) || empty($changes['sebelum']) || empty($changes['sesudah']))) {
                throw new DomainException('Simpan klausul dan isi perubahan sebelum mencetak untuk tanda tangan.');
            }
            [$scmType,$stage] = ContractAddendumPolicy::scmDocument($kind) ?? ['',0];
            if ($scmType === 'peringatan') {
                $planned = $data['target_uji_'.$stage] ?? '';
                $actual = $data['hasil_uji_'.$stage] ?? '';
                if ($planned === '' || $actual === '' || (float)$actual >= (float)$planned
                    || empty($data['nomor_uji_scm_'.$stage]) || empty($data['tanggal_uji_scm_'.$stage])) {
                    throw new DomainException('Surat peringatan kontrak kritis memerlukan berita acara evaluasi tahap yang menunjukkan target uji coba tidak tercapai.');
                }
                if ($data['tanggal_'.$reference] < $data['tanggal_uji_scm_'.$stage]) {
                    throw new DomainException('Tanggal surat peringatan harus sama dengan atau sesudah tanggal berita acara evaluasi.');
                }
            }
        }
        // Resolve the responsible official on the date of this document.
        $official = ContractOfficialService::resolve(array_replace($contract, [
            'tanggal_kontrak'=>($data['tanggal_'.$reference] ?? '') ?: $row['tanggal'],
        ]));
        return (new ContractAddendumPdfService())->render(
            $kind, $documents[$kind], $row, $official, $this->vendor($contract), $this->user,
            $this->amount($row, $row['rab_negosiasi']), $schedule
        );
    }

    private function firstOpportunityDocument(
        array $contract, array $row, string $kind, array $schema, array $schedule, bool $forSignature, string $format
    ): string {
        $forms = ContractFirstOpportunityForms::data($row);
        $inputs = $forms[$schema['storage']]['values'] ?? [];
        if ($forSignature) {
            if (!$this->canManage($contract) || ($row['status'] !== 'DRAF' && !$schema['follow_up'])) {
                throw new ContractAssignmentAccessDenied('Cetak untuk tanda tangan tersedia untuk pengelola addendum.');
            }
            if (ContractFirstOpportunityForms::isAddendum($kind)) {
                if (($row['perubahan']['data_dokumen']['progres'] ?? '') === '') {
                    throw new DomainException('Simpan progres fisik terverifikasi sebelum mencetak adendum untuk tanda tangan.');
                }
                ContractFirstOpportunityForms::assertAddendum($row,$schedule,$kind);
            } elseif (isset($schema['fields']['nomor']) && (empty($inputs['nomor']) || empty($inputs['tanggal']))) {
                throw new DomainException('Simpan nomor dan tanggal dokumen sebelum mencetak untuk tanda tangan.');
            }
            if ($kind === 'ks14' && (($forms['ks05']['values']['keputusan'] ?? '') !== 'tidak_layak'
                || empty($inputs['alasan']) || empty($inputs['tindak_lanjut']))) {
                throw new DomainException('Simpan keputusan tidak layak pada KS-05, alasan penolakan, dan tindak lanjut sebelum mencetak KS-14.');
            }
        }
        require_once __DIR__.'/ContractOfficialService.php';
        require_once __DIR__.'/ContractFirstOpportunityOutput.php';
        $official = ContractOfficialService::resolve(array_replace($contract, [
            'tanggal_kontrak'=>($inputs['tanggal'] ?? '') ?: $row['tanggal'],
        ]));
        return (new ContractFirstOpportunityOutput())->render($kind,$format,$row,$official,$this->vendor($contract),$this->user,$schedule);
    }

    private function vendor(array $contract): array
    {
        return empty($contract['rekanan_id']) ? [] : ($this->db->query(
            'SELECT nama_perusahaan,direktur,jabatan,alamat FROM rekanan_neo WHERE id=? AND kd_wilayah=? AND is_deleted=0',
            [$contract['rekanan_id'],$contract['kd_wilayah']]
        )->fetch() ?: []);
    }

    private function file(int $id, int $file, bool $content): array
    {
        $fields = $content ? 'nama_file,mime,isi' : 'mime,kategori';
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
