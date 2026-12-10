<?php

require_once __DIR__ . '/../Services/OpdMenuAccess.php';

class HalamanBeritaController
{
  public function index()
  {
    if (!in_array(Auth::user()['type_user'] ?? '', OpdMenuAccess::PERSONNEL_READERS, true)) {
      http_response_code(403);
      echo 'Role ini tidak memiliki akses ke Kelola Konten.';
      return;
    }
    // // jika bukan AJAX → load layout utama
    if (!isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {

      ob_start();
      // // tidak perlu view khusus
      echo ""; // // kosong, SPA akan isi
      $content = ob_get_clean();

      require __DIR__ . '/../Views/layouts/app.php';
    } else {

      // // SPA request → tidak perlu apa-apa
      echo "";
    }
  }
}
