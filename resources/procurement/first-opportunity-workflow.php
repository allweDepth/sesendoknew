<?php

// Matriks tahapan dan keluaran SOP/DPUPR-PAS/PK-03, halaman 6–7.
return [
    ['K00','PPK','Identifikasi risiko pekerjaan tidak selesai pada batas kontrak.','Laporan kemajuan dan jadwal pelaksanaan','Pemicu evaluasi','Sebelum batas kontrak','K01'],
    ['K01','PPTK','Rekap deviasi, riwayat teguran, dan data kontrak.','Kurva S, laporan, serta teguran dan SCM bila berlaku','Register KS-01','1 hari kerja','K02'],
    ['K02','Pengawas/Tim Teknis','Ukur kemajuan dan sisa pekerjaan bersama Penyedia.','Data fisik, uji mutu, dan kontrak','Berita acara opname KS-02','1–2 hari kerja','K03'],
    ['K03','PPK','Tentukan apakah keterlambatan menjadi tanggung jawab Penyedia.','Berita acara opname dan bukti sebab keterlambatan','Keputusan jenis tindak lanjut','1 hari kerja','Ya → K04; sebab lain → K16'],
    ['K04','Penyedia','Ajukan kesanggupan dan rencana percepatan.','Sisa pekerjaan, sumber daya, dan kebutuhan waktu','Surat KS-03 dan jadwal KS-04','1 hari kerja','K05'],
    ['K05','Pengawas/Tim Teknis','Nilai produktivitas, sumber daya, risiko, dan kebutuhan waktu.','Rencana percepatan dan catatan kinerja','Justifikasi teknis KS-05','1–2 hari kerja','K06'],
    ['K06','PPTK','Telaah DPA/DPPA dan dampak tahun anggaran.','Justifikasi teknis dan estimasi sisa pembayaran','Telaah anggaran KS-06','1 hari kerja','K07'],
    ['K07','PPK','Putuskan kelayakan penyelesaian dalam 50 hari kalender dan kecukupan dasar anggaran.','Justifikasi, kontrak, dan telaah anggaran','Keputusan kelayakan dalam KS-05','1 hari kerja','Layak → K08; tidak layak → K15'],
    ['K08','PA/KPA','Telaah dukungan anggaran dan kewenangan apabila dipersyaratkan.','Nota PPK dan telaah anggaran','Nota telaah KS-07 jika dipersyaratkan','Sebelum adendum','K09'],
    ['K09','PPK','Periksa apakah dokumen pemilihan dan SSKK menetapkan serah terima parsial untuk dasar denda.','Dokumen pemilihan, kontrak, dan SSKK','Dasar denda sesuai kontrak','1 hari kerja','Parsial → K10; keseluruhan → K11'],
    ['K10','PPK','Tetapkan nilai sebelum PPN untuk bagian kontrak yang sah.','Identitas bagian, nilai, batas waktu, dan bukti serah terima','Rekap dasar denda parsial KS-08','1 hari kerja','K12'],
    ['K11','PPK','Tetapkan nilai keseluruhan kontrak sebelum PPN.','Nilai kontrak sah dan batas waktu','Rekap dasar denda keseluruhan KS-08','1 hari kerja','K12'],
    ['K12','PPK dan Penyedia','Bahas kesempatan, periksa kelengkapan, dan tandatangani adendum.','Justifikasi, dasar denda, rencana percepatan, anggaran, serta bukti jaminan jika dipersyaratkan','BA KS-09, daftar simak KS-10, dan KS-11A atau KS-11B','Sebelum masa pelaksanaan berakhir','K13'],
    ['K13','PPTK','Pantau pekerjaan dan perbarui data keterlambatan.','Adendum, laporan kemajuan, dan hasil inspeksi','Register KS-12 dan instruksi KS-13 jika diperlukan','Harian/mingguan','K14'],
    ['K14','PPK','Periksa apakah pekerjaan selesai dan memenuhi syarat sebelum akhir kesempatan.','Opname dan hasil evaluasi','Keputusan penyelesaian','Pada akhir kesempatan atau lebih awal','Selesai → K17; ada sisa → K18'],
    ['K15','PPK','Tolak permohonan dan tindak lanjuti sesuai ketentuan kontrak.','Justifikasi penolakan','Surat KS-14 dan dokumen tindak lanjut','Sesuai kontrak','K20'],
    ['K16','PPK','Proses sebab keterlambatan sesuai mekanisme kontrak yang relevan.','Kajian sebab dan bukti','Dokumen kompensasi, keadaan kahar, atau perubahan sesuai kontrak','Sesuai kontrak','Selesai'],
    ['K17','PPK','Verifikasi hari keterlambatan dan proses serah terima pertama (PHO).','Opname akhir, permohonan, berita acara, dan data keterlambatan','Berita acara perhitungan denda KS-15 dan dokumen PHO','1–3 hari kerja','K19'],
    ['K18','PPK','Evaluasi dasar kesempatan kedua atau pemutusan kontrak.','Hasil evaluasi akhir kesempatan pertama','Berita acara evaluasi dan keputusan KS-16','Menjelang akhir kesempatan atau saat terbukti tidak sanggup','K20'],
    ['K19','Keuangan SKPD/BUD','Potong denda dari pembayaran atau verifikasi setoran ke RKUD.','Berita acara denda dan dokumen tagihan','Rekap serta bukti potong atau setor KS-17','Sesuai SOP keuangan','K20'],
    ['K20','PPTK','Arsipkan keputusan dan rekam kinerja Penyedia.','Dokumen keputusan, catatan denda, dan berkas tindak lanjut','Daftar simak arsip KS-18','1 hari kerja','Selesai'],
];
