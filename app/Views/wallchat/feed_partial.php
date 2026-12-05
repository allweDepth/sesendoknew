<?php $wallViewer = Auth::user() ?? []; ?>
<?php foreach($feeds as $feed):$theme=in_array($feed['theme']??'default',['default','ocean','sunset','forest','midnight'],true)?$feed['theme']:'default';?>
<?php $owner = (int)$feed['user_id'] === (int)($wallViewer['id'] ?? 0); ?>
<article class="social-post theme-<?= $theme ?>" data-id="<?= (int)$feed['id'] ?>">
 <header>
  <div class="social-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($feed['nama'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></div>
  <div><b><?= htmlspecialchars($feed['nama'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></b>
    <small><?= date('d M Y · H:i', strtotime($feed['created_at'])) ?><?= !empty($feed['updated_at']) ? ' · diedit' : '' ?></small>
  </div>
  <?php if (WallchatModel::canDeleteWall($wallViewer, $feed)): ?>
    <div class="post-actions">
      <?php if ($owner): ?>
        <button type="button" class="ui mini circular icon button btnEditFeed" aria-label="Edit posting"
          data-id="<?= (int)$feed['id'] ?>" data-content="<?= htmlspecialchars($feed['content'], ENT_QUOTES) ?>" data-theme="<?= $theme ?>" data-has-attachment="<?= $feed['attachment_path'] ? '1' : '0' ?>">
          <i class="edit icon" aria-hidden="true"></i>
        </button>
      <?php endif; ?>
      <button type="button" class="ui mini circular red icon button btnDeleteFeed" aria-label="Hapus posting" data-id="<?= (int)$feed['id'] ?>">
        <i class="trash icon" aria-hidden="true"></i>
      </button>
    </div>
  <?php endif; ?>
</header>
 <?php if ($feed['content'] !== ''): ?>
   <div class="post-copy"><?= nl2br(htmlspecialchars($feed['content'])) ?></div>
 <?php endif; ?>
 <?php if (!empty($feed['attachment_available'])):
   $media = htmlspecialchars(app_url('/wallchat/media?id=' . (int)$feed['id'] . '&v=' . substr(hash('sha256', $feed['attachment_path']), 0, 16)), ENT_QUOTES, 'UTF-8');
   $mime = $feed['attachment_mime'] ?? '';
 ?>
   <div class="post-media">
     <?php if (str_starts_with($mime, 'image/')): ?>
       <img src="<?= $media ?>" loading="lazy" alt="Media posting">
     <?php elseif (str_starts_with($mime, 'video/')): ?>
       <video src="<?= $media ?>" controls playsinline preload="metadata"></video>
     <?php else: ?>
       <a class="ui basic labeled icon button download-wall-file" href="<?= $media ?>"><i class="download icon" aria-hidden="true"></i><?= htmlspecialchars($feed['attachment_name'] ?? 'Lampiran') ?></a>
     <?php endif; ?>
   </div>
 <?php elseif (!empty($feed['attachment_path'])): ?>
   <p class="ui small message"><i class="paperclip icon" aria-hidden="true"></i>Lampiran tidak tersedia.</p>
 <?php endif; ?>
 <div class="post-meta"><span><i class="comment outline icon"></i><?= count($feed['comments']) ?> komentar</span></div>
 <div class="social-comments">
   <?php foreach ($feed['comments'] as $comment): ?>
     <div class="social-comment">
       <div class="mini-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($comment['nama'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></div>
       <div><b><?= htmlspecialchars($comment['nama'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></b><p><?= nl2br(htmlspecialchars($comment['content'])) ?></p></div>
       <?php if (WallchatModel::canDeleteWall($wallViewer, $comment)): ?>
         <div class="social-comment-actions">
           <?php if ((int)$comment['user_id'] === (int)($wallViewer['id'] ?? 0)): ?>
             <button type="button" class="ui mini basic icon button btnEditFeed" aria-label="Edit komentar" data-kind="comment"
               data-id="<?= (int)$comment['id'] ?>" data-content="<?= htmlspecialchars($comment['content'], ENT_QUOTES) ?>"><i class="edit icon" aria-hidden="true"></i></button>
           <?php endif; ?>
           <button type="button" class="ui mini red basic icon button btnDeleteFeed" aria-label="Hapus komentar" data-kind="comment"
             data-id="<?= (int)$comment['id'] ?>"><i class="trash icon" aria-hidden="true"></i></button>
         </div>
       <?php endif; ?>
     </div>
   <?php endforeach; ?>
 </div>
 <form class="ui form formComment" data-id="<?= (int)$feed['id'] ?>"><div class="ui fluid action input"><input name="content" maxlength="1000" placeholder="Tulis komentar…" aria-label="Tulis komentar"><button type="submit" class="ui basic icon button" title="Kirim komentar" aria-label="Kirim komentar"><i class="paper plane icon" aria-hidden="true"></i></button></div></form>
</article>
<?php endforeach;?><?php if(empty($feeds)):?><div class="ui placeholder segment"><div class="ui icon header"><i class="comments outline icon"></i>Belum ada posting. Mulai percakapan pertama.</div></div><?php endif;?>
