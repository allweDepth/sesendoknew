<?php

require_once __DIR__ . '/MessageCryptoService.php';

final class LegacyPrivateAttachmentMigration
{
    private const PREFIX = 'storage/uploads/messages/';

    public function __construct(private DB $db, private MessageCryptoService $crypto, private string $storage)
    {
    }

    public function run(): array
    {
        $paths = $this->db->query(
            "SELECT DISTINCT attachment_path FROM wallchat_private
             WHERE type='private' AND attachment_path IS NOT NULL AND attachment_path<>''"
        )->fetchAll(PDO::FETCH_COLUMN);
        $packet = (int)$this->db->query('SELECT @@max_allowed_packet')->fetchColumn();
        $limit = min(12 * 1024 * 1024 - 64, max(0, (int)floor(($packet - 4096) * 0.75) - 64));
        $result = ['moved' => 0, 'removed_files' => 0, 'shared_files' => 0, 'errors' => []];
        foreach ($paths as $path) {
            try {
                $file = $this->resolvePath($path);
                $this->stage($path, $file, $limit);
                [$moved, $removed, $shared] = $this->finish($path, $file, $limit);
                $result['moved'] += $moved;
                $result['removed_files'] += $removed;
                $result['shared_files'] += $shared;
            } catch (Throwable $error) {
                $result['errors'][] = basename($path) . ' — ' . $error->getMessage();
            }
        }
        return $result;
    }

    private function resolvePath(string $path): string
    {
        if (!str_starts_with($path, self::PREFIX)) throw new RuntimeException('Path berada di luar penyimpanan pesan');
        $relative = substr($path, strlen(self::PREFIX));
        foreach (explode('/', $relative) as $part) {
            if ($part === '' || $part === '.' || $part === '..' || str_contains($part, "\\") || str_contains($part, "\0")) {
                throw new RuntimeException('Path lama tidak valid');
            }
        }
        $storage = realpath($this->storage);
        if ($storage === false) throw new RuntimeException('Folder penyimpanan lama tidak ditemukan');

        // Reject symlinks even when the final file is missing.
        $candidate = $storage;
        foreach (explode('/', $relative) as $part) {
            $candidate .= DIRECTORY_SEPARATOR . $part;
            if (is_link($candidate)) throw new RuntimeException('Path lama mengandung tautan simbolik');
        }
        return $candidate;
    }

    private function readSource(string $file, int $limit): ?string
    {
        clearstatcache(true, $file);
        if (!file_exists($file)) return null;
        if (!is_file($file) || !is_readable($file)) throw new RuntimeException('File lama tidak dapat dibaca');
        $size = filesize($file);
        if ($size === false || $size > $limit) throw new RuntimeException('File melebihi kapasitas aman database');
        $bytes = file_get_contents($file, false, null, 0, $limit + 1);
        if ($bytes === false || strlen($bytes) !== $size) throw new RuntimeException('File berubah ketika dibaca');
        return $bytes;
    }

    private function references(string $path): array
    {
        $rows = $this->db->query(
            "SELECT id,type,is_deleted,attachment_path,attachment_name,attachment_mime
             FROM wallchat_private WHERE attachment_path=? ORDER BY id FOR UPDATE", [$path]
        )->fetchAll();
        foreach ($rows as $row) {
            if ($row['attachment_path'] !== $path) throw new RuntimeException('Ada rujukan path dengan ejaan berbeda');
        }
        return $rows;
    }

    private function stage(string $path, string $file, int $limit): void
    {
        $this->db->begin();
        try {
            $rows = $this->references($path);
            $source = $this->readSource($file, $limit);
            foreach ($rows as $row) {
                if ($row['type'] !== 'private' || (int)$row['is_deleted'] !== 0) continue;
                $stored = $this->encrypted($row['id']);
                if ($stored['attachment_ciphertext'] !== null) {
                    $this->verify($stored, $source);
                    continue;
                }
                if ($source === null) throw new RuntimeException('File lama tidak ditemukan dan belum ada salinan terenkripsi');
                $sealed = $this->crypto->encrypt($source);
                $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($source) ?: 'application/octet-stream';
                $name = $row['attachment_name'] ?: basename($path);
                $this->db->update('wallchat_private', [
                    'attachment_ciphertext' => $sealed['ciphertext'],
                    'attachment_nonce' => $sealed['nonce'],
                    'attachment_size' => strlen($source),
                    'attachment_name' => mb_substr($name, 0, 255),
                    'attachment_mime' => $mime,
                ], 'WHERE id=?', [$row['id']]);
                $this->verify($this->encrypted($row['id']), $source);
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function finish(string $path, string $file, int $limit): array
    {
        $this->db->begin();
        try {
            $rows = $this->references($path);
            $source = $this->readSource($file, $limit);
            $shared = (bool)$this->db->query(
                'SELECT 1 FROM wallchat WHERE attachment_path=? LIMIT 1 FOR UPDATE', [$path]
            )->fetchColumn();
            $moved = 0;
            foreach ($rows as $row) {
                if ((int)$row['is_deleted'] === 0) {
                    $this->verify($this->encrypted($row['id']), $source);
                    $moved++;
                }
            }

            // The checked ciphertext was committed by stage() before touching the source.
            // If interrupted after unlink(), a rerun checks that ciphertext and clears the old pointers.
            $removed = false;
            if (!$shared && $source !== null && $rows) {
                if (!unlink($file)) throw new RuntimeException('Salinan terenkripsi aman, tetapi file lama belum dapat dihapus');
                $removed = true;
            }

            $this->db->query(
                "UPDATE wallchat_private SET attachment_path=NULL,
                 expires_at=CASE WHEN is_deleted=0 AND is_ephemeral=1
                     AND expire_after_read_seconds IS NULL AND read_at IS NOT NULL THEN UTC_TIMESTAMP(6)
                     ELSE expires_at END,
                 expire_after_read_seconds=CASE WHEN is_deleted=0 AND is_ephemeral=1
                     AND expire_after_read_seconds IS NULL THEN 0 ELSE expire_after_read_seconds END
                 WHERE type='private' AND attachment_path=?",
                [$path]
            );
            $this->db->commit();
            return [$moved, (int)$removed, (int)$shared];
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function encrypted(int $id): array
    {
        return $this->db->query(
            'SELECT attachment_ciphertext,attachment_nonce,attachment_size FROM wallchat_private WHERE id=?', [$id]
        )->fetch();
    }

    private function verify(array $stored, ?string $source): void
    {
        $plain = $this->crypto->decryptAuthenticated(
            (string)$stored['attachment_ciphertext'], (string)$stored['attachment_nonce']
        );
        if ($plain === null || strlen($plain) !== (int)$stored['attachment_size']
            || ($source !== null && !hash_equals($source, $plain))) {
            throw new RuntimeException('Salinan terenkripsi tidak cocok dengan file lama');
        }
    }
}
