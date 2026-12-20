const { webcrypto } = require('node:crypto');
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');
const path = require('node:path');

(async () => {
  const rsa = {name: 'RSA-OAEP', hash: 'SHA-256'};
  const pair = await webcrypto.subtle.generateKey({
    ...rsa, modulusLength: 3072, publicExponent: new Uint8Array([1,0,1])
  }, false, ['encrypt','decrypt']);
  const jwk = await webcrypto.subtle.exportKey('jwk', pair.publicKey);
  const php = (body, input) => JSON.parse(execFileSync('php', [
    '-d','disable_functions=proc_open,exec,shell_exec,system,passthru','-r',
    `require 'app/Services/WallchatDeviceService.php';
     class DB {
       public array $row;
       function query($sql, $params) {return $this;}
       function fetch() {return $this->row;}
     }
     $db=new DB;
     $service=new WallchatDeviceService($db);
     $input=json_decode(stream_get_contents(STDIN),true);
     $key=WallchatDeviceService::publicKey(json_encode($input['jwk']));
     $db->row=['id'=>7,'message_device_epoch'=>2,'message_trusted_epoch'=>0,
       'message_public_key'=>json_encode($key),'private_messages_enabled'=>1];
     $_SESSION=$input['session']??[];
     `+body
  ], {cwd:path.join(__dirname,'..'), input:JSON.stringify({jwk,...input}), encoding:'utf8'}));
  const [challenge,session]=php('echo json_encode([$service->challenge(7,$key),$_SESSION]);');
  const proof=await webcrypto.subtle.decrypt(rsa,pair.privateKey,Buffer.from(challenge,'base64'));
  const nonce=Buffer.from(proof).toString();
  assert.match(nonce,/^[a-f0-9]{64}$/);
  const result=php(`
    $ok=$service->verify(7,$input['nonce']);
    $verified=$service->verified($db->row);
    $replay=$service->verify(7,$input['nonce']);
    $db->row['message_public_key']=null;
    $stale=$service->verified($db->row);
    $_SESSION=$input['session'];
    echo json_encode([$ok,$verified,$replay,$stale,$service->verify(7,$input['nonce'])]);`,{session,nonce});
  assert.deepEqual(result,[true,true,false,false,false]);
  console.log('PASS WebCrypto, no shell, one-time proof, restored account with changed key');
})().catch(e=>{console.error(e);process.exitCode=1});
