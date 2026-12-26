<?php

final class PerformanceAgreementBudget
{
    public function __construct(private DB $db, private array $scope)
    {
    }

    public function subactivities(string $basis, bool $approvedOnly = true): array
    {
        if (!in_array($basis, ['dpa', 'dppa'], true)) {
            throw new InvalidArgumentException('Basis anggaran Perjanjian Kinerja tidak valid.');
        }
        $table = $basis.'_neo';
        $approval = $approvedOnly ? ' AND setujui=1 AND kunci=1' : '';
        $wilayah = $this->scope[0];
        $programCode = "CASE WHEN b.kd_sub_keg REGEXP '^[0-9]+[.][0-9]+[.][0-9]+[.][0-9]+[.][0-9]+[.][0-9]+$'
                        THEN SUBSTRING_INDEX(b.kd_sub_keg,'.',3)
                        ELSE COALESCE(NULLIF(activity.parent_kode,''),b.kd_sub_keg) END";

        $zeroDrafts = !$approvedOnly && $basis === 'dpa' ? "
                 UNION ALL
                 SELECT p.kd_sub_keg, 0 anggaran FROM sub_keg_renja_neo p
                 WHERE p.kd_wilayah=? AND p.kd_opd=? AND p.tahun=? AND p.is_deleted=0 AND p.jumlah_pagu=0
                   AND JSON_CONTAINS_PATH(p.keterangan_json,'one','$.rka_sipd_kinerja')=1
                   AND NOT EXISTS (SELECT 1 FROM dpa_neo existing WHERE existing.kd_wilayah=p.kd_wilayah
                     AND existing.kd_opd=p.kd_opd AND existing.tahun=p.tahun
                     AND existing.kd_sub_keg=p.kd_sub_keg AND existing.is_deleted=0)
                 GROUP BY p.kd_sub_keg" : '';
        $params = $zeroDrafts ? [...$this->scope,...$this->scope] : $this->scope;
        return $this->db->query(
            "SELECT b.kd_sub_keg, COALESCE(sub.uraian,b.kd_sub_keg) uraian,
                    COALESCE(NULLIF(sub.parent_kode,''),SUBSTRING_INDEX(b.kd_sub_keg,'.',5)) kode_kegiatan,
                    activity.uraian nama_kegiatan,
                    $programCode kode_program,
                    program.uraian nama_program, b.anggaran
             FROM (
                 SELECT kd_sub_keg, SUM(jumlah) anggaran
                 FROM `$table`
                 WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0$approval
                 GROUP BY kd_sub_keg
                 $zeroDrafts
             ) b
             LEFT JOIN rekening_kegiatan sub ON sub.id=(
                 SELECT r.id FROM rekening_kegiatan r WHERE r.kd_wilayah=? AND r.level='sub_kegiatan'
                    AND r.kode COLLATE utf8mb4_general_ci=b.kd_sub_keg COLLATE utf8mb4_general_ci
                 ORDER BY r.id LIMIT 1
             )
             LEFT JOIN rekening_kegiatan activity ON activity.id=(
                 SELECT r.id FROM rekening_kegiatan r WHERE r.kd_wilayah=? AND r.level='kegiatan'
                    AND r.kode COLLATE utf8mb4_general_ci=
                        COALESCE(NULLIF(sub.parent_kode,''),SUBSTRING_INDEX(b.kd_sub_keg,'.',5)) COLLATE utf8mb4_general_ci
                 ORDER BY r.id LIMIT 1
             )
             LEFT JOIN rekening_kegiatan program ON program.id=(
                 SELECT r.id FROM rekening_kegiatan r WHERE r.kd_wilayah=? AND r.level='program'
                    AND r.kode COLLATE utf8mb4_general_ci=($programCode) COLLATE utf8mb4_general_ci
                 ORDER BY r.id LIMIT 1
             )
             ORDER BY b.kd_sub_keg",
            [...$params,$wilayah,$wilayah,$wilayah]
        )->fetchAll();
    }

    public function resolve(array $row, string $basis, array $subactivities, array $treeCodes = []): array
    {
        $row['rincian_pagu'] = [];
        $program = trim((string)($row['kode_program_renstra'] ?? ''));
        $subCode = trim((string)($row['kd_sub_keg'] ?? ''));
        $hasLinkedProgram = $program !== '';
        $isLegacyPlaceholder = ($row['program_kegiatan'] ?? '') === 'Program Renstra terkait IKU';

        if ($hasLinkedProgram) {
            $row['program_kegiatan'] = self::label($program, $row['nama_program_renstra'] ?? null);
        } elseif ($isLegacyPlaceholder) {
            $row['program_kegiatan'] = null;
        }

        if (($row['sumber_anggaran'] ?? '') !== $basis) {
            return $row;
        }

        if ($subCode !== '') {
            $row['rincian_pagu'] = array_values(array_filter(
                $subactivities, static fn(array $sub): bool => $sub['kd_sub_keg'] === $subCode
            ));
        } elseif ($treeCodes !== []) {
            $codes = array_fill_keys($treeCodes,true);
            $matches = [];
            $programs = [];
            $activities = [];
            foreach ($subactivities as $sub) {
                if (!isset($codes[$sub['kd_sub_keg']])) continue;
                $matches[$sub['kd_sub_keg']] = $sub;
                $programs[$sub['kode_program']] = self::label($sub['kode_program'],$sub['nama_program']);
                $activities[$sub['kode_kegiatan']] = true;
            }
            $row['rincian_pagu'] = array_values($matches);
            if ($matches) {
                $row['program_kegiatan'] = implode("\n",$programs);
                $row['program_pendukung'] = array_values($programs);
                $row['jumlah_kegiatan_pendukung'] = count($activities);
            }
        } elseif ($hasLinkedProgram) {
            $row['rincian_pagu'] = array_values(array_filter(
                $subactivities, static fn(array $sub): bool => $sub['kode_program'] === $program
            ));
        }

        if ($subCode !== '' || $hasLinkedProgram || $treeCodes !== [] || !empty($row['iku_id'])) {
            $row['anggaran'] = $row['rincian_pagu'] === [] ? null : array_sum(array_column($row['rincian_pagu'], 'anggaran'));
        }

        if ($subCode !== '' && $row['rincian_pagu'] !== []) {
            $sub = $row['rincian_pagu'][0];
            $row['program_kegiatan'] = self::label($sub['kode_program'], $sub['nama_program'] ?? ($sub['kode_program'] === $program ? ($row['nama_program_renstra'] ?? null) : null));
            $row['nama_sub_kegiatan'] = self::label($subCode, $sub['uraian']);
        }

        return $row;
    }

    public function treeSubactivityCodes(array $rootIds): array
    {
        if (!$rootIds) return [];
        $nodes = $this->db->query(
            "SELECT p.id,p.parent_id,p.iku_id,master_sub.kode
             FROM pohon_kinerja_neo p
             LEFT JOIN sub_kegiatan_renstra_neo sk ON p.sumber_ref='sub_kegiatan_renstra'
                AND sk.id=p.sumber_id AND sk.is_deleted=0
             LEFT JOIN rekening_kegiatan master_sub ON master_sub.id=sk.master_sub_kegiatan_id AND master_sub.level='sub_kegiatan'
             WHERE p.kd_wilayah=? AND p.kd_opd=? AND p.tahun=? AND p.is_deleted=0",
            $this->scope
        )->fetchAll();
        $children = [];
        $byId = array_column($nodes,null,'id');
        foreach ($nodes as $node) $children[$node['parent_id'] ?? 0][] = $node;
        $result = [];
        foreach (array_unique($rootIds) as $id) {
            if (!isset($byId[$id])) continue;
            $root = $byId[$id];
            $seen = [];
            $codes = [];
            $pending = [$root];
            while ($pending) {
                $node = array_pop($pending);
                if (isset($seen[$node['id']]) || $node['iku_id'] !== $root['iku_id']) continue;
                $seen[$node['id']] = true;
                if ($node['kode']) $codes[$node['kode']] = true;
                array_push($pending,...($children[$node['id']] ?? []));
            }
            if ($codes) $result[$id] = array_keys($codes);
        }
        return $result;
    }

    public static function label(string $code, ?string $name): string
    {
        return $name && $name !== $code ? $code.' — '.$name : $code;
    }
}
