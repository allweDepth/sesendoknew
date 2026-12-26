<?php
require_once __DIR__.'/../Core/Auth.php';
require_once __DIR__.'/../Services/RenstraExportService.php';
class RenstraController extends Controller
{
    public function index()
    {
        if (!Auth::check()) {
            header('Location: ' . app_url('/'));
            exit;
        }

        $this->view('anggaran/renstra/index', [], 'app');
    }

    public function importExcel():void{require_once __DIR__.'/DynamicController.php';$_POST['tbl']=$_POST['tbl']??'renstra_neo';(new DynamicController())->import();}

    public function template(): void
    {
        try {
            if (!Auth::check()) throw new RuntimeException('Sesi login tidak valid.');
            require_once __DIR__.'/../Services/RenstraWorkbookService.php';
            require_once __DIR__.'/../Services/OpdMenuAccess.php';
            $user = Auth::scopedUser();
            $kind = isset($_GET['jenis']) ? (string)$_GET['jenis'] : null;
            if ($kind === null) {
                OpdMenuAccess::authorizeTable($user,'view','renstra_neo','renstra_neo');
                OpdMenuAccess::authorizeTable($user,'view','iku_opd_neo','iku_opd');
            } else {
                OpdMenuAccess::authorizeTable($user,'view','iku_opd_neo','iku_opd');
            }
            $book = (new RenstraWorkbookService(DB::getInstance(),$user))->workbook($kind);
            $name = $kind === null ? 'template-renstra' : 'template-indikator-'.$kind;
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$name.'.xlsx"');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        } catch (Throwable $error) {
            http_response_code(400);
            echo $error->getMessage();
        }
        exit;
    }

    public function exportPdf():void{try{if(!Auth::check())throw new RuntimeException('Sesi login tidak valid');$body=(new RenstraExportService($_SESSION['user']??[]))->pdf();header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="renstra-resmi.pdf"');echo$body;}catch(Throwable $e){http_response_code(400);echo$e->getMessage();}exit;}
    public function exportExcel():void{try{if(!Auth::check())throw new RuntimeException('Sesi login tidak valid');$file=(new RenstraExportService($_SESSION['user']??[]))->excel();header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="renstra-resmi.xlsx"');readfile($file);unlink($file);}catch(Throwable $e){http_response_code(400);echo$e->getMessage();}exit;}
}
