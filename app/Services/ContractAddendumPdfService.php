<?php
require_once __DIR__.'/ContractAddendumPolicy.php';
require_once __DIR__.'/OfficialLetterheadPdfService.php';
require_once __DIR__.'/PageSetupService.php';

final class ContractAddendumPdfService
{
    public function render(
        string $kind, string $title, array $row, array $contract, array $vendor, array $user, float $amount, array $schedule
    ): string {
        $change = $row['perubahan'];
        $profile = $row['profil'];
        $data = $change['data_dokumen'] ?? [];
        [$scmKind, $scmStage] = ContractAddendumPolicy::scmDocument($kind) ?? ['',0];
        $roman = ContractAddendumPolicy::SCM_STAGES[$scmStage] ?? '';
        $user = OfficialLetterheadPdfService::forContract($user, $contract);
        $setup = array_replace(PageSetupService::current($user), ContractPrintSettingsService::get((int)$contract['id']));
        $setup['header_enabled'] = false;
        if (!$setup['footer_enabled']) $setup['margin_bottom'] = max(13, $setup['margin_bottom']);
        $pdf = PageSetupService::createPdf($setup);
        PageSetupService::applyPdf($pdf, $setup);
        $pdf->SetTitle($title);
        $pdf->AddPage();
        $font = $setup['font'];
        $size = (float)$setup['font_size'];
        if (in_array($kind, ['surat','usulan_swakelola','kesanggupan'], true)) {
            $pdf->SetFont($font, 'B', $size + 3);
            $pdf->MultiCell(0, 6, $vendor['nama_perusahaan'] ?? $profile['pihak_kedua'] ?? 'Penyedia', 0, 'C');
            $pdf->SetFont($font, '', $size);
            $pdf->MultiCell(0, 5, $vendor['alamat'] ?? '', 'B', 'C');
            $pdf->Ln(4);
        } else {
            OfficialLetterheadPdfService::draw($pdf, $user + ['_letterhead_font'=>$font]);
        }
        ProcurementDocumentFormatService::typography($pdf, $setup);
        $ppkName = ($contract['nama_ppk_resmi'] ?? '') ?: ($profile['ppk'] ?? '');
        $supplier = ($vendor['nama_perusahaan'] ?? '') ?: ($profile['pihak_kedua'] ?? '');
        $reference = $scmStage ? $kind : (ContractAddendumPolicy::DOCUMENT_REFERENCES[$kind] ?? null);
        $number = $reference === null ? $row['nomor'] : ($data['nomor_'.$reference] ?? '');
        $documentDate = $reference === null ? $row['tanggal'] : ($data['tanggal_'.$reference] ?? '');
        $parent = $profile['label'].' Nomor '.$profile['nomor'].' tanggal '.$this->date($profile['tanggal']);
        $letter = in_array($kind, ['surat','usulan_swakelola','kesempatan','penugasan','persetujuan','cco','perintah_swakelola'], true)
            || in_array($scmKind, ['surat_awal','laporan_awal','peringatan','laporan_scm','pertimbangan_scm','tindak_scm'], true);
        $minutes = in_array($kind, ['progres','pemeriksaan','negosiasi','rapat','reviu_swakelola'], true)
            || in_array($scmKind,['scm','uji_scm'],true);
        $typeOne = $profile['swakelola'] && $profile['tipe'] === 'I';
        if ($letter) {
            $recipient = match (true) {
                in_array($kind,['surat','usulan_swakelola'],true) || $scmKind === 'pertimbangan_scm' => 'Pejabat Penandatangan Kontrak',
                $kind === 'penugasan' => ($data['pemeriksa'] ?? '') ?: 'Pengawas Pekerjaan',
                $kind === 'persetujuan' || in_array($scmKind,['laporan_awal','laporan_scm'],true) => 'Pejabat atasan langsung sesuai kewenangan',
                default => $supplier ?: 'Penyedia',
            };
            $pdf->MultiCell(0, 5, $this->date($documentDate) ?: '........................', 0, 'R');
            $correspondence = ['Nomor'=>$number, 'Hal'=>$title];
            $attachment = match ($scmKind) {
                'surat_awal','laporan_awal'=>'Rekapitulasi kemajuan pekerjaan',
                'peringatan'=>'Berita acara evaluasi hasil uji coba',
                'laporan_scm'=>'Berita acara dan lembar penilaian uji coba',
                default=>'',
            };
            if ($attachment !== '') $correspondence['Lampiran'] = $attachment;
            $this->fields($pdf, $correspondence, false);
            $this->paragraph($pdf, 'Yth. '.$recipient);
            $this->paragraph($pdf, 'Dengan hormat,');
            $this->paragraph($pdf, 'Sehubungan dengan pekerjaan '.$profile['paket'].' berdasarkan '.$parent.', disampaikan hal-hal sebagai berikut.');
        } else {
            $pdf->SetFont($font, 'B', $size + 3);
            $pdf->MultiCell(0, 7, mb_strtoupper($title), 0, 'C');
            $pdf->SetFont($font, '', $size);
            $pdf->MultiCell(0, 5, 'Nomor: '.($number ?: '........................'), 0, 'C');
            if (!$minutes) $pdf->MultiCell(0, 5, 'Tanggal: '.($this->date($documentDate) ?: '........................'), 0, 'C');
            if (in_array($kind, ['addendum','spmk'], true)) {
                $pdf->Ln(3);
                $from = $kind === 'spmk' ? 'SURAT PERINTAH MULAI KERJA' : $profile['label'];
                $referenceNumber = $kind === 'spmk'
                    ? (($contract['nomor_spmk'] ?? '') ?: '........................') : $profile['nomor'];
                $referenceDate = $kind === 'spmk' ? ($contract['tanggal_spmk'] ?? '') : $profile['tanggal'];
                $pdf->MultiCell(0, 5, 'DARI '.$from.PHP_EOL.'Nomor: '.$referenceNumber.
                    ($referenceDate ? ' tanggal '.$this->date($referenceDate) : ''), 0, 'C');
                $pdf->SetFont($font, 'B', $size);
                $pdf->MultiCell(0, 5, mb_strtoupper((string)($profile['paket'] ?? '')).PHP_EOL.'TAHUN ANGGARAN '.$contract['tahun'], 0, 'C');
                $pdf->SetFont($font, '', $size);
                $this->paragraph($pdf, 'Yang bertanda tangan di bawah ini:');
                $this->fields($pdf, [
                    'Nama'=>$ppkName, 'Jabatan'=>'Pejabat Penandatangan Kontrak', 'Alamat'=>$user['alamat_opd'] ?? '',
                ], false);
                if (!$typeOne) {
                    $this->paragraph($pdf, $kind === 'spmk'
                        ? 'Berdasarkan Adendum Kontrak Nomor '.$row['nomor'].' tanggal '.$this->date($row['tanggal']).', memerintahkan kepada:'
                        : 'Bertindak untuk dan atas nama '.($user['nama_opd'] ?? 'satuan kerja').', selanjutnya disebut PIHAK PERTAMA, dan');
                    $this->fields($pdf, [
                        'Nama wakil'=>$vendor['direktur'] ?? '',
                        'Jabatan'=>$vendor['jabatan'] ?? '',
                        $profile['swakelola'] ? 'Pelaksana Swakelola' : 'Penyedia'=>$supplier,
                        'Alamat'=>$vendor['alamat'] ?? '',
                    ], false);
                    if ($kind === 'addendum') {
                        $this->paragraph($pdf, 'Bertindak untuk dan atas nama '.($supplier ?: 'pelaksana').', selanjutnya disebut PIHAK KEDUA.');
                    }
                }
            } else {
                if ($minutes) {
                    $place = $scmStage ? ($data['tempat_scm_'.$scmStage] ?? '') : '';
                    $activity = preg_replace('/^berita acara\s+/i', '', $title);
                    $this->paragraph($pdf, 'Pada '.($this->date($documentDate) ?: '........................').
                        ($place ? ' bertempat di '.$place : '').', telah dilaksanakan '.mb_strtolower($activity).
                        ' dengan hasil sebagai berikut.');
                }
                $this->fields($pdf, ['Paket'=>$profile['paket'], 'Kontrak induk'=>$parent,
                    $profile['swakelola'] ? 'Pelaksana Swakelola' : 'Penyedia'=>$supplier], false);
            }
        }

        $progress = [
            'Tanggal pemeriksaan progres'=>$this->date($data['tanggal_progres'] ?? ''),
            'Progres fisik'=>($data['progres'] ?? '') !== '' ? str_replace('.', ',', $data['progres']).'%' : '',
            'Sisa pekerjaan dan penyebab keterlambatan'=>$data['sisa'] ?? '',
        ];
        $period = $schedule ? [
            'Tahap pemberian kesempatan'=>'Kesempatan ke-'.$schedule['tahap'],
            'Batas penyelesaian sebelumnya'=>$this->date($schedule['batas_awal']),
            'Jangka waktu penyelesaian'=>$schedule['hari'] > 0
                ? $schedule['hari'].' hari kalender, '.$this->date($schedule['mulai']).' sampai '.$this->date($change['tanggal_selesai']) : '',
        ] : [];
        $obligations = [
            'Denda keterlambatan'=>$data['denda'] ?? '',
            'Jaminan pelaksanaan'=>$data['jaminan_pelaksanaan'] ?? '',
        ];
        if (!empty($data['tanggal_akhir_jaminan'])) {
            $obligations['Berlaku sampai dengan'] = $this->date($data['tanggal_akhir_jaminan']);
        }
        if (!empty($schedule['lintas_tahun'])) {
            $obligations['Pendanaan lintas tahun'] = $data['dana_lintas_tahun'] ?? '';
        }
        $basis = [
            'Dasar dan nomor penetapan'=>$change['dasar_khusus'] ?? '',
            'Ketentuan pemberian kesempatan'=>ContractAddendumPolicy::OPPORTUNITY_RULES[$data['aturan'] ?? ''] ?? '',
        ];
        if (!$schedule) $basis = array_filter($basis);
        foreach (['justek'=>'Justifikasi teknis','cco'=>'Perintah perubahan (CCO)','ba'=>'BA negosiasi',
                  'kesempatan'=>'Surat pemberian kesempatan','rapat'=>'BA rapat persiapan'] as $key=>$label) {
            if ($kind === 'addendum' && !empty($data['nomor_'.$key])) {
                $basis[$label] = $data['nomor_'.$key];
            }
        }
        $technical = [
            'Kondisi yang mendasari perubahan'=>$change['alasan'] ?? '',
            'Pemeriksa atau tim teknis'=>$change['verifikator'] ?? '',
            'Klausul atau lampiran yang ditinjau'=>$change['pasal'] ?? '',
            'Kondisi atau ketentuan sebelumnya'=>$change['sebelum'] ?? '',
            'Usulan atau hasil perubahan'=>$change['sesudah'] ?? '',
        ];
        $costs = [
            'Nilai kontrak awal'=>$this->money($row['nilai_awal']),
            'Nilai sebelum adendum'=>$this->money($row['nilai_sebelum']),
            'Nilai setelah adendum'=>$this->money($amount),
        ];

        $sections = match ($kind) {
            'surat' => $schedule ? [
                'Permohonan dan rencana penyelesaian'=>$progress + [
                    'Jangka waktu yang dimohon'=>$data['usulan_jangka'] ?? '',
                    'Rencana penyelesaian'=>$data['rencana'] ?? '',
                ],
            ] : ['Usulan perubahan'=>$technical],
            'progres' => ['Hasil pemeriksaan lapangan'=>$progress + [
                'Pemeriksa atau tim teknis'=>$change['verifikator'] ?? '',
                'Batas penyelesaian sebelumnya'=>$period['Batas penyelesaian sebelumnya'],
            ]],
            'pemeriksaan' => ['Hasil pengukuran dan pemeriksaan bersama'=>$technical],
            'kesanggupan' => ['Pernyataan Penyedia'=>[
                'Wakil penyedia'=>$vendor['direktur'] ?? '',
                'Sisa pekerjaan'=>$data['sisa'] ?? '',
                'Jangka waktu penyelesaian'=>$period['Jangka waktu penyelesaian'] ?? ($data['usulan_jangka'] ?? ''),
                'Denda dan jaminan'=>'Penyedia bersedia dikenai denda keterlambatan menurut kontrak serta menyerahkan perpanjangan jaminan apabila dipersyaratkan.',
            ]],
            'denda_jaminan' => ['Pemeriksaan denda dan jaminan'=>$period + $obligations],
            'matriks' => ['Matriks perubahan klausul'=>array_slice($technical, 2)],
            'rab_perubahan' => ['Rekap nilai kontrak'=>$costs],
            'penugasan' => ['Penugasan dan lingkup evaluasi'=>[
                'Pengawas yang ditugaskan'=>$data['pemeriksa'] ?? '',
                'Usulan yang dievaluasi'=>$data['nomor_surat'] ?? '',
                'Lingkup evaluasi'=>'Periksa kondisi lapangan dan bandingkan lingkup, desain, item, waktu, dan nilai terhadap kontrak asal.',
            ]],
            'laporan_pengawas' => ['Hasil evaluasi dan rekomendasi Pengawas'=>$technical + $costs],
            'uji_kewenangan' => ['Pemeriksaan kewenangan PPK'=>$technical + $costs + [
                'Rujukan laporan pengawas'=>$data['nomor_laporan_pengawas'] ?? '',
            ]],
            'persetujuan' => ['Pengajuan kepada pejabat berwenang'=>$technical + $basis + $costs],
            'rapat' => ['Pokok pembahasan dan kesepakatan'=>$technical + $basis],
            'daftar_hadir' => ['Rujukan rapat'=>['Berita acara rapat'=>$data['nomor_rapat'] ?? '']],
            'spmk' => [
                'Waktu Penyelesaian'=>['Semula'=>$change['sebelum'] ?? '', 'Berubah Menjadi'=>$change['sesudah'] ?? ''],
                'Pelaksanaan Pekerjaan'=>$period + $obligations,
            ],
            'jadwal' => ['Rencana dan jadwal pelaksanaan'=>$schedule ? $period + [
                'Rencana penyelesaian'=>$data['rencana'] ?? '',
            ] : [
                'Jadwal sebelumnya'=>$change['sebelum'] ?? '',
                'Jadwal revisi'=>$change['sesudah'] ?? '',
                'Batas selesai revisi'=>$this->date($change['tanggal_selesai'] ?? ''),
            ]],
            'usulan_swakelola' => ['Usulan Tim Pelaksana'=>$technical],
            'perintah_swakelola' => ['Ketentuan Perubahan Pelaksanaan'=>$technical],
            'reviu_swakelola' => ['Hasil pemeriksaan Tim Pengawas'=>$technical + $basis],
            'justek' => $schedule ? [
                'I. Dasar Penilaian dan Pemeriksaan Kemajuan'=>$basis + $progress + [
                    'Rujukan dan bukti pemeriksaan'=>$data['bukti_kajian'] ?? '',
                    'Perbandingan rencana dan aktual'=>$data['ukur_kajian'] ?? '',
                ],
                'II. Analisis Kemampuan Penyedia'=>[
                    'Penilaian PPK'=>$data['analisis'] ?? '',
                    'Kebutuhan dan kesiapan sumber daya'=>$data['sumber_daya_kajian'] ?? '',
                ],
                'III. Kebutuhan Waktu dan Urgensi Penyelesaian'=>[
                    'Dasar perhitungan durasi'=>$data['analisis_waktu_kajian'] ?? '',
                    'Rencana penyelesaian'=>$data['rencana'] ?? '',
                    'Alternatif dan alasan rekomendasi'=>$data['alternatif_kajian'] ?? '',
                ] + $period,
                'IV. Denda, Jaminan, dan Pendanaan'=>$obligations,
                'V. Kesimpulan dan Rekomendasi PPK'=>['Kesimpulan dan syarat'=>$data['kesimpulan_kajian'] ?? ''],
            ] : [
                'I. Dasar Perubahan'=>$basis + $technical + ['Rujukan pemeriksaan dan bukti'=>$data['bukti_kajian'] ?? ''],
                'II. Kondisi Lapangan dan Alternatif'=>[
                    'Perbandingan kontrak dan hasil ukur'=>$data['ukur_kajian'] ?? '',
                    'Alternatif, risiko dan rekomendasi'=>$data['alternatif_kajian'] ?? '',
                ],
                'III. Dampak terhadap Kontrak'=>[
                    'Perbandingan target, desain atau KAK, mata pembayaran, waktu dan biaya'=>$data['dampak_kajian'] ?? '',
                    'Dasar kewajaran harga item baru'=>$change['alasan_item_baru'] ?? '',
                ] + $costs,
                'IV. Kesimpulan'=>['Kesimpulan dan tindak lanjut'=>$data['kesimpulan_kajian'] ?? ''],
            ],
            'cco' => [
                'Perintah perubahan'=>$technical + $basis + [
                    'Akhir jadwal revisi'=>$this->date($change['tanggal_selesai'] ?? ''),
                ],
            ],
            'kesempatan' => [
                'Dasar pemberian kesempatan'=>$basis + [
                    'Justifikasi teknis'=>$data['nomor_justek'] ?? '',
                ] + $progress,
                'Jangka waktu dan kewajiban penyedia'=>$period + $obligations,
            ],
            'negosiasi' => [
                'Hasil negosiasi teknis dan harga'=>$technical + $costs + [
                    'Dasar kewajaran harga item baru'=>$change['alasan_item_baru'] ?? '',
                ],
            ],
            default => [
                'Pasal 1. Dasar perubahan'=>[
                    'Alasan perubahan'=>$change['alasan'] ?? '',
                    'Pemeriksa atau tim teknis'=>$change['verifikator'] ?? '',
                ] + $basis,
                'Pasal 2. Ketentuan yang diubah'=>[
                    'Klausul atau lampiran'=>$change['pasal'] ?? '',
                    'Semula'=>$change['sebelum'] ?? '',
                    'Berubah Menjadi'=>$change['sesudah'] ?? '',
                ],
                'Pasal 3. Nilai dan jadwal'=>$costs + ($schedule ? $period + $obligations : array_filter([
                    'Akhir jadwal revisi'=>$this->date($change['tanggal_selesai'] ?? ''),
                ])),
            ],
        };
        if ($scmStage) $sections = $this->scmSections($scmKind, $scmStage, $data);

        if ($kind === 'surat') {
            $this->paragraph($pdf, $schedule
                ? 'Kami memohon kesempatan menyelesaikan sisa pekerjaan dan menyatakan sanggup mengikuti jadwal yang ditetapkan, menerima pengenaan denda keterlambatan serta memperpanjang jaminan pelaksanaan apabila dipersyaratkan.'
                : 'Kami mengajukan usulan perubahan pekerjaan berdasarkan kondisi dan dokumen pendukung berikut untuk diperiksa dan dibahas bersama.');
        } elseif ($kind === 'addendum') {
            $this->paragraph($pdf, $profile['swakelola'] && $profile['tipe'] === 'I'
                ? 'Pejabat yang berwenang menetapkan penyesuaian pelaksanaan kegiatan sebagaimana diuraikan di bawah ini.'
                : 'Para pihak menyepakati perubahan atas kontrak induk sebagaimana diuraikan di bawah ini.');
        } elseif ($kind === 'kesempatan') {
            $this->paragraph($pdf, 'Berdasarkan hasil penilaian PPK, penyedia diberikan kesempatan menyelesaikan sisa pekerjaan. Ketentuan ini dituangkan dalam adendum kontrak.');
        } elseif ($kind === 'cco') {
            $this->paragraph($pdf, 'Pejabat Penandatangan Kontrak menyampaikan perintah tertulis berikut kepada penyedia sebagai dasar tindak lanjut teknis dan penyusunan adendum sesuai hasil pembahasan.');
        } elseif ($scmKind === 'surat_awal') {
            $this->paragraph($pdf, 'Saudara diberikan surat peringatan atas keterlambatan pelaksanaan pekerjaan. Sampaikan program percepatan untuk dibahas pada Rapat Pembuktian Tahap I.');
        } elseif ($scmKind === 'peringatan') {
            $this->paragraph($pdf, 'Berdasarkan berita acara evaluasi uji coba Tahap '.$roman.
                ', Saudara diberikan Surat Peringatan Kontrak Kritis '.$roman.' karena target uji coba tidak tercapai.');
        } elseif ($kind === 'kesanggupan') {
            $this->paragraph($pdf, 'Yang bertanda tangan di bawah ini bertindak sah untuk dan atas nama Penyedia dan menyatakan sanggup menyelesaikan sisa pekerjaan sesuai jangka waktu dan kewajiban yang dicantumkan di bawah ini.');
        }
        foreach ($sections as $heading=>$section) {
            $pdf->Ln(2);
            $pdf->SetFont($font, 'B', $size);
            $pdf->MultiCell(0, 5, $heading, 0, $kind === 'addendum' ? 'C' : 'L');
            $pdf->SetFont($font, '', $size);
            $this->fields($pdf, $section);
        }
        if (!empty($data['catatan_'.$kind])) {
            $this->paragraph($pdf, $data['catatan_'.$kind]);
        }
        if ($kind === 'addendum') {
            $this->paragraph($pdf, 'Ketentuan kontrak yang tidak diubah dalam adendum ini tetap berlaku.');
        } elseif ($kind === 'spmk') {
            $this->paragraph($pdf, 'Ketentuan Surat Perintah Mulai Kerja yang tidak diubah tetap berlaku.');
        }
        if ($kind === 'negosiasi') {
            $this->rab($pdf, $row['rab_negosiasi'], 'RAB Hasil Negosiasi');
        } elseif ($kind === 'rab_perubahan') {
            $this->rabDifference($pdf, $row['rab_sebelum'], $row['rab_negosiasi'] ?? $row['rab_usulan']);
        }
        if ($kind === 'daftar_hadir' || $scmKind === 'hadir_scm') {
            $html = '<table border="1" cellpadding="4"><tr><th>Nomor</th><th>Nama</th><th>Jabatan atau instansi</th><th>Tanda tangan</th></tr>';
            $roles = $scmStage ? ['Pimpinan rapat','Pejabat Pembuat Komitmen','Pengawas Pekerjaan','Penyedia Konstruksi','',''] : array_fill(0,6,'');
            foreach ($roles as $index=>$role) $html .= '<tr><td>'.($index+1).'</td><td></td><td>'.$role.'</td><td></td></tr>';
            $pdf->writeHTML($html.'</table>', true, false, true, false, '');
        }
        if ($scmKind === 'simak_scm') {
            $this->scmChecklist($pdf, $scmStage);
        }
        if ($minutes) {
            $this->paragraph($pdf, 'Demikian berita acara ini dibuat untuk dipergunakan sebagaimana mestinya.');
        } elseif ($letter) {
            $this->paragraph($pdf, 'Demikian disampaikan untuk ditindaklanjuti sebagaimana mestinya.');
        }

        $first = ['heading'=>'Pejabat Penandatangan Kontrak','name'=>$ppkName ?: '________________',
            'details'=>!empty($contract['nip_ppk_resmi']) ? 'NIP. '.$this->e($contract['nip_ppk_resmi']) : ''];
        $second = ['heading'=>$this->e($supplier ?: ($profile['swakelola'] ? 'Pelaksana Swakelola' : 'Penyedia')),
            'name'=>($vendor['direktur'] ?? '') ?: '________________','details'=>$this->e($vendor['jabatan'] ?? '')];
        $supervisor = ['heading'=>$profile['swakelola'] ? 'Ketua Tim Pengawas' : 'Pengawas Pekerjaan',
            'name'=>($data['pemeriksa'] ?? '') ?: '________________', 'details'=>''];
        $signatures = match ($kind) {
            'surat','usulan_swakelola','kesanggupan'=>[$second],
            'justek','kesempatan','cco','penugasan','uji_kewenangan','persetujuan','daftar_hadir','denda_jaminan'=>[$first],
            'spmk','perintah_swakelola'=>[$first,array_replace($second,['heading'=>'Menerima dan menyetujui<br>'.$second['heading']])],
            'pemeriksaan','progres'=>[$supervisor,$second],
            'laporan_pengawas'=>[$supervisor],
            'reviu_swakelola'=>[$supervisor,$first],
            'addendum'=>$profile['swakelola'] && $profile['tipe'] === 'I' ? [$first] : [$first,$second],
            default=>[$first,$second],
        };
        if ($scmStage) {
            $chair = ['heading'=>'Pimpinan Rapat Pembuktian Tingkat '.$roman, 'name'=>($data['pimpinan_scm_'.$scmStage] ?? '') ?: '........................'];
            $signatures = match ($scmKind) {
                'scm'=>[$chair,$second],
                'rencana_scm'=>[$supervisor,$second],
                'hadir_scm'=>[$chair],
                'uji_scm'=>[$first,$supervisor,$second],
                'pertimbangan_scm'=>[$chair],
                default=>[$first],
            };
        }
        if ($letter && count($signatures) === 1) {
            array_unshift($signatures, ['heading'=>'','name'=>'','details'=>'']);
        }
        $pdf->Ln(3);
        $pdf->writeHTML(ProcurementDocumentFormatService::signatureColumns($signatures), true, false, true, false, '');
        if (!$setup['footer_enabled']) {
            $pages = $pdf->getNumPages();
            for ($page = 1; $page <= $pages; $page++) {
                $pdf->setPage($page);
                $pdf->SetAutoPageBreak(false, 0);
                $pdf->SetFont($font, '', 8);
                $pdf->SetXY($pdf->getMargins()['left'], $pdf->getPageHeight() - 10);
                $pdf->Cell(0, 4, 'Halaman '.$page.' / '.$pages, 0, 0, 'R');
            }
        }
        return $pdf->Output('', 'S');
    }

    private function scmSections(string $kind, int $stage, array $data): array
    {
        $roman = ContractAddendumPolicy::SCM_STAGES[$stage];
        $expected = $data['progres_rencana_'.$stage] ?? '';
        $observed = $data['progres_realisasi_'.$stage] ?? '';
        $target = $data['target_uji_'.$stage] ?? '';
        $actual = $data['hasil_uji_'.$stage] ?? '';
        $progress = [
            'Per tanggal'=>$this->date($data['tanggal_progres_scm_'.$stage] ?? ''),
            'Rencana kumulatif'=>$this->percent($expected),
            'Realisasi kumulatif'=>$this->percent($observed),
            'Deviasi realisasi terhadap rencana'=>$this->deviation($observed,$expected),
        ];
        $participants = [
            'Pimpinan rapat'=>$data['pimpinan_scm_'.$stage] ?? '',
            'Peserta rapat menurut unsur'=>$data['peserta_scm_'.$stage] ?? '',
            'Tempat'=>$data['tempat_scm_'.$stage] ?? '',
        ];
        $issues = [
            'Penyebab keterlambatan dan tanggapan Penyedia'=>$data['penyebab_scm_'.$stage] ?? '',
            'Item terlambat, lokasi, satuan, volume, sisa dan bobot'=>$data['item_terlambat_scm_'.$stage] ?? '',
        ];
        $resources = [
            'Peralatan, kapasitas dan mobilisasi'=>$data['peralatan_scm_'.$stage] ?? '',
            'Arus kas'=>$data['dana_scm_'.$stage] ?? '',
            'Bahan dan pasokan'=>$data['material_scm_'.$stage] ?? '',
            'Sumber daya manusia'=>$data['tenaga_scm_'.$stage] ?? '',
            'Metode kerja dan pengendalian mutu'=>$data['metode_scm_'.$stage] ?? '',
        ];
        $plan = [
            'Awal uji coba'=>$this->date($data['awal_uji_'.$stage] ?? ''),
            'Batas akhir uji coba'=>$this->date($data['masa_uji_'.$stage] ?? ''),
            'Target kemajuan kumulatif'=>$this->percent($target),
            'Item uji coba, volume, bobot dan target harian'=>$data['percepatan_scm_'.$stage] ?? '',
        ];
        $ref = [
            'Nomor berita acara SCM'=>$data['nomor_scm_'.$stage] ?? '',
            'Tanggal berita acara SCM'=>$this->date($data['tanggal_scm_'.$stage] ?? ''),
            'Surat peringatan yang mendasari rapat'=>$stage === 1
                ? ($data['nomor_surat_awal_1'] ?? '') : ($data['nomor_peringatan_'.($stage-1)] ?? ''),
        ];
        $result = [
            'Target pada berita acara SCM'=>$this->percent($target),
            'Realisasi akhir uji coba'=>$this->percent($actual),
            'Deviasi realisasi terhadap target'=>$this->deviation($actual,$target),
            'Pemantauan harian dan bukti pemeriksaan'=>$data['monitoring_scm_'.$stage] ?? '',
            'Kendala pelaksanaan uji coba'=>$data['kendala_uji_scm_'.$stage] ?? '',
        ];
        $conclusion = ['Kesimpulan dan tindak lanjut'=>$data['tindak_lanjut_scm_'.$stage] ?? ''];
        $evaluation = [
            'Nomor berita acara evaluasi'=>$data['nomor_uji_scm_'.$stage] ?? '',
            'Tanggal berita acara evaluasi'=>$this->date($data['tanggal_uji_scm_'.$stage] ?? ''),
        ];
        return match ($kind) {
            'surat_awal','laporan_awal'=>['Progres dan deviasi pekerjaan'=>$progress + $issues + [
                'Rapat Pembuktian Tahap I'=>$this->date($data['tanggal_scm_1'] ?? ''),
            ]],
            'peringatan'=>['Evaluasi uji coba tahap '.$roman=>$evaluation + array_slice($result,0,3)] + [
                'Keputusan tindak lanjut'=>$conclusion,
            ],
            'scm'=>[
                'I. Peserta dan Pembukaan Rapat'=>$participants + $ref,
                'II. Kemajuan Pekerjaan dan Keterlambatan'=>$progress + $issues,
                'III. Evaluasi dan Kesiapan Sumber Daya'=>$resources,
                'IV. Kesepakatan Uji Coba'=>$plan,
                'V. Kesimpulan'=>$conclusion,
            ],
            'uji_scm'=>[
                'I. Pendahuluan dan Dasar Pelaksanaan'=>$participants + $ref,
                'II. Permasalahan dan Kesepakatan Uji Coba'=>$issues + $plan,
                'III. Evaluasi dan Pembahasan'=>$result + $progress,
                'IV. Kesimpulan'=>$conclusion,
            ],
            'rencana_scm'=>['Kesepakatan Program Percepatan'=>$ref + $plan + $resources],
            'rekap_scm'=>['Kemajuan Pekerjaan dan Deviasi'=>$progress + $issues],
            'hadir_scm','simak_scm'=>['Identitas Rapat'=>$ref + $participants],
            'pertimbangan_scm'=>[
                'Dasar permohonan pertimbangan'=>$evaluation + ['Laporan uji coba tahap III'=>$data['nomor_laporan_scm_3'] ?? ''],
                'Pertimbangan pejabat yang berwenang'=>$conclusion,
            ],
            default=>['Dasar Pelaporan'=>$evaluation + $ref,'Evaluasi dan Tindak Lanjut'=>$result + $conclusion],
        };
    }

    private function deviation(string $actual, string $target): string
    {
        return $actual === '' || $target === '' ? '' : number_format((float)$actual-(float)$target, 2, ',', '.').' poin persentase';
    }

    private function scmChecklist(TCPDF $pdf, int $stage): void
    {
        $items = [
            'Laporan progres dan kurva S tersedia.',
            $stage === 1 ? 'Surat Peringatan Awal dan laporan keterlambatan telah disampaikan.'
                : 'Peringatan kontrak kritis berdasarkan evaluasi tahap sebelumnya telah disampaikan.',
            'Waktu rapat, kewenangan pimpinan, dan daftar hadir telah diperiksa.',
            'Sebab dan deviasi keterlambatan serta item terdampak telah dibahas.',
            'Metode, peralatan, bahan, tenaga, dan program percepatan telah ditetapkan.',
            'Waktu, sasaran fisik, dan evaluasi uji coba dicatat dalam berita acara.',
            'Tindak lanjut hasil evaluasi dan bukti penyampaian diarsipkan.',
        ];
        $html = '<table border="1" cellpadding="4"><thead><tr><th width="55%">Butir Pemeriksaan</th>'.
            '<th width="8%">Ya</th><th width="9%">Tidak</th><th width="28%">Bukti atau Catatan</th></tr></thead>';
        foreach ($items as $item) {
            $html .= '<tr><td>'.$this->e($item).'</td><td></td><td></td><td></td></tr>';
        }
        $pdf->writeHTML($html.'</table>', true, false, true, false, '');
    }

    private function rabDifference(TCPDF $pdf, array $before, array $after): void
    {
        $items = [];
        foreach (['before'=>$before, 'after'=>$after] as $stage=>$rows) {
            foreach ($rows as $item) {
                $key = json_encode([$item['nomor'],$item['uraian'],$item['satuan']], JSON_THROW_ON_ERROR);
                $items[$key]['item'] = $item;
                $items[$key][$stage]['volume'] = ($items[$key][$stage]['volume'] ?? 0) + $item['volume'];
                $items[$key][$stage]['jumlah'] = ($items[$key][$stage]['jumlah'] ?? 0) + $item['jumlah'];
            }
        }
        $html = '<table border="1" cellpadding="3"><thead><tr><th width="9%">No.</th><th width="26%">Uraian</th>'.
            '<th width="9%">Satuan</th><th width="11%">Vol. Awal</th><th width="11%">Vol. Revisi</th>'.
            '<th width="17%">Tambah</th><th width="17%">Kurang</th></tr></thead>';
        $increase = $decrease = 0.0;
        foreach ($items as $comparison) {
            $item = $comparison['item'];
            $difference = round(($comparison['after']['jumlah'] ?? 0) - ($comparison['before']['jumlah'] ?? 0), 2);
            $increase += max(0,$difference);
            $decrease += max(0,-$difference);
            $html .= '<tr nobr="true"><td>'.$this->e($item['nomor']).'</td><td>'.$this->e($item['uraian']).'</td><td>'.
                $this->e($item['satuan']).'</td><td align="right">'.$this->e($comparison['before']['volume'] ?? 0).
                '</td><td align="right">'.$this->e($comparison['after']['volume'] ?? 0).
                '</td><td align="right">'.$this->money(max(0,$difference)).'</td><td align="right">'.$this->money(max(0,-$difference)).'</td></tr>';
        }
        $html .= '<tr><td colspan="5"><b>Jumlah</b></td><td align="right">'.$this->money($increase).
            '</td><td align="right">'.$this->money($decrease).'</td></tr>';
        $pdf->writeHTML($html.'</table>', true, false, true, false, '');
    }

    private function percent(string $value): string
    {
        return $value === '' ? '' : str_replace('.', ',', $value).'%';
    }

    private function fields(TCPDF $pdf, array $fields, bool $border = true): void
    {
        $html = $border ? '<table border="1" cellpadding="2">' : '<table cellpadding="1">';
        foreach ($fields as $label=>$value) {
            $value = (string)$value;
            $split = mb_strlen($value) > 350 || substr_count($value, "\n") > 5;
            $html .= '<tr nobr="'.($split ? 'false' : 'true').'"><td width="35%"><b>'.$this->e($label).'</b></td>';
            if (!$border) $html .= '<td width="3%">:</td>';
            $html .= '<td width="'.($border ? '65%' : '62%').'">'.nl2br($this->e($value !== '' ? $value : '........................'), false).'</td></tr>';
        }
        $pdf->writeHTML($html.'</table>', true, false, true, false, '');
    }

    private function rab(TCPDF $pdf, array $items, string $title): void
    {
        $pdf->Ln(4);
        $html = '<table border="1" cellpadding="3"><thead><tr><th colspan="7"><b>'.$this->e($title).'</b></th></tr><tr>'.
            '<th width="8%">No.</th><th width="28%">Uraian</th><th width="10%">Satuan</th><th width="10%">Volume</th>'.
            '<th width="17%">Harga Satuan</th><th width="8%">Pajak (%)</th><th width="19%">Jumlah</th></tr></thead>';
        foreach ($items as $item) {
            $html .= '<tr nobr="true"><td>'.$this->e($item['nomor']).'</td><td>'.$this->e($item['uraian']).'</td><td>'.
                $this->e($item['satuan']).'</td><td align="right">'.$this->e($item['volume']).'</td><td align="right">'.
                $this->money($item['harga']).'</td><td align="right">'.$this->e($item['pajak']).'</td><td align="right">'.
                $this->money($item['jumlah']).'</td></tr>';
        }
        $html .= '<tr nobr="true"><td colspan="6"><b>Total daftar kuantitas dan harga</b></td><td align="right"><b>'.
            $this->money(ContractAddendumPolicy::total($items)).'</b></td></tr>';
        $pdf->writeHTML($html.'</table>', true, false, true, false, '');
    }

    private function paragraph(TCPDF $pdf, string $value): void
    {
        foreach (preg_split('/\R/', trim($value)) ?: [] as $line) {
            if (trim($line) === '') continue;
            $pdf->Ln(2);
            // A trailing line break keeps TCPDF from expanding the last visual line.
            $pdf->MultiCell(0, 0, rtrim($line)."\n", 0, 'J', false, 1, '', '', true, 0, false, true);
        }
    }

    private function date(string $value): string
    {
        if ($value === '') return '';
        $date = new DateTimeImmutable($value);
        $months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        return $date->format('j').' '.$months[(int)$date->format('n') - 1].' '.$date->format('Y');
    }

    private function money(mixed $value): string
    {
        return 'Rp'.number_format((float)$value, 2, ',', '.');
    }

    private function e(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
