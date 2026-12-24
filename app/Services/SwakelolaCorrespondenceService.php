<?php

/** Editable layouts for the process correspondence in the Type III document set. */
final class SwakelolaCorrespondenceService
{
    private static function paragraph(string $text,string $align='justify',bool $bold=false,int $size=11):array
    {
        return ['type'=>'paragraph','text'=>$text,'align'=>$align,'style'=>$bold?['bold']:[],
            'word_format'=>['font'=>'Arial','size'=>$size,'line_height'=>1.15,'after'=>5]];
    }

    private static function cells(array $values):array
    {
        return array_map(static fn(string $text):array=>['colspan'=>1,'blocks'=>[self::paragraph($text)]],$values);
    }

    private static function fields(array $values):array
    {
        $rows=[];
        foreach($values as $label=>$value)$rows[]=self::cells([$label,':',(string)$value]);
        return ['type'=>'table','borderless'=>true,'column_widths'=>[23,3,74],'rows'=>$rows];
    }

    private static function signature(array $left,array $right):array
    {
        $cell=static fn(array $lines):array=>['colspan'=>1,'blocks'=>array_map(
            static fn(string $text):array=>self::paragraph($text,'center'),$lines)];
        return ['type'=>'table','layout'=>'spk_signature','signature_group'=>true,'borderless'=>true,
            'column_widths'=>[50,50],'rows'=>[[$cell($left),$cell($right)]]];
    }

    public static function blocks(string $code,array $contract,array $process):?array
    {
        $letterCodes=['SW_III_02_02','SW_III_02_03','SW_III_02_08','SW_III_05_03','SW_III_05_06'];
        $minutesTitles=[
            'SW_III_02_11'=>'BERITA ACARA HASIL REVIU',
            'SW_III_02_12'=>'BERITA ACARA HASIL NEGOSIASI TEKNIS DAN HARGA',
            'SW_III_02_13'=>'BERITA ACARA PERSIAPAN PENANDATANGANAN KONTRAK',
        ];
        if(!in_array($code,$letterCodes,true)&&!isset($minutesTitles[$code]))return null;

        $package=(string)($contract['uraian_kontrak']??'');
        $opd=(string)($contract['nama_opd']??'');
        $company=(string)($contract['nama_penyedia_resmi']??$contract['nama_penyedia']??'');
        $address=(string)($contract['alamat_penyedia']??'');
        $leader=(string)($contract['direktur']??'');
        $contractNumber=(string)($contract['nomor_kontrak']??'');
        $number=trim((string)($process['nomor']??''));
        $ppk=['Pejabat Pembuat Komitmen',(string)($contract['nama_ppk_resmi']??'')];
        if(!empty($contract['nip_ppk_resmi']))$ppk[]='NIP '.$contract['nip_ppk_resmi'];
        if(!empty($contract['pangkat_ppk']))$ppk[]=$contract['pangkat_ppk'];
        $pelaksana=['Pimpinan Pelaksana Swakelola',$leader];
        $gov=self::paragraph('');
        $gov['official_letterhead']=true;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',(string)($process['tanggal']??''));
        $months=['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        $when=$date?$date->format('j').' '.$months[(int)$date->format('n')-1].' '.$date->format('Y'):'';
        if(isset($minutesTitles[$code])){
            $topic=match($code){
                'SW_III_02_11'=>'Reviu mencakup kesesuaian proposal, keluaran, tenaga ahli, peralatan, volume, kewajaran biaya, pajak, dan jadwal terhadap KAK dan RAB.',
                'SW_III_02_12'=>'Negosiasi membahas ruang lingkup, metode, personel, dan kewajaran biaya. Hasil teknis dan harga dicatat berdasarkan kesepakatan para pihak.',
                default=>'Pemeriksaan mencakup kewenangan penandatangan, legalitas lembaga, penetapan tim, KAK, RAB, sumber dana, jadwal, ketentuan pembayaran, dan rekening. Penandatanganan dilakukan setelah dokumen pendukung lengkap.',
            };
            return [
                $gov,self::paragraph($minutesTitles[$code],'center',true,13),
                self::paragraph('Berita acara ini memuat pokok pembahasan untuk pekerjaan '.$package.'.','justify'),
                self::fields(['Paket Pengadaan'=>$package,'Instansi'=>$opd,'Tahun Anggaran'=>$contract['tahun']??'','Nomor Kontrak'=>$contractNumber]),
                self::paragraph($topic,'justify'),
                self::paragraph('Ketentuan pembayaran dan keluaran mengikuti SSKK dan KAK. Berita acara ditandatangani setelah kegiatan yang bersangkutan dilaksanakan.','justify'),
                self::signature($code==='SW_III_02_11'?['Tim Persiapan','']:$pelaksana,$ppk),
            ];
        }

        $toPpk="Pejabat Pembuat Komitmen\n".$opd;
        $toPa="Pengguna Anggaran/Kuasa Pengguna Anggaran\n".$opd;
        [$subject,$to,$paragraphs]=match($code){
            'SW_III_02_02'=>['Permintaan Kesediaan sebagai Calon Pelaksana Swakelola','Ketua '.$company,[
                'Sehubungan dengan persiapan pekerjaan '.$package.', kami meminta kesediaan Saudara untuk dipertimbangkan sebagai calon pelaksana.',
                'Ruang lingkup pekerjaan mengikuti Kerangka Acuan Kerja.',
                'Mohon menyampaikan surat pernyataan minat apabila Saudara bersedia.',
                'Lampirkan portofolio serta dokumen persyaratan kelembagaan dan personel untuk diperiksa oleh Tim Persiapan.',
                'Atas perhatian dan kerja sama Saudara, kami ucapkan terima kasih.',
            ]],
            'SW_III_02_03'=>['Pernyataan Minat sebagai Calon Pelaksana Swakelola',$toPpk,[
                'Kami menyampaikan minat untuk mengikuti tahap persiapan Swakelola pekerjaan '.$package.'.',
                'Kami bersedia menyerahkan portofolio, dokumen persyaratan, dan klarifikasi yang diperlukan untuk pemeriksaan.',
                'Atas perhatian Bapak/Ibu, kami ucapkan terima kasih.',
            ]],
            'SW_III_02_08'=>['Laporan Usulan Calon Pelaksana Swakelola',$toPa,[
                'Kami menyampaikan data calon pelaksana untuk pekerjaan '.$package.'.',
                'Hasil evaluasi didasarkan pada dokumen kelembagaan dan bukti teknis personel yang dapat diperiksa.',
                'Kami mohon arahan atas tindak lanjut pemeriksaan. Penetapan pelaksana mengikuti hasil evaluasi persyaratan.',
            ]],
            'SW_III_05_03'=>['Permohonan Penyerahan Hasil Pekerjaan',$toPpk,[
                'Permohonan penyerahan hasil pekerjaan '.$package.' merujuk pada Kontrak Nomor '.$contractNumber.'.',
                'Dokumen untuk pemeriksaan mencakup seluruh keluaran sebagaimana ditetapkan dalam KAK dan kontrak.',
                'Kami mohon penjadwalan pemeriksaan untuk penyerahan hasil pekerjaan.',
            ]],
            default=>['Laporan Penyerahan Barang/Jasa',$toPa,[
                'Laporan penyerahan hasil pekerjaan '.$package.' merujuk pada Kontrak Nomor '.$contractNumber.'.',
                'Laporan disampaikan setelah pemeriksaan dan berita acara serah terima selesai.',
                'Demikian laporan disampaikan untuk pencatatan dan tindak lanjut.',
            ]],
        };
        $incoming=in_array($code,['SW_III_02_03','SW_III_05_03'],true);
        $head=$gov;
        if($incoming){
            $head=self::paragraph($company."\n".$address,'center',true,12);
            if(mb_strtolower(trim($company))==='lembaga cendekia cipta buana')$head['organization_logo']='cendekia-cipta-buana.png';
        }
        $place=trim((string)($contract['tempat_surat']??''));
        if($place===''&&($contract['kd_wilayah']??'')==='76.01')$place='Pasangkayu';
        $dateBlock=self::paragraph($when!==''
            ?($place!==''?$place.', ':'').$when.' (rencana)'
            :'Tanggal penerbitan mengikuti register','right');
        $dateBlock['letter_date']=true;
        $dateBlock['letter_place']=$place;
        $fields=['Nomor'=>$number?:'—'];
        if(in_array($code,['SW_III_02_02','SW_III_02_03'],true))$fields['Lampiran']='1 (satu) berkas';
        $fields['Hal']=$subject;
        $blocks=[$head,$dateBlock,self::fields($fields),self::paragraph("Yth. ".$to."\ndi tempat")];
        foreach($paragraphs as $i=>$text){
            $body=self::paragraph($text,'justify');
            $body['letter_body']=true;
            $body['word_format']['first']=18;
            $blocks[]=$body;
            if($code==='SW_III_02_08'&&$i===0)$blocks[]=self::fields(['Nama Organisasi'=>$company,'Alamat'=>$address,'Pimpinan'=>$leader]);
        }
        $blocks[]=self::signature([],$incoming?['Ketua '.$company,$leader]:$ppk);
        return $blocks;
    }
}
