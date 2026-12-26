<?php
require_once __DIR__.'/../Core/Auth.php';
require_once __DIR__.'/../Core/DB.php';
require_once __DIR__.'/../Services/BudgetScheduleService.php';
require_once __DIR__.'/../Services/OpdMenuAccess.php';
require_once __DIR__.'/../Services/JsonResponse.php';
require_once __DIR__ . '/../Services/WallchatDeviceService.php';

class DashboardController extends Controller {
 public function index(){
  if(!Auth::check()){header('Location: '.app_url('/'));exit;}$u=Auth::scopedUser();$db=DB::getInstance();$year=(int)($u['tahun']??date('Y'));$module=preg_replace('/[^a-z_]/','',(string)($_GET['mod']??'utama'))?:'utama';
  $labels=['utama'=>'Dashboard Utama','referensi'=>'Referensi','standar_harga'=>'Standar Harga','usulan'=>'Usulan','perencanaan'=>'Perencanaan','penganggaran'=>'Penganggaran','kontrak'=>'Kontrak','realisasi'=>'Realisasi','laporan_keuangan'=>'Laporan Keuangan','sakip'=>'SAKIP & Kinerja','kepegawaian'=>'Kepegawaian','tata_naskah'=>'Tata Naskah','user_role'=>'User & Role OPD','berita'=>'Berita','pesan'=>'Pesan','profil'=>'Profil'];if(!isset($labels[$module]))$module='utama';
  if (!$this->canOpen($module, $u)) {
   http_response_code(403);
   echo '<div class="ui negative message">Role ini tidak memiliki akses ke dashboard modul ini.</div>';
   return;
  }
  $scope='kd_wilayah=?';$params=[$u['kd_wilayah']??''];if(!empty($u['kd_opd'])&&$u['kd_opd']!=='0'){$scope.=' AND kd_opd=?';$params[]=$u['kd_opd'];}$annual=$scope.' AND tahun=? AND is_deleted=0';$ap=[...$params,$year];
  $count=static function($db,$table,$where,$p){try{return(int)$db->query("SELECT COUNT(*) n FROM `$table` WHERE $where",$p)->fetch()['n'];}catch(Throwable $e){return 0;}};$sum=static function($db,$table,$field,$where,$p){try{return(float)$db->query("SELECT COALESCE(SUM(`$field`),0) n FROM `$table` WHERE $where",$p)->fetch()['n'];}catch(Throwable $e){return 0;}};
  $cards=[];$add=static function(&$cards,$label,$value,$icon,$tone='blue',$hint=''){ $cards[]=compact('label','value','icon','tone','hint');};
  if(in_array($module,['utama','perencanaan'],true)){$add($cards,'Subkegiatan Renstra',$count($db,'sub_kegiatan_renstra_neo','is_deleted=0',[]),'project diagram','blue','Fondasi rencana lima tahunan');$add($cards,'RKPD',$count($db,'rkpd_neo',$annual,$ap),'map outline','teal','Prioritas tahunan');$add($cards,'Target Renja',$count($db,'renja_sub_kegiatan_kinerja_neo',$annual,$ap),'tasks','violet','Target keluaran aktif');}
  if(in_array($module,['utama','penganggaran'],true)){$add($cards,'Pagu DPA',$sum($db,'dpa_neo','jumlah',$annual,$ap),'money bill alternate','green','Nilai dokumen tahun aktif');$add($cards,'Pagu DPPA',$sum($db,'dppa_neo','jumlah',$annual,$ap),'sync','orange','Sesudah perubahan');}
  if($module==='referensi')foreach([['rekening_kegiatan','Program–Subkegiatan','sitemap'],['akun_neo','Akun','book'],['sumber_dana_neo','Sumber Dana','coins'],['organisasi_neo','OPD','building']] as $x)$add($cards,$x[1],$count($db,$x[0],'is_deleted=0',[]),$x[2]);
  if($module==='standar_harga')foreach(['ssh','hspk','asb','sbu'] as $type)$add($cards,strtoupper($type),$count($db,'master_biaya','tipe=? AND tahun=? AND is_deleted=0',[$type,$year]),'calculator');
  if($module==='usulan')$add($cards,'Usulan Tahun Aktif',$count($db,'usulan_pembangunan_neo',$annual,$ap),'lightbulb','yellow');
  if($module==='kontrak'){$add($cards,'Kontrak',$count($db,'kontrak_neo',$annual,$ap),'file signature','violet');$add($cards,'Nilai Kontrak',$sum($db,'kontrak_neo','nilai_kontrak',$annual,$ap),'handshake','green');}
  if($module==='realisasi'){$add($cards,'Evaluasi Renja',$count($db,'evaluasi_renja_neo',$annual,$ap),'chartline','blue');$add($cards,'Realisasi Tercatat',$count($db,'daftar_realisasi_neo',$annual,$ap),'check circle','green');}
  if($module==='laporan_keuangan'){$add($cards,'Saldo Neraca',$count($db,'laporan_neraca_saldo_neo',$annual,$ap),'balance scale','blue','Saldo tahun aktif');$add($cards,'Catatan CaLK',$count($db,'laporan_calk_neo',$annual,$ap),'book','teal','Pengungkapan tersimpan');$add($cards,'Realisasi Kontrak',$count($db,'daftar_realisasi_neo',$annual,$ap),'chart bar','green','Sumber kertas kerja LRA');}
  if($module==='sakip')foreach([['iku_opd_neo','IKU'],['pohon_kinerja_neo','Pohon Kinerja'],['perjanjian_kinerja_neo','Perjanjian Kinerja'],['pengukuran_kinerja_neo','Pengukuran']] as $x){$w=$x[0]==='iku_opd_neo'?$scope.' AND is_deleted=0':$annual;$p=$x[0]==='iku_opd_neo'?$params:$ap;$add($cards,$x[1],$count($db,$x[0],$w,$p),'bullseye','violet');}
  if($module==='kepegawaian'){$add($cards,'ASN',$count($db,'db_asn_pemda_neo',$scope.' AND is_deleted=0',$params),'users','blue');$add($cards,'Pejabat Tahunan',$count($db,'pejabat_tahunan_neo',$annual,$ap),'id badge','teal');}
  if($module==='tata_naskah')$add($cards,'Naskah Dinas',$count($db,'trx_naskah_dinas',$annual,$ap),'file alternate','blue');
  if($module==='user_role')$add($cards,'Pengguna Aktif',$count($db,'user_sesendok_biila',$scope.' AND disable=0',$params),'user shield','violet');
  if($module==='berita')$add($cards,'Konten Aktif',$count($db,'halaman_berita','kd_wilayah=? AND aktif=1 AND is_deleted=0',[$u['kd_wilayah']]),'newspaper','orange');
  if($module==='pesan')$add($cards,'Pesan Publik',$count($db,'wallchat','is_deleted=0 AND type=?',['public']),'comments','teal');
  if($module==='profil'){$add($cards,'Tahun Aktif',$year,'calendar','blue');$add($cards,'Role',strtoupper(str_replace('_',' ',$u['type_user']??'viewer')),'user shield','violet');}if(!$cards)$add($cards,'Data Tahun Aktif',0,'database');
  $dashboardStatus=$this->statusData($module,$u);
  $max=max(array_map(fn($c)=>is_numeric($c['value'])?(float)$c['value']:0,$cards))?:1;$this->view('dashboard/index',['module'=>$module,'title'=>$labels[$module],'cards'=>$cards,'max'=>$max,'year'=>$year,'user'=>$u,'dashboardStatus'=>$dashboardStatus]);
 }
 private function canOpen(string $module, array $user): bool
 {
  $roles = match ($module) {
   'user_role' => OpdMenuAccess::USER_MANAGERS,
   'kepegawaian', 'berita' => OpdMenuAccess::PERSONNEL_READERS,
   'laporan_keuangan' => OpdMenuAccess::FINANCIAL_READERS,
   default => null,
  };
  return $roles === null || in_array($user['type_user'] ?? '', $roles, true);
 }
 private function statusData(string $module,array $user):array
 {
  $stages=match($module){
   'perencanaan'=>['renstra','rkpd','renja','rkpd_p','renja_p'],
   'penganggaran'=>['kua_ppas','rka','dpa','kua_ppas_perubahan','rka_p','dppa','rapbd','apbd_perubahan','rak'],
   'utama'=>['renstra','rkpd','renja','rka','dpa','rkpd_p','renja_p','rka_p','dppa'],
   default=>[]
  };
  $schedules=[];
  if($stages){$all=BudgetScheduleService::statuses(DB::getInstance(),$user);foreach($stages as $stage)$schedules[$stage]=$all[$stage];}
  $unread=null;
  if(in_array($module,['perencanaan','penganggaran'],true)){
   $db=DB::getInstance();
   $device=new WallchatDeviceService($db);
   $account=$device->account((int)($user['id']??0));
   $unread=$account && $device->verified($account) ? (int)$db->query(
    'SELECT COUNT(*) FROM wallchat_private WHERE receiver_id=? AND receiver_device_epoch=?
     AND is_deleted=0 AND deleted_by_receiver=0 AND read_at IS NULL
     AND (expires_at IS NULL OR expires_at>UTC_TIMESTAMP(6))',
    [(int)$account['id'],(int)$account['message_device_epoch']]
   )->fetchColumn() : 0;
  }
  return ['schedules'=>$schedules,'unread'=>$unread];
 }
 public function guide():void
 {
  if (!Auth::check()) {
   http_response_code(401);
   return;
  }
  if (($_GET['format']??'pdf')!=='pdf') {
   http_response_code(404);
   return;
  }
  $name='Panduan-Pengguna-seSendok.pdf';
  $path=__DIR__.'/../../resources/documents/panduan/'.$name;
  if (!is_readable($path)) {
   http_response_code(404);
   echo 'Berkas panduan tidak ditemukan.';
   return;
  }
  if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
  while (ob_get_level()>0) ob_end_clean();
  header('Content-Type: application/pdf');
  header('Content-Disposition: attachment; filename="'.$name.'"');
  header('Content-Length: '.filesize($path));
  header('Cache-Control: private, no-store');
  if (($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') readfile($path);
 }

 public function status():void
 {
  header('Content-Type: application/json;charset=UTF-8');
  try {
   if (!Auth::check()) throw new RuntimeException('Unauthorized');
   $user = Auth::scopedUser();
   $module = (string)($_GET['mod'] ?? 'utama');
   if (!$this->canOpen($module, $user)) {
    echo JsonResponse::error('Role ini tidak memiliki akses ke dashboard modul ini.', 403);
    return;
   }
   if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
   echo JsonResponse::success('Status dashboard', [], $this->statusData($module, $user));
  }
  catch(Throwable $e){echo JsonResponse::error($e->getMessage(),400);}
 }

}
