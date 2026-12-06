<?php
require_once __DIR__.'/ContractAddendumPolicy.php';
require_once __DIR__.'/ContractAccessService.php';

final class ContractAddendumEffectiveService
{
    public const RESERVED = '(k.setujui=1 OR EXISTS (SELECT 1 FROM kontrak_addendum_berlaku_neo applied WHERE applied.kontrak_id=k.id))';
    private const REALIZATION_ROWS = "FROM daftar_realisasi_neo dr
        LEFT JOIN laporan_keuangan_transaksi_neo t ON CONVERT(t.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.transaksi_uuid USING utf8mb4) COLLATE utf8mb4_general_ci
        AND CONVERT(t.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_wilayah USING utf8mb4) COLLATE utf8mb4_general_ci
        AND CONVERT(t.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci=CONVERT(dr.kd_opd USING utf8mb4) COLLATE utf8mb4_general_ci
        AND t.tahun=dr.tahun WHERE dr.kontrak_id=? AND dr.is_deleted=0 AND COALESCE(t.jenis_transaksi,'')<>'GU'";

    public function __construct(private DB $db) {}

    public function current(int $contractId): ?array
    {
        $row = $this->db->query('SELECT a.id,a.nomor,a.tanggal,a.nilai_final FROM kontrak_addendum_berlaku_neo p
            JOIN kontrak_addendum_neo a ON a.id=p.addendum_id AND a.kontrak_id=p.kontrak_id AND a.status=\'FINAL\'
            WHERE p.kontrak_id=?', [$contractId])->fetch();
        return $row ?: null;
    }

    public function assertOriginalEditable(int $contractId): void
    {
        // Serialize original edits with finalization.
        $this->db->query('SELECT id FROM kontrak_neo WHERE id=? FOR UPDATE', [$contractId])->fetchColumn();
        if ($this->hasAddendum($contractId, true)) {
            throw new InvalidArgumentException('Perubahan nilai, alokasi, dan RAB dilakukan melalui addendum.');
        }
    }

    public function hasAddendum(int $contractId, bool $lock = false): bool
    {
        return (bool)$this->db->query('SELECT id FROM kontrak_addendum_neo WHERE kontrak_id=? LIMIT 1'.($lock ? ' FOR UPDATE' : ''),
            [$contractId])->fetchColumn();
    }

    public function rab(int $contractId): array
    {
        return $this->db->query('SELECT id,nomor,uraian,satuan,type,kontrak_item_id,vol_addendum vol_negoisasi,
            harga_sat_addendum harga_sat_negoisasi,pajak_addendum pajak,jumlah_addendum jumlah_negoisasi,bobot_addendum bobot
            FROM rab_paket_neo WHERE kontrak_id=? AND is_deleted=0 AND urutan_addendum IS NOT NULL ORDER BY urutan_addendum,id',
            [$contractId])->fetchAll();
    }

    public function items(array $contract, bool $lock = false): array
    {
        return $this->db->query('SELECT id,tahap,anggaran_id,kd_sub_keg,kd_akun,uraian,pagu,nilai_kontrak
            FROM kontrak_item_neo WHERE kontrak_id=? AND is_deleted=0 ORDER BY tahap,anggaran_id' . ($lock ? ' FOR UPDATE' : ''),
            [$contract['id']])->fetchAll();
    }

    public function realizationByBudget(int $contractId, array $exclude = []): array
    {
        $params = [$contractId];
        $filter = '';
        if (!empty($exclude['uuid'])) {
            $filter = ' AND (dr.transaksi_uuid IS NULL OR dr.transaksi_uuid<>?)';
            $params[] = $exclude['uuid'];
        } elseif (!empty($exclude['id'])) {
            $filter = ' AND dr.id<>?';
            $params[] = $exclude['id'];
        }
        $rows = $this->db->query('SELECT dr.dok,dr.id_dok_anggaran,dr.jumlah '.self::REALIZATION_ROWS.$filter.' FOR UPDATE',$params)->fetchAll();
        $totals = [];
        foreach ($rows as $row) {
            $key = strtolower((string)$row['dok']).':'.$row['id_dok_anggaran'];
            $totals[$key] = ($totals[$key] ?? 0) + (float)$row['jumlah'];
        }
        return $totals;
    }

    /** Caller holds the kontrak_neo row lock for the entire transaction. */
    public function apply(array $contract, array $addendum, float $after, array $user, ?array $legacyAllocation = null): array
    {
        $id = (int)$contract['id'];
        $previous = $this->current($id);
        if ((int)($previous['id'] ?? 0) === (int)$addendum['id']) return [];
        if ($this->cents($after) <= 0) throw new InvalidArgumentException('Nilai kontrak hasil addendum harus lebih besar dari nol.');
        $items = $this->items($contract,true);
        if (!$items) $items = [$this->legacyBudgetItem($contract)];
        $submitted = $legacyAllocation ?? ($addendum['perubahan']['alokasi_anggaran'] ?? []);
        $allocation = $this->allocation($items, $submitted, $after);
        $actual = $this->realizationByBudget($id);
        if ($this->cents(array_sum($actual)) > $this->cents($after)) {
            throw new InvalidArgumentException('Nilai addendum lebih kecil dari realisasi kontrak yang telah tercatat.');
        }

        foreach ($items as $item) {
            $itemId = (int)$item['id'];
            $value = $allocation[$itemId];
            if (trim((string)$item['kd_akun']) === '') {
                throw new InvalidArgumentException('Lengkapi kode rekening pada uraian anggaran '.$item['uraian'].' sebelum menerapkan addendum.');
            }
            $key = $item['tahap'].':'.$item['anggaran_id'];
            // Legacy rows can have no matching budget key. Their amounts still count toward the contract ceiling.
            if ($this->cents($actual[$key] ?? 0) > $this->cents($value)) {
                throw new InvalidArgumentException('Alokasi addendum lebih kecil dari realisasi yang tercatat pada '.$item['uraian'].'.');
            }
            $changed = $this->cents($value) !== $this->cents($item['nilai_kontrak']);
            if ($itemId && !$changed && ($previous || $contract['setujui'])) continue;
            ContractAccessService::assert($user,array_replace($contract,['kd_sub_keg'=>$item['kd_sub_keg']]),'dapat_input');
            $available = $this->available($contract,$item);
            if ($this->cents($value) > $this->cents($available)) {
                throw new InvalidArgumentException('Alokasi addendum melampaui pagu tersedia pada '.$item['uraian'].'.');
            }
            if (!$itemId) {
                unset($item['id']);
                $itemId = (int)$this->db->insert('kontrak_item_neo',array_replace($item,[
                    'kontrak_id'=>$id,'kd_wilayah'=>$contract['kd_wilayah'],'kd_opd'=>$contract['kd_opd'],
                    'tahun'=>$contract['tahun'],'username_insert'=>$user['username'],'nilai_kontrak'=>$value,
                ]));
                unset($allocation[0]);
                $allocation[$itemId] = $value;
                $items[0]['id'] = $itemId;
            } elseif ($changed) {
                $this->db->update('kontrak_item_neo',[
                    'nilai_kontrak'=>$value,'username_update'=>$user['username'],'tgl_update'=>date('Y-m-d H:i:s'),
                ],'WHERE id=?',[$itemId]);
            }
        }
        if ($this->cents($after) !== $this->cents($contract['nilai_kontrak'])) {
            $this->db->update('kontrak_neo', ['nilai_kontrak'=>$after,'username_update'=>$user['username'],
                'tgl_update'=>date('Y-m-d H:i:s')], 'WHERE id=?', [$id]);
        }

        if (!$previous || $addendum['rab_negosiasi'] !== null) {
            $this->applyRab($contract, $addendum['rab_negosiasi'] ?? $addendum['rab_sebelum'], $user['username'], $items);
        }
        $this->db->query('INSERT INTO kontrak_addendum_berlaku_neo(kontrak_id,addendum_id) VALUES (?,?)
            ON DUPLICATE KEY UPDATE addendum_id=VALUES(addendum_id)', [$id,$addendum['id']]);
        return $allocation;
    }

    private function allocation(array $items, array $submitted, float $total): array
    {
        $existing = array_column($items,'nilai_kontrak','id');
        if (count($items) === 1) return [array_key_first($existing)=>$total];
        if (!$submitted && $this->cents(array_sum($existing)) === $this->cents($total)) return $existing;
        if (array_diff_key($existing,$submitted) || array_diff_key($submitted,$existing)) {
            throw new InvalidArgumentException('Simpan pembagian nilai baru ke setiap uraian pada tab Alokasi Anggaran.');
        }
        $cents = 0;
        foreach ($submitted as $id=>$amount) {
            if (!is_numeric($amount) || !is_finite((float)$amount) || $amount <= 0 || $amount > $total) {
                throw new InvalidArgumentException('Alokasi setiap uraian anggaran harus lebih besar dari nol.');
            }
            $part = $this->cents($amount);
            if ($part <= 0) throw new InvalidArgumentException('Alokasi setiap uraian anggaran harus lebih besar dari nol.');
            $submitted[$id] = $part / 100;
            $cents += $part;
        }
        if ($cents !== $this->cents($total)) {
            throw new InvalidArgumentException('Jumlah alokasi per uraian harus sama dengan nilai kontrak setelah addendum.');
        }
        return $submitted;
    }

    private function legacyBudgetItem(array $contract): array
    {
        $stage = $contract['tahap'];
        if (!in_array($stage,['dpa','dppa'],true) || empty($contract['anggaran_id'])) {
            throw new InvalidArgumentException('Hubungkan kontrak ke uraian DPA/DPPA sebelum menerapkan addendum.');
        }
        $source = (int)$contract['anggaran_id'];
        $approval = (int)$contract['pengesahan_anggaran_id'];
        if ($approval) {
            $budget = $this->db->query('SELECT kd_sub_keg,kd_akun,uraian,pagu FROM anggaran_pengesahan_rincian_neo
                WHERE pengesahan_id=? AND tahap=? AND anggaran_id=?',[$approval,$stage,$source])->fetch();
        } else {
            $budget = $this->db->query("SELECT kd_sub_keg,kd_akun,uraian,jumlah pagu FROM {$stage}_neo
                WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND setujui=1 AND kunci=1 AND is_deleted=0",
                [$source,$contract['kd_wilayah'],$contract['kd_opd'],$contract['tahun']])->fetch();
        }
        if (!$budget || !$budget['kd_sub_keg']) {
            throw new InvalidArgumentException('Uraian DPA/DPPA kontrak lama tidak dapat digunakan.');
        }
        $budget['uraian'] ??= (string)$contract['uraian_kontrak'];
        return $budget+['id'=>0,'tahap'=>$stage,'anggaran_id'=>$source,'nilai_kontrak'=>$contract['nilai_kontrak']];
    }

    private function available(array $contract, array $item): float
    {
        $stage = $item['tahap'];
        $table = $stage === 'dppa' ? 'dppa_neo' : 'dpa_neo';
        $budget = $this->db->query("SELECT jumlah,setujui,kunci,is_deleted FROM $table WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? FOR UPDATE",
            [$item['anggaran_id'],$contract['kd_wilayah'],$contract['kd_opd'],$contract['tahun']])->fetch();
        $approval = (int)$contract['pengesahan_anggaran_id'];
        $pagu = $approval
            ? $this->db->query('SELECT pagu FROM anggaran_pengesahan_rincian_neo WHERE pengesahan_id=? AND tahap=? AND anggaran_id=?',
                [$approval,$stage,$item['anggaran_id']])->fetchColumn()
            : ($budget && $budget['setujui'] && $budget['kunci'] && !$budget['is_deleted'] ? $budget['jumlah'] : false);
        if ($pagu === false) throw new InvalidArgumentException('Uraian anggaran addendum tidak tersedia pada DPA/DPPA kontrak.');
        $others = $this->db->query('SELECT i.nilai_kontrak FROM kontrak_item_neo i
            JOIN kontrak_neo k ON k.id=i.kontrak_id AND k.is_deleted=0 AND '.self::RESERVED.'
            WHERE i.tahap=? AND i.anggaran_id=? AND i.kontrak_id<>? AND i.is_deleted=0 FOR UPDATE',
            [$stage,$item['anggaran_id'],$contract['id']])->fetchAll();
        return min((float)$item['pagu'], (float)$pagu - array_sum(array_column($others,'nilai_kontrak')));
    }

    private function applyRab(array $contract, array $rab, string $username, array $items): void
    {
        $id = (int)$contract['id'];
        $total = ContractAddendumPolicy::total($rab);
        $original = $this->db->query("SELECT id,nomor,uraian,satuan,kontrak_item_id FROM rab_paket_neo
            WHERE kontrak_id=? AND is_deleted=0 AND COALESCE(type,'')<>'KETERANGAN'
            ORDER BY urutan_addendum IS NULL,COALESCE(urutan_addendum,NULLIF(urutan,0),id),id FOR UPDATE", [$id])->fetchAll();
        $existing = [];
        foreach ($original as $item) $existing[$this->itemKey($item)][] = $item;
        $this->db->query('UPDATE rab_paket_neo SET urutan_addendum=NULL,vol_addendum=NULL,harga_sat_addendum=NULL,
            jumlah_addendum=NULL,pajak_addendum=NULL,bobot_addendum=NULL WHERE kontrak_id=? AND urutan_addendum IS NOT NULL', [$id]);
        foreach ($rab as $index=>$item) {
            $key = $this->itemKey($item);
            $old = empty($existing[$key]) ? null : array_shift($existing[$key]);
            $amount = (float)$item['jumlah'];
            $values = [
                'urutan_addendum'=>$index+1,'vol_addendum'=>$item['volume'],'harga_sat_addendum'=>$item['harga'],
                'jumlah_addendum'=>$amount,'pajak_addendum'=>$item['pajak'],'bobot_addendum'=>$total > 0 ? $amount/$total*100 : 0,
            ];
            if ($old) {
                $this->db->update('rab_paket_neo',$values,'WHERE id=? AND kontrak_id=?',[$old['id'],$id]);
                continue;
            }
            $single = count($items) === 1 ? $items[0] : null;
            $this->db->insert('rab_paket_neo',$values+[
                'khusus_addendum'=>1,'kontrak_id'=>$id,'kontrak_item_id'=>$single['id'] ?? null,
                'tahun'=>$contract['tahun'],'kd_wilayah'=>$contract['kd_wilayah'],'kd_opd'=>$contract['kd_opd'],
                'id_renja_p'=>0,'id_dpa'=>($single['tahap'] ?? '') === 'dpa' ? $single['anggaran_id'] : 0,
                'id_dppa'=>($single['tahap'] ?? '') === 'dppa' ? $single['anggaran_id'] : 0,
                'nomor'=>$item['nomor'],'uraian'=>$item['uraian'],'satuan'=>$item['satuan'],'type'=>'PEKERJAAN','username_insert'=>$username,
            ]);
        }
    }

    private function itemKey(array $item): string
    {
        return json_encode([$item['nomor'],$item['uraian'],$item['satuan']],JSON_THROW_ON_ERROR);
    }

    private function cents(mixed $value): int
    {
        return (int)round((float)$value*100);
    }
}
