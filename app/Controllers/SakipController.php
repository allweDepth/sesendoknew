<?php
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Core/DB.php';
require_once __DIR__ . '/../Services/SakipReportService.php';
require_once __DIR__ . '/../Services/DynamicTableService.php';
require_once __DIR__ . '/../Services/JsonResponse.php';

class SakipController extends Controller
{
    public function __construct() { Auth::check(); }

    public function exportPdf(): void
    {
        try {
            $type=(string)($_GET['tbl']??'iku_opd');
            $pdf=(new SakipReportService($_SESSION['user']??[]))->reportPdf($type);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="laporan-sakip-'.preg_replace('/[^a-z0-9_-]/i','',$type).'.pdf"');
            echo $pdf;
        } catch (Throwable $e) { http_response_code(422); echo $e->getMessage(); }
        exit;
    }

    public function performanceTreePdf(): void
    {
        try {
            $pdf=(new SakipReportService($_SESSION['user']??[]))->performanceTreePdf();
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="pohon-kinerja-hirarki.pdf"');
            echo $pdf;
        } catch (Throwable $e) { http_response_code(422); echo $e->getMessage(); }
        exit;
    }

    public function perjanjianKinerjaPdf(): void
    {
        try {
            $id=(int)($_GET['id']??0);
            $pdf=(new SakipReportService(Auth::scopedUser()))->perjanjianKinerjaPdf($id);
            while (ob_get_level()>0) ob_end_clean();
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="perjanjian-kinerja-'.$id.'.pdf"');
            header('Content-Length: '.strlen($pdf));
            echo $pdf;
        } catch (Throwable $e) { http_response_code(422); echo $e->getMessage(); }
        exit;
    }

    public function agreementWorkspace(): void
    {
        try {
            $id=(int)($_GET['id']??0);
            $user=Auth::scopedUser();
            $data=(new SakipReportService($user))->agreementWorkspaceData($id);
            $roles=['admin_opd','kepala_opd','pa_kpa'];
            $this->view('sakip/perjanjian_kinerja_workspace',[
                'workspace'=>$data,
                'canEdit'=>in_array((string)(Auth::user()['type_user']??''),$roles,true),
                'csrfToken'=>(string)($_SESSION['csrf_token']??''),
            ]);
        } catch (Throwable $e) {
            http_response_code(422);
            echo htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8');
        }
    }

    public function agreementWorkspaceData(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        try {
            $data=(new SakipReportService(Auth::scopedUser()))->agreementWorkspaceData((int)($_GET['id']??0));
            echo JsonResponse::success('Data Perjanjian Kinerja dimuat.',[],$data);
        } catch (Throwable $e) {
            http_response_code(422);
            echo JsonResponse::error($e->getMessage(),422);
        }
        exit;
    }

    public function agreementReadiness(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        try {
            $data=(new SakipReportService(Auth::scopedUser()))->agreementReadiness();
            echo JsonResponse::success('Kesiapan data Perjanjian Kinerja dimuat.',[],$data);
        } catch (Throwable $e) {
            http_response_code(422);
            echo JsonResponse::error($e->getMessage(),422);
        }
        exit;
    }

    public function agreementWorkspaceMutate(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        try {
            if($_SERVER['REQUEST_METHOD']!=='POST')throw new RuntimeException('Metode permintaan tidak diizinkan.');
            $user=Auth::scopedUser();
            $documentId=(int)($_POST['document_id']??0);
            [$wilayah,$opd,$year]=[(string)($user['kd_wilayah']??''),(string)($user['kd_opd']??''),(int)($user['tahun']??0)];
            $agreement=DB::getInstance()->query(
                'SELECT id FROM perjanjian_kinerja_neo WHERE id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 LIMIT 1',
                [$documentId,$wilayah,$opd,$year]
            )->fetch();
            if(!$agreement)throw new RuntimeException('Dokumen tidak ditemukan pada wilayah, OPD, dan tahun aktif.');
            $operation=(string)($_POST['operation']??'');
            $payload=json_decode((string)($_POST['payload']??'{}'),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($payload))throw new InvalidArgumentException('Data formulir tidak valid.');
            $db=DB::getInstance();
            if($operation==='save_header'){
                $basis=(string)($payload['jenis_anggaran']??'dpa');
                if(!in_array($basis,['dpa','dppa'],true))throw new InvalidArgumentException('Basis anggaran harus DPA atau DPPA.');
                $secondRef=trim((string)($payload['pihak_kedua_ref']??''));
                unset($payload['pihak_kedua_ref']);
                if($secondRef==='' ){
                    $payload['pihak_kedua_struktur_id']=null;
                    $payload['pihak_kedua_pimpinan_id']=null;
                    $payload['pihak_kedua_pimpinan_jenis']=null;
                }elseif(preg_match('/^struktur:(\d+)$/',$secondRef,$match)){
                    $payload['pihak_kedua_struktur_id']=(int)$match[1];
                    $payload['pihak_kedua_pimpinan_id']=null;
                    $payload['pihak_kedua_pimpinan_jenis']=null;
                }elseif(preg_match('/^wilayah:(\d+)$/',$secondRef,$match)){
                    $payload['pihak_kedua_struktur_id']=null;
                    $payload['pihak_kedua_pimpinan_id']=(int)$match[1];
                    $payload['pihak_kedua_pimpinan_jenis']=null;
                }elseif(preg_match('/^wilayah-role:(kepala|wakil|sekda)$/',$secondRef,$match)){
                    $payload['pihak_kedua_struktur_id']=null;
                    $payload['pihak_kedua_pimpinan_id']=null;
                    $payload['pihak_kedua_pimpinan_jenis']=$match[1];
                }else{
                    throw new InvalidArgumentException('Pilihan pihak kedua tidak valid.');
                }
                $request=array_merge($payload,['action'=>'edit','tbl'=>'perjanjian_kinerja','id_row'=>$documentId]);
            }elseif($operation==='add_detail'){
                $request=array_merge($payload,['action'=>'add','tbl'=>'perjanjian_kinerja_detail','perjanjian_kinerja_id'=>$documentId]);
            }elseif($operation==='edit_detail'){
                $detailId=(int)($_POST['detail_id']??0);
                $detail=$db->query(
                    'SELECT id FROM perjanjian_kinerja_detail_neo WHERE id=? AND perjanjian_kinerja_id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 LIMIT 1',
                    [$detailId,$documentId,$wilayah,$opd,$year]
                )->fetch();
                if(!$detail)throw new RuntimeException('Baris indikator tidak ditemukan pada Perjanjian Kinerja ini.');
                $request=array_merge($payload,['action'=>'edit','tbl'=>'perjanjian_kinerja_detail','id_row'=>$detailId,'perjanjian_kinerja_id'=>$documentId]);
            }elseif($operation==='delete_detail'){
                $detailId=(int)($_POST['detail_id']??0);
                $detail=$db->query(
                    'SELECT id FROM perjanjian_kinerja_detail_neo WHERE id=? AND perjanjian_kinerja_id=? AND kd_wilayah=? AND kd_opd=? AND tahun=? AND is_deleted=0 LIMIT 1',
                    [$detailId,$documentId,$wilayah,$opd,$year]
                )->fetch();
                if(!$detail)throw new RuntimeException('Baris indikator tidak ditemukan pada Perjanjian Kinerja ini.');
                $request=['action'=>'delete','tbl'=>'perjanjian_kinerja_detail','id'=>$detailId];
            }else{
                throw new InvalidArgumentException('Operasi CRUD Perjanjian Kinerja tidak valid.');
            }
            echo (new DynamicTableService())->handle($request);
        } catch (Throwable $e) {
            http_response_code(422);
            echo JsonResponse::error($e->getMessage(),422);
        }
        exit;
    }
}

