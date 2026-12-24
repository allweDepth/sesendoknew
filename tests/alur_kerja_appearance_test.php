<?php

require_once __DIR__.'/../app/Services/WorkflowAppearance.php';

$document = new DOMDocument();
$document->loadXML('<Transition><ExtendedAttributes/><ConnectorGraphicsInfos><ConnectorGraphicsInfo><Formatting/></ConnectorGraphicsInfo></ConnectorGraphicsInfos></Transition>');
$item = $document->documentElement;
$graphics = $item->getElementsByTagName('ConnectorGraphicsInfo')->item(0);
$formatting = $graphics->getElementsByTagName('Formatting')->item(0);
$expected = [
  'arrowPosition' => 'custom',
  'arrowSide' => 'bottom',
  'arrowFraction' => 27.5,
  'arrowShape' => 'stealth',
  'arrowOutline' => 'dot',
  'arrowOutlineWidth' => 1.25,
  'lineJumps' => false,
];

WorkflowAppearance::write($item, $graphics, $formatting, $expected);
$actual = WorkflowAppearance::read($item, $graphics);
if ($actual !== $expected) {
  throw new RuntimeException('Connector appearance did not survive XML serialization.');
}

try {
  WorkflowAppearance::write($item, $graphics, $formatting, ['arrowPosition' => 'unsupported']);
  throw new RuntimeException('Unsupported arrow positions must be rejected.');
} catch (InvalidArgumentException) {
}

echo "Alur Kerja appearance serialization passed.\n";
