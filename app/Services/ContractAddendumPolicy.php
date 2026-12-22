<?php
require_once __DIR__.'/ProcurementContractFormService.php';

final class ContractAddendumPolicy
{
    public const CHANGES = [
        'volume'=>'Volume', 'jenis'=>'Jenis pekerjaan', 'teknis'=>'Spesifikasi, gambar, atau KAK',
        'jadwal'=>'Waktu atau jadwal', 'nilai'=>'Nilai atau biaya', 'personel'=>'Personel, peralatan, atau barang pengganti', 'administrasi'=>'Klausul administratif',
    ];

    public const DOCUMENT_FIELDS = [
        'nomor_surat' => ['Nomor surat penyedia', 'text'],
        'tanggal_surat' => ['Tanggal surat penyedia', 'date'],
        'nomor_justek' => ['Nomor justifikasi teknis', 'text'],
        'tanggal_justek' => ['Tanggal justifikasi teknis', 'date'],
        'nomor_cco' => ['Nomor perintah perubahan (CCO)', 'text'],
        'tanggal_cco' => ['Tanggal perintah perubahan (CCO)', 'date'],
        'nomor_ba' => ['Nomor berita acara negosiasi', 'text'],
        'tanggal_ba' => ['Tanggal berita acara negosiasi', 'date'],
        'nomor_kesempatan' => ['Nomor surat pemberian kesempatan', 'text'],
        'tanggal_kesempatan' => ['Tanggal surat pemberian kesempatan', 'date'],
        'nomor_progres' => ['Nomor berita acara pemeriksaan progres', 'text'],
        'pemeriksa' => ['Nama pengawas yang menandatangani berita acara', 'text'],
        'tanggal_progres' => ['Tanggal pemeriksaan progres', 'date'],
        'progres' => ['Progres fisik (%)', 'percent'],
        'sisa' => ['Sisa pekerjaan dan penyebab keterlambatan', 'textarea'],
        'usulan_jangka' => ['Jangka waktu yang dimohon penyedia', 'text'],
        'analisis' => ['Penilaian PPK atas kemampuan penyedia, kebutuhan waktu, dan urgensi penyelesaian', 'textarea'],
        'rencana' => ['Jadwal pemulihan, target mingguan, dan sumber daya', 'textarea'],
        'denda' => ['Tarif, dasar pengenaan, dan klausul denda keterlambatan', 'textarea'],
        'jaminan_pelaksanaan' => ['Nomor dan penerbit perpanjangan jaminan, atau klausul bila jaminan tidak dipersyaratkan', 'textarea'],
        'tanggal_akhir_jaminan' => ['Tanggal akhir jaminan setelah perpanjangan (jika dipersyaratkan)', 'date'],
        'dana_lintas_tahun' => ['Sumber dana, dasar dan bukti ketersediaan anggaran lintas tahun', 'textarea'],
        'bukti_kajian' => ['Nomor dan tanggal dokumen pemeriksaan, berita acara, dan bukti kajian', 'textarea'],
        'ukur_kajian' => ['Perbandingan kondisi kontrak dan kondisi terukur per lokasi atau keluaran', 'textarea'],
        'sumber_daya_kajian' => ['Kebutuhan, ketersediaan, dan bukti kesiapan sumber daya', 'textarea'],
        'alternatif_kajian' => ['Alternatif, risikonya, dan alasan rekomendasi', 'textarea'],
        'analisis_waktu_kajian' => ['Volume tersisa, produktivitas, ketergantungan, dan dasar perhitungan durasi', 'textarea'],
        'dampak_kajian' => ['Dampak terhadap target, desain atau KAK, mata pembayaran, waktu, biaya, dan anggaran', 'textarea'],
        'kesimpulan_kajian' => ['Kesimpulan, rekomendasi, dan syarat tindak lanjut', 'textarea'],
    ];

    public const OPPORTUNITY_RULES = [
        'lkpp_2026' => 'Peraturan LKPP 3/2026 (ketentuan umum)',
        'kontrak' => 'Ketentuan transisi, katalog, atau ketentuan khusus yang dirujuk',
    ];

    public static function technicalDocumentFields(bool $opportunity): array
    {
        return $opportunity
            ? ['bukti_kajian','ukur_kajian','sumber_daya_kajian','analisis_waktu_kajian','alternatif_kajian','kesimpulan_kajian']
            : ['bukti_kajian','ukur_kajian','alternatif_kajian','dampak_kajian','kesimpulan_kajian'];
    }

    public const DOCUMENT_REFERENCES = [
        'surat'=>'surat', 'progres'=>'progres', 'justek'=>'justek', 'cco'=>'cco',
        'negosiasi'=>'ba', 'kesempatan'=>'kesempatan', 'pemeriksaan'=>'pemeriksaan',
        'jadwal'=>'jadwal', 'usulan_swakelola'=>'usulan_swakelola', 'reviu_swakelola'=>'reviu_swakelola',
        'penugasan'=>'penugasan', 'laporan_pengawas'=>'laporan_pengawas', 'uji_kewenangan'=>'uji_kewenangan',
        'persetujuan'=>'persetujuan', 'rapat'=>'rapat', 'daftar_hadir'=>'daftar_hadir', 'spmk'=>'spmk',
        'denda_jaminan'=>'denda_jaminan', 'matriks'=>'matriks', 'rab_perubahan'=>'rab_perubahan',
        'kesanggupan'=>'kesanggupan', 'perintah_swakelola'=>'perintah_swakelola',
    ];
    public const SCM_STAGES = [1=>'I', 2=>'II', 3=>'III'];
    private const SCM_DOCUMENTS = [
        'surat_awal'=>['Surat Peringatan Awal',[1=>'01']],
        'laporan_awal'=>['Permohonan Tindak Lanjut Keterlambatan',[1=>'02']],
        'scm'=>['Berita Acara Rapat Pembuktian (SCM) Tahap',[1=>'03',2=>'07',3=>'11']],
        'rekap_scm'=>['Lampiran Rekap Kemajuan Pekerjaan Tahap',[]],
        'rencana_scm'=>['Lampiran Program Percepatan dan Target Uji Coba Tahap',[]],
        'hadir_scm'=>['Lampiran Daftar Hadir Rapat Pembuktian Tahap',[]],
        'uji_scm'=>['Berita Acara Rapat Evaluasi Hasil Uji Coba SCM Tahap',[1=>'04',2=>'08',3=>'12']],
        'monitor_scm'=>['Lampiran Penilaian Harian Uji Coba Tahap',[]],
        'peringatan'=>['Surat Peringatan Kontrak Kritis',[1=>'05',2=>'09',3=>'13']],
        'laporan_scm'=>['Laporan Keterlambatan Uji Coba Tahap',[1=>'06',2=>'10',3=>'14']],
        'pertimbangan_scm'=>['Surat Pertimbangan Penyelesaian Kontrak Kritis',[3=>'15']],
        'simak_scm'=>['Daftar Simak Rapat Pembuktian (SCM) Tahap',[1=>'16',2=>'16',3=>'16']],
        'tindak_scm'=>['Surat Tindak Lanjut Penanganan Kontrak Kritis Tahap',[]],
    ];

    public static function scmStage(array $profile, array $changes): int
    {
        return $profile['konstruksi'] && !$profile['swakelola'] && !empty($changes['scm'])
            ? max(1, min(3, (int)($changes['data_dokumen']['tingkat_scm'] ?? 1))) : 0;
    }

    public static function scmDocument(string $kind): ?array
    {
        if (!preg_match('/^(.+)_([1-3])$/D', $kind, $parts) || !isset(self::SCM_DOCUMENTS[$parts[1]])) return null;
        return [$parts[1], (int)$parts[2]];
    }

    public static function scmForm(string $kind): ?string
    {
        $parts = self::scmDocument($kind);
        if (!$parts) return null;
        [$type,$stage] = $parts;
        $number = self::SCM_DOCUMENTS[$type][1][$stage] ?? '';
        return $number === '' ? null : 'FRM-'.$number.' / SOP/UPM/DJBM-110 Rev.02';
    }

    public static function documentSource(string $kind, array $profile, array $changes): array
    {
        if (self::scmDocument($kind)) {
            return [self::scmForm($kind) ?? 'Lampiran bukti SCM / SOP/UPM/DJBM-110 Rev.02',
                'https://binamarga.pu.go.id/index.php/peraturan/dokumen/sopupmdjbm-110-rev02-tentang-standar-operasional-prosedur-kontrak-kritis-'];
        }
        if (!empty($changes['kesempatan'])) {
            if (($changes['data_dokumen']['aturan'] ?? '') === 'lkpp_2026') {
                return $profile['konstruksi']
                    ? ['Peraturan LKPP 3/2026 Lampiran II angka 6.20','https://jdih.lkpp.go.id/regulation/download/peraturan-lkpp-nomor-3-tahun-2026/1#page=230']
                    : ['Peraturan LKPP 3/2026 Lampiran I angka 6.19','https://jdih.lkpp.go.id/regulation/download/peraturan-lkpp-nomor-3-tahun-2026/1#page=113'];
            }
            return ['Pasal 56 Perpres Pengadaan Barang/Jasa','https://jdih.lkpp.go.id/regulation/konsolidasi/konsolidasi-nomor-46-tahun-2025'];
        }
        if ($profile['swakelola']) {
            return ['Ketentuan Perubahan Kontrak dalam Model Dokumen Swakelola',
                'https://jdih.lkpp.go.id/regulation/keputusan-deputi-i/keputusan-deputi-i-nomor-2-tahun-2022'];
        }
        if ($profile['konstruksi'] && self::negotiation($changes)) {
            $subsection = match ($kind) {
                'surat','penugasan','justek'=>'6.c.1.a',
                'laporan_pengawas','pemeriksaan'=>'6.c.1.b',
                'uji_kewenangan','persetujuan'=>'6.c.1.c–d',
                'rab_perubahan','cco'=>'6.c.1.e–f',
                'addendum'=>'6.c.1.g–h',
                default=>'6.c',
            };
            return ['Rujukan proses: SOP/UPM/DJBM-103 Rev.01 '.$subsection,
                'https://binamarga.pu.go.id/uploads/files/1802/sopupmdjbm-103-rev01-tentang-perubahan-kontrak.pdf#page=21'];
        }
        return [];
    }

    public static function documentReferences(array $documents): array
    {
        $references = array_intersect_key(self::DOCUMENT_REFERENCES, $documents);
        foreach ($documents as $key=>$title) {
            if (self::scmDocument($key)) $references[$key] = $key;
        }
        return $references;
    }

    public static function documentFields(array $documents): array
    {
        $fields = self::DOCUMENT_FIELDS;
        foreach (self::documentReferences($documents) as $key=>$suffix) {
            $fields['nomor_'.$suffix] ??= ['Nomor '.$documents[$key], 'text'];
            $fields['tanggal_'.$suffix] ??= ['Tanggal '.$documents[$key], 'date'];
        }
        foreach (self::SCM_STAGES as $stage=>$roman) {
            if (!isset($documents['scm_'.$stage])) continue;
            $fields['tempat_scm_'.$stage] = ['Tempat rapat','text'];
            $fields['pimpinan_scm_'.$stage] = ['Pimpinan rapat (nama dan jabatan)','text'];
            $fields['peserta_scm_'.$stage] = ['Peserta rapat menurut unsur: PPK, unsur penyelenggara, pengawas, dan penyedia','textarea'];
            $fields['tanggal_progres_scm_'.$stage] = ['Tanggal laporan progres sebelum rapat','date'];
            $fields['awal_uji_'.$stage] = ['Tanggal mulai uji coba','date'];
            $fields['masa_uji_'.$stage] = ['Batas akhir uji coba','date'];
            $fields['progres_rencana_'.$stage] = ['Progres rencana saat evaluasi awal (%)','percent_complete'];
            $fields['progres_realisasi_'.$stage] = ['Progres realisasi saat evaluasi awal (%)','percent_complete'];
            $fields['target_uji_'.$stage] = ['Target akhir uji coba (%)','percent_complete'];
            $fields['hasil_uji_'.$stage] = ['Realisasi akhir uji coba (%)','percent_complete'];
            $fields['penyebab_scm_'.$stage] = ['Uraian keterlambatan dan tanggapan penyedia','textarea'];
            $fields['item_terlambat_scm_'.$stage] = ['Item terlambat, lokasi, volume rencana dan terlaksana, sisa serta bobot','textarea'];
            $fields['peralatan_scm_'.$stage] = ['Peralatan: jenis, kapasitas, kebutuhan, dan kesiapan mobilisasi','textarea'];
            $fields['dana_scm_'.$stage] = ['Arus kas dan pendanaan pelaksanaan','textarea'];
            $fields['material_scm_'.$stage] = ['Material: jenis, jumlah, pasokan, dan jadwal kedatangan','textarea'];
            $fields['tenaga_scm_'.$stage] = ['Tenaga kerja: jenis, jumlah, dan pembagian regu','textarea'];
            $fields['metode_scm_'.$stage] = ['Metode kerja, urutan, dan pengendalian mutu','textarea'];
            $fields['percepatan_scm_'.$stage] = ['Program percepatan: kegiatan, lokasi, volume, bobot, target harian, dan penanggung jawab','textarea'];
            $fields['monitoring_scm_'.$stage] = ['Hasil pemantauan harian: rencana, realisasi, dan bukti pemeriksaan','textarea'];
            $fields['kendala_uji_scm_'.$stage] = ['Kendala selama pelaksanaan uji coba','textarea'];
            $fields['tindak_lanjut_scm_'.$stage] = ['Keputusan rapat dan tindak lanjut hasil uji coba','textarea'];
        }
        return $fields;
    }

    public static function documents(array $profile, array $changes, bool $negotiated): array
    {
        $docs = [];
        $scmStage = self::scmStage($profile, $changes);
        foreach (array_slice(self::SCM_STAGES, 0, $scmStage, true) as $stage=>$roman) {
            foreach (self::SCM_DOCUMENTS as $key=>[$title,$formNumbers]) {
                if ($formNumbers && !isset($formNumbers[$stage])) continue;
                $docs[$key.'_'.$stage] = in_array($key,['surat_awal','laporan_awal','pertimbangan_scm'],true) ? $title : $title.' '.$roman;
            }
        }
        if (!$profile['swakelola']) {
            $docs['surat'] = !empty($changes['kesempatan'])
                ? 'Surat Permohonan Pemberian Kesempatan' : 'Surat Usulan Perubahan dari Penyedia';
        }
        if (!empty($changes['kesempatan'])) {
            $docs['kesanggupan'] = 'Surat Pernyataan Kesanggupan Penyelesaian Sisa Pekerjaan';
            $docs['progres'] = 'Berita Acara Pemeriksaan Progres Pekerjaan';
            $docs['justek'] = 'Justifikasi Teknis Pemberian Kesempatan';
            $docs['jadwal'] = 'Jadwal Penyelesaian Sisa Pekerjaan';
            $docs['denda_jaminan'] = 'Lembar Pemeriksaan Denda dan Jaminan';
            $docs['kesempatan'] = 'Surat Pemberian Kesempatan';
        } elseif ($profile['konstruksi'] && self::negotiation($changes)) {
            $docs['penugasan'] = 'Surat Penugasan Evaluasi Perubahan Kontrak';
            $docs['pemeriksaan'] = 'Berita Acara Pemeriksaan Bersama';
            $docs['justek'] = 'Justifikasi Teknis Perubahan Kontrak';
            $docs['laporan_pengawas'] = 'Laporan Hasil Evaluasi Pengawas Pekerjaan';
            $docs['uji_kewenangan'] = 'Telaah Kewenangan Perubahan Kontrak';
            if (!empty($changes['persetujuan'])) {
                $docs['persetujuan'] = 'Surat Pengajuan Persetujuan Perubahan Kontrak';
            }
            $docs['rab_perubahan'] = 'RAB Tambah-Kurang dan Rekap Perubahan';
            $docs['cco'] = 'Perintah Perubahan Pekerjaan (CCO)';
        }
        if ($profile['swakelola']) {
            $docs['usulan_swakelola'] = 'Usulan Perubahan Rencana Kerja Swakelola';
            $docs['justek'] = 'Justifikasi Teknis Perubahan Rencana Kerja Swakelola';
            $docs['reviu_swakelola'] = 'Berita Acara Reviu Tim Pengawas';
            if (self::negotiation($changes) || in_array('jadwal',$changes['jenis'] ?? [],true)) {
                $docs['perintah_swakelola'] = 'Surat Perintah Perubahan Pelaksanaan Swakelola';
            }
        }
        if (in_array('jadwal', $changes['jenis'] ?? [], true)) $docs['jadwal'] ??= 'Jadwal Pelaksanaan Revisi';
        if ($negotiated) $docs['negosiasi'] = 'Berita Acara Negosiasi dan RAB Hasil Negosiasi';
        if (!empty($changes['rapat'])) {
            $docs['rapat'] = 'Berita Acara Rapat Persiapan Penandatanganan Adendum';
            $docs['daftar_hadir'] = 'Daftar Hadir Rapat Persiapan Adendum';
        }
        $docs['addendum'] = $profile['swakelola'] && $profile['tipe'] === 'I'
            ? 'Penetapan Perubahan Pelaksanaan Swakelola Tipe I' : 'Naskah Adendum '.$profile['label'];
        if (!empty($changes['spmk'])) $docs['spmk'] = 'Adendum Surat Perintah Mulai Kerja (SPMK)';
        if (!empty($changes['pasal'])) $docs['matriks'] = 'Lampiran Matriks Perubahan Klausul';
        return $docs;
        return $docs;
    }

    public static function profile(array $contract): array
    {
        $sw = $contract['cara_pengadaan'] === 'SWAKELOLA';
        $form = $sw ? 'PERJANJIAN_SWAKELOLA' : ($contract['bentuk_kontrak'] ?: ProcurementContractFormService::recommend($contract));
        return [
            'form' => $form,
            'label' => ProcurementContractFormService::label($form),
            'swakelola' => $sw,
            'tipe' => $contract['tipe_swakelola'],
            'jenis_kontrak' => $contract['jenis_kontrak'],
            'konstruksi' => $contract['jenis_pengadaan'] === 'PEKERJAAN_KONSTRUKSI',
            'nomor' => $contract['nomor_kontrak'],
            'tanggal' => $contract['tanggal_kontrak'],
            'paket' => $contract['uraian_kontrak'],
            'ppk' => $contract['nama_ppk'],
            'pihak_kedua' => $contract['nama_penyedia'],
        ];
    }

    public static function negotiation(array $changes): bool
    {
        return (bool)array_intersect($changes['jenis'] ?? [], ['volume','jenis','teknis','nilai']);
    }

    public static function checklist(array $profile, array $changes, float $initial, float $before, float $after): array
    {
        $types = $changes['jenis'] ?? [];
        $negotiation = self::negotiation($changes);
        $schedule = in_array('jadwal', $types, true);
        $physical = (bool)array_intersect($types, ['volume','jenis','teknis']);
        $signed = $profile['swakelola'] && $profile['tipe'] === 'I'
            ? 'Dokumen perubahan Swakelola Tipe I yang ditetapkan'
            : 'Addendum '.strtolower($profile['label']).' yang ditandatangani para pihak';
        $files = [
            'dasar'=>['Dasar perubahan, usulan tertulis, atau telaah',true],
            'asli'=>['Dokumen awal atau bagian kontrak yang dirujuk',true],
            'spesifikasi'=>[$profile['konstruksi'] ? 'Gambar atau spesifikasi revisi' : 'KAK, spesifikasi, atau keluaran revisi',in_array('teknis',$types,true)],
            'perintah'=>[$profile['swakelola'] ? 'Instruksi tertulis perubahan kepada pelaksana Swakelola' : 'Perintah tertulis perubahan pekerjaan kepada penyedia',$negotiation],
            'ba_negosiasi'=>[$profile['swakelola'] ? 'BA negosiasi teknis dan biaya perubahan' : 'BA negosiasi teknis dan harga perubahan',$negotiation],
            'jadwal'=>['Jadwal revisi atau dasar perpanjangan waktu',$schedule],
            'anggaran'=>['Bukti ketersediaan anggaran untuk kenaikan nilai',$after > $before],
            'evaluasi'=>['BA hasil pemeriksaan atau evaluasi perubahan',$physical || $negotiation || $schedule || in_array('personel',$types,true)],
            'kesetaraan'=>[$profile['konstruksi'] ? 'Evaluasi personel manajerial atau peralatan utama pengganti' : 'Evaluasi tenaga ahli, pendukung, atau barang pengganti',in_array('personel',$types,true)],
            'jaminan'=>['Penyesuaian jaminan, jika dipersyaratkan dalam kontrak',
                !empty($changes['jaminan']) || (!empty($changes['kesempatan']) && !empty($changes['data_dokumen']['tanggal_akhir_jaminan']))],
            'addendum_ttd'=>[$signed,true],
            'lainnya'=>['Berkas pelengkap lainnya',false],
        ];
        if ($profile['form'] === 'SURAT_PERJANJIAN') {
            $files['syarat'] = ['SSKK, SSUK, atau bagian perjanjian revisi bila terkait',!empty($changes['syarat'])];
        }
        if ($profile['konstruksi']) {
            $files['lapangan'] = ['BA pemeriksaan atau pengukuran bersama dan data pendukung',$physical];
            if ($physical || $negotiation) {
                $files['surat_penyedia'] = ['Surat usulan perubahan dari penyedia, jika penyedia mengusulkan',false];
                $files['justek'] = ['Justifikasi teknis atau laporan kajian teknis perubahan',true];
                $files['rab_perubahan'] = ['RAB tambah-kurang, perhitungan kuantitas, dan data harga pendukung',true];
                $files['penugasan'] = ['Bukti penugasan evaluasi perubahan kepada pengawas',false];
                $files['uji_kewenangan'] = ['Telaah kewenangan PPK dan hasil pembahasan sesuai prosedur instansi',false];
            }
        } elseif (!$profile['swakelola']) {
            $files['teknis'] = ['Telaah teknis atau bukti ketidaksesuaian keluaran',$physical];
        }
        if ($profile['swakelola']) {
            $files['pengawas'] = ['Hasil reviu Tim Pengawas atau Tim Teknis',$physical || $schedule || $negotiation];
            $files['pelaksanaan'] = ['Rencana kerja, KAK, SK tim, atau lampiran pelaksana revisi',!empty($changes['pelaksanaan'])];
        }
        if (!empty($changes['escrow'])) {
            $files['escrow'] = ['Persetujuan bank atau dokumen fasilitas kredit untuk perubahan rekening penampungan',true];
        }
        if (!empty($changes['eskalasi'])) {
            $files['eskalasi'] = ['Klausul, perhitungan indeks, dan dokumen audit penyesuaian harga',true];
        }
        if (!empty($changes['kahar'])) {
            $files['kahar'] = ['Bukti pemberitahuan keadaan kahar dan penetapan kelanjutan pekerjaan',true];
        }
        if (!empty($changes['kesempatan'])) {
            $files['kesempatan'] = ['Keputusan tertulis PPK tentang pemberian kesempatan',true];
            $files['justek'] = ['Justifikasi teknis PPK atas kemajuan, kemampuan penyedia, dan kebutuhan waktu',true];
            $files['surat_penyedia'] = ['Surat permohonan penyedia',false];
            $files['kesanggupan'] = ['Surat pernyataan kesanggupan penyedia sesuai ketentuan paket',!empty($changes['lintas_tahun'])];
            $files['evaluasi'] = ['Berita acara pemeriksaan progres dan sisa pekerjaan',true];
            $files['jadwal'] = ['Jadwal penyelesaian sisa pekerjaan',true];
            $files['scm'] = ['Surat peringatan dan BA Show Cause Meeting (SCM), jika berlaku',false];
            if (!empty($changes['lintas_tahun'])) {
                $files['anggaran'] = ['Bukti ketersediaan anggaran dan dokumen penganggaran lintas tahun',true];
            }
        }
        if (!empty($changes['_pk03'])) {
            require_once __DIR__.'/ContractFirstOpportunityForms.php';
            unset($files['dasar'], $files['evaluasi'], $files['jadwal'], $files['justek'], $files['kesempatan'],
                $files['surat_penyedia'], $files['kesanggupan'], $files['anggaran'], $files['jaminan'], $files['persetujuan']);
            $forms = ContractFirstOpportunityForms::catalog();
            foreach ($forms as $kind=>$form) {
                if (ContractFirstOpportunityForms::isAddendum($kind)) continue;
                $required = match ($kind) {
                    'ks01','ks02','ks03','ks04','ks05','ks06','ks08','ks09','ks10'=>true,
                    'ks07'=>!empty($changes['persetujuan']),
                    default=>false,
                };
                $files[$kind] = [$form['code'].' · '.$form['title'], $required];
            }
            $guarantee = $changes['data_dokumen']['ks']['ks11']['values']['jaminan'] ?? '';
            $files['jaminan'] = ['Lampiran IV · Bukti jaminan pelaksanaan dan verifikasi', $guarantee === 'wajib'];
            $files['addendum_ttd'] = ['KS-11A/KS-11B · Adendum ditandatangani beserta lampirannya', true];
        }
        if (!empty($changes['apbn'])) {
            $files['kppn'] = ['Bukti penyampaian perubahan ke KPPN setelah penandatanganan',false];
        }
        if (!empty($changes['persetujuan']) && empty($changes['_pk03'])) {
            $files['persetujuan'] = ['Pengajuan, hasil pembahasan tim, dan keputusan pejabat berwenang',true];
        }
        if (!empty($changes['rapat'])) {
            $files['rapat'] = ['BA rapat persiapan penandatanganan dan daftar hadir',true];
        }
        if (!empty($changes['spmk'])) {
            $files['spmk'] = ['Adendum SPMK dan rujukan SPMK induk',true];
        }
        foreach (array_slice(self::SCM_STAGES, 0, self::scmStage($profile, $changes), true) as $stage=>$roman) {
            $data = $changes['data_dokumen'] ?? [];
            $target = $data['target_uji_'.$stage] ?? '';
            $result = $data['hasil_uji_'.$stage] ?? '';
            $failed = $stage < self::scmStage($profile, $changes)
                || ($target !== '' && $result !== '' && (float)$result < (float)$target);
            if ($stage === 1) $files['surat_awal_1'] = ['Surat Peringatan Awal (FRM-01)',true];
            $files['scm_'.$stage] = ['BA SCM '.$roman.', daftar hadir dan program percepatan',true];
            $files['uji_scm_'.$stage] = ['BA evaluasi hasil uji coba '.$roman.' dan lembar progres harian',true];
            $files['peringatan_'.$stage] = ['Surat Peringatan Kontrak Kritis '.$roman.' setelah uji coba gagal',$failed];
            $files['laporan_scm_'.$stage] = ['Laporan keterlambatan uji coba '.$roman.' kepada atasan sesuai kewenangan',$failed];
        }
        if (!$profile['swakelola'] && $after > $before && self::aboveLimit($initial, $after)) {
            $files['darurat'] = ['Bukti keadaan darurat dan persetujuan Pengguna Anggaran',true];
            $files['apip'] = ['Bukti koordinasi dengan APIP',true];
        }
        return $files;
    }

    public static function aboveLimit(float $initial, float $after): bool
    {
        // Nilai kontrak dicatat sampai dua desimal. Ambang diselesaikan ke bawah.
        return round($after * 100) * 10 > round($initial * 100) * 11;
    }

    public static function total(array $rows): float
    {
        return round(array_sum(array_column($rows, 'jumlah')), 2);
    }
}
