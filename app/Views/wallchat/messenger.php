<style>
  .ui.container.messenger-shell { width: min(100%, 1160px); margin: 0 auto; }
  .ui.segment.private-chat {
    --chat-border: #dae5ed;
    --chat-muted: #536b7d;
    --chat-ink: #18334c;
    display: grid;
    grid-template-columns: minmax(230px, 28%) minmax(0, 1fr);
    margin: 16px 0;
    padding: 0;
    min-height: 560px;
    background: #fff;
    color: var(--chat-ink);
    border: 1px solid var(--chat-border);
    border-radius: 18px;
    box-shadow: 0 12px 32px #162d4614;
  }

  .private-chat [hidden] { display: none !important; }
  .private-nav { min-width: 0; border-right: 1px solid var(--chat-border); }
  .private-nav-header, .private-chat-header { padding: 16px 18px; }
  .private-nav-header { display: grid; gap: 10px; }
  #privateDeviceModal .ui.checkbox { display: block; }
  .private-nav-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
  .private-nav-header .ui.button { margin: 0; }
  .private-nav-header .ui.header, .private-chat-header .ui.header { color: inherit; margin: 0; }
  .private-chat-header { display: flex; align-items: center; gap: 12px; background: #f5f9fc; min-height: 66px; }
  .private-chat-header .ui.header { min-width: 0; flex: 1; }
  .private-chat-header .sub.header { margin-top: 3px; }
  #privateChatTitle { display: block; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
  .private-chat-avatar {
    display: grid;
    place-items: center;
    flex: 0 0 36px;
    height: 36px;
    border-radius: 50%;
    background: #dfedf8;
    color: #234b74;
    font-weight: 700;
  }

  .private-nav-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
  .private-conversations { max-height: 52vh; overflow: auto; }
  .private-list-heading { margin: 0; padding: 10px 16px; background: #f5f9fc; color: var(--chat-muted); font-size: .86rem; }
  .private-chat-actions { margin-left: auto; display: flex; gap: 4px; flex: none; }
  .private-chat-actions .ui.button { margin: 0; }
  .private-sender { display: block; color: #215b83; margin: 0 0 5px; font-size: .88rem; }
  .private-social-list { display: grid; gap: 8px; max-height: 36vh; overflow-y: auto; }
  .private-social-row { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; border-bottom: 1px solid #dae5ed; padding: 8px 0; }
  .private-social-row > span { flex: 1 1 130px; overflow-wrap: anywhere; }
  #privateCallPanel[hidden], #privateCallPanel [hidden], .private-dialog [hidden] { display: none !important; }
  #privateCallPanel { position: fixed; bottom: 18px; right: 18px; width: min(380px, calc(100vw - 36px)); z-index: 999; margin: 0; border-radius: 14px; }
  .private-call-videos { display: grid; grid-template-columns: 2fr 1fr; gap: 8px; margin-bottom: 12px; }
  .private-call-videos video { width: 100%; background: #162d46; border-radius: 8px; }
  .private-call-buttons { display: flex; flex-wrap: wrap; gap: 5px; }
  .private-conversations .ui.button.private-conversation {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    min-height: 46px;
    margin: 0;
    border-radius: 0;
    color: inherit;
    text-align: left;
    border: 0;
    border-top: 1px solid var(--chat-border);
    background: #fff;
    cursor: pointer;
  }
  .private-conversations .ui.button.private-conversation:hover, .private-conversations .ui.button[aria-current="true"] { background: #eaf4fb; }
  .private-conversation-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .private-conversation-empty { padding: 4px 18px; color: var(--chat-muted); }
  .private-thread { min-width: 0; display: flex; flex-direction: column; background: #edf4f9; }
  .private-chat-log {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    gap: 12px;
    height: clamp(310px, 50vh, 550px);
    overflow: auto;
    padding: 18px;
    border-block: 1px solid var(--chat-border);
    background-image: radial-gradient(#d9e7f1 1px, transparent 1px);
    background-size: 22px 22px;
  }
  .private-empty {
    align-self: center;
    margin: auto;
    padding: 12px 16px;
    border-radius: 12px;
    background: #fff;
    color: var(--chat-muted);
    text-align: center;
  }

  .private-bubble {
    align-self: flex-start;
    max-width: min(84%, 560px);
    min-width: 94px;
    padding: 10px 13px;
    background: #fff;
    border: 1px solid var(--chat-border);
    border-radius: 4px 15px 15px 15px;
    overflow-wrap: anywhere;
  }
  .private-bubble.is-outgoing {
    align-self: flex-end;
    background: #dff2f3;
    border-color: #c3e3e7;
    border-radius: 15px 4px 15px 15px;
  }
  .private-bubble-text, #privateOnceContent { white-space: pre-wrap; overflow-wrap: anywhere; }
  .private-expiry { color: var(--chat-muted); font-size: .84rem; margin-top: 6px; }
  .private-expiry .private-expiry-caption { display: flex; align-items: center; }
  .private-expiry .ui.tiny.progress { margin: 4px 0 0; }
  .private-expiry .ui.tiny.progress .bar { min-width: 0; transition: width .25s linear; }
  .private-bubble-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 5px; color: var(--chat-muted); font-size: 12px; }
  .private-bubble-meta .ui.button { margin: 0 0 0 auto; padding: 5px 7px; }
  .private-bubble-meta .ui.button i { margin: 0; }
  .private-composer { padding: 13px 16px; background: #fff; }
  .private-composer .private-tools { display: flex; align-items: end; gap: 10px; flex-wrap: wrap; }
  .private-composer .private-tools .field { flex: 1 1 185px; margin: 0; min-width: 0; }
  .private-composer .private-tools .ui.button { margin: 0; }
  .private-composer .private-file-input input { min-width: 0; text-overflow: ellipsis; }
  .private-nav-actions .ui.button { min-width: 0; text-align: left; }
  .private-chat .private-tools .ui.dropdown { min-width: 0; }
  #privateRecipientEmpty { margin-top: .7rem; }
  #privateChatFeedback { margin: 10px 16px; }
  #privateOnceContent { max-height: 55vh; overflow: auto; }

  @media (max-width: 760px) {
    .ui.segment.private-chat { grid-template-columns: minmax(0, 1fr); }
    .private-nav { border-right: 0; border-bottom: 1px solid var(--chat-border); }
    .private-nav-header { padding: 12px; }
    .private-conversations { max-height: 128px; }
    .private-chat-log { padding: 12px; }
    .private-bubble { max-width: 92%; }
  }

</style>
<div class="ui container messenger-shell">
  <section class="ui segment private-chat" id="inboxView"
    data-user-id="<?= (int)$_SESSION['user']['id'] ?>"
    data-expiry-labels="<?= htmlspecialchars(json_encode(WallchatModel::PRIVATE_EXPIRY_OPTIONS), ENT_QUOTES, 'UTF-8') ?>"
    aria-label="Pesan pribadi">
    <aside class="private-nav">
      <div class="private-nav-header">
        <div class="private-nav-title">
          <h3 class="ui header">Percakapan</h3>
          <button type="button" class="ui small basic icon button" id="btnPrivateDevice" title="Pengaturan perangkat" aria-label="Pengaturan perangkat"><i class="shield alternate icon" aria-hidden="true"></i></button>
        </div>
        <div class="private-nav-actions">
          <button type="button" class="ui small basic labeled icon button" id="btnPrivateFriends"><i class="user friends icon" aria-hidden="true"></i>Teman <span id="privateInviteCount"></span></button>
          <button type="button" class="ui small basic labeled icon button" id="btnPrivateGroup"><i class="users icon" aria-hidden="true"></i>Buat grup</button>
        </div>
      </div>
      <nav class="private-conversations" id="privateConversations" aria-label="Percakapan">
        <p class="private-conversation-empty">Memuat percakapan…</p>
      </nav>
    </aside>
    <div class="private-thread">
      <header class="private-chat-header">
        <span class="private-chat-avatar" id="privateChatAvatar" aria-hidden="true"><i class="comments outline icon"></i></span>
        <h3 class="ui header"><span id="privateChatTitle">Percakapan</span>
          <span class="sub header"><i class="lock icon" aria-hidden="true"></i>Pesan teks terenkripsi</span>
        </h3>
        <div class="private-chat-actions" id="privateCallActions">
          <button type="button" class="ui small basic icon button" data-call="audio" title="Panggilan suara" aria-label="Panggilan suara" hidden><i class="phone icon" aria-hidden="true"></i></button>
          <button type="button" class="ui small basic icon button" data-call="video" title="Panggilan video" aria-label="Panggilan video" hidden><i class="video icon" aria-hidden="true"></i></button>
          <button type="button" class="ui small primary icon button" id="btnComposePrivate" title="Pesan baru" aria-label="Pesan baru"><i class="edit icon" aria-hidden="true"></i></button>
        </div>
      </header>
      <div class="private-chat-log" id="privateChatLog" role="log" aria-label="Riwayat pesan" tabindex="0">
        <p class="private-empty">Pilih percakapan atau mulai pesan baru.</p>
      </div>
      <p class="ui small negative message" id="privateChatFeedback" role="status" hidden></p>
      <p class="private-conversation-empty" id="privateReadOnly" hidden>Tambahkan pengguna ini sebagai teman untuk mengirim pesan baru.</p>
      <form class="ui form private-composer" id="formPrivateMessage" enctype="multipart/form-data" autocomplete="off" hidden>
        <input type="hidden" name="receiver_id">
        <div class="field">
          <label for="privateMessageText">Pesan</label>
          <textarea id="privateMessageText" name="content" rows="2" maxlength="5000" required placeholder="Tulis pesan…"></textarea>
        </div>
        <div class="private-tools">
          <div class="field" id="privateExpiryField">
            <label id="privateExpiryLabel">Pesan menghilang</label>
            <div class="ui fluid selection dropdown" id="privateExpiry" role="combobox" aria-haspopup="listbox"
              aria-expanded="false" aria-labelledby="privateExpiryLabel" aria-controls="privateExpiryMenu"
              aria-describedby="privateExpiryHint">
              <input type="hidden" name="expire_after_read" value="none">
              <i class="dropdown icon" aria-hidden="true"></i>
              <div class="text">Tidak pernah</div>
              <div class="menu" id="privateExpiryMenu" role="listbox" aria-labelledby="privateExpiryLabel">
                <?php foreach (WallchatModel::PRIVATE_EXPIRY_OPTIONS as $value => $label): ?>
                  <div class="item" role="option" data-value="<?= htmlspecialchars((string)$value) ?>"><?= htmlspecialchars($label) ?></div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <div class="field" id="privateAttachmentField">
            <label for="privateAttachmentName">Lampiran (maks. 3 MB)</label>
            <input id="privateAttachment" type="file" name="file" hidden
              accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,.pdf,.docx,.xlsx">
            <div class="ui fluid action input private-file-input">
              <input type="text" readonly id="privateAttachmentName" placeholder="Pilih lampiran" tabindex="-1">
              <button type="button" id="btnAttachPrivate" class="ui basic icon button" title="Pilih lampiran" aria-label="Pilih lampiran">
                <i class="paperclip icon" aria-hidden="true"></i>
              </button>
            </div>
          </div>
          <p id="privateExpiryHint" class="field" hidden>Timer dimulai saat penerima membaca pesan. Lampiran ikut terhapus.</p>
          <button type="submit" class="ui primary labeled icon button"><i class="send icon" aria-hidden="true"></i>Kirim</button>
        </div>
      </form>
    </div>
  </section>
</div>
<div class="ui small modal workspace-notice-modal" id="privateDeviceModal" role="dialog" aria-labelledby="privateDeviceTitle">
  <div class="header" id="privateDeviceTitle">Perangkat Pesan Pribadi</div>
  <div class="content">
    <p id="privateDeviceStatus" role="status"></p>
    <form class="ui form" id="privateDevicePreferences">
      <div class="field ui toggle checkbox">
        <input type="checkbox" id="privateDeviceEnabled" name="enabled">
        <label for="privateDeviceEnabled">Aktifkan Pesan Pribadi dan panggilan</label>
      </div>
      <button type="submit" class="ui primary labeled icon button"><i class="save icon" aria-hidden="true"></i>Simpan pengaturan</button>
    </form>
    <form class="ui form" id="privateDeviceReplacement" style="margin-top:1.5rem" hidden>
      <p>Aktifkan perangkat ini untuk mengirim pesan baru dan melakukan panggilan. Riwayat sebelumnya tetap dibuka dari perangkat tepercaya.</p>
      <button type="submit" class="ui primary labeled icon button"><i class="mobile alternate icon" aria-hidden="true"></i>Gunakan perangkat ini</button>
    </form>
    <form class="ui form" id="privateDeviceRestore" style="margin-top:1.5rem" hidden>
      <p>Aktifkan kembali pengiriman pesan dan panggilan dari perangkat tepercaya ini.</p>
      <button type="submit" class="ui primary labeled icon button"><i class="shield alternate icon" aria-hidden="true"></i>Jadikan perangkat aktif</button>
    </form>
    <div id="privateHistoryCode" class="ui small message" hidden>
      <p>Kode perangkat ini untuk persetujuan riwayat</p>
      <code id="privateHistoryCodeValue"></code>
    </div>
    <form class="ui form" id="privateHistoryTransfer" style="margin-top:1.5rem" hidden>
      <div class="field">
        <label for="privateHistoryTransferCode">Kode dari perangkat aktif</label>
        <p>Pindahkan riwayat dari perangkat tepercaya ini ke perangkat yang menampilkan kode. Kunci privat tetap di browser ini.</p>
        <input id="privateHistoryTransferCode" name="code" type="text" autocomplete="off" autocapitalize="characters"
          spellcheck="false" maxlength="24" required>
      </div>
      <button type="submit" class="ui primary labeled icon button"><i class="exchange alternate icon" aria-hidden="true"></i>Setujui pemindahan riwayat</button>
    </form>
    <p class="ui small message" id="privateDeviceFeedback" role="status" hidden></p>
  </div>
  <div class="actions">
    <button type="button" class="ui deny labeled icon button"><i class="times icon" aria-hidden="true"></i>Tutup</button>
  </div>
</div>

<div class="ui small modal private-dialog" id="modalPrivateMessage">
  <div class="header">Pesan baru</div>
  <div class="content">
    <form class="ui form" id="formPrivateRecipient">
      <div class="required field">
        <label id="privateRecipientLabel">Teman</label>
        <div class="ui fluid search selection dropdown" id="privateRecipient" role="combobox" aria-haspopup="listbox"
          aria-expanded="false" aria-labelledby="privateRecipientLabel" aria-controls="privateRecipientMenu">
          <input type="hidden" name="peer">
          <input type="text" class="search" autocomplete="off" aria-label="Cari teman">
          <i class="dropdown icon" aria-hidden="true"></i>
          <div class="default text">Pilih teman</div>
          <div class="menu" id="privateRecipientMenu" role="listbox" aria-labelledby="privateRecipientLabel"></div>
        </div>
        <p id="privateRecipientEmpty" hidden>Daftar ini diisi setelah undangan pertemanan diterima.</p>
      </div>
    </form>
  </div>
  <div class="actions">
    <button type="button" class="ui deny labeled icon button"><i class="times icon" aria-hidden="true"></i>Batal</button>
    <button type="submit" form="formPrivateRecipient" class="ui primary labeled icon button"><i class="comments outline icon" aria-hidden="true"></i>Buka percakapan</button>
  </div>
</div>
<div class="ui small modal private-dialog" id="privateFriendsModal">
  <div class="header">Teman dan undangan</div>
  <div class="content">
    <form class="ui form" id="privateAddFriend">
      <div class="field">
        <label for="privateFriendUsername">Username teman</label>
        <input id="privateFriendUsername" name="username" required maxlength="190" placeholder="Masukkan username yang tepat" autocomplete="off">
      </div>
      <button type="submit" class="ui primary labeled icon button"><i class="user plus icon" aria-hidden="true"></i>Kirim undangan</button>
    </form>
    <p class="ui small message" id="privateFriendFeedback" role="status" hidden></p>
    <h4 class="ui dividing header">Undangan masuk</h4>
    <div id="privateFriendRequests" class="private-social-list"></div>
    <h4 class="ui dividing header">Teman</h4>
    <div id="privateFriendList" class="private-social-list"></div>
  </div>
  <div class="actions"><button type="button" class="ui deny labeled icon button"><i class="times icon" aria-hidden="true"></i>Tutup</button></div>
</div>
<div class="ui small modal private-dialog" id="privateGroupModal">
  <div class="header">Buat grup</div>
  <div class="content">
    <form class="ui form" id="privateCreateGroup">
      <div class="required field">
        <label for="privateGroupName">Nama grup</label>
        <input id="privateGroupName" name="name" required maxlength="80">
      </div>
      <fieldset class="grouped fields">
        <legend>Undang 1–11 teman</legend>
        <div id="privateGroupFriends" class="private-social-list"></div>
      </fieldset>
      <p class="ui small negative message" id="privateGroupFeedback" role="status" hidden></p>
    </form>
  </div>
  <div class="actions">
    <button type="button" class="ui deny labeled icon button"><i class="times icon" aria-hidden="true"></i>Batal</button>
    <button type="submit" form="privateCreateGroup" class="ui primary labeled icon button"><i class="users icon" aria-hidden="true"></i>Buat grup</button>
  </div>
</div>
<section class="ui segment" id="privateCallPanel" aria-label="Panggilan" hidden>
  <h4 class="ui header" id="privateCallTitle"></h4>
  <p id="privateCallStatus" role="status"></p>
  <div class="private-call-videos" id="privateCallVideos" hidden>
    <video id="privateRemoteVideo" autoplay playsinline aria-label="Video lawan bicara"></video>
    <video id="privateLocalVideo" autoplay playsinline muted aria-label="Video Anda"></video>
  </div>
  <audio id="privateRemoteAudio" autoplay></audio>
  <div class="private-call-buttons">
    <button type="button" class="ui small positive labeled icon button" id="privateCallAccept" hidden><i class="phone icon" aria-hidden="true"></i>Terima</button>
    <button type="button" class="ui small basic labeled icon button" id="privateCallPlay" hidden><i class="volume up icon" aria-hidden="true"></i>Putar audio</button>
    <button type="button" class="ui small basic labeled icon button" id="privateCallMute" hidden><i class="microphone slash icon" aria-hidden="true"></i><span>Matikan mikrofon</span></button>
    <button type="button" class="ui small basic labeled icon button" id="privateCallCamera" hidden><i class="video slash icon" aria-hidden="true"></i><span>Matikan kamera</span></button>
    <button type="button" class="ui small red labeled icon button" id="privateCallEnd"><i class="phone slash icon" aria-hidden="true"></i><span>Akhiri</span></button>
  </div>
</section>
<div class="ui small modal workspace-notice-modal" id="privateOnceModal">
  <div class="header"><i class="clock outline icon" aria-hidden="true"></i>Pesan sekali baca</div>
  <div class="content">
    <div id="privateOnceContent"></div>
    <a id="privateOnceAttachment" class="ui small basic labeled icon button" hidden>
      <i class="paperclip icon" aria-hidden="true"></i><span>Unduh lampiran</span>
    </a>
  </div>
  <div class="actions"><button type="button" class="ui deny primary labeled icon button"><i class="times icon" aria-hidden="true"></i>Tutup</button></div>
</div>
