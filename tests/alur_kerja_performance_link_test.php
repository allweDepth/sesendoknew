<?php
require_once __DIR__.'/../app/Services/BizagiWorkflow.php';

$archive = BizagiWorkflow::create('Uji Tautan Pohon Kinerja');
$canvas = BizagiWorkflow::read($archive)[0];
$nodeId = '11111111-1111-4111-8111-111111111111';
$changes = [
  0 => [
    0 => [
      ['action'=>'addNode','id'=>$nodeId,'kind'=>'task','owner'=>$canvas['owners'][0]['id'],
        'name'=>'Aktivitas uji','docs'=>'','box'=>[100,100,120,60],'lane'=>''],
      ['action'=>'properties','id'=>$nodeId,'name'=>'Aktivitas uji','performanceTreeId'=>'42'],
    ],
  ],
];

$archive = BizagiWorkflow::patch($archive, $changes);
$canvas = BizagiWorkflow::read($archive)[0];
$matches = array_values(array_filter($canvas['nodes'], static fn($item) => $item['id'] === $nodeId));
$node = $matches[0] ?? [];
if (($node['performanceTreeId'] ?? '') !== '42') {
  throw new RuntimeException('Tautan Pohon Kinerja tidak bertahan setelah serialisasi BPM.');
}

$archive = BizagiWorkflow::patch($archive, [0 => [0 => [
  ['action'=>'properties','id'=>$nodeId,'name'=>'Aktivitas uji','performanceTreeId'=>''],
]]]);
$canvas = BizagiWorkflow::read($archive)[0];
$matches = array_values(array_filter($canvas['nodes'], static fn($item) => $item['id'] === $nodeId));
$node = $matches[0] ?? [];
if (($node['performanceTreeId'] ?? '') !== '') {
  throw new RuntimeException('Tautan Pohon Kinerja tidak dapat dilepas.');
}

try {
  BizagiWorkflow::patch($archive, [0 => [0 => [
    ['action'=>'properties','id'=>$nodeId,'name'=>'Aktivitas uji','performanceTreeId'=>'42 OR 1=1'],
  ]]]);
  throw new RuntimeException('ID Pohon Kinerja yang tidak valid tidak ditolak.');
} catch (InvalidArgumentException) {
}

echo "Alur Kerja performance tree link passed.\n";
