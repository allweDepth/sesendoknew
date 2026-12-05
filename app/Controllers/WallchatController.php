<?php
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Models/WallchatModel.php';
require_once __DIR__ . '/../Models/WallchatCallModel.php';
require_once __DIR__ . '/../Models/WallchatSocialModel.php';
require_once __DIR__ . '/../Services/WallchatIceService.php';

require_once __DIR__ . '/../Services/WallchatDeviceService.php';
require_once __DIR__ . '/../Services/WallchatDeviceHistory.php';

class WallchatController extends Controller
{
  private int $deviceEpoch;
  private bool $deviceActive;

  private function requireDevice(bool $activeOnly = false): bool
  {
    $service = new WallchatDeviceService(DB::getInstance());
    $account = Auth::check() ? $service->account((int)Auth::user()['id']) : null;
    if (!$account || !$service->verified($account)
        || ($activeOnly && $service->verifiedEpoch($account) !== (int)$account['message_device_epoch'])) {
      $this->jsonResult(false, 'Pesan Pribadi terkunci. Buka pengaturan perangkat.', 423);
      return false;
    }
    $this->deviceEpoch = $service->verifiedEpoch($account);
    $this->deviceActive = $this->deviceEpoch === (int)$account['message_device_epoch'];
    return true;
  }

  public function deviceStatus()
  {
    $this->beginJson();
    header('Cache-Control: no-store');
    $service = new WallchatDeviceService(DB::getInstance());
    $account = Auth::check() ? $service->account((int)Auth::user()['id']) : null;
    if (!$account) { $this->jsonResult(false, 'Sesi login tidak valid', 401); return; }
    $active = $service->verifiedEpoch($account) === (int)$account['message_device_epoch'];
    $trusted = $service->isTrusted($account);
    $key = $active && !$trusted ? json_decode($account['message_public_key'], true) : null;
    $this->jsonResult(true, '', 200, [
      'enabled' => (bool)$account['private_messages_enabled'],
      'registered' => !empty($account['message_public_key']),
      'verified' => $service->verifiedEpoch($account) !== null,
      'trusted' => $trusted,
      'active' => $active,
      'history_code' => isset($key['n']) ? WallchatDeviceHistory::code($key['n']) : null,
    ]);
  }


  public function configureDevice()
  {
    $this->beginJson();
    if (!Auth::check()) { $this->jsonResult(false, 'Sesi login tidak valid', 401); return; }
    $user = (int)Auth::user()['id'];
    $service = new WallchatDeviceService(DB::getInstance());
    if (!$service->account($user)) { $this->jsonResult(false, 'Akun tidak tersedia', 403); return; }
    try {
      $action = $_POST['action'] ?? 'toggle';
      $enabled = $_POST['enabled'] ?? null;
      if ($action === 'new') {
        $ok = $service->activateNew($user, WallchatDeviceService::publicKey($_POST['public_key'] ?? null));
      } elseif ($action === 'restore') {
        $ok = $service->restoreTrusted($user);
      } elseif ($action === 'toggle' && in_array($enabled, ['0', '1'], true) && !isset($_POST['public_key'])) {
        $ok = $service->configure($user, $enabled === '1');
      } else {
        throw new InvalidArgumentException('Pengaturan perangkat tidak valid');
      }
      $this->jsonResult($ok, $ok ? 'Pengaturan Pesan Pribadi disimpan' : 'Pengaturan ini memerlukan perangkat tepercaya', $ok ? 200 : 403);
    } catch (InvalidArgumentException $error) {
      $this->jsonResult(false, $error->getMessage(), 422);
    }
  }

  public function transferDeviceHistory()
  {
    $this->beginJson();
    if (!$this->requireDevice()) return;
    $code = $_POST['code'] ?? '';
    if (!is_string($code) || !preg_match('/^[0-9A-F]{16}$/D', $code)) {
      $this->jsonResult(false, 'Masukkan kode perangkat aktif', 422);
      return;
    }
    $user = (int)Auth::user()['id'];
    $history = new WallchatDeviceHistory(DB::getInstance());
    try {
      $action = $_POST['action'] ?? '';
      if ($action === 'list') {
        $direct = filter_var($_POST['direct_after'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $group = filter_var($_POST['group_after'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($direct === false || $group === false) throw new InvalidArgumentException('Posisi riwayat tidak valid');
        $data = $history->page($user, $code, $direct, $group);
      } elseif ($action === 'save') {
        $input = $_POST['rows'] ?? null;
        $rows = is_string($input) && strlen($input) < 25000 ? json_decode($input, true, 6) : null;
        if (!is_array($rows) || !array_is_list($rows) || count($rows) < 1 || count($rows) > 40) {
          throw new InvalidArgumentException('Daftar riwayat tidak valid');
        }
        foreach ($rows as $row) {
          if (!is_int($row['id'] ?? null) || $row['id'] < 1 || !is_bool($row['group'] ?? null)
              || !array_key_exists('wrapped', $row) || ($row['wrapped'] !== null && !self::validBase64($row['wrapped'], 384, 384))) {
            throw new InvalidArgumentException('Kunci riwayat tidak valid');
          }
        }
        $data = $history->save($user, $code, $rows);
      } else {
        throw new InvalidArgumentException('Operasi riwayat tidak valid');
      }
      $this->jsonResult(true, '', 200, $data);
    } catch (DomainException $error) {
      $this->jsonResult(false, $error->getMessage(), 403);
    } catch (InvalidArgumentException $error) {
      $this->jsonResult(false, $error->getMessage(), 422);
    }
  }

  public function verifyDevice()
  {
    $this->beginJson();
    $ok = Auth::check() && (new WallchatDeviceService(DB::getInstance()))
      ->verify((int)Auth::user()['id'], $_POST['nonce'] ?? null);
    $this->jsonResult($ok, $ok ? '' : 'Verifikasi perangkat tidak berlaku', $ok ? 200 : 403);
  }


  public function index()
  {
    if (!Auth::check()) {
      header('Location: ' . app_url('/'));
      exit;
    }

    $model = new WallchatModel();

    $feeds = $model->getFeeds();


    $this->view('wallchat/index', [
      'feeds' => $feeds
    ], 'app');
  }

  public function messenger()
  {
    $this->view('wallchat/messenger', [], 'app');
  }

  // endpoint reload feed
  public function feed()
  {

    $model = new WallchatModel();

    $feeds = $model->getFeeds();

    // gunakan sistem view bawaan controller
    $this->view('wallchat/feed_partial', [
      'feeds' => $feeds
    ]);
  }

  public function store()
  {
    $this->beginJson();
    if (!Auth::check()) { $this->jsonResult(false, 'Sesi login tidak valid', 401); return; }

    $content = $_POST['content'] ?? '';
    $theme = $_POST['theme'] ?? 'ocean';
    if (!is_string($content) || !is_string($theme) || mb_strlen($content) > 5000) {
      $this->jsonResult(false, 'Isi posting atau tema tidak valid', 422);
      return;
    }

    $attachment = [];
    try {
      $content = trim($content);
      $attachment = $this->wallAttachment();
      if ($content === '' && !$attachment) throw new InvalidArgumentException('Tulis isi posting atau pilih lampiran');
      (new WallchatModel())->store([
        'user_id' => Auth::user()['id'], 'username' => Auth::user()['username'],
        'content' => $content, 'type' => 'status', 'theme' => $theme,
        ...$attachment,
      ]);
    } catch (Throwable $error) {
      $file = WallchatModel::attachmentFile($attachment['attachment_path'] ?? null);
      if ($file !== null) unlink($file);
      if (!$error instanceof InvalidArgumentException) throw $error;
      $this->jsonResult(false, $error->getMessage(), 422);
      return;
    }
    $this->jsonResult(true, 'Posting berhasil dipublikasikan');
  }

  public function update()
  {
    $this->beginJson();
    if (!Auth::check()) { $this->jsonResult(false, 'Sesi login tidak valid', 401); return; }
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $content = $_POST['content'] ?? '';
    $theme = $_POST['theme'] ?? null;
    if (!$id || !is_string($content) || mb_strlen($content) > 5000 || ($theme !== null && !is_string($theme))) {
      $this->jsonResult(false, 'Isi posting atau tema tidak valid', 422);
      return;
    }
    $remove = $_POST['remove_attachment'] ?? '0';
    if (!in_array($remove, ['0', '1'], true)) {
      $this->jsonResult(false, 'Pilihan lampiran tidak valid', 422);
      return;
    }

    $model = new WallchatModel();
    $user = (int)Auth::user()['id'];
    $attachment = [];
    try {
      $hasUpload = ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
      if ($hasUpload && $remove === '1') throw new InvalidArgumentException('Pilih ganti file atau hapus lampiran');
      if ($hasUpload && !DB::getInstance()->query(
        "SELECT 1 FROM wallchat WHERE id=? AND user_id=? AND type='status' AND is_deleted=0", [$id, $user]
      )->fetchColumn()) throw new InvalidArgumentException('Lampiran hanya dapat diubah oleh pemilik posting');
      if ($hasUpload) $attachment = $this->wallAttachment();
      $ok = $model->updateOwned($id, $user, trim($content), $theme, $hasUpload || $remove === '1' ? $attachment : null);
      if (!$ok) throw new InvalidArgumentException($remove === '1' && trim($content) === ''
        ? 'Tulis isi posting sebelum menghapus lampirannya.' : 'Posting tidak dapat diubah');
    } catch (Throwable $error) {
      $file = WallchatModel::attachmentFile($attachment['attachment_path'] ?? null);
      if ($file !== null) unlink($file);
      if (!$error instanceof InvalidArgumentException) throw $error;
      $this->jsonResult(false, $error->getMessage(), 422);
      return;
    }
    $this->jsonResult(true, 'Posting berhasil diperbarui');
  }

  // komentar feed
  public function comment()
  {
    if (!Auth::check()) exit;

    $model = new WallchatModel();

    $content=trim($_POST['content']??'');$feedId=(int)($_POST['feed_id']??0);
    $parent=$model->find($feedId);
    if($content===''||!$parent||$parent['type']!=='status'){echo json_encode(['success'=>false,'message'=>'Status atau komentar tidak valid']);return;}
    $model->store([
      'user_id' => $_SESSION['user']['id'],
      'content' => $content,
      'parent_id' => $feedId,
      'type' => 'comment',
      'username' => $_SESSION['user']['username']
    ]);

    echo json_encode(['success' => true]);
  }
  public function privateInbox()
  {
    $this->beginJson();
    if (!$this->requireDevice()) return;
    $userId = (int)$_SESSION['user']['id'];
    $peer = filter_input(INPUT_GET, 'peer', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $model = new WallchatModel();
    $model->purgeExpired();
    $social = new WallchatSocialModel(DB::getInstance());
    $group = filter_input(INPUT_GET, 'group', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $messages = [];
    if ($group) {
      foreach (array_reverse($social->groupMessages($userId, $group)) as $row) {
        $payload = json_decode($row['payload'], true);
        if (($payload['epochs'][$userId] ?? 0) !== $this->deviceEpoch || empty($payload['keys'][$userId])) continue;
        if (isset($payload['keys'])) $payload['keys'] = [$userId => $payload['keys'][$userId] ?? null];
        $messages[] = [
          'id' => (int)$row['id'], 'outgoing' => (int)$row['user_id'] === $userId,
          'created_at' => $row['created_at'], 'payload' => $payload,
          'sender' => $row['nama'] ?: $row['username'],
          'expiry' => null, 'remaining_ms' => null, 'read' => true, 'group' => true,
        ];
      }
    } elseif ($peer) {
      $messages = array_reverse($model->getPrivateMessages($userId, $peer, $this->deviceEpoch));
    }
    $this->jsonResult(true, '', 200, [
      'conversations' => $model->privateConversations($userId, $this->deviceEpoch),
      'device_active' => $this->deviceActive,
      'messages' => $messages,
      'friends' => $social->friends($userId),
      'groups' => $social->groups($userId),
    ]);
  }

  public function privateMessage()
  {
    $this->beginJson();
    if (!$this->requireDevice(true)) return;

    $sender = (int)$_SESSION['user']['id'];
    $receiver = filter_input(INPUT_POST, 'receiver_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $expiry = $_POST['expire_after_read'] ?? (!empty($_POST['is_ephemeral']) ? '0' : 'none');
    $e2e = $_POST['e2e_payload'] ?? '';
    if (!$receiver || $receiver === $sender || !is_string($expiry) || !isset(WallchatModel::PRIVATE_EXPIRY_OPTIONS[$expiry])
        || !is_string($e2e) || strlen($e2e) > 34000) {
      $this->jsonResult(false, 'Penerima atau pengaturan pesan tidak valid', 422);
      return;
    }
    if (!self::validEnvelope($e2e, $sender, $receiver, 23000)) {
      $this->jsonResult(false, 'Pesan terenkripsi tidak valid', 422);
      return;
    }
    $db = DB::getInstance();
    $social = new WallchatSocialModel($db);
    if (!$this->messageUser($receiver) || !$social->areFriends($sender, $receiver)) {
      $this->jsonResult(false, 'Pesan baru hanya tersedia untuk teman yang sudah menerima undangan', 403);
      return;
    }

    if ($expiry !== 'none' && $expiry !== '0' && $db->query('SELECT @@GLOBAL.event_scheduler')->fetchColumn() !== 'ON') {
      $this->jsonResult(false, 'Timer pesan belum tersedia karena penjadwal database berhenti', 503);
      return;
    }
    $attachment = [];
    try {
      $model = new WallchatModel();
      $payload = json_decode($e2e, true);
      $attachment = $this->privateEncryptedAttachment(($payload['encrypted_attachment'] ?? false) === true);
      $db->begin();
      if (!$social->areFriends($sender, $receiver, true)) {
        throw new InvalidArgumentException('Pertemanan sudah berubah. Muat ulang percakapan.');
      }
      $epochs = $payload['epochs'] ?? [];
      if (($epochs[$sender] ?? null) !== $this->deviceEpoch
          || !WallchatDeviceService::matchEpochs($db, [$sender, $receiver], $epochs, true)) {
        throw new InvalidArgumentException('Perangkat pengirim atau penerima berubah. Coba kirim lagi.');
      }
      $model->store([
        'sender_device_epoch' => $epochs[$sender], 'receiver_device_epoch' => $epochs[$receiver],
        'user_id' => $sender, 'receiver_id' => $receiver,
        'content' => '', 'type' => 'private', 'username' => $_SESSION['user']['username'],
        'expire_after_read_seconds' => $expiry === 'none' ? null : (int)$expiry,
        'e2e_payload' => $e2e,
        ...$attachment,
      ]);
      $db->commit();
    } catch (Throwable $error) {
      $db->rollback();
      if (!$error instanceof InvalidArgumentException) throw $error;
      $this->jsonResult(false, $error->getMessage(), 422);
      return;
    }
    $this->jsonResult(true, 'Pesan pribadi berhasil dikirim');
  }

  private static function validEnvelope(string $value, int $sender, int $receiver, int $max): bool
  {
    $payload = json_decode($value, true, 8);
    $keys = $payload['keys'] ?? null;
    return ($payload['version'] ?? null) === 'webcrypto-v1'
      && self::validBase64($payload['iv'] ?? null, 12, 12)
      && self::validBase64($payload['ciphertext'] ?? null, 17, $max)
      && is_array($keys) && count($keys) === 2
      && self::validBase64($keys[$sender] ?? null, 384, 384)
      && self::validBase64($keys[$receiver] ?? null, 384, 384);
  }

  private static function validBase64($value, int $min, int $max): bool
  {
    if (!is_string($value)) return false;
    $decoded = base64_decode($value, true);
    return $decoded !== false && strlen($decoded) >= $min && strlen($decoded) <= $max;
  }

  private function messageUser(int $id): ?array
  {
    return DB::getInstance()->query(
      'SELECT message_public_key FROM user_sesendok_biila WHERE id=? AND disable=0', [$id]
    )->fetch() ?: null;
  }

  public function registerMessageKey()
  {
    $this->beginJson();
    if (!Auth::check()) { $this->jsonResult(false, 'Sesi login tidak valid', 401); return; }

    try {
      header('Cache-Control: no-store');
      $key = WallchatDeviceService::publicKey($_POST['public_key'] ?? null);
      $challenge = (new WallchatDeviceService(DB::getInstance()))->challenge((int)Auth::user()['id'], $key);
      $this->jsonResult($challenge !== null, $challenge === null ? 'Pesan Pribadi terkunci pada perangkat lain atau dinonaktifkan.' : '',
        $challenge === null ? 423 : 200, ['challenge' => $challenge]);
    } catch (InvalidArgumentException $error) {
      $this->jsonResult(false, $error->getMessage(), 422);
    }
  }

  public function messageKeys()
  {
    $this->beginJson();
    if (!Auth::check()) { $this->jsonResult(false, 'Sesi login tidak valid', 401); return; }
    $userId = (int)$_SESSION['user']['id'];
    $receiver = (int)($_GET['receiver_id'] ?? 0);
    if ($receiver && !$this->requireDevice(true)) return;
    if ($receiver && !(new WallchatSocialModel(DB::getInstance()))->areFriends($userId, $receiver)) {
      $this->jsonResult(false, 'Kunci penerima hanya tersedia untuk teman', 403);
      return;
    }
    $keys = [];
    foreach (array_unique([$userId, $receiver]) as $id) {
      $account = (new WallchatDeviceService(DB::getInstance()))->account($id);
      $key = json_decode($account['message_public_key'] ?? '', true);
      if (is_array($key) && (!$receiver || !empty($account['private_messages_enabled']))) {
        $keys[$id] = $key + ['device_epoch' => (int)$account['message_device_epoch']];
      }
    }
    if ($receiver && (empty($keys[$userId]) || empty($keys[$receiver]))) {
      $this->jsonResult(false, 'Kunci pesan belum tersedia untuk pengirim atau penerima', 409);
      return;
    }
    $own = $receiver ? null : (new WallchatDeviceService(DB::getInstance()))->account($userId);
    $this->jsonResult(true, '', 200, ['keys' => $keys,
      'trusted_key' => json_decode($own['message_trusted_key'] ?? '', true),
      'secondary_key' => json_decode($own['message_secondary_key'] ?? '', true),
    ]);
  }

  public function readPrivate()
  {
    $this->beginJson();
    if (!$this->requireDevice()) return;
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $result = $id ? (new WallchatModel())->readPrivate(
      $id, (int)$_SESSION['user']['id'], ($_POST['open_once'] ?? '') === '1', $this->deviceEpoch
    ) : null;
    $this->jsonResult($result !== null, $result === null ? 'Pesan tidak dapat dibuka atau sudah dihapus' : '',
      $result === null ? 404 : 200, $result ?? []);
  }

  public function deletePrivate()
  {
    $this->beginJson();
    if (!$this->requireDevice()) return;
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $ok = $id && (new WallchatModel())->deletePrivate($id, (int)$_SESSION['user']['id'], $this->deviceEpoch);
    $this->jsonResult($ok, $ok ? 'Pesan dihapus dari kotak Anda' : 'Pesan tidak ditemukan', $ok ? 200 : 404);
  }

  public function privateSocialMutation()
  {
    $this->beginJson();
    if (!$this->requireDevice()) return;
    $user = (int)$_SESSION['user']['id'];
    $model = new WallchatSocialModel(DB::getInstance());
    $action = $_POST['action'] ?? '';
    if ($action === 'invite_friend') {
      $username = $_POST['username'] ?? '';
      if (!is_string($username) || trim($username) === '' || strlen($username) > 190) {
        $this->jsonResult(false, 'Masukkan username yang tepat', 422);
        return;
      }
      $model->inviteFriend($user, trim($username));
      $this->jsonResult(true, 'Undangan diproses jika username tersedia. Daftar teman diperbarui setelah penerima menyetujui.');
      return;
    }
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id && $id !== $user && in_array($action, ['accept_friend', 'remove_friend'], true)) {
      $model->updateFriend($user, $id, $action === 'accept_friend');
    } elseif ($action === 'create_group') {
      $name = $_POST['name'] ?? '';
      $peers = $_POST['peers'] ?? null;
      if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 80
          || !is_array($peers) || count($peers) < 1 || count($peers) >= WallchatSocialModel::MAX_GROUP_MEMBERS) {
        $this->jsonResult(false, 'Isi nama grup dan pilih 1–11 teman', 422);
        return;
      }
      $ids = array_values(array_unique(array_map(static fn($peer) =>
        filter_var($peer, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]), $peers)));
      $id = in_array(false, $ids, true) || in_array($user, $ids, true)
        ? null : $model->createGroup($user, trim($name), $ids);
      if (!$id) { $this->jsonResult(false, 'Anggota undangan harus teman yang sudah disetujui', 422); return; }
      $this->jsonResult(true, 'Grup dibuat', 200, ['id' => $id]);
      return;
    } elseif ($id && in_array($action, ['join_group', 'leave_group'], true)) {
      if (!$model->updateGroup($user, $id, $action === 'join_group')) {
        $this->jsonResult(false, 'Undangan grup sudah tidak tersedia', 404);
        return;
      }
    } else {
      $this->jsonResult(false, 'Permintaan tidak valid', 422);
      return;
    }
    $this->jsonResult(true, '');
  }

  public function privateGroupKeys()
  {
    $this->beginJson();
    if (!$this->requireDevice(true)) return;
    $group = filter_input(INPUT_GET, 'group', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $keys = $group ? (new WallchatSocialModel(DB::getInstance()))->groupKeys((int)$_SESSION['user']['id'], $group) : null;
    if (!$keys) { $this->jsonResult(false, 'Grup atau kunci anggota belum tersedia', 409); return; }
    $this->jsonResult(true, '', 200, ['keys' => $keys]);
  }

  public function privateGroupMessage()
  {
    $this->beginJson();
    if (!$this->requireDevice(true)) return;
    $id = filter_input(INPUT_POST, 'group', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $value = $_POST['e2e_payload'] ?? '';
    $payload = is_string($value) && strlen($value) <= 28000 ? json_decode($value, true, 8) : null;
    $keys = $payload['keys'] ?? null;
    if (!$id || ($payload['version'] ?? null) !== 'webcrypto-v1'
        || !self::validBase64($payload['iv'] ?? null, 12, 12)
        || !self::validBase64($payload['ciphertext'] ?? null, 17, 15016)
        || !is_array($keys) || count($keys) < 1 || count($keys) > WallchatSocialModel::MAX_GROUP_MEMBERS) {
      $this->jsonResult(false, 'Pesan grup tidak valid', 422);
      return;
    }
    foreach ($keys as $user => $wrapped) {
      if (!is_int($user) || $user < 1 || !self::validBase64($wrapped, 384, 384)) {
        $this->jsonResult(false, 'Kunci pesan grup tidak valid', 422);
        return;
      }
    }
    $model = new WallchatSocialModel(DB::getInstance());
    $user = (int)Auth::user()['id'];
    $epochs = $payload['epochs'] ?? [];
    if (($epochs[$user] ?? null) !== $this->deviceEpoch || !$model->sendGroup($user, $id, $value, array_keys($keys))) {
      $this->jsonResult(false, 'Akses atau anggota grup berubah. Kirim ulang pesan untuk memperbarui kunci.', 409);
      return;
    }
    $this->jsonResult(true, '');
  }

  public function privateCall()
  {
    $this->beginJson();
    if (!$this->requireDevice(true)) return;
    $userId = (int)$_SESSION['user']['id'];
    if (($_GET['ice'] ?? '') === '1') {
      $peer = filter_input(INPUT_GET, 'peer', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
      if (!$peer || !(new WallchatSocialModel(DB::getInstance()))->areFriends($userId, $peer)) {
        $this->jsonResult(false, 'Panggilan hanya tersedia untuk teman', 403);
        return;
      }
      $this->jsonResult(true, '', 200, (new WallchatIceService())->configuration($userId));
      return;
    }
    $id = $_GET['id'] ?? null;
    if ($id !== null && !self::validCallId($id)) {
      $this->jsonResult(false, 'Panggilan tidak valid', 422);
      return;
    }
    $call = (new WallchatCallModel(DB::getInstance()))->poll($userId, $id);
    $this->jsonResult(true, '', 200, ['call' => $call]);
  }

  public function privateCallMutation()
  {
    $this->beginJson();
    if (!$this->requireDevice(true)) return;
    $userId = (int)$_SESSION['user']['id'];
    $id = $_POST['id'] ?? null;
    if (!self::validCallId($id)) { $this->jsonResult(false, 'Panggilan tidak valid', 422); return; }

    $model = new WallchatCallModel(DB::getInstance());
    $action = $_POST['action'] ?? '';
    if ($action === 'end') {
      $model->end($id, $userId);
    } elseif ($action === 'heartbeat') {
      $model->heartbeat($id, $userId);
    } elseif ($action === 'start' || $action === 'answer') {
      $peer = $action === 'start'
        ? filter_input(INPUT_POST, 'peer', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : $model->incomingCaller($id, $userId);
      $kind = $_POST['kind'] ?? '';
      $envelope = $_POST['envelope'] ?? '';
      if (!$peer || $peer === $userId || ($action === 'start' && !in_array($kind, ['audio', 'video'], true))
          || !is_string($envelope) || strlen($envelope) > 100000
          || !self::validEnvelope($envelope, $userId, $peer, 65536)) {
        $this->jsonResult(false, 'Data atau undangan panggilan tidak valid', 422);
        return;
      }
      $epochs = json_decode($envelope, true)['epochs'] ?? [];
      if (($epochs[$userId] ?? null) !== $this->deviceEpoch
          || !WallchatDeviceService::matchEpochs(DB::getInstance(), [$userId, $peer], $epochs)) {
        $this->jsonResult(false, 'Panggilan tidak tersedia pada perangkat saat ini', 409);
        return;
      }
      $ok = $action === 'start'
        ? $model->start($id, $userId, $peer, $kind, $envelope)
        : $model->answer($id, $userId, $envelope);
      if (!$ok) { $this->jsonResult(false, 'Panggilan sudah berubah atau peserta sedang sibuk', 409); return; }
    } else {
      $this->jsonResult(false, 'Aksi panggilan tidak valid', 422);
      return;
    }
    $this->jsonResult(true, '');
  }

  private static function validCallId($value): bool
  {
    return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value);
  }

  public function privateFile()
  {
    $this->beginJson();
    if (!$this->requireDevice()) return;
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $row = $id ? (new WallchatModel())->privateFile($id, (int)Auth::user()['id'], $this->deviceEpoch) : null;
    $bytes = $row['bytes'] ?? null;
    $file = $bytes === null ? WallchatModel::attachmentFile($row['attachment_path'] ?? null) : null;
    if ($bytes === null && $file === null) { http_response_code(404); exit('Lampiran tidak ditemukan'); }

    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . $row['attachment_mime']);
    header('Content-Length: ' . ($bytes === null ? filesize($file) : strlen($bytes)));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($row['attachment_name']));
    if ($bytes === null) readfile($file);
    else echo $bytes;
    exit;
  }

  private function privateEncryptedAttachment(bool $expected): array
  {
    $file = $_FILES['file'] ?? null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE && !$expected) return [];
    if (!$expected || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
      throw new InvalidArgumentException('Unggahan lampiran terenkripsi tidak valid');
    }
    $size = (int)$file['size'];
    if ($size < 16 || $size > 3 * 1024 * 1024 + 16) throw new InvalidArgumentException('Lampiran pesan maksimal 3 MB');
    $bytes = file_get_contents($file['tmp_name']);
    if ($bytes === false || strlen($bytes) !== $size) throw new InvalidArgumentException('Lampiran tidak dapat dibaca');
    return [
      'attachment_name' => 'lampiran.terenkripsi',
      'attachment_mime' => 'application/octet-stream',
      'attachment_size' => $size,
      'private_attachment_bytes' => $bytes,
    ];
  }

  private function wallAttachment(): array
  {
    $file = $_FILES['file'] ?? null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [];
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
        || !is_string($file['name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
      throw new InvalidArgumentException('Lampiran gagal diunggah atau melebihi batas server');
    }
    if ((int)$file['size'] > 3*1024*1024) throw new InvalidArgumentException('Lampiran maksimal 3 MB');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = [
      'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
      'video/mp4' => 'mp4', 'video/webm' => 'webm', 'application/pdf' => 'pdf',
      'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];
    if (!isset($allowed[$mime])) throw new InvalidArgumentException('Lampiran harus JPG, PNG, WebP, MP4, WebM, PDF, DOCX, atau XLSX');
    $name = basename($file['name']);
    if (!mb_check_encoding($name, 'UTF-8')) throw new InvalidArgumentException('Nama file tidak valid');

    $directory = 'storage/uploads/messages/wall/' . date('Y/m');
    $path = dirname(__DIR__, 2) . '/' . $directory;
    if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
      throw new RuntimeException('Folder lampiran Wall tidak dapat dibuat');
    }
    if (!is_writable($path)) throw new RuntimeException('Folder lampiran Wall belum memiliki izin tulis');
    $storedName = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $path . '/' . $storedName)) {
      throw new RuntimeException('Lampiran gagal disimpan');
    }
    return [
      'attachment_name' => mb_substr($name, 0, 255), 'attachment_mime' => $mime,
      'attachment_size' => (int)$file['size'], 'attachment_path' => $directory . '/' . $storedName,
    ];
  }
  private function beginJson():void{ob_start();header('Content-Type: application/json; charset=UTF-8');}
  private function jsonResult(bool $success,string $message,int $status=200,array $data=[]):void{if(ob_get_level()>0)ob_clean();http_response_code($status);echo json_encode(['success'=>$success,'message'=>$message,'data'=>$data,'errors'=>[]],JSON_UNESCAPED_UNICODE);if(ob_get_level()>0)ob_end_flush();}
  public function mediaFile()
  {
    if (!Auth::check()) exit;
    $id = (int)($_GET['id'] ?? 0);
    $row = DB::getInstance()->query(
      "SELECT attachment_path,attachment_mime,attachment_name FROM wallchat WHERE id=? AND type IN ('status','comment') AND is_deleted=0",
      [$id]
    )->fetch();
    $file = WallchatModel::attachmentFile($row['attachment_path'] ?? null);
    if ($file === null) {
      http_response_code(404);
      exit('Media tidak ditemukan');
    }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . $row['attachment_mime']);
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    $inline = str_starts_with($row['attachment_mime'], 'image/') || str_starts_with($row['attachment_mime'], 'video/');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''"
      . rawurlencode($row['attachment_name']));
    readfile($file);
    exit;
  }
  public function delete()
  {
    $this->beginJson();
    if (!Auth::check()) { $this->jsonResult(false, 'Sesi login tidak valid', 401); return; }
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $deleted = $id && (new WallchatModel())->deleteFromWall($id, (int)Auth::user()['id']);
    $this->jsonResult($deleted, $deleted ? 'Posting dihapus' : 'Anda tidak berhak menghapus posting ini', $deleted ? 200 : 403);
  }
}
