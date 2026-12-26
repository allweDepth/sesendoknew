<?php
return [

  /*
    |--------------------------------------------------------------------------
    | 🌐 PUBLIC AREA (SERVER RENDERED)
    |--------------------------------------------------------------------------
    | Halaman publik tanpa login
    */
  '/'              => ['HomeController', 'home'],
  '/home'          => ['HomeController', 'home'],
  '/berita'        => ['HomeController', 'news'],
  '/datateknis'    => ['HomeController', 'datateknis'],
  '/organisasi'    => ['HomeController', 'organisasi'],
  '/pelayanan'     => ['HomeController', 'pelayanan'],
  '/kontrak' => ['KontrakController', 'index'],
  '/kontrak/summary' => ['KontrakController', 'summary'],
  '/kontrak/financial-data' => ['KontrakController', 'financialReportData'],
  '/kontrak/available-items' => ['KontrakController', 'availableItems'],
  '/kontrak/available-subactivities' => ['KontrakController', 'availableSubActivities'],
  '/kontrak/realization-contracts' => ['KontrakController', 'realizationContracts'],
  '/kontrak/realization-items' => ['KontrakController', 'realizationItems'],
  '/kontrak/realization/detail' => ['KontrakController', 'realizationDetail'],
  '/kontrak/realization/save' => ['KontrakController', 'saveRealization'],
  '/kontrak/realization/file/delete' => ['KontrakController', 'deleteRealizationDocument'],
  '/kontrak/realization/file/download' => ['KontrakController', 'downloadRealizationDocument'],
  '/kontrak/items' => ['KontrakController', 'items'],
  '/kontrak/items/save' => ['KontrakController', 'saveItems'],
  '/kontrak/budget-context' => ['KontrakController','budgetContext'],
  '/kontrak/delivery' => ['KontrakController', 'delivery'],
  '/kontrak/addendum' => ['KontrakController', 'addendumRead'],
  '/kontrak/addendum/mutate' => ['KontrakController', 'addendumMutate'],
  '/kontrak/addendum/file' => ['KontrakController', 'addendumDownload'],
  '/kontrak/addendum/pdf' => ['KontrakController', 'addendumPdf'],
  '/kontrak/rab/total' => ['KontrakController','saveRabTotal'],
  '/kontrak/rab/save' => ['KontrakController', 'saveRab'],
  '/kontrak/schedule/save' => ['KontrakController', 'saveSchedule'],
  '/kontrak/rab_excel' => ['KontrakController', 'rabExcel'],
  '/kontrak/rab_pdf' => ['KontrakController', 'rabPdf'],
  '/kontrak/terms_pdf' => ['KontrakController', 'termsPdf'],
  '/kontrak/rab/import-template' => ['KontrakController','rabImportTemplate'],
  '/kontrak/rab/import' => ['KontrakController', 'importRab'],
  '/kontrak/document/upload' => ['KontrakController', 'uploadDocument'],
  '/kontrak/document/delete' => ['KontrakController', 'deleteDocument'],
  '/kontrak/document/download' => ['KontrakController', 'downloadDocument'],
  '/kontrak/pdf' => ['KontrakController', 'pdf'],
  '/kontrak/laporan_pdf' => ['KontrakController', 'reportPdf'],
  '/kontrak/laporan_excel' => ['KontrakController', 'reportExcel'],
  '/kontrak/financial_excel' => ['KontrakController', 'financialExcel'],
  '/kontrak/financial_pdf' => ['KontrakController', 'financialPdf'],
  '/laporan-keuangan' => ['LaporanKeuanganController', 'index'],
  '/laporan-keuangan/data' => ['LaporanKeuanganController', 'data'],
  '/laporan-keuangan/transaksi/verifikasi' => ['LaporanKeuanganController', 'verifyTransaction'],
  '/laporan-keuangan/saldo/save' => ['LaporanKeuanganController', 'saveBalances'],
  '/laporan-keuangan/calk/save' => ['LaporanKeuanganController', 'saveNotes'],
  '/laporan-keuangan/saldo/import' => ['LaporanKeuanganController', 'importBalances'],
  '/laporan-keuangan/saldo/template' => ['LaporanKeuanganController', 'template'],
  '/laporan-keuangan/export' => ['LaporanKeuanganController', 'export'],
  '/kontrak/procurement/templates' => ['KontrakController', 'procurementTemplates'],
  '/kontrak/procurement/process' => ['KontrakController', 'procurementProcess'],
  '/kontrak/procurement/documents' => ['KontrakController', 'procurementDocuments'],
  '/kontrak/procurement/draft' => ['KontrakController', 'procurementDraft'],
  '/kontrak/procurement/generate-swakelola' => ['KontrakController', 'procurementGenerateSwakelola'],
  '/kontrak/procurement/save' => ['KontrakController', 'procurementSave'],
  '/kontrak/procurement/delete' => ['KontrakController', 'procurementDelete'],
  '/kontrak/procurement/pdf' => ['KontrakController', 'procurementPdf'],
  '/kontrak/procurement/bundle-pdf' => ['KontrakController', 'procurementBundlePdf'],
  '/kontrak/penawaran/settings' => ['KontrakController', 'offerPrintSettings'],
  '/kontrak/penawaran/save' => ['KontrakController', 'saveOfferPrint'],
  '/kontrak/penawaran/pdf' => ['KontrakController', 'offerPrintPdf'],
  '/kontrak/print-settings' => ['KontrakController', 'printSettings'],
  '/kontrak/print-settings/save' => ['KontrakController', 'savePrintSettings'],
  '/halaman_berita' => ['HalamanBeritaController', 'index'], //Controller hanya return HTML shell BUKAN data tabel
  /*
    |--------------------------------------------------------------------------
    | 🔐 AUTH
    |--------------------------------------------------------------------------
    */
  '/login/proses'      => ['AuthController', 'login'],
  '/login/session'     => ['AuthController', 'loginSession'],
  '/logout'            => ['AuthController', 'logout'],
  '/session/status'    => ['AuthController', 'status'],
  '/register/proses'   => ['AuthController', 'register'],

  /*
    |--------------------------------------------------------------------------
    | 🏠 DASHBOARD (Internal SPA Entry)
    |--------------------------------------------------------------------------
    */
  '/dashboard' => ['DashboardController', 'index'],
  '/dashboard/panduan' => ['DashboardController', 'guide'],
  '/maps'       => ['MapsController', 'index'],
  '/maps/layers' => ['MapsController', 'layersPage'],
  '/maps/add' => ['MapsController', 'uploadPage'],
  '/maps/api/layers' => ['MapsController', 'layers'],
  '/maps/geometry' => ['MapsController', 'saveGeometry'],
  '/maps/download' => ['MapsController', 'download'],
  '/maps/style' => ['MapsController', 'saveStyle'],
  '/maps/upload' => ['MapsController', 'upload'],
  '/maps/file' => ['MapsController', 'file'],
  '/maps/delete' => ['MapsController', 'delete'],
  '/spa'       => ['HomeController', 'spa'],

  /*
    |--------------------------------------------------------------------------
    | ⚙️ CORE SPA ENGINE (DYNAMIC DISPATCHER)
    |--------------------------------------------------------------------------
    | Semua CRUD internal SPA via AJAX POST ke /dynamic
    */
  '/dynamic' => ['DynamicController', 'index'],

  /*
    |--------------------------------------------------------------------------
    | 📤 EXPORT / IMPORT GLOBAL (Excel)
    |--------------------------------------------------------------------------
    */
  '/export' => ['DynamicController', 'export'],
  '/template_import' => ['DynamicController', 'template'],
  '/import' => ['DynamicController', 'import'],

  /*
    |--------------------------------------------------------------------------
    | 📚 REFERENSI (Legacy Controller Mode)
    |--------------------------------------------------------------------------
    */
  '/referensi/kualifikasi/data' => ['ReferensiController', 'qualificationData'],
  '/referensi/kualifikasi/save' => ['ReferensiController', 'qualificationSave'],
  '/referensi/kualifikasi/options' => ['ReferensiController', 'qualificationOptions'],
  '/referensi/kualifikasi/excel' => ['ReferensiController', 'qualificationExcel'],
  '/referensi/kualifikasi/pdf' => ['ReferensiController', 'qualificationPdf'],
  '/referensi'          => ['ReferensiController', 'index'],
  '/referensi/store'    => ['ReferensiController', 'store'],
  '/referensi/update'   => ['ReferensiController', 'update'],
  '/referensi/delete'   => ['ReferensiController', 'delete'],

  /*
    |--------------------------------------------------------------------------
    | 🗂 RENSTRA
    |--------------------------------------------------------------------------
    */
  '/renstra'                => ['RenstraController', 'index'],
  '/renstra/import'         => ['RenstraController', 'importExcel'],
  '/renstra/template'       => ['RenstraController', 'template'],
  '/renstra/export_pdf'     => ['RenstraController', 'exportPdf'],
  '/renstra/export_excel'   => ['RenstraController', 'exportExcel'],

  /*
    |--------------------------------------------------------------------------
    | 👥 KEPEGAWAIAN
    |--------------------------------------------------------------------------
    */
  '/kepegawaian'        => ['KepegawaianController', 'index'],
  '/kepegawaian/asn-options' => ['KepegawaianController', 'employeeOptions'],
  '/kepegawaian/struktur' => ['KepegawaianController', 'structure'],
  '/kepegawaian/struktur/data' => ['KepegawaianController', 'structureData'],
  '/kepegawaian/struktur/automate' => ['KepegawaianController', 'structureAutomate'],
  '/kepegawaian/struktur/save' => ['KepegawaianController', 'structureSave'],
  '/kepegawaian/struktur/delete' => ['KepegawaianController', 'structureDelete'],
  /*
    |--------------------------------------------------------------------------
    | 💰 STANDAR HARGA
    |--------------------------------------------------------------------------
    */
  '/standar_harga'        => ['StandarHargaController', 'index'],
  '/standar_harga/export_pdf' => ['StandarHargaController', 'exportPdf'],
  '/standar_harga/copy_year' => ['StandarHargaController', 'copyYear'],
  '/standar_harga/import_sipd' => ['StandarHargaController', 'importSipd'],

  /* Laporan SAKIP menampilkan uraian relasi, bukan ID/kode mentah. */
  '/sakip/alur-kerja' => ['AlurKerjaController', 'index'],
  '/sakip/alur-kerja/simpan' => ['AlurKerjaController', 'save'],
  '/sakip/alur-kerja/hapus' => ['AlurKerjaController', 'delete'],
  '/sakip/alur-kerja/ekspor' => ['AlurKerjaController', 'export'],
  '/sakip/alur-kerja/salin' => ['AlurKerjaController', 'copy'],
  '/sakip/alur-kerja/tempel' => ['AlurKerjaController', 'paste'],
  '/sakip/export_pdf' => ['SakipController', 'exportPdf'],
  '/sakip/pohon_kinerja_pdf' => ['SakipController', 'performanceTreePdf'],
  '/sakip/perjanjian_kinerja_pdf' => ['SakipController', 'perjanjianKinerjaPdf'],
  '/sakip/perjanjian-kinerja' => ['SakipController', 'agreementWorkspace'],
  '/sakip/perjanjian-kinerja/data' => ['SakipController', 'agreementWorkspaceData'],
  '/sakip/perjanjian-kinerja/readiness' => ['SakipController', 'agreementReadiness'],
  '/sakip/perjanjian-kinerja/mutate' => ['SakipController', 'agreementWorkspaceMutate'],

  /*
    |--------------------------------------------------------------------------
    | ⚙️ PENGATURAN
    |--------------------------------------------------------------------------
    */
  '/dashboard/status' => ['DashboardController', 'status'],
  '/pengaturan'        => ['PengaturanController', 'index'],
  '/pengaturan/fragment' => ['PengaturanController', 'fragment'],
  '/pengaturan/current' => ['PengaturanController', 'current'],
  '/pengaturan/schedules' => ['PengaturanController', 'schedules'],
  '/pengaturan/schedules/save' => ['PengaturanController', 'saveSchedules'],
  '/pengaturan/schedules/defaults' => ['PengaturanController', 'defaultSchedules'],
  '/pengaturan/page-setup/save' => ['PengaturanController', 'savePageSetup'],
  '/pengaturan/identity' => ['PengaturanController', 'identity'],
  '/pengaturan/identity/upload' => ['PengaturanController', 'uploadIdentityImage'],
  '/pengaturan/pengesahan' => ['PengaturanController','approvals'],
  '/pengaturan/pengesahan/save' => ['PengaturanController','saveApproval'],
  '/pengaturan/pengesahan/delete' => ['PengaturanController','deleteApproval'],
  '/pengaturan/batas-pagu' => ['PengaturanController', 'paguLimits'],
  '/pengaturan/batas-pagu/save' => ['PengaturanController', 'savePaguLimit'],
  '/scope/opds' => ['ScopeController', 'options'],
  '/scope/select' => ['ScopeController', 'select'],
  '/user_opd' => ['UserOpdController', 'index'],
  '/user_pemda' => ['UserOpdController', 'index'],
  '/user_opd/list' => ['UserOpdController', 'list'],
  '/user_opd/employees' => ['UserOpdController', 'employees'],
  '/user_opd/assignments' => ['UserOpdController', 'assignments'],
  '/user_opd/save' => ['UserOpdController', 'save'],
  '/user_opd/delete' => ['UserOpdController', 'delete'],
  /*
    |--------------------------------------------------------------------------
    | 💬 WALLCHAT
    |--------------------------------------------------------------------------
    */
  '/riwayat-crud'      => ['CrudHistoryController', 'index'],
  '/riwayat-crud/replay' => ['CrudHistoryController', 'replay'],
  '/pesan-pribadi'     => ['WallchatController', 'messenger'],
  '/wallchat'          => ['WallchatController', 'index'],
  '/wallchat/feed'     => ['WallchatController', 'feed'],
  '/wallchat/store'    => ['WallchatController', 'store'],
  '/wallchat/update'   => ['WallchatController', 'update'],
  '/wallchat/comment'  => ['WallchatController', 'comment'],
  '/wallchat/private'  => ['WallchatController', 'privateMessage'],
  '/wallchat/device' => ['WallchatController', 'deviceStatus'],
  '/wallchat/device/configure' => ['WallchatController', 'configureDevice'],
  '/wallchat/device/history' => ['WallchatController', 'transferDeviceHistory'],
  '/wallchat/device/verify' => ['WallchatController', 'verifyDevice'],
  '/wallchat/key/register' => ['WallchatController', 'registerMessageKey'],
  '/wallchat/key' => ['WallchatController', 'messageKeys'],
  '/wallchat/private/call' => ['WallchatController', 'privateCall'],
  '/wallchat/private/call/mutation' => ['WallchatController', 'privateCallMutation'],
  '/wallchat/private/social' => ['WallchatController', 'privateSocialMutation'],
  '/wallchat/private/group/keys' => ['WallchatController', 'privateGroupKeys'],
  '/wallchat/private/group/message' => ['WallchatController', 'privateGroupMessage'],
  '/wallchat/private/inbox' => ['WallchatController', 'privateInbox'],
  '/wallchat/private/read' => ['WallchatController', 'readPrivate'],
  '/wallchat/private/delete' => ['WallchatController', 'deletePrivate'],
  '/wallchat/private/file' => ['WallchatController', 'privateFile'],
  '/wallchat/media' => ['WallchatController', 'mediaFile'],
  '/wallchat/delete'   => ['WallchatController', 'delete'],

  /*
    |--------------------------------------------------------------------------
    | 👤 PROFIL
    |--------------------------------------------------------------------------
    */
  '/profil'        => ['ProfilController', 'index'],
  '/profil/save' => ['ProfilController', 'save'],
  '/profil/photo' => ['ProfilController', 'photo'],
  '/profil/periods' => ['ProfilController', 'periods'],
  '/profil/select-period' => ['ProfilController', 'selectPeriod'],
  '/profil/upload-photo' => ['ProfilController', 'uploadPhoto'],

  /*
    |--------------------------------------------------------------------------
    | 📝 TATA NASKAH
    |--------------------------------------------------------------------------
    */
  '/tata_naskah'                => ['TataNaskahController', 'dashboard'],
  '/tata_naskah/dokumen'        => ['TataNaskahController', 'dashboard'],
  '/tata_naskah/buat'           => ['TataNaskahController', 'buat'],
  '/tata_naskah/jenis'     => ['TataNaskahController', 'Jenis'],
  '/tata_naskah/form'      => ['TataNaskahController', 'Form'],
  '/tata_naskah/generate_pdf'   => ['TataNaskahController', 'generate_pdf'],
  '/tata_naskah/schema'         => ['TataNaskahController', 'schema'],
  '/tata_naskah/generateNomor'  => ['TataNaskahController', 'generateNomor'],
  '/tata_naskah/simpan'         => ['TataNaskahController', 'simpan'],
  '/tata_naskah/daftar'         => ['TataNaskahController', 'daftar'],
  '/tata_naskah/get_kelompok'   => ['TataNaskahController', 'get_kelompok'],
  '/tata_naskah/update_status'  => ['TataNaskahController', 'updateStatus'],
  '/tata_naskah/upload_signature' => ['TataNaskahController', 'uploadSignature'],
  '/kop_surat' => ['KopSuratController', 'index'],
  '/kop_surat/save' => ['KopSuratController', 'save'],

  /*
    |--------------------------------------------------------------------------
    | 🗑 RESET TABEL
    |--------------------------------------------------------------------------
    */
  '/reset_tabel'          => ['ResetTabelController', 'index'],
  '/reset_tabel/reset'    => ['ResetTabelController', 'reset'],
  '/reset_tabel/backup'   => ['ResetTabelController', 'backup'],
  '/reset_tabel/restore'  => ['ResetTabelController', 'restore'],

  /*
    |--------------------------------------------------------------------------
    | 🔗 MAPPING AKUN
    |--------------------------------------------------------------------------
    */
  '/mapping' => ['MappingController', 'index'],

  /*
    |--------------------------------------------------------------------------
    | 🔌 API PUBLIC (Register / Login Dropdown)
    |--------------------------------------------------------------------------
    */
  '/api' => ['ApiController', 'handle'],
  /*
|--------------------------------------------------------------------------
| ANGGARAN MODULE (RENJA → DPPA)
|--------------------------------------------------------------------------
| Semua dokumen memakai engine yang sama
| Controller menentukan tabel yang digunakan
|
| rkpd           → rkpd_neo
| renja          → renja_neo
| renja_perubahan→ renja_p_neo
| rka            → rka_neo
| rka_perubahan  → rka_perubahan_neo
| dpa            → dpa_neo
| dppa           → dppa_neo
|--------------------------------------------------------------------------
*/

  '/rkpd'             => ['AnggaranController', 'rkpd'],
  '/renja'            => ['AnggaranController', 'renja'],
  '/rka'              => ['AnggaranController', 'rka'],
  '/dpa'              => ['AnggaranController', 'dpa'],
  '/rkpd_perubahan'   => ['AnggaranController', 'rkpdPerubahan'],
  '/renja_perubahan'  => ['AnggaranController', 'renjaPerubahan'],
  '/rka_perubahan'    => ['AnggaranController', 'rkaPerubahan'],
  '/dppa'             => ['AnggaranController', 'dppa'],
  '/anggaran/rencana-rekening' => ['AnggaranController', 'monthlyAccountPage'],


  /*
|--------------------------------------------------------------------------
| AJAX DATA
|--------------------------------------------------------------------------
*/

  '/anggaran/advance'      => ['AnggaranController', 'advance'],
  '/anggaran/export_pdf'   => ['AnggaranController', 'exportPdf'],
  '/anggaran/export_excel' => ['AnggaranController', 'exportExcel'],
  '/anggaran/export_rekap_excel' => ['AnggaranController', 'exportRecapExcel'],
  '/anggaran/export_rekap_pdf' => ['AnggaranController', 'exportRecapPdf'],
  '/anggaran/export_harga_sama_excel' => ['AnggaranController', 'exportSamePriceExcel'],
  '/anggaran/rencana_bulanan' => ['AnggaranController', 'monthlyPlan'],
  '/anggaran/rencana-rekening/data' => ['AnggaranController', 'monthlyAccounts'],
  '/anggaran/tapd' => ['AnggaranController', 'tapdList'],
  '/anggaran/tapd/save' => ['AnggaranController', 'tapdSave'],
  '/anggaran/groups'       => ['AnggaranController', 'groups'],
  '/anggaran/details'      => ['AnggaranController', 'details'],
  '/anggaran/sub-kegiatan-metadata' => ['AnggaranController', 'subActivityMetadata'],
  '/anggaran/prioritas-nasional' => ['AnggaranController', 'nationalPriorities'],
  '/anggaran/approval'     => ['AnggaranController', 'approval'],
];
