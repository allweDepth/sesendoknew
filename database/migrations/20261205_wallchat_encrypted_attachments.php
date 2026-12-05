<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../../app/Core/DB.php';

DB::getInstance()->query(
    'ALTER TABLE wallchat
     ADD COLUMN IF NOT EXISTS attachment_ciphertext MEDIUMBLOB NULL,
     ADD COLUMN IF NOT EXISTS attachment_nonce VARCHAR(64) NULL'
);
echo "Kolom lampiran terenkripsi siap.\n";
