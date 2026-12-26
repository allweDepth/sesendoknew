<?php

final class PerformanceAgreementBudget
{
    public function __construct(private DB $db, private array $scope)
    {
    }

    public function subactivities(string $basis): array
    {
        if (!in_array($basis, ['dpa', 'dppa'], true)) {
            throw new InvalidArgumentException('Basis anggaran Perjanjian Kinerja tidak valid.');
        }
        $table = $basis.'_neo';
        $wilayah = $this->scope[0];
        $programCode = "CASE WHEN b.kd_sub_keg REGEXP '^[0-9]+[.][0-9]+[.][0-9]+[.][0-9]+[.][0-9]+[.][0-9]+$'
                        THEN SUBSTRING_INDEX(b.kd_sub_keg,'.',3)
                        ELSE COALESCE(NULLIF(activity.parent_kode,''),b.kd_sub_keg) END";

        return $this->db->query(
            "SELECT b.kd_sub_keg, COALESCE(sub.uraian,b.kd_sub_keg) uraian,
                    COALESCE(NULLIF(sub.parent_kode,''),SUBSTRING_INDEX(b.kd_sub_keg,'.',5)) kode_kegiatan,
                    activity.uraian nama_kegiatan,
                    $programCode kode_program,
                    program.uraian nama_program, b.anggaran
             FROM (
                 SELECT kd_sub_keg, SUM(jumlah) anggaran
                 FROM `$table`
                 WHERE kd_wilayah=? AND kd_opd=? AND tahun=? AND setujui=1 AND kunci=1 AND is_deleted=0
                 GROUP BY kd_sub_keg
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
            [...$this->scope,$wilayah,$wilayah,$wilayah]
        )->fetchAll();
    }

    public function resolve(array $row, string $basis, array $subactivities): array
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
        } elseif ($hasLinkedProgram) {
            $row['rincian_pagu'] = array_values(array_filter(
                $subactivities, static fn(array $sub): bool => $sub['kode_program'] === $program
            ));
        }

        if ($subCode !== '' || $hasLinkedProgram || !empty($row['iku_id'])) {
            $row['anggaran'] = $row['rincian_pagu'] === [] ? null : array_sum(array_column($row['rincian_pagu'], 'anggaran'));
        }

        if ($subCode !== '' && $row['rincian_pagu'] !== []) {
            $sub = $row['rincian_pagu'][0];
            $row['program_kegiatan'] = self::label($sub['kode_program'], $sub['nama_program'] ?? ($sub['kode_program'] === $program ? ($row['nama_program_renstra'] ?? null) : null));
            $row['nama_sub_kegiatan'] = self::label($subCode, $sub['uraian']);
        }

        return $row;
    }

    public static function label(string $code, ?string $name): string
    {
        return $name && $name !== $code ? $code.' — '.$name : $code;
    }
}
