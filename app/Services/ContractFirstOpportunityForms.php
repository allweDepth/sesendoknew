<?php

final class ContractFirstOpportunityForms
{
    public const SOP = 'SOP/DPUPR-PAS/PK-03';
    public const BASIS = ['partial'=>'Harga bagian kontrak (parsial)', 'whole'=>'Harga keseluruhan kontrak'];
    private const OPTIONS = [
        'ks05.keputusan'=>['layak'=>'Mampu menyelesaikan pekerjaan', 'tidak_layak'=>'Tidak mampu menyelesaikan pekerjaan'],
        'ks07.hasil'=>['dukung'=>'Mendukung', 'tidak_dukung'=>'Tidak mendukung', 'tindak_lanjut'=>'Memerlukan tindak lanjut'],
        'ks08.dasar'=>self::BASIS,
        'ks11.jaminan'=>['wajib'=>'Dipersyaratkan', 'tidak_wajib'=>'Tidak dipersyaratkan dalam kontrak'],
        'ks16.tindak_lanjut'=>['pho'=>'Pekerjaan selesai dan proses PHO', 'kedua'=>'Evaluasi kelayakan kesempatan kedua',
            'putus'=>'Pemutusan kontrak sesuai ketentuan'],
    ];

    public static function eligible(array $profile, array $changes, array $schedule): bool
    {
        return !empty($changes['kesempatan']) && $profile['konstruksi'] && !$profile['swakelola']
            && ($schedule['tahap'] ?? 0) === 1 && empty($changes['apbn']);
    }

    public static function isAddendum(string $kind): bool
    {
        return in_array($kind, ['ks11a','ks11b'], true);
    }

    public static function followUp(string $kind): bool
    {
        return in_array($kind, ['ks12','ks13','ks15','ks16','ks17','ks18'], true);
    }

    private static function storageKey(string $kind): string
    {
        return self::isAddendum($kind) ? 'ks11' : $kind;
    }

    public static function workflow(): array
    {
        return require dirname(__DIR__,2).'/resources/procurement/first-opportunity-workflow.php';
    }

    private static function definitions(): array
    {
        static $forms = null;
        return $forms ??= require dirname(__DIR__, 2).'/resources/procurement/first-opportunity.php';
    }

    public static function catalog(): array
    {
        $result = [];
        foreach (self::definitions() as $kind=>[$pages,$title,$phase]) {
            [$fields,$roles,$blocks] = self::definition($kind);
            $schema = [];
            foreach ($fields as $key=>$label) {
                $options = self::OPTIONS[self::storageKey($kind).'.'.$key] ?? [];
                $type = in_array($key, ['tanggal','evaluasi','batas','jaminan_akhir'], true) ? 'date' : 'text';
                if (in_array($key, ['kesimpulan','alasan','temuan','tindakan','syarat','penyebab','sepakat','mutu','keputusan','tindak_lanjut','bukti','telaah'], true)) {
                    $type = 'textarea';
                }
                $schema[$key] = [$label, $options ? 'select' : $type, $options];
            }
            foreach ($roles as $key=>$label) {
                if (!in_array($key, ['ppk','penyedia'], true)) $schema['nama_'.$key] = ['Nama dan NIP (jika ASN) — '.$label,'text',[]];
            }
            $tables = [];
            foreach ($blocks as $block) {
                [$type,$key,$headers,$fixed] = array_pad($block,4,null);
                if (in_array($type, ['table','matrix','checklist','partial'], true)) $tables[$key] = [$headers,$fixed ?? [],$type];
            }
            $result[$kind] = [
                'code'=>strtoupper(substr($kind,0,2).'-'.substr($kind,2)), 'pages'=>$pages, 'title'=>$title, 'phase'=>$phase,
                'storage'=>self::storageKey($kind), 'fields'=>$schema, 'tables'=>$tables, 'follow_up'=>self::followUp($kind),
            ];
        }
        return $result;
    }

    private static function definition(string $kind): array
    {
        if (self::isAddendum($kind)) {
            return [
                ['tempat'=>'Tempat penandatanganan','dasar_ppk'=>'Nomor dan tanggal penetapan PPK','dasar_penyedia'=>'Nomor dan tanggal akta/surat kuasa Penyedia',
                    'sumber_dana'=>'Sumber dana', 'kegiatan'=>'Kegiatan/Subkegiatan',
                    'jaminan'=>'Ketentuan jaminan pelaksanaan', 'jaminan_nomor'=>'Nomor jaminan',
                    'jaminan_penerbit'=>'Penerbit jaminan','jaminan_nilai'=>'Nilai jaminan (Rp)','jaminan_akhir'=>'Akhir masa berlaku jaminan',
                    'jaminan_bukti'=>'Bukti perpanjangan/konfirmasi keabsahan', 'telaah'=>'Dokumen telaah anggaran dan tindak lanjut PA/KPA/PPKD',
                    'kesanggupan_ref'=>'Referensi komitmen dan dokumen pendukung dari Penyedia'],
                ['penyedia'=>'PIHAK KEDUA — Penyedia','ppk'=>'PIHAK PERTAMA — Pejabat Penandatangan Kontrak'],
                [],
            ];
        }
        return array_slice(self::definitions()[$kind], 3);
    }

    public static function data(array $row): array
    {
        return $row['perubahan']['data_dokumen']['ks'] ?? [];
    }

    public static function variant(array $row): string
    {
        return match (self::data($row)['ks08']['values']['dasar'] ?? '') {
            'partial'=>'ks11a', 'whole'=>'ks11b', default=>'',
        };
    }

    public static function save(array $row, string $kind, mixed $values, mixed $tables): array
    {
        $schema = self::catalog()[$kind] ?? throw new InvalidArgumentException('Formulir KS tidak tersedia.');
        if (!is_array($values) || !is_array($tables)) throw new InvalidArgumentException('Data formulir KS tidak valid.');
        $clean = [];
        foreach ($schema['fields'] as $key=>[$label,$type,$options]) {
            $value = self::text($values[$key] ?? '', $type === 'textarea' ? 6000 : 250);
            if ($value !== '' && $type === 'date') {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value || (int)substr($value,0,4) < 2000) {
                    throw new InvalidArgumentException('Isi tanggal yang valid pada kolom '.$label.'.');
                }
            }
            if ($value !== '' && $options && !isset($options[$value])) throw new InvalidArgumentException('Pilih '.$label.'.');
            if ($value !== '' && in_array($key, ['durasi','usulan'], true) && (!ctype_digit($value) || (int)$value < 1 || (int)$value > 50)) {
                throw new InvalidArgumentException('Isi 1 sampai 50 hari kalender pada kolom '.$label.'.');
            }
            if (in_array($key, ['aktual','target','progres_akhir'], true) && $value !== ''
                && (!preg_match('/^\d{1,3}(?:[.,]\d{1,2})?$/D', $value) || (float)str_replace(',','.',$value) > 100)) {
                throw new InvalidArgumentException('Isi persentase 0 sampai 100 pada kolom '.$label.'.');
            }
            $clean[$key] = $value;
        }
        $cleanTables = [];
        foreach ($schema['tables'] as $key=>[$headings,$fixed,$type]) {
            $rows = $tables[$key] ?? [];
            if (!is_array($rows) || !array_is_list($rows) || count($rows) > ($fixed ? count($fixed) : 100)) {
                throw new InvalidArgumentException('Periksa jumlah baris formulir KS.');
            }
            $width = count($headings) - match ($type) {'matrix'=>1, 'checklist'=>2, default=>0};
            foreach ($rows as $cells) {
                if (!is_array($cells) || !array_is_list($cells) || count($cells) !== $width) {
                    throw new InvalidArgumentException('Periksa jumlah kolom pada tabel formulir KS.');
                }
                $cells = array_map(static fn($cell)=>self::text($cell, 500), $cells);
                if ($type === 'checklist' && ($cells[0] !== '' && !in_array($cells[0], ['S','TS','NA'], true))) {
                    throw new InvalidArgumentException('Status daftar simak harus S, TS, atau NA.');
                }
                if ($type === 'checklist' && $cells[0] === 'NA' && $cells[1] === '') {
                    throw new InvalidArgumentException('Sertakan alasan untuk status NA pada daftar simak.');
                }
                if ($fixed || implode('', $cells) !== '') $cleanTables[$key][] = $cells;
            }
        }
        $data = self::data($row);
        $data[$schema['storage']] = ['values'=>$clean, 'tables'=>$cleanTables];
        return $data;
    }

    private static function text(mixed $value, int $max): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new InvalidArgumentException('Periksa isi dan panjang teks formulir KS.');
        }
        return trim($value);
    }

    public static function assertAddendum(array $row, array $schedule, string $kind): void
    {
        $forms = self::data($row);
        if ($kind !== self::variant($row)) throw new DomainException('Simpan dasar denda sesuai SSKK pada KS-08 untuk memilih naskah adendum.');
        $change = $row['perubahan'];
        if (($change['data_dokumen']['aturan'] ?? '') !== 'lkpp_2026' || $schedule['hari'] < 1 || $schedule['hari'] > 50
            || $row['tanggal'] > $schedule['batas_awal']) {
            throw new DomainException('SOP ini mensyaratkan ketentuan LKPP 3/2026, jangka waktu 1–50 hari kalender, dan penandatanganan sebelum masa pelaksanaan berakhir.');
        }
        $required = [
            'ks02'=>['nomor','tanggal'],
            'ks03'=>['nomor','tanggal','usulan'],
            'ks05'=>['nomor','tanggal','keputusan','durasi','alasan'],
            'ks06'=>['kesimpulan'],
            'ks08'=>['klausul','nilai','dasar'],
            'ks09'=>['nomor','tanggal','sepakat'],
            'ks11'=>['tempat','dasar_ppk','dasar_penyedia','kegiatan','sumber_dana','jaminan'],
        ];
        $main = $forms['ks11']['values'] ?? [];
        if (!empty($change['persetujuan'])) $required['ks07'] = ['nomor','tanggal','hasil','syarat'];
        if (($main['jaminan'] ?? '') === 'wajib') {
            array_push($required['ks11'], 'jaminan_nomor','jaminan_penerbit','jaminan_nilai','jaminan_akhir','jaminan_bukti');
        }
        if (!empty($schedule['lintas_tahun'])) $required['ks11'][] = 'telaah';
        foreach ($required as $form=>$keys) {
            foreach ($keys as $key) {
                if (($forms[$form]['values'][$key] ?? '') === '') {
                    $label = self::catalog()[$form === 'ks11' ? $kind : $form]['fields'][$key][0];
                    throw new DomainException('Lengkapi '.$label.' pada '.strtoupper(substr($form,0,2).'-'.substr($form,2)).'.');
                }
            }
        }
        foreach (['ks02','ks03','ks05','ks07','ks09'] as $form) {
            if (isset($required[$form]) && $forms[$form]['values']['tanggal'] > $row['tanggal']) {
                throw new DomainException('Tanggal dokumen pendukung tidak boleh sesudah tanggal adendum.');
            }
        }
        if (!empty($required['ks07']) && $forms['ks07']['values']['hasil'] !== 'dukung') {
            throw new DomainException('Telaah PA/KPA yang dipersyaratkan pada KS-07 harus mendukung pemberian kesempatan.');
        }
        if (!empty($change['jaminan']) && $main['jaminan'] !== 'wajib') {
            throw new DomainException('Sesuaikan ketentuan jaminan pada naskah adendum dengan Ringkasan.');
        }
        $decision = $forms['ks05']['values'];
        if ($decision['keputusan'] !== 'layak' || (int)$decision['durasi'] !== $schedule['hari']) {
            throw new DomainException('Kesimpulan layak dan durasi pada KS-05 harus sesuai dengan jadwal adendum.');
        }
        if ($main['jaminan'] === 'wajib' && $main['jaminan_akhir'] < $change['tanggal_selesai']) {
            throw new DomainException('Masa berlaku jaminan pada adendum harus mencakup akhir kesempatan.');
        }
        if (empty($forms['ks02']['tables']['opname']) || empty($forms['ks04']['tables']['percepatan'])) {
            throw new DomainException('Lengkapi tabel sisa pekerjaan pada KS-02 dan rencana percepatan pada KS-04.');
        }
        if ($kind === 'ks11a' && empty($forms['ks08']['tables']['bagian'])) {
            throw new DomainException('Lengkapi rincian bagian kontrak sebelum PPN pada KS-08.');
        }
    }

    public static function date(string $date): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)) return $date;
        $months = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        return (int)$parts[3].' '.($months[(int)$parts[2]] ?? '').' '.$parts[1];
    }

    private static function day(string $date): string
    {
        if ($date === '') return '';
        $days = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
        return $days[(int)(new DateTimeImmutable($date))->format('w')];
    }

    public static function model(string $kind, array $row, array $official, array $vendor, array $user, array $schedule): array
    {
        $schema = self::catalog()[$kind];
        [$fields,$roles,$definition] = self::definition($kind);
        $data = self::data($row);
        $input = $data[$schema['storage']]['values'] ?? [];
        $tables = $data[$schema['storage']]['tables'] ?? [];
        $profile = $row['profil'];
        $changes = $row['perubahan']['data_dokumen'] ?? [];
        $applicant = $data['ks03']['values'] ?? [];
        $basis = $data['ks08']['values'] ?? [];
        $main = $data['ks11']['values'] ?? [];
        $basisLabel = self::BASIS[$basis['dasar'] ?? ''] ?? '';
        $period = $row['perubahan']['tanggal_selesai'] ?? '';
        $guarantee = ($main['jaminan'] ?? '') === 'tidak_wajib' ? 'Tidak dipersyaratkan dalam kontrak' :
            implode(' · ', array_filter([$main['jaminan_nomor'] ?? '', self::date($main['jaminan_akhir'] ?? '')]));
        $v = array_replace($input, [
            'pejabat'=>($official['nama_ppk_resmi'] ?? '') ?: ($profile['ppk'] ?? ''),
            'nip'=>(string)($official['nip_ppk_resmi'] ?? $official['nip_ppk'] ?? ''),
            'perusahaan'=>($vendor['nama_perusahaan'] ?? '') ?: $profile['pihak_kedua'],
            'wakil'=>$vendor['direktur'] ?? '', 'jabatan_wakil'=>$vendor['jabatan'] ?? '', 'alamat_wakil'=>$vendor['alamat'] ?? '',
            'pemda'=>($user['nama_pemda'] ?? '') ?: 'Pemerintah Kabupaten Pasangkayu',
            'opd'=>($user['nama_opd'] ?? '') ?: 'Dinas Pekerjaan Umum dan Penataan Ruang Kabupaten Pasangkayu',
            'batas_awal'=>self::date($schedule['batas_awal'] ?? ''), 'mulai'=>self::date($schedule['mulai'] ?? ''),
            'akhir'=>self::date($period), 'hari'=>($schedule['hari'] ?? 0) > 0 ? (string)$schedule['hari'] : '',
            'hari_usulan'=>$applicant['usulan'] ?? '',
            'periode'=>!empty($schedule['mulai']) && $period ? self::date($schedule['mulai']).' s.d. '.self::date($period) : '',
            'progres'=>isset($changes['progres']) && $changes['progres'] !== '' ? $changes['progres'].'%' : '',
            'sisa'=>$changes['sisa'] ?? '',
            'hari_dokumen'=>self::day($input['tanggal'] ?? ''),
            'justek_nomor'=>$data['ks05']['values']['nomor'] ?? '',
            'justek_tanggal'=>self::date($data['ks05']['values']['tanggal'] ?? ''),
            'opname_nomor'=>$data['ks02']['values']['nomor'] ?? '', 'opname_tanggal'=>self::date($data['ks02']['values']['tanggal'] ?? ''),
            'kesanggupan_nomor'=>$applicant['nomor'] ?? '', 'kesanggupan_tanggal'=>self::date($applicant['tanggal'] ?? ''),
            'pembahasan_nomor'=>$data['ks09']['values']['nomor'] ?? '', 'pembahasan_tanggal'=>self::date($data['ks09']['values']['tanggal'] ?? ''),
            'klausul_sskk'=>$basis['klausul'] ?? '', 'nilai_sskk'=>$basis['nilai'] ?? '', 'dasar_sskk'=>$basisLabel,
            'tarif'=>'1‰ dari nilai dasar sebelum PPN', 'jaminan_kontrak'=>$guarantee,
        ]);
        foreach (self::OPTIONS as $key=>$options) {
            [$form,$name] = explode('.', $key);
            if ($form === $schema['storage']) $v[$name.'_label'] = $options[$v[$name] ?? ''] ?? '';
        }
        foreach (['tanggal','evaluasi','batas','jaminan_akhir'] as $key) $v[$key] = self::date($v[$key] ?? '');
        $signatures = [];
        foreach ($roles as $key=>$role) {
            $signatures[] = [$role, match ($key) {'ppk'=>$v['pejabat'], 'penyedia'=>$v['wakil'], 'pptk'=>($input['nama_pptk'] ?? '') ?: ($official['nama_pptk'] ?? ''), default=>$input['nama_'.$key] ?? ''},
                match (true) {
                    $key === 'ppk' && $v['nip'] !== '' => 'NIP '.$v['nip'],
                    $key === 'pptk' && empty($input['nama_pptk']) && !empty($official['nip_pptk']) => 'NIP '.$official['nip_pptk'],
                    default=>'',
                }];
        }
        $isLetter = $definition && $definition[0][0] === 'letter';
        $isAddendum = self::isAddendum($kind);
        $blocks = [];
        if ($isLetter) {
            $blocks[] = ['right', $v['tanggal'] ?: '........................'];
            $blocks[] = ['fields', ['Nomor'=>$v['nomor'] ?? '', 'Lampiran'=>$v['lampiran'] ?? '', 'Hal'=>$schema['title']]];
        } else {
            if ($isAddendum) {
                $blocks[] = ['title', mb_strtoupper('Adendum '.$profile['label'])."
PEMBERIAN KESEMPATAN PERTAMA"];
                $blocks[] = ['center', $kind === 'ks11a' ? 'Denda berdasarkan bagian kontrak' : 'Denda berdasarkan keseluruhan kontrak'];
            } else {
                $blocks[] = ['title', mb_strtoupper($schema['title'])];
            }
            if ($isAddendum || isset($fields['nomor'])) {
                $blocks[] = ['center', 'Nomor '.(($isAddendum ? $row['nomor'] : ($v['nomor'] ?? '')) ?: '........................')];
            }
        }
        $metadata = ['Paket'=>(string)($profile['paket'] ?? ''), 'Tahun anggaran'=>(string)$official['tahun'],
            'Kegiatan/Subkegiatan'=>($main['kegiatan'] ?? '') ?: ($official['kd_sub_keg'] ?? ''),
            $profile['label'].' induk'=>trim($profile['nomor'].' / '.self::date((string)($profile['tanggal'] ?? '')), ' /')];
        if ($isAddendum) $metadata['Sumber dana'] = $main['sumber_dana'] ?? '';
        elseif (!$isLetter && !in_array($kind, ['ks02','ks09','ks16'], true) && isset($fields['tanggal'])) $metadata[$fields['tanggal']] = $v['tanggal'];
        if (isset($fields['lokasi'])) $metadata[$fields['lokasi']] = $v['lokasi'] ?? '';
        $blocks[] = ['fields', $metadata];
        if ($isAddendum) {
            $v['hari_dokumen'] = self::day($row['tanggal']);
            $v['tanggal'] = self::date($row['tanggal']);
            return [...$blocks, ...self::addendum($kind, $v, $data, $signatures, $schedule)];
        }
        foreach ($definition as $item) {
            [$type,$key,$headers,$fixed] = array_pad($item,4,null);
            switch ($type) {
                case 'letter':
                    $blocks[] = ['left', 'Yth. '.($v[$key] ?: ($key === 'pejabat' ? 'Pejabat Penandatangan Kontrak' : 'Penyedia'))];
                    $blocks[] = ['left', 'di tempat'];
                    $blocks[] = ['p', 'Dengan hormat,'];
                    break;
                case 'minutes':
                    $blocks[] = ['p', self::fill('Pada hari {hari_dokumen}, tanggal {tanggal}, bertempat di {tempat}, para pihak yang bertanda tangan di bawah ini:', $v)];
                    $blocks[] = ['list', ['decimal', [
                        self::fill('{pejabat}, Pejabat Penandatangan Kontrak, berdasarkan {dasar_ppk}.', $v),
                        self::fill('{wakil}, {jabatan_wakil} pada {perusahaan}, berdasarkan {dasar_penyedia}.', $v),
                    ]]];
                    break;
                case 'minutes_end':
                    $blocks[] = ['p', 'Berita acara ini dibuat sesuai keadaan yang sebenarnya. Lampiran dan bukti yang disebutkan merupakan bagian yang tidak terpisahkan dari berita acara ini.'];
                    break;
                case 'fields':
                case 'results':
                    $values = array_map(static fn($name)=>$v[$name] ?? '', $key);
                    $blocks[] = $type === 'fields' ? ['fields', $values] : ['table', [['Uraian','Keterangan'],
                        array_map(null, array_keys($values), array_values($values))]];
                    break;
                case 'table':
                case 'matrix':
                case 'checklist':
                    if ($type === 'checklist') {
                        $blocks[] = ['p', 'Status pemeriksaan diisi dengan S (sesuai), TS (tidak sesuai), atau NA (tidak berlaku, dengan alasan). Cantumkan bukti dan batas waktu tindak lanjut.'];
                    }
                    $blocks[] = ['table', [$headers, self::rows($headers, $tables[$key] ?? [], $fixed ?? [], $type)]];
                    break;
                case 'partial':
                    if ($basisLabel !== '') $blocks[] = self::fineTable($basis, $data, $v);
                    break;
                case 'list':
                    $blocks[] = ['list', [$key,$headers]];
                    break;
                case 'p':
                    $blocks[] = ['p', self::fill($key, $v)];
                    break;
                default:
                    $blocks[] = [$type,$key];
            }
        }
        $blocks[] = ['signatures', $signatures];
        if ($isLetter && !empty($v['tembusan'])) {
            $blocks[] = ['h', 'Tembusan'];
            $blocks[] = ['list', ['decimal', preg_split('/\R+/', $v['tembusan'], -1, PREG_SPLIT_NO_EMPTY)]];
        }
        return $blocks;
    }

    private static function rows(array $headers, array $saved, array $fixed = [], string $type = 'table'): array
    {
        if (!$fixed) return $saved ?: [array_fill(0, count($headers), '')];
        $rows = [];
        foreach ($fixed as $i=>$label) {
            $prefix = $type === 'checklist' ? [(string)($i + 1),$label] : [$label];
            $rows[] = [...$prefix, ...($saved[$i] ?? array_fill(0, count($headers) - count($prefix), ''))];
        }
        return $rows;
    }

    private static function fill(string $text, array $values): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', static fn($m)=>($values[$m[1]] ?? '') ?: '........................', $text);
    }

    private static function fineTable(array $basis, array $data, array $values, bool $annex = false): array
    {
        if (($basis['dasar'] ?? '') === 'partial') {
            $header = ['Bagian sah/rujukan SSKK', 'Nilai sebelum PPN', 'Batas kontrak', 'Kriteria fungsi', 'Bukti/tanggal serah terima'];
            $rows = self::rows($header, $data['ks08']['tables']['bagian'] ?? []);
            if ($annex) {
                $header = ['Bagian sah/rujukan SSKK','Nilai sebelum PPN','Batas kontrak','Tanggal selesai sah','Hari denda','Denda (Rp)'];
                $rows = array_map(static fn($row)=>[...array_slice($row,0,3),'','',''], $rows);
            }
        } else {
            $header = ['Nilai kontrak sebelum PPN', 'Batas masa pelaksanaan', 'Tanggal selesai sah', 'Hari denda', 'Denda (Rp)'];
            $rows = [[$values['nilai_sskk'], $values['batas_awal'], '', '', '']];
        }
        return ['table', [$header,$rows]];
    }

    private static function addendum(string $kind, array $v, array $data, array $signatures, array $schedule): array
    {
        $fill = static fn(string $text)=>self::fill($text, $v);
        $blocks = [
            ['p', $fill('Pada hari {hari_dokumen}, tanggal {tanggal}, di {tempat}, yang bertanda tangan di bawah ini:')],
            ['list', ['decimal', [
                $fill('{pejabat}, NIP {nip}, Pejabat Penandatangan Kontrak pada {opd}, berdasarkan keputusan atau penetapan {dasar_ppk}, bertindak untuk dan atas nama {pemda}, selanjutnya disebut PIHAK PERTAMA.'),
                $fill('{wakil}, {jabatan_wakil} pada {perusahaan}, beralamat di {alamat_wakil}, berdasarkan akta atau surat kuasa yang sah {dasar_penyedia}, bertindak untuk dan atas nama Penyedia, selanjutnya disebut PIHAK KEDUA.'),
            ]]],
            ['h', 'Para pihak menerangkan'],
            ['list', ['alpha', [
                $fill('Kontrak induk beserta adendum sebelumnya mengatur masa pelaksanaan sampai dengan tanggal {batas_awal}. Berdasarkan pemeriksaan bersama Nomor {opname_nomor} tanggal {opname_tanggal}, realisasi fisik terverifikasi sebesar {progres}. Rincian sisa pekerjaan tercantum pada Lampiran I.'),
                $fill('Berdasarkan Justifikasi Teknis Nomor {justek_nomor} tanggal {justek_tanggal} dan Berita acara pembahasan Nomor {pembahasan_nomor} tanggal {pembahasan_tanggal}, PIHAK PERTAMA menilai PIHAK KEDUA mampu menyelesaikan sisa pekerjaan. PIHAK KEDUA menyatakan kesanggupan dalam Surat Nomor {kesanggupan_nomor} tanggal {kesanggupan_tanggal}.'),
                'Berdasarkan Pasal 56 dan Pasal 79 ayat (4) dan (5) Peraturan Presiden tentang Pengadaan Barang/Jasa Pemerintah sebagaimana terakhir diubah dengan Peraturan Presiden Nomor 46 Tahun 2025, Peraturan LKPP Nomor 3 Tahun 2026 Lampiran II angka 6.20 dan 6.21, serta ketentuan kontrak dan APBD, para pihak menyepakati ketentuan berikut.',
            ]]],
        ];
        $articles = json_decode(file_get_contents(dirname(__DIR__,2).'/resources/procurement/first-opportunity-articles.json'), true, 512, JSON_THROW_ON_ERROR);
        $whole = $articles['whole'];
        unset($articles['whole']);
        foreach ($articles as $number=>[$title,$paragraphs]) {
            $blocks[] = ['article', "Pasal $number\n".$title];
            if ($number === 3) {
                $blocks[] = ['list', ['article', array_map($fill, $kind === 'ks11a' ? $paragraphs : $whole)]];
            } elseif ($number === 5 && ($v['jaminan'] ?? '') === 'tidak_wajib') {
                $blocks[] = ['p', 'Kontrak ini tidak mempersyaratkan jaminan pelaksanaan. Dasar pemeriksaan dicatat pada Lampiran IV.'];
            } else {
                $blocks[] = ['p', $fill($paragraphs[0])];
            }
        }
        $blocks[] = ['signatures', $signatures];
        $blocks[] = ['page', null];
        $blocks[] = ['h', 'Lampiran I — Rincian Sisa Pekerjaan'];
        $opname = ['Item/lokasi','Volume kontrak','Volume selesai','Volume sisa','Satuan','Nilai sisa'];
        $blocks[] = ['table', [$opname,self::rows($opname,$data['ks02']['tables']['opname'] ?? [])]];
        $blocks[] = ['h', 'Lampiran II — Jadwal Percepatan'];
        $recovery = ['Item pekerjaan','Volume sisa','Produktivitas per hari','Hari efektif','Mulai/selesai','Target/peralatan'];
        $blocks[] = ['table', [$recovery,self::rows($recovery,$data['ks04']['tables']['percepatan'] ?? [])]];
        $blocks[] = ['h', 'Lampiran III — Rekapitulasi Dasar Denda'];
        $blocks[] = self::fineTable(['dasar'=>$kind === 'ks11a' ? 'partial' : 'whole'], $data, $v, true);
        $blocks[] = ['p', 'Perhitungan denda aktual dituangkan dalam Berita Acara Perhitungan Denda Keterlambatan (KS-15) setelah tanggal penyelesaian yang sah terverifikasi.'];
        if ($kind === 'ks11a') {
            $blocks[] = ['p', 'Kriteria fungsi serta bukti serah terima tiap bagian pekerjaan tercatat dalam Daftar Simak dan Rekap Dasar Denda (KS-08).'];
        }
        $blocks[] = ['h', 'Lampiran IV — Jaminan Pelaksanaan'];
        $blocks[] = ['fields', ($v['jaminan'] ?? '') === 'tidak_wajib' ? ['Ketentuan'=>$v['jaminan_kontrak']] + (!empty($v['jaminan_bukti']) ? ['Bukti'=>$v['jaminan_bukti']] : []) :
            ['Nomor'=>$v['jaminan_nomor'] ?? '', 'Penerbit'=>$v['jaminan_penerbit'] ?? '',
                'Nilai (Rp)'=>$v['jaminan_nilai'] ?? '', 'Berlaku sampai'=>$v['jaminan_akhir'], 'Bukti'=>$v['jaminan_bukti'] ?? '']];
        $blocks[] = ['h', 'Lampiran V — Telaah Ketersediaan Anggaran'];
        $blocks[] = ['fields', ['Status'=>!empty($schedule['lintas_tahun']) ? 'Melampaui tahun anggaran' : 'Dalam tahun anggaran yang sama',
            'Telaah dan tindak lanjut'=>($v['telaah'] ?? '') ?: ($data['ks06']['values']['kesimpulan'] ?? '')]];
        $blocks[] = ['h', 'Lampiran VI — Dokumen Pendukung'];
        $blocks[] = ['list', ['decimal', [
            $fill('Surat permohonan dan pernyataan kesanggupan Nomor {kesanggupan_nomor} tanggal {kesanggupan_tanggal}.'),
            $fill('Justifikasi teknis dan keputusan kelayakan Nomor {justek_nomor} tanggal {justek_tanggal}.'),
            $fill('Berita acara pembahasan Nomor {pembahasan_nomor} tanggal {pembahasan_tanggal}.'),
        ]]];
        if (!empty($v['kesanggupan_ref'])) $blocks[] = ['p', $v['kesanggupan_ref']];
        return $blocks;
    }
}
