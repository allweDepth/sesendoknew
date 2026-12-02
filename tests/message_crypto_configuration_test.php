<?php
// Exercise production configuration loading in an isolated process and directory.
$root = sys_get_temp_dir() . '/sesendok-key-config-test-' . bin2hex(random_bytes(6));
mkdir($root . '/app/Services', 0700, true);
mkdir($root . '/config', 0700, true);
copy(__DIR__ . '/../app/Services/MessageCryptoService.php', $root . '/app/Services/MessageCryptoService.php');
$test = <<<'TEST'
<?php
require __DIR__ . '/app/Services/MessageCryptoService.php';
function check($ok, $label) { if (!$ok) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label."\n"; }
function config($value) { file_put_contents(__DIR__.'/config/messages.local.php', '<?php return '.var_export($value,true).';'); }
putenv('APP_MESSAGE_KEY');
$a=base64_encode(random_bytes(32));$b=base64_encode(random_bytes(32));
config(['active_key'=>$a,'previous_keys'=>[]]);
$s=new MessageCryptoService();$message=$s->encrypt('fixture');
putenv('SESENDOK_DB_PASSWORD=changed');
check((new MessageCryptoService())->decrypt($message['ciphertext'],$message['nonce'])==='fixture','file key ignores database credential changes');
putenv('APP_MESSAGE_KEY='.$b);
$t=new MessageCryptoService();
check($t->decrypt($message['ciphertext'],$message['nonce'])==='fixture','environment key rotation preserves file-key reads');
$new=$t->encrypt('new');
check((new MessageCryptoService($b))->decrypt($new['ciphertext'],$new['nonce'])==='new','environment key takes precedence for writes');
putenv('APP_MESSAGE_KEY');config(['active_key'=>$b,'previous_keys'=>[$a]]);
check((new MessageCryptoService())->decrypt($message['ciphertext'],$message['nonce'])==='fixture','previous_keys from file recover old messages');
foreach ([null, ['active_key'=>'bad'], ['active_key'=>$a,'previous_keys'=>'bad']] as $bad) {
 config($bad);$rejected=false;try { new MessageCryptoService(); } catch(RuntimeException $e) { $rejected=true; }
 check($rejected,'invalid key file fails closed');
}
TEST;
file_put_contents($root . '/test.php', $test);
try {
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/test.php'), $status);
    if ($status !== 0) throw new RuntimeException('Configuration tests failed');
} finally {
    foreach (['config/messages.local.php','app/Services/MessageCryptoService.php','test.php'] as $file) if (is_file($root.'/'.$file)) unlink($root.'/'.$file);
    foreach (['app/Services','app','config',''] as $dir) rmdir($root.($dir ? '/'.$dir : ''));
}
