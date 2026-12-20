<?php
require __DIR__.'/../scripts/prepare_wallchat_restore.php';
if (getenv('SESENDOK_DB_SOCKET') !== '/tmp/mysql.sock') throw new RuntimeException('Local socket only');
$db = DB::getInstance();
foreach (['user_sesendok_biila', 'qa_user_sesendok_biila'] as $name) {
    $db->query("CREATE TEMPORARY TABLE $name (
        id INT PRIMARY KEY, username TEXT, email TEXT, password TEXT, disable INT, disable_login INT,
        private_messages_enabled INT, message_trusted_key TEXT, message_trusted_epoch INT,
        message_public_key TEXT, message_device_epoch INT, message_secondary_key TEXT,
        message_secondary_epoch INT, message_epoch_counter INT)");
}
foreach ([1,2,3,4] as $id) {
    $db->query("INSERT INTO user_sesendok_biila VALUES (?, 'test','qa','same',0,0,1,'T',1,'S',2,'S',2,2)",[$id]);
    $db->query("INSERT INTO qa_user_sesendok_biila VALUES (?, 'test','qa',?,0,?,1,?,1,?,1,NULL,NULL,1)",
        [$id,$id===2?'changed':'same',(int)($id===3),$id===4?'t':'T',$id===4?'t':'T']);
}
if (prepareWallchatRestore($db,'qa_') !== 1 || prepareWallchatRestore($db,'qa_') !== 0
    || (int)$db->query("SELECT id FROM qa_user_sesendok_biila WHERE message_public_key='S'")->fetchColumn() !== 1)
    throw new RuntimeException('Device preservation failed');
echo "PASS restore, idempotence, changed password, disabled login, different key\n";
