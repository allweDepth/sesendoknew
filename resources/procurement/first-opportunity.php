<?php

// Lampiran SOP/DPUPR-PAS/PK-03, halaman 11–37.
$register = ['tanggal'=>'Tanggal', 'lokasi'=>'Lokasi/Segmen', 'kesimpulan'=>'Kesimpulan dan tindak lanjut'];
$letter = ['nomor'=>'Nomor', 'tanggal'=>'Tanggal', 'lampiran'=>'Lampiran', 'tembusan'=>'Tembusan'];
$minutes = ['nomor'=>'Nomor', 'tanggal'=>'Tanggal', 'tempat'=>'Tempat', 'dasar_ppk'=>'Dasar kewenangan PPK',
    'dasar_penyedia'=>'Dasar kewenangan wakil penyedia'];
$inspection = ['tanggal'=>'Tanggal pemeriksaan', 'lokasi'=>'Lokasi/Segmen'];
$checklist = ['No.', 'Dokumen/objek pemeriksaan', 'Status', 'Bukti, catatan, atau tindak lanjut'];
$minutesSigners = ['penyedia'=>'Penyedia', 'pengawas_pptk'=>'Pengawas/PPTK', 'ppk'=>'PPK'];

return [
    'ks01' => ['11', 'Register Kontrak Berisiko Terlambat dan Teguran', 'Pemeriksaan awal',
        $register, ['pptk'=>'PPTK','pengawas'=>'Pengawas','ppk'=>'PPK'], [
            ['table', 'register', ['Tanggal','Progres rencana','Progres aktual','Deviasi','Teguran/tindak lanjut']],
            ['fields', ['Kesimpulan dan tindak lanjut'=>'kesimpulan']],
        ]],
    'ks02' => ['12', 'Berita Acara Opname Kemajuan dan Sisa Pekerjaan', 'Pemeriksaan awal',
        $minutes + ['prestasi'=>'Nilai prestasi sah', 'nilai_sisa'=>'Nilai sisa pekerjaan',
            'penyebab'=>'Penyebab keterlambatan dan bukti', 'bukti'=>'Referensi bukti pengukuran, foto, dan dokumentasi mutu'],
        $minutesSigners, [
            ['minutes'], ['p', 'PPK, Pengawas, PPTK, dan Penyedia telah melaksanakan pemeriksaan bersama atas kemajuan pekerjaan. Hasil pengukuran, foto, perhitungan pendukung volume, sisa volume, dan kondisi mutu dilampirkan sebagai dasar evaluasi.'],
            ['results', ['Batas masa pelaksanaan'=>'batas_awal', 'Realisasi fisik terverifikasi'=>'progres', 'Nilai prestasi sah'=>'prestasi',
                'Nilai sisa pekerjaan'=>'nilai_sisa', 'Penyebab keterlambatan dan bukti'=>'penyebab', 'Tanggal opname'=>'tanggal',
                'Bukti pendukung'=>'bukti']],
            ['table', 'opname', ['Item/lokasi','Volume kontrak','Volume selesai','Volume sisa','Satuan','Nilai sisa']],
            ['minutes_end'],
        ]],
    'ks03' => ['13', 'Surat Permohonan dan Pernyataan Kesanggupan', 'Penilaian kelayakan',
        $letter + ['usulan'=>'Hari kalender yang dimohon Penyedia'], ['penyedia'=>'Direktur/Wakil Sah Penyedia'], [
            ['letter', 'pejabat'],
            ['p', 'Kami menyatakan belum dapat menyelesaikan pekerjaan pada batas masa pelaksanaan tanggal {batas_awal}. Kami memohon kesempatan pertama selama {usulan} hari kalender dan menyatakan sanggup menyelesaikan sisa pekerjaan dengan rencana percepatan, menyediakan sumber daya, memperpanjang jaminan pelaksanaan apabila dipersyaratkan, serta menerima pengenaan denda sesuai SSKK dan ketentuan peraturan. Pernyataan ini tidak menghapus kewajiban kontrak.'],
            ['h', 'Dokumen pendukung'], ['list', 'bullet', ['Berita acara opname.', 'Jadwal percepatan.', 'Komitmen penyediaan personel, peralatan, dan material.', 'Bukti kemampuan keuangan dan perpanjangan jaminan sesuai kontrak.']],
            ['p', 'Demikian permohonan dan pernyataan ini kami sampaikan untuk dipertimbangkan.'],
        ]],
    'ks04' => ['14', 'Rencana Percepatan (Recovery Schedule)', 'Penilaian kelayakan', $register,
        ['penyedia'=>'Penyedia','pengawas'=>'Pengawas','ppk'=>'PPK'], [
            ['table', 'percepatan', ['Item pekerjaan','Volume sisa','Produktivitas per hari','Hari efektif','Mulai/selesai','Target/peralatan']],
            ['fields', ['Kesimpulan dan tindak lanjut'=>'kesimpulan']],
        ]],
    'ks05' => ['15', 'Justifikasi Teknis dan Keputusan Kelayakan', 'Penilaian kelayakan',
        ['nomor'=>'Nomor', 'tanggal'=>'Tanggal', 'keputusan'=>'Kesimpulan PPK', 'durasi'=>'Durasi yang layak (hari kalender)', 'alasan'=>'Alasan dan rekomendasi'],
        ['pengawas'=>'Pengawas/Tim Teknis','pptk'=>'PPTK','ppk'=>'PPK'], [
            ['fields', ['Batas masa pelaksanaan'=>'batas_awal', 'Usulan kesempatan (hari kalender)'=>'hari_usulan']],
            ['matrix', 'analisis', ['Aspek analisis','Temuan/bukti','Kesimpulan'], [
                'Sisa kuantitas dan hasil ukur', 'Penyebab keterlambatan', 'Produktivitas aktual dan kebutuhan waktu',
                'Alat, material, tenaga, dan pembiayaan', 'Jalur kritis, pengujian, dan waktu perawatan (curing)',
                'Urgensi dan manfaat melanjutkan pekerjaan dengan penyedia', 'Ketersediaan anggaran', 'Jaminan serta risiko mutu dan SMKK']],
            ['fields', ['Kesimpulan PPK'=>'keputusan_label', 'Durasi yang layak (hari kalender)'=>'durasi', 'Alasan dan rekomendasi'=>'alasan']],
        ]],
    'ks06' => ['16', 'Telaah Ketersediaan Anggaran Termasuk Lintas Tahun Anggaran', 'Penilaian kelayakan',
        $register, ['pptk'=>'PPTK','ppk_skpd'=>'PPK-SKPD','pa'=>'PA/KPA'], [
            ['matrix', 'anggaran', ['Parameter','TA berjalan','TA berikutnya (jika lintas)','Bukti'], [
                'DPA/DPPA dan akun', 'Nilai kontrak', 'Prestasi sah per akhir tahun', 'Sisa kewajiban sesuai kontrak',
                'Pagu yang dapat digunakan', 'Kebutuhan alokasi sah', 'Koordinasi PPKD/BUD']],
            ['fields', ['Kesimpulan dan tindak lanjut'=>'kesimpulan']],
        ]],
    'ks07' => ['17', 'Nota Telaah PA/KPA', 'Penilaian kelayakan',
        $letter + ['hasil'=>'Hasil telaah PA/KPA', 'syarat'=>'Dasar anggaran dan syarat'],
        ['pa'=>'PA/KPA Sesuai Kewenangan'], [
            ['letter', 'pejabat'],
            ['p', 'Berdasarkan nota PPK dan telaah anggaran, kami menyampaikan hasil telaah terhadap rencana pemberian kesempatan. Keputusan kontraktual dan pengenaan denda dilakukan oleh PPK atau Pejabat Penandatangan Kontrak sesuai kewenangannya.'],
            ['fields', ['Hasil telaah'=>'hasil_label', 'Dasar anggaran dan syarat'=>'syarat']],
            ['h', 'Dokumen pendukung'], ['list', 'bullet', ['Telaah anggaran.', 'Justifikasi teknis.', 'Dokumen kewenangan.']],
            ['p', 'Demikian disampaikan untuk ditindaklanjuti sesuai kewenangan.'],
        ]],
    'ks08' => ['18', 'Daftar Simak dan Rekap Dasar Denda', 'Pembahasan dan adendum',
        ['klausul'=>'Klausul SSKK dasar denda','pemilihan'=>'Rujukan dokumen pemilihan','dasar'=>'Dasar denda sesuai SSKK',
            'nilai'=>'Nilai dasar sebelum PPN'], ['ppk'=>'PPK','pptk'=>'PPTK'], [
            ['fields', ['Klausul SSKK dasar denda'=>'klausul', 'Dokumen pemilihan'=>'pemilihan']],
            ['matrix', 'bukti', ['Pemeriksaan','Status','Bukti'], [
                'Bagian kontrak ditetapkan dalam dokumen pemilihan', 'SSKK memberlakukan serah terima parsial',
                'Nilai bagian dan batas penyelesaian teridentifikasi', 'Bagian dapat diterima dan berfungsi sesuai kontrak',
                'Nilai dasar telah mengecualikan PPN', 'Tanggal batas penyelesaian sah tercatat']],
            ['fields', ['Dasar denda sesuai SSKK'=>'dasar_label', 'Nilai dasar sebelum PPN'=>'nilai']],
            ['partial', 'bagian', ['Bagian sah/rujukan SSKK', 'Nilai sebelum PPN', 'Batas kontrak', 'Kriteria fungsi', 'Bukti/tanggal serah terima']],
        ]],
    'ks09' => ['19', 'Berita Acara Pembahasan Pemberian Kesempatan Pertama', 'Pembahasan dan adendum',
        $minutes + ['anggaran'=>'Status anggaran', 'sepakat'=>'Kesepakatan para pihak'], $minutesSigners, [
            ['minutes'], ['p', 'Para pihak membahas kemampuan Penyedia, sisa pekerjaan, periode kesempatan, rencana percepatan, denda, dan jaminan. Hasil pembahasan berikut menjadi dasar keputusan dan adendum sebelum masa pelaksanaan berakhir.'],
            ['results', ['Batas masa pelaksanaan'=>'batas_awal', 'Awal dan akhir kesempatan'=>'periode', 'Jumlah hari kalender'=>'hari',
                'Klausul SSKK dasar denda'=>'klausul_sskk', 'Dasar denda sebelum PPN'=>'nilai_sskk',
                'Jaminan pelaksanaan dan masa berlaku'=>'jaminan_kontrak', 'Status anggaran'=>'anggaran', 'Kesepakatan'=>'sepakat']],
            ['minutes_end'],
        ]],
    'ks10' => ['20', 'Daftar Simak Adendum dan Jaminan', 'Pembahasan dan adendum',
        $inspection, ['pptk'=>'PPTK','ppk'=>'PPK'], [
            ['checklist', 'kelengkapan', $checklist, [
                'Penilaian kemampuan dan justifikasi teknis', 'Opname sisa pekerjaan dan rencana percepatan',
                'Masa kesempatan pertama 1–50 hari kalender', 'Adendum ditandatangani sebelum masa pelaksanaan berakhir',
                'Klausul denda sesuai SSKK menggunakan harga sebelum PPN', 'Perpanjangan jaminan, jika dipersyaratkan, sah dan terverifikasi',
                'Ketersediaan anggaran, termasuk lintas tahun', 'Penandatangan berwenang dan lampiran telah diparaf']],
        ]],
    'ks11a' => ['21–25', 'Adendum Pemberian Kesempatan Pertama — Denda Berdasarkan Bagian Kontrak', 'Pembahasan dan adendum'],
    'ks11b' => ['26–30', 'Adendum Pemberian Kesempatan Pertama — Denda Berdasarkan Keseluruhan Kontrak', 'Pembahasan dan adendum'],
    'ks12' => ['31', 'Register Pemantauan Harian/Mingguan', 'Pemantauan dan penutupan', $register,
        ['penyedia'=>'Penyedia','pengawas'=>'Pengawas','pptk'=>'PPTK'], [
            ['table', 'pemantauan', ['Tanggal','Target kumulatif','Realisasi','Sisa volume','Deviasi','Tindakan']],
            ['fields', ['Kesimpulan dan tindak lanjut'=>'kesimpulan']],
        ]],
    'ks13' => ['32', 'Surat Instruksi Percepatan atau Perbaikan', 'Pemantauan dan penutupan',
        $letter + ['evaluasi'=>'Tanggal evaluasi','aktual'=>'Progres aktual (%)','target'=>'Progres target (%)',
            'temuan'=>'Deviasi atau temuan','tindakan'=>'Tindakan yang diperintahkan','batas'=>'Batas tindak lanjut'],
        ['ppk'=>'PPK'], [
            ['letter', 'perusahaan'],
            ['p', 'Berdasarkan hasil evaluasi tanggal {evaluasi}, progres aktual mencapai {aktual}% terhadap target {target}%. Saudara diperintahkan menindaklanjuti deviasi atau temuan berikut. Ketentuan mutu, keselamatan, dan denda tetap berlaku.'],
            ['fields', ['Deviasi atau temuan'=>'temuan','Tindakan'=>'tindakan','Batas tindak lanjut'=>'batas']],
            ['h', 'Dokumen pendukung'], ['list', 'bullet', ['Laporan evaluasi.', 'Daftar temuan.']],
            ['p', 'Demikian disampaikan untuk ditindaklanjuti sesuai ketentuan kontrak.'],
        ]],
    'ks14' => ['33', 'Surat Keputusan Tidak Diberikan Kesempatan', 'Keputusan tidak memberi kesempatan',
        $letter + ['alasan'=>'Alasan penolakan','tindak_lanjut'=>'Tindak lanjut kontrak'], ['ppk'=>'PPK'], [
            ['letter', 'perusahaan'],
            ['p', 'Berdasarkan hasil penilaian teknis, usulan pemberian kesempatan pertama tidak dapat diberikan dengan alasan sebagai berikut.'],
            ['fields', ['Alasan keputusan'=>'alasan','Tindak lanjut kontrak'=>'tindak_lanjut']],
            ['p', 'Tindakan selanjutnya mengikuti SSUK, SSKK, dan peraturan, termasuk prosedur pemutusan kontrak apabila syaratnya terpenuhi.'],
            ['h', 'Dokumen pendukung'], ['list', 'bullet', ['Justifikasi teknis.', 'Berita acara evaluasi.']],
            ['p', 'Demikian disampaikan untuk ditindaklanjuti sesuai ketentuan kontrak.'],
        ]],
    'ks15' => ['34', 'Berita Acara Perhitungan Denda Keterlambatan', 'Pemantauan dan penutupan',
        ['nomor'=>'Nomor','tanggal'=>'Tanggal','total'=>'Jumlah denda (Rp)','pengecualian'=>'Hari yang dikecualikan dan dasar',
            'sisa_pembayaran'=>'Sisa pembayaran sah (Rp)','potongan'=>'Denda yang dipotong (Rp)','setoran'=>'Kekurangan disetor ke RKUD (Rp)'],
        ['penyedia'=>'Penyedia (Mengetahui)','pengawas_pptk'=>'PPTK/Pengawas','ppk'=>'PPK (Menetapkan)'], [
            ['fields', ['Dasar denda menurut SSKK'=>'dasar_sskk','Tarif per hari kalender'=>'tarif']],
            ['table', 'perhitungan', ['Bagian/kontrak','Harga sebelum PPN','Batas selesai','Tanggal selesai sah','Hari denda','Denda (Rp)']],
            ['fields', ['Jumlah denda (Rp)'=>'total','Hari yang dikecualikan dan dasar'=>'pengecualian',
                'Sisa pembayaran sah (Rp)'=>'sisa_pembayaran','Denda yang dipotong (Rp)'=>'potongan','Kekurangan disetor ke RKUD (Rp)'=>'setoran']],
        ]],
    'ks16' => ['35', 'Berita Acara Evaluasi Akhir Kesempatan Pertama', 'Pemantauan dan penutupan',
        $minutes + ['progres_akhir'=>'Progres akhir terverifikasi','mutu'=>'Sisa pekerjaan dan kondisi mutu', 'jadwal'=>'Pemenuhan rencana percepatan',
            'denda_aktual'=>'Hari denda aktual atau status sementara','tindak_lanjut'=>'Jenis tindak lanjut PPK','keputusan'=>'Alasan dan keputusan PPK'],
        $minutesSigners, [
            ['minutes'], ['p', 'Pada akhir kesempatan pertama, para pihak melakukan opname dan evaluasi hasil. Berdasarkan bukti tersebut, PPK menetapkan tindak lanjut sebagaimana dicatat dalam berita acara ini.'],
            ['results', ['Batas akhir kesempatan'=>'akhir', 'Progres akhir terverifikasi'=>'progres_akhir', 'Sisa pekerjaan dan kondisi mutu'=>'mutu',
                'Pemenuhan rencana percepatan'=>'jadwal', 'Hari denda aktual atau status sementara'=>'denda_aktual', 'Tindak lanjut PPK'=>'tindak_lanjut_label', 'Alasan dan keputusan PPK'=>'keputusan']],
            ['minutes_end'],
        ]],
    'ks17' => ['36', 'Rekapitulasi Potongan atau Setoran Denda ke Kas Daerah', 'Pemantauan dan penutupan', $register,
        ['pptk'=>'PPTK','keuangan'=>'Pejabat Keuangan','ppk'=>'PPK'], [
            ['table', 'setoran', ['Dokumen tagihan','Denda terutang','Potongan','Setoran RKUD','Bukti dan tanggal']],
            ['fields', ['Kesimpulan dan tindak lanjut'=>'kesimpulan']],
        ]],
    'ks18' => ['37', 'Daftar Simak Penutupan dan Arsip', 'Pemantauan dan penutupan',
        $inspection, ['pptk'=>'PPTK','ppk'=>'PPK'], [
            ['checklist', 'arsip', $checklist, [
                'Kontrak dan SK kewenangan', 'Teguran/SCM dan opname', 'Surat kesanggupan dan rencana percepatan',
                'Justifikasi kemampuan dan ketersediaan anggaran', 'Keputusan serta adendum yang sah', 'Jaminan yang sah atau telah diperpanjang',
                'Rekapitulasi dasar denda sebelum PPN', 'Laporan pemantauan dan berita acara evaluasi akhir',
                'BAST PHO atau dokumen tindak lanjut sesuai keputusan', 'Berita acara denda dan bukti potong atau setor',
                'Register kontrak dan penilaian kinerja']],
        ]],
];
