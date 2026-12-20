<?php

require_once __DIR__.'/BudgetDetailAccess.php';

final class OpdMenuAccess
{
  public const SAKIP_EDITORS = ['admin_opd', 'kepala_opd', 'pa_kpa'];
  public const WORKFLOW_EDITORS = ['admin_wilayah', ...self::SAKIP_EDITORS];
  public const MAP_MANAGERS = ['admin_opd', 'kepala_opd', 'pa_kpa'];
  public const USER_MANAGERS = ['super_admin', 'admin_wilayah', 'admin_opd', 'kepala_opd', 'pa_kpa'];
  public const PERSONNEL_READERS = ['super_admin', 'admin_wilayah', 'tapd', 'admin_opd', 'kepala_opd', 'pa_kpa'];
  public const PERSONNEL_EDITORS = ['admin_wilayah', 'admin_opd', 'kepala_opd', 'pa_kpa'];
  public const PERSONNEL_TABLES = [
    'db_asn_pemda_neo', 'riwayat_jabatan_neo', 'riwayat_pangkat_neo', 'cuti_pegawai_neo',
    'sk_pegawai_neo', 'absensi_pegawai_neo', 'dokumen_pegawai_neo',
  ];
  public const FINANCIAL_READERS = ['super_admin', 'admin_wilayah', 'tapd', 'admin_opd', 'kepala_opd', 'pa_kpa', 'ppk_skpd', 'bendahara'];

  public static function authorizeTable(array $user, string $action, string $table, ?string $profile): void
  {
    $role = $user['type_user'] ?? 'viewer';
    if ($table === 'halaman_berita' && !in_array($role, self::PERSONNEL_READERS, true)) {
      throw new RuntimeException('Role ini tidak memiliki akses ke Kelola Konten.');
    }
    if ($table === 'pejabat_tahunan_neo') {
      if ($profile !== 'pejabat_tahunan_kelola' || !in_array($role, self::USER_MANAGERS, true)) {
        throw new RuntimeException('Kelola Pejabat Tahunan melalui menu User & Role OPD.');
      }
      if (!self::hasOpdYear($user)) {
        throw new RuntimeException('Pilih satu OPD dan tahun aktif untuk membuka Pejabat Tahunan.');
      }
      if ($action !== 'view' && !in_array($role, self::PERSONNEL_EDITORS, true)) {
        throw new RuntimeException('Pejabat Tahunan hanya dapat diubah Admin Wilayah, Admin OPD, Kepala OPD, atau PA/KPA.');
      }
      return;
    }
    if ($table === 'user_subkegiatan_neo') {
      throw new RuntimeException('Kelola penugasan subkegiatan melalui akun di menu User & Role OPD.');
    }
    if (in_array($table, self::PERSONNEL_TABLES, true)) {
      if ($action === 'view' && !in_array($role, self::PERSONNEL_READERS, true)) {
        throw new RuntimeException('Role ini tidak memiliki akses ke data Kepegawaian.');
      }
      if (in_array($action, ['add', 'edit', 'delete'], true)) {
        if (!in_array($role, self::PERSONNEL_EDITORS, true)) {
          throw new RuntimeException('Data kepegawaian hanya dapat dikelola Admin Wilayah, Admin OPD, Kepala OPD, atau PA/KPA sesuai lingkupnya.');
        }
        return;
      }
    }

    if (in_array($action, ['add','edit','delete'], true)) {
      if (in_array($table, BudgetDetailAccess::TABLES, true)) {
        if (!BudgetDetailAccess::allowsRole($user, $action)) {
          throw new RuntimeException('Role ini tidak diizinkan melakukan aksi tersebut pada rincian anggaran.');
        }
        return;
      }
      if (BudgetScheduleService::stage($table) === 'renstra' && !in_array($role, BudgetDetailAccess::MANAGERS, true)) {
        throw new RuntimeException('Renstra dikelola oleh pengelola OPD sesuai lingkupnya.');
      }
    }

    if ($table === 'pengaturan_neo' && in_array($action, ['add','edit','delete'], true)) {
      if (!in_array($role, ['super_admin','admin_wilayah'], true) || $action === 'delete') throw new RuntimeException('Jadwal hanya dapat dikelola melalui pengaturan jadwal TAPD; konfigurasi wilayah oleh administrator.');
    }
    $matrix = require __DIR__ . '/../Config/role_matrix.php';
    if ($role === 'editor') $role = 'staf_opd';
    if ($role === 'user') $role = 'viewer';
    if (in_array($action, ['add', 'edit', 'delete'], true)) {
      $technicalProfiles = ['rekening_kegiatan', 'satuan', 'mapping', 'aset', 'akun', 'sumber_dana', 'ssh', 'hspk', 'asb', 'sbu'];
      $referenceProfile = $profile;
      if (in_array($referenceProfile, $technicalProfiles, true)) {
        if ($action === 'delete' || $role !== 'tapd') throw new Exception('Referensi teknis hanya dapat ditambah atau diubah oleh TAPD; role lain hanya dapat melihat.');
        return;
      }
      if ($referenceProfile === 'organisasi') {
        if ($action === 'delete' || $role !== 'admin_wilayah') throw new Exception('Referensi OPD hanya dapat ditambah atau diubah oleh Admin Wilayah.');
        return;
      }
      if ($referenceProfile === 'wilayah') {
        if ($action === 'delete' || $role !== 'super_admin') throw new Exception('Referensi wilayah hanya dapat ditambah atau diubah oleh Super Admin.');
        return;
      }
      $sakipProfiles = ['iku_opd', 'pohon_kinerja', 'perjanjian_kinerja', 'perjanjian_kinerja_detail', 'pengukuran_kinerja', 'evaluasi_renstra', 'evaluasi_renja', 'renja_kinerja'];
      if (in_array($referenceProfile, $sakipProfiles, true)) {
        if (!in_array($role, self::SAKIP_EDITORS, true)) throw new Exception('Dokumen SAKIP hanya dapat dikelola pengelola OPD; role lain memperoleh akses baca sesuai lingkup.');
        return;
      }
    }
    if (!in_array($action, $matrix[$role]['actions'] ?? [], true)) {
      throw new Exception("Role " . ($matrix[$role]['label'] ?? $role) . " tidak diizinkan melakukan aksi $action. Lingkup akses: " . ($matrix[$role]['scope'] ?? 'tidak ditentukan'));
    }

    // Membuat/mengubah daftar subkegiatan adalah kewenangan PA/KPA atau
    // Kepala OPD. PPTK/PPK/staf tetap dapat mengelola rincian anggaran pada
    // subkegiatan yang ditugaskan, tetapi tidak dapat mengubah master ini.
    if ($table === 'group_sub_kegiatan' && in_array($action, ['add', 'edit', 'delete'], true)) {
      if (!in_array($role, self::USER_MANAGERS, true)) {
        throw new Exception('Hanya Kepala OPD/PA/KPA yang dapat mengelola daftar subkegiatan.');
      }
    }
    if (
      $table === 'rpjmd_kabupaten_neo' && in_array($action, ['add', 'edit', 'delete'], true)
      && !in_array($role, ['super_admin', 'admin_wilayah'], true)
    ) {
      throw new Exception('RPJMD Kabupaten hanya dapat dikelola Admin Kabupaten; pengguna lain hanya dapat melihat.');
    }
  }

  public static function hasOpdYear(array $user): bool
  {
    return !empty($user['kd_wilayah']) && !empty($user['kd_opd']) && !empty($user['tahun']);
  }

  public static function matrix(array $roles): array
  {
    require_once __DIR__.'/KontrakRealisasiService.php';
    require_once __DIR__.'/LaporanKeuanganService.php';
    $profiles = require __DIR__.'/../Config/table_profiles.php';
    $menus = [
      'Dashboard & Maps' => [
        'Dashboard' => '@report', 'Peta' => '@report', 'Atur Layer SHP' => '@layers', 'Tambah/Unggah SHP' => '@upload',
      ],
      'Referensi & Standar Harga' => [
        'Urusan, Bidang, Program, Kegiatan dan Sub Kegiatan' => 'rekening_kegiatan',
        'Rekanan' => 'rekanan', 'Satuan' => 'satuan', 'Mapping Biaya Akun' => 'mapping',
        'Neraca (Referensi)' => 'aset', 'Akun' => 'akun', 'Sumber Dana' => 'sumber_dana',
        'Organisasi OPD' => 'organisasi', 'Peraturan' => 'peraturan', 'Wilayah' => 'wilayah',
        'SSH, HSPK, ASB dan SBU' => 'ssh', 'Daftar Usulan' => 'usulan_pembangunan',
      ],
      'Perencanaan & Penganggaran' => [
        'RPJMD Kabupaten' => 'rpjmd_kabupaten', 'RENSTRA' => 'renstra_neo',
        'RKPD' => 'rkpd', 'RENJA' => 'renja', 'RKA' => 'rka', 'DPA' => 'dpa',
        'RKPD Perubahan' => 'rkpd_p', 'RENJA Perubahan' => 'renja_p',
        'RKA Perubahan' => 'rka_p', 'DPPA' => 'dppa', 'Daftar Subkegiatan' => 'group_sub_kegiatan',
      ],
      'Kontrak & Realisasi' => ['Daftar Kontrak' => 'kontrak', 'Dokumen Pengadaan' => '@procurement',
        'Penginputan Realisasi' => '@realization', 'Laporan Realisasi / Fisik & Keuangan' => '@report',
        'LRA' => '@financial-report', 'Neraca' => '@financial', 'CaLK' => '@financial'],
      'SAKIP & Kinerja' => ['IKU OPD' => 'iku_opd', 'Pohon Kinerja' => 'pohon_kinerja',
        'Target Renja' => 'renja_kinerja', 'Perjanjian Kinerja' => 'perjanjian_kinerja',
        'Indikator PK' => 'perjanjian_kinerja_detail', 'Pengukuran Kinerja' => 'pengukuran_kinerja',
        'Evaluasi Renja' => 'evaluasi_renja', 'Evaluasi Renstra' => 'evaluasi_renstra', 'Alur Kerja' => '@alur-kerja'],
      'Kepegawaian' => [
        'Struktur Organisasi' => '@structure', 'Data ASN' => 'asn', 'PPPK' => 'pppk',
        'Riwayat Jabatan' => 'riwayat_jabatan', 'Riwayat Pangkat' => 'riwayat_pangkat',
        'Cuti & Izin' => 'cuti', 'SK Pegawai' => 'sk_pegawai', 'Daftar Pejabat Tahunan' => '@report',
        'Absensi' => 'absensi',
      ],
      'Tata Naskah' => ['Dashboard Naskah' => '@report', 'Buat Naskah' => '@letter', 'Daftar Naskah' => '@letter-list'],
      'User & Role OPD' => [
        'Akun & Role Login' => '@users', 'Akses per Menu' => '@role-access', 'Pejabat Tahunan' => 'pejabat_tahunan_kelola',
        'Penugasan Subkegiatan Akun' => '@assignments', 'Tim Anggaran Daerah' => '@tapd',
      ],
      'Pengaturan & Berita' => ['Pengaturan' => '@settings', 'Kelola Konten' => 'halaman_berita'],
      'Pesan & Profil' => ['Wall' => '@own-content', 'Pesan Pribadi' => '@private-message', 'Pengaturan Profil' => '@profile'],
    ];
    $matrix = [];
    foreach ($roles as $role) {
      foreach ($menus as $group => $items) {
        foreach ($items as $label => $profile) {
          $visible = match (true) {
            $group === 'Kepegawaian' => in_array($role, self::PERSONNEL_READERS, true),
            in_array($profile, ['@users', '@role-access', '@assignments', 'pejabat_tahunan_kelola'], true)
              => in_array($role, self::USER_MANAGERS, true),
            in_array($profile, ['@financial', '@financial-report'], true) => in_array($role, self::FINANCIAL_READERS, true),
            $profile === '@tapd' => in_array($role, ['admin_wilayah', 'super_admin'], true),
            $profile === '@upload' => in_array($role, self::MAP_MANAGERS, true),
            $profile === 'halaman_berita' => in_array($role, self::PERSONNEL_READERS, true),
            default => true,
          };
          $actions = [];
          if ($visible) {
            $actions = match ($profile) {
              '@procurement' => in_array($role, ProcurementDocumentService::EDIT_ROLES, true) ? ['add','edit','delete'] : [],
              '@realization' => in_array($role, KontrakRealisasiService::READ_ONLY_ROLES, true) ? [] : ['add','edit'],
              '@structure' => in_array($role, self::PERSONNEL_EDITORS, true) ? ['add','edit','delete'] : [],
              '@financial' => in_array($role, LaporanKeuanganService::WRITE_ROLES, true) ? ['add','edit'] : [],
              '@users' => ['add','edit','disable'],
              '@assignments' => in_array($role, UserSubActivityAssignments::MANAGERS, true) ? ['add','edit','delete'] : [],
              '@role-access' => [],
              '@tapd' => ['add'],
              '@layers' => in_array($role, self::MAP_MANAGERS, true) ? ['edit','delete'] : [],
              '@upload' => in_array($role, self::MAP_MANAGERS, true) ? ['add'] : [],
              '@letter' => ['add_by_type'],
              '@letter-list' => ['edit_workflow'],
              '@settings' => ['settings_scope'],
              '@own-content' => ['add','own_content'],
              '@private-message' => ['add','own_delete'],
              '@profile' => ['edit'],
              '@financial-report' => in_array($role, RealisasiKeuanganService::REVIEW_ROLES, true) ? ['approve_finance'] : [],
              '@alur-kerja' => in_array($role, self::WORKFLOW_EDITORS, true) ? ['add','edit','delete'] : [],
              '@report' => [],
              default => self::tableActions($role, $profiles[$profile]['table'], $profile),
            };
            array_unshift($actions, 'view');
          }
          $matrix[$role][$group][$label] = $actions;
        }
      }
    }
    return $matrix;
  }

  private static function tableActions(string $role, string $table, string $profile): array
  {
    // The preview shows role-level permissions. The actual request supplies
    // the current OPD, schedule, document state and assignment.
    $user = ['type_user' => $role, 'kd_wilayah' => 'wilayah', 'kd_opd' => 'opd', 'tahun' => 2000];
    $allowed = [];
    foreach (['add', 'edit', 'delete'] as $action) {
      try {
        self::authorizeTable($user, $action, $table, $profile);
        $allowed[] = $action;
      } catch (Exception) {
        // Omit actions reserved for another role.
      }
    }
    return $allowed;
  }
}
