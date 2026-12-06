<?php
require_once __DIR__.'/ProcurementContractFormService.php';

final class ContractAddendumPolicy
{
    public const CHANGES = [
        'volume'=>'Volume', 'jenis'=>'Jenis pekerjaan', 'teknis'=>'Spesifikasi, gambar, atau KAK',
        'jadwal'=>'Waktu atau jadwal', 'nilai'=>'Nilai atau biaya', 'personel'=>'Personel, peralatan, atau barang pengganti', 'administrasi'=>'Klausul administratif',
    ];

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
            'jaminan'=>['Penyesuaian jaminan, jika dipersyaratkan dalam kontrak',!empty($changes['jaminan'])],
            'addendum_ttd'=>[$signed,true],
            'lainnya'=>['Berkas pelengkap lainnya',false],
        ];
        if ($profile['form'] === 'SURAT_PERJANJIAN') {
            $files['syarat'] = ['SSKK, SSUK, atau bagian perjanjian revisi bila terkait',!empty($changes['syarat'])];
        }
        if ($profile['konstruksi']) {
            $files['lapangan'] = ['BA pemeriksaan atau pengukuran bersama dan data pendukung',$physical];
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
            $files['kesempatan'] = ['Penetapan pemberian kesempatan, jadwal, denda, dan jaminan sesuai kontrak',true];
        }
        if (!empty($changes['apbn'])) {
            $files['kppn'] = ['Bukti penyampaian perubahan ke KPPN setelah penandatanganan',false];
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
