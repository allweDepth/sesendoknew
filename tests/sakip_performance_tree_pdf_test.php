<?php
require_once __DIR__.'/../app/Core/DB.php';
require_once __DIR__.'/../app/Services/DynamicTableService.php';
require_once __DIR__.'/../app/Services/SakipReportService.php';

$db=DB::getInstance();$scope=['76.TEST','OPD.TEST',2099];
$user=['kd_wilayah'=>$scope[0],'kd_opd'=>$scope[1],'tahun'=>$scope[2],'type_user'=>'admin_opd'];
$db->begin();
try{
  $employee=static function(string $name,string $nip)use($db,$scope):int{
    return(int)$db->insert('db_asn_pemda_neo',['kd_wilayah'=>$scope[0],'kd_opd'=>$scope[1],'nama'=>$name,'nip'=>$nip,'t4_lahir'=>'TEST','tgl_lahir'=>'2000-01-01','golongan'=>'4','ruang'=>'a','aktif'=>1,'disable'=>0,'username_insert'=>'SAKIP_TREE_TEST','is_deleted'=>0]);
  };
  $staleId=$employee('STALE_HEAD_TEST','209900000000000001');
  $currentId=$employee('CURRENT_HEAD_TEST','209900000000000002');
  $structureId=(int)$db->insert('struktur_jabatan_opd_neo',['kd_wilayah'=>$scope[0],'kd_opd'=>$scope[1],'tahun'=>$scope[2],'pegawai_id'=>$currentId,'nama_jabatan'=>'Kepala OPD','berlaku_mulai'=>'2099-01-01','status_jabatan'=>'AKTIF','urutan'=>1,'is_deleted'=>0,'username_insert'=>'SAKIP_TREE_TEST']);
  $ikuId=(int)$db->insert('iku_opd_neo',['kd_wilayah'=>$scope[0],'kd_opd'=>$scope[1],'kode_iku'=>'IKU.TREE.TEST','nama_indikator'=>'Indikator Pohon Kinerja Uji','satuan'=>'persen','target_akhir'=>100,'status'=>'draft','username_insert'=>'SAKIP_TREE_TEST']);
  $rootId=(int)$db->insert('pohon_kinerja_neo',['kd_wilayah'=>$scope[0],'kd_opd'=>$scope[1],'tahun'=>$scope[2],'kode_kinerja'=>'KIN.TREE.TEST','uraian_kinerja'=>'Sasaran strategis pengujian','jenjang'=>'strategis','jenis_kinerja'=>'outcome','iku_id'=>$ikuId,'indikator'=>'Indikator strategis uji','target'=>100,'satuan'=>'persen','penanggung_jawab_pegawai_id'=>$staleId,'status'=>'draft','username_insert'=>'SAKIP_TREE_TEST']);
  $childId=0;
  for($index=1;$index<=6;$index++){
    $child=(int)$db->insert('pohon_kinerja_neo',['kd_wilayah'=>$scope[0],'kd_opd'=>$scope[1],'tahun'=>$scope[2],'parent_id'=>$rootId,'kode_kinerja'=>'KIN.TREE.CHILD.'.$index,'uraian_kinerja'=>'Hasil antara cabang '.$index,'jenjang'=>'taktis','jenis_kinerja'=>'intermediate_outcome','iku_id'=>$ikuId,'indikator'=>'Indikator cabang '.$index,'target'=>$index,'satuan'=>'unit','penanggung_jawab_struktur_id'=>$structureId,'status'=>'draft','username_insert'=>'SAKIP_TREE_TEST']);
    if($index===1)$childId=$child;
  }

  $profiles=require __DIR__.'/../app/Config/table_profiles.php';
  $select=implode(',',$profiles['pohon_kinerja']['modes']['default']['select']);
  $rows=$db->query("SELECT $select FROM pohon_kinerja_neo WHERE id IN (?,?)",[$rootId,$childId])->fetchAll();
  $byId=[];foreach($rows as $row)$byId[(int)$row['id']]=$row;
  if(($byId[$rootId]['parent_id']??'')!=='IKU.TREE.TEST - Indikator Pohon Kinerja Uji')throw new RuntimeException('Kolom induk root tidak menampilkan IKU terkait: '.var_export($byId[$rootId]['parent_id']??null,true));
  if(($byId[$childId]['parent_id']??'')!=='KIN.TREE.TEST - Sasaran strategis pengujian')throw new RuntimeException('Kolom induk anak tidak menampilkan kinerja induk.');
  $_SESSION['user']=$user+['username'=>'SAKIP_TREE_TEST'];
  $dynamic=new DynamicTableService();
  $dropdownMethod=new ReflectionMethod($dynamic,'loadDropdownGeneric');
  $oldPost=$_POST??[];
  $_POST=['value'=>(string)$rootId,'limit'=>20];
  try{$dropdown=json_decode($dropdownMethod->invoke($dynamic,'pohon_kinerja_dropdown'),true);}finally{$_POST=$oldPost;}
  $parentOption=null;
  foreach(($dropdown['data']??[]) as $option)if((string)($option['value']??'')===(string)$rootId){$parentOption=$option;break;}
  if(($parentOption['text']??'')!=='KIN.TREE.TEST — Sasaran strategis pengujian')throw new RuntimeException('Dropdown induk tidak memuat opsi terpilih dengan label yang benar.');
  $uiConfig=file_get_contents(__DIR__.'/../public/assets/js/config/ui-config.js');
  $treeForm=substr($uiConfig,strpos($uiConfig,'UIConfig.pohon_kinerja={form:{elements:['));
  $treeForm=substr($treeForm,0,strpos($treeForm,'}};'));
  if(str_contains($treeForm,'sakipInput("Tahun","tahun"'))throw new RuntimeException('Form Pohon Kinerja masih menampilkan tahun manual.');
  if(!str_contains($treeForm,'"Kinerja akar (tanpa induk)"'))throw new RuntimeException('Placeholder induk untuk kinerja akar belum tersedia.');

  $pdf=(new SakipReportService($user))->performanceTreePdf();
  if(!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Laporan tidak menghasilkan PDF.');
  $text='';
  if(preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s',$pdf,$streams))foreach($streams[1] as $stream){$decoded=@gzuncompress($stream);if($decoded!==false)$text.=$decoded;}
  foreach(['CURRENT_HEAD_TEST','STALE_HEAD_TEST','KIN.TREE.CHILD.6','Halaman 2 dari 2'] as $expected){
    $found=str_contains($text,$expected);
    if($expected==='STALE_HEAD_TEST'?$found:!$found)throw new RuntimeException("PDF tidak memenuhi pemeriksaan isi: $expected");
  }
  $seed=file_get_contents(__DIR__.'/../scripts/seed_pupr_documents_2025_2026.php');
  if(str_contains($seed,"'penanggung_jawab_pegawai_id'=>1"))throw new RuntimeException('Seed pohon kinerja masih memakai pegawai tetap.');
  $db->rollback();
  echo "SAKIP PERFORMANCE TREE PDF TEST PASSED\n";
}catch(Throwable $error){$db->rollback();throw$error;}
