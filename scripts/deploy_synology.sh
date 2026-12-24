#!/usr/bin/env bash
set -euo pipefail

REMOTE_USER="${REMOTE_USER:-alwimansyur1980}"
REMOTE_HOST="${REMOTE_HOST:-192.168.1.55}"
REMOTE_ROOT="${REMOTE_ROOT:-/volume1/web/sesendoknew}"
SSH_OPTS=(-o StrictHostKeyChecking=accept-new)

cd "$(dirname "$0")/.."

FILES=(
  composer.json
  composer.lock
  vendor/phpseclib/
  vendor/paragonie/
  vendor/composer/
  vendor/autoload.php
  app/Core/Auth.php
  app/Core/DB.php
  app/Services/DynamicTableService.php
  app/Views/partials/sidebar.php
  config/database.php
  public/assets/css/modern-tables.css
  public/assets/js/config/ui-config.js
  public/assets/js/engine/table-manager.js
  app/Config/table_profiles.php
  app/Controllers/CrudHistoryController.php
  app/Controllers/WallchatController.php
  app/Controllers/DashboardController.php
  app/Controllers/HalamanBeritaController.php
  app/Controllers/KepegawaianController.php
  app/Controllers/LaporanKeuanganController.php
  app/Controllers/MapsController.php
  app/Controllers/PengaturanController.php
  app/Controllers/ResetTabelController.php
  app/Core/RequestGuard.php
  app/Models/WallchatModel.php
  app/Models/WallchatCallModel.php
  app/Models/WallchatSocialModel.php
  app/Services/CrudHistoryService.php
  app/Services/RowChangeAuditService.php
  app/Services/AnggaranCopyService.php
  app/Services/AnggaranDocumentService.php
  app/Services/LaporanKeuanganService.php
  app/Services/OpdMenuAccess.php
  app/Services/RealisasiKeuanganService.php
  app/Services/RegionalSqlBackupService.php
  app/Services/MessageCryptoService.php
  app/Services/WallchatIceService.php
  app/Services/WallchatDeviceService.php
  app/Services/WallchatDeviceHistory.php
  app/Services/LegacyPrivateAttachmentMigration.php
  app/Views/crud_history/
  app/Views/dashboard/index.php
  app/Views/kepegawaian/struktur.php
  app/Views/layouts/app.php
  app/Views/partials/auth_navbar.php
  app/Views/partials/main_modal.php
  app/Views/pengaturan/user_opd.php
  app/Views/wallchat/
  app/Views/reset_tabel/index.php
  config/README-database.md
  database/migrations/20261205_crud_history.php
  database/migrations/20261207_row_change_audit.php
  database/migrations/20261224_sakip_pk_sections_and_budget_basis.php
  database/migrations/20261205_wallchat_encrypted_attachments.php
  database/migrations/20261205_wallchat_calls.php
  database/migrations/20261205_wallchat_expiry.php
  database/migrations/20261205_wallchat_social.php
  database/migrations/20261205_wallchat_device_lock.php
  database/migrations/20261205_split_wallchat_private.php
  database/migrations/20261205_migrate_legacy_private_attachments.php
  public/assets/css/dark.css
  public/assets/css/workspace.css
  public/assets/js/app.js
  public/assets/js/app-init.js
  public/assets/js/core/dialog.js
  public/assets/js/core/spa-router.js
  public/assets/js/maps-editor.js
  public/assets/js/maps.js
  public/assets/js/modules/anggaran-document.js
  public/assets/js/modules/kontrak.js
  public/assets/js/modules/laporan-keuangan.js
  public/assets/js/modules/messenger.js
  public/assets/js/modules/reset_tabel.js
  public/assets/js/modules/standar-harga.js
  public/assets/js/modules/wallchat.js
  public/assets/js/services/e2e-message.js
  public/assets/js/services/wallchat-call.js
  public/index.php
  routes/web.php
  scripts/prepare_wallchat_restore.php
  scripts/export_database_portable.sh
  scripts/setup_turn_synology.sh
  scripts/turn/compose.yaml
  scripts/turn/turnserver.conf
)

rsync -avR --progress -e "ssh ${SSH_OPTS[*]}" "${FILES[@]}" "${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_ROOT}/"
printf 'Deployment selesai ke %s@%s:%s\n' "$REMOTE_USER" "$REMOTE_HOST" "$REMOTE_ROOT"
