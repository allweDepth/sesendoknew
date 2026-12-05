<style>
  .wall-shell {
    max-width: 1040px !important
  }

  .wall-hero {
    background: linear-gradient(135deg, #162d46, #2185d0);
    color: #fff;
    border-radius: 18px;
    padding: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center
  }

  .social-post {
    background: #fff;
    border: 1px solid #e4ebf1;
    border-radius: 16px;
    padding: 18px;
    margin-top: 16px;
    box-shadow: 0 8px 28px rgba(22, 45, 70, .07)
  }

  .ui.modal.wall-post-modal { overflow: visible; border-top: 3px solid var(--workspace-accent); }
  .wall-post-modal [hidden] { display: none !important; }
  .wall-post-modal .wall-post-tools.two.fields { align-items: flex-start; }
  #wallAttachmentHint { display: block; margin-top: 6px; }
  .wall-hero { gap: 16px; }
  .wall-hero > .ui.button { flex: none; margin: 0; }
  .social-comment-actions { display: flex; gap: 4px; margin-inline-start: auto; }
  .social-comment-actions .ui.button { margin: 0; }
  #wallEditPreview, .wall-file-preview.ui.segment { background: var(--workspace-bg); color: var(--workspace-text); border-color: var(--workspace-line); }
  .wall-edit-file-actions { display: flex; flex-wrap: wrap; gap: 6px; }
  .wall-edit-file-actions > .ui.button { margin: 0; }
  .wall-edit-file-status { margin-top: 6px; color: var(--workspace-muted); overflow-wrap: anywhere; }
  #wallEditPreview:empty { display: none; }
  #wallEditPreview.is-pending-removal { opacity: .55; }
  #wallEditPreview img, #wallEditPreview video { display: block; max-width: 100%; max-height: 240px; margin: 0 auto; border-radius: 8px; }
  .wall-file-preview { margin: 0 0 14px; }
  .wall-file-preview img, .wall-file-preview video { display: block; max-width: 100%; max-height: 240px; margin: 10px 0; border-radius: 8px; }
  .wall-file-preview .wall-file-info { display: flex; align-items: center; gap: 8px; overflow-wrap: anywhere; }
  .wall-file-preview .wall-file-info button { margin-inline-start: auto; }

  .social-avatar,
  .mini-avatar {
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: linear-gradient(135deg, #2185d0, #00b5ad);
    color: #fff;
    font-weight: 700
  }

  .social-avatar {
    width: 44px;
    height: 44px
  }

  .mini-avatar {
    width: 30px;
    height: 30px;
    flex: none
  }

  .social-post header {
    display: flex;
    gap: 11px;
    align-items: center
  }

  .social-post header small {
    display: block;
    color: #718096;
    margin-top: 3px
  }

  .post-actions {
    margin-left: auto
  }

  .post-copy {
    font-size: 1.08rem;
    line-height: 1.65;
    margin: 16px 0
  }

  .post-media img,
  .post-media video {
    width: 100%;
    max-height: 520px;
    object-fit: contain;
    border-radius: 12px;
    background: #0e1720
  }

  .post-meta {
    border-top: 1px solid #edf1f5;
    border-bottom: 1px solid #edf1f5;
    padding: 9px 0;
    color: #68778a
  }

  .social-comment {
    display: flex;
    gap: 9px;
    margin: 12px 0
  }

  .social-comment>div:last-child {
    background: #f3f6f9;
    border-radius: 14px;
    padding: 8px 12px
  }

  .social-comment p {
    margin: 3px 0
  }

  .theme-ocean { --wall-accent: #2185d0; --wall-tint: #ecf7ff; --wall-glow: #b5def5; }
  .theme-sunset { --wall-accent: #c65316; --wall-tint: #fff4ed; --wall-glow: #ffcbb0; }
  .theme-forest { --wall-accent: #2f815b; --wall-tint: #edf8f0; --wall-glow: #bce7ca; }
  .theme-midnight { --wall-accent: #6d55bd; --wall-tint: #f4efff; --wall-glow: #d9cdfb; }

  .social-post {
    border-top: 4px solid var(--wall-accent, #d1e0ed);
    background: radial-gradient(ellipse at 100% 0, var(--wall-glow, transparent), transparent 58%),
      linear-gradient(var(--wall-tint, #fff), #fff 230px);
  }
  .social-post .social-avatar { background: var(--wall-accent, #26689e); }
  .social-post .post-media img, .social-post .post-media video { box-shadow: 0 6px 20px #162d4629; }
  .social-post .post-media a.download-wall-file { max-width: 100%; overflow-wrap: anywhere; text-align: left; }
  .social-post [hidden] { display: none !important; }

</style>
<div class="ui container wall-shell">
  <div id="wallView">
    <section class="wall-hero">
      <div><small>RUANG KOLABORASI OPD</small>
        <h2><i class="comments icon"></i> Wall</h2>
        <p>Bagikan kabar pekerjaan dan media kepada tim OPD.</p>
      </div>
      <button type="button" class="ui inverted icon button" id="openComposer" aria-haspopup="dialog" aria-controls="wallPostModal"
        title="Buat posting" aria-label="Buat posting"><i class="edit outline icon" aria-hidden="true"></i></button>
    </section>
    <main id="feedContainer"><?php include __DIR__ . '/feed_partial.php'; ?></main>
  </div>
</div>
<div class="ui small modal workspace-notice-modal wall-post-modal" id="wallPostModal" role="dialog" aria-labelledby="wallPostTitle">
  <div class="header" id="wallPostTitle">Buat posting</div>
  <div class="content">
      <form class="ui form" id="formPost" enctype="multipart/form-data">
        <div class="field">
          <label for="wallPostText">Isi posting</label>
          <textarea id="wallPostText" name="content" maxlength="5000" rows="3" placeholder="Bagikan kabar kegiatan…"></textarea>
        </div>
        <div class="ui segment wall-file-preview" id="wallFilePreview" hidden>
          <div class="wall-file-info">
            <i class="paperclip icon" aria-hidden="true"></i><span id="wallFileName"></span>
            <button type="button" class="ui mini basic icon button" id="removeWallFile" aria-label="Lepas lampiran" title="Lepas lampiran"><i class="times icon" aria-hidden="true"></i></button>
          </div>
          <img id="wallPreviewImage" alt="Pratinjau gambar" hidden>
          <video id="wallPreviewVideo" controls playsinline preload="metadata" aria-label="Pratinjau video" hidden></video>
        </div>
        <div class="two fields wall-post-tools">
          <div class="field">
            <label for="wallPostTheme">Tema</label>
            <select id="wallPostTheme" class="ui fluid selection dropdown" name="theme">
              <option value="ocean">Ocean (biru)</option><option value="default">Minimal</option>
              <option value="sunset">Sunset</option><option value="forest">Forest</option><option value="midnight">Midnight</option>
            </select>
          </div>
          <div class="field">
            <label for="wallPostFile">Gambar, video, atau dokumen</label>
            <input type="file" id="wallPostFile" name="file" hidden aria-describedby="wallAttachmentHint"
              accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,.pdf,.docx,.xlsx">
            <button type="button" class="ui basic labeled icon button" id="chooseWallFile" aria-describedby="wallAttachmentHint"><i class="paperclip icon" aria-hidden="true"></i>Pilih lampiran</button>
            <small id="wallAttachmentHint">JPG, PNG, WebP, MP4, WebM, PDF, DOCX, atau XLSX · maks. 3 MB</small>
          </div>
        </div>
        <p class="ui small negative message" id="wallPostFeedback" role="status" hidden></p>
      </form>
  </div>
  <div class="actions">
    <button type="button" class="ui cancel labeled icon button"><i class="times icon" aria-hidden="true"></i>Batal</button>
    <button type="submit" form="formPost" class="ui primary labeled icon button" id="publishWallPost"><i class="paper plane icon" aria-hidden="true"></i>Publikasikan</button>
  </div>
</div>
<div class="ui small modal workspace-notice-modal wall-post-modal" id="editPostModal" role="dialog" aria-labelledby="wallEditTitle">
  <div class="header" id="wallEditTitle">Edit posting</div>
  <div class="content">
    <form class="ui form" id="editPostForm" enctype="multipart/form-data">
      <input type="hidden" name="id">
      <div class="field">
        <label for="wallEditText">Isi posting</label>
        <textarea id="wallEditText" name="content" maxlength="5000" rows="3"></textarea>
      </div>
      <div class="field" id="wallEditThemeField">
        <label for="wallEditTheme">Tema</label>
        <select id="wallEditTheme" class="ui fluid selection dropdown" name="theme">
          <option value="ocean">Ocean (biru)</option><option value="default">Minimal</option>
          <option value="sunset">Sunset</option><option value="forest">Forest</option><option value="midnight">Midnight</option>
        </select>
      </div>
      <div id="wallEditAttachment" class="field" hidden>
        <label id="wallEditAttachmentLabel">Lampiran</label>
        <input type="file" id="wallEditFile" name="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,.pdf,.docx,.xlsx" hidden>
        <input type="hidden" name="remove_attachment" value="0">
        <div id="wallEditPreview" class="ui segment" aria-labelledby="wallEditAttachmentLabel"></div>
        <div class="wall-edit-file-actions">
          <button type="button" class="ui basic labeled icon button" id="chooseWallEditFile"><i class="paperclip icon" aria-hidden="true"></i><span>Pilih lampiran</span></button>
          <button type="button" class="ui red basic labeled icon button" id="removeWallEditFile"><i class="trash alternate outline icon" aria-hidden="true"></i>Hapus lampiran</button>
          <button type="button" class="ui basic labeled icon button" id="resetWallEditFile" hidden><i class="undo icon" aria-hidden="true"></i>Batalkan perubahan lampiran</button>
        </div>
        <p class="wall-edit-file-status" id="wallEditFileStatus" role="status">Maks. 3 MB</p>
      </div>
    </form>
    <p id="wallEditFeedback" class="ui small negative message" role="status" hidden></p>
  </div>
  <div class="actions">
    <button type="button" class="ui cancel labeled icon button"><i class="times icon" aria-hidden="true"></i>Batal</button>
    <button type="submit" form="editPostForm" class="ui primary labeled icon button" id="savePostEdit"><i class="save icon" aria-hidden="true"></i>Simpan</button>
  </div>
</div>
