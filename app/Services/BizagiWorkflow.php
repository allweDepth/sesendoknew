<?php

require_once __DIR__.'/WorkflowAppearance.php';

final class BizagiWorkflow
{
  public const MAX_BYTES = 3 * 1024 * 1024;
  private const MAX_XML = 8 * 1024 * 1024;
  private const MAX_DIAGRAMS = 512;
  private const MAX_CANVASES = 768;
  private const MAX_PROJECT_XML = 48 * 1024 * 1024;
  private const XPDL = 'http://www.wfmc.org/2009/XPDL2.2';
  private const TOOL = 'BizAgi_Process_Modeler';
  private const TYPES = ['start', 'end', 'event', 'task', 'user', 'service', 'exclusive', 'parallel', 'inclusive', 'subprocess'];

  private const TASKS = ['task' => '', 'user' => 'TaskUser', 'service' => 'TaskService', 'manual' => 'TaskManual',
    'script' => 'TaskScript', 'send' => 'TaskSend', 'receive' => 'TaskReceive', 'rule' => 'TaskBusinessRule'];
  private const ARTIFACTS = ['group' => 'Group', 'phase' => 'Group', 'annotation' => 'Annotation'];
  private const EXTRA_LINKS = ['DataInputAssociation', 'DataOutputAssociation', 'Dependency', 'DiagramConnector'];

  public static function create(string $title): string
  {
    $package = self::uuid();
    $process = self::uuid();
    $pool = self::uuid();
    $date = gmdate('Y-m-d\TH:i:s\Z');
    $ns = self::XPDL;
    $xml = self::xml(<<<XML
<Package xmlns="$ns" Id="$package" Name="" OnlyOneProcess="false">
  <PackageHeader><XPDLVersion>2.2</XPDLVersion><Vendor>Bizagi Process Modeler.</Vendor><Created>$date</Created><ModificationDate>$date</ModificationDate><Description/><Documentation/><CreationVersion>3.1.0.011</CreationVersion><Version>3.1.0.011</Version><Modifications/></PackageHeader>
  <RedefinableHeader><Author/><Version>1.0</Version><Countrykey>ID</Countrykey></RedefinableHeader>
  <ExternalPackages/>
  <Pools><Pool Id="$pool" Name="Proses Utama" Process="$process" BoundaryVisible="false"><Lanes/></Pool></Pools>
  <WorkflowProcesses><WorkflowProcess Id="$process" Name="Proses Utama">
    <ProcessHeader><Created>$date</Created><Description/></ProcessHeader>
    <RedefinableHeader><Author/><Version/><Countrykey>ID</Countrykey></RedefinableHeader>
    <ActivitySets/><DataInputOutputs/><Activities/><Transitions/><ExtendedAttributes/>
  </WorkflowProcess></WorkflowProcesses>
  <ExtendedAttributes/>
</Package>
XML);
    $root = $xml->documentElement;
    $root->setAttribute('Name', $title);
    self::writeBox(self::children(self::child($root, 'Pools'), 'Pool')[0], [0, 0, 900, 420]);
    $diagram = self::zip(null, static function (ZipArchive $zip) use ($xml, $ns) {
      self::put($zip, 'Diagram.xml', $xml->saveXML());
      self::put($zip, 'Actions.xml', '<Actions xmlns="'.$ns.'"/>');
      self::put($zip, 'ExtendedAttributeValues.xml', '<ExtendedAttributes xmlns="'.$ns.'"/>');
    }, true);
    return self::zip(null, static function (ZipArchive $zip) use ($package, $diagram, $date, $ns) {
      self::put($zip, 'ModelInfo.xml', '<BizAgiModelInfo FilePersistenceVersion="5" CreationVersion="3.1.0.011" ModifiedVersion="3.1.0.011" ModifiedDate="'.$date.'" IsInCollaboration="false"/>');
      self::put($zip, 'Preferences.bpp', '<ProjectPreferences><VersionFile version="3"/></ProjectPreferences>');
      self::put($zip, 'Participants.xml', '<Participants xmlns="'.$ns.'"/>');
      self::put($zip, 'Users/Default/UserPreferences.xml', '<UserPreferences><OpenedItems><ModelItem ItemType="Diagram" DiagramId="'.$package.'" IsSelected="true"/></OpenedItems></UserPreferences>');
      self::put($zip, $package.'.diag', $diagram);
    }, true);
  }

  public static function read(string $archive, bool $includeSimulation = false): array
  {
    return self::zip($archive, static function (ZipArchive $project) use ($includeSimulation) {
      $diagrams = [];
      $elementCount = 0;
      $xmlBytes = 0;
      foreach (self::diagramPaths($project) as $index => $path) {
        $package = self::zip(self::get($project, $path), static function (ZipArchive $diagram) use ($index, $includeSimulation, &$xmlBytes) {
          $xmlBytes += (int)($diagram->statName('Diagram.xml', ZipArchive::FL_NOCASE)['size'] ?? 0);
          $xmlBytes += (int)($diagram->statName('BPSimData.xml', ZipArchive::FL_NOCASE)['size'] ?? 0);
          if ($xmlBytes > self::MAX_PROJECT_XML) self::invalid('Total XML dalam paket melebihi 48 MB.');
          $root = self::package($diagram);
          $views = self::views($root);
          $data = [];
          foreach ($views as $view => $containers) {
            $owner = $containers[0] ?? $root;
            $title = $view === 0 ? $root->getAttribute('Name') : ($owner->getAttribute('Name') ?: $owner->getAttribute('Id'));
            $data[] = self::canvas($root, $containers, $view === 0) + [
              'key' => "$index:$view", 'title' => $title ?: 'Diagram '.($index + 1), 'sub' => $view !== 0,
              'sourceId' => $owner->getAttribute('Id'), 'packageId' => $root->getAttribute('Id'),
            ];
          }
          if ($includeSimulation) {
            require_once __DIR__.'/WorkflowSimulationScenarios.php';
            $data[0]['scenarios'] = [];
            $data[0]['simulationNotes'] = [];
            if ($diagram->locateName('BPSimData.xml', ZipArchive::FL_NOCASE) !== false) {
              try {
                $simulation = self::xml(self::get($diagram, 'BPSimData.xml'))->documentElement;
                $data[0]['scenarios'] = WorkflowSimulationScenarios::read($simulation);
              } catch (InvalidArgumentException) {
                $data[0]['simulationNotes'][] = 'Skenario BPSim tidak dapat dibaca. Skenario manual tersedia.';
              }
            }
          }
          return $data;
        });
        foreach ($package as $canvas) {
          $elementCount += count($canvas['nodes']) + count($canvas['bands']) + count($canvas['edges']);
        }
        if ($elementCount > 12000 || count($diagrams) + count($package) > self::MAX_CANVASES) self::invalid('Jumlah elemen atau kanvas dalam proyek terlalu besar.');
        array_push($diagrams, ...$package);
      }
      return self::linkCanvases($diagrams);
    });
  }

  private static function linkCanvases(array $canvases): array
  {
    $processes = $embedded = [];
    foreach ($canvases as $canvas) {
      if ($canvas['sub']) {
        $embedded[explode(':', $canvas['key'], 2)[0]][$canvas['sourceId']] = $canvas['key'];
        continue;
      }
      foreach (array_column($canvas['owners'], 'id') as $id) {
        if ($id !== '') $processes[strtolower($id)][$canvas['key']] = true;
      }
      if ($canvas['packageId'] !== '') $processes[strtolower($canvas['packageId'])][$canvas['key']] = true;
    }
    foreach ($canvases as &$canvas) {
      $packageIndex = explode(':', $canvas['key'], 2)[0];
      foreach ($canvas['nodes'] as &$node) {
        $target = $node['subTarget'];
        if (!$target) continue;
        if ($node['subEmbedded']) {
          $node['targetCanvas'] = $embedded[$packageIndex][$target] ?? null;
        } else {
          $candidates = $processes[strtolower($target)] ?? [];
          $node['targetCanvas'] = count($candidates) === 1 ? array_key_first($candidates) : null;
        }
      }
      unset($node);
    }
    unset($canvas);
    return $canvases;
  }

  public static function patch(string $archive, array $changes): string
  {
    if (!$changes) return $archive;
    $count = 0;
    foreach ($changes as $package) {
      if (!is_array($package)) self::invalid('Perubahan paket tidak valid.');
      foreach ($package as $operations) {
        if (!is_array($operations)) self::invalid('Perubahan kanvas tidak valid.');
        $count += count($operations);
      }
    }
    if ($count > 3000) self::invalid('Simpan paling banyak 3.000 perubahan dalam satu kali penyimpanan.');
    $result = self::zip($archive, static function (ZipArchive $project) use ($changes) {
      $paths = self::diagramPaths($project);
      foreach ($changes as $index => $edits) {
        if (!isset($paths[$index]) || !is_array($edits)) self::invalid('Diagram tidak ditemukan.');
        $path = $paths[$index];
        $payload = self::zip(self::get($project, $path), static function (ZipArchive $diagram) use ($edits, $project, $paths, $index) {
          $root = self::package($diagram);
          $views = self::views($root);
          foreach ($edits as $view => $operations) {
            if (!isset($views[$view]) || !is_array($operations)) self::invalid('Kanvas tidak ditemukan.');
            foreach ($operations as $operation) {
              if (!is_array($operation)) self::invalid('Perubahan diagram tidak valid.');
              if (($operation['action'] ?? '') === 'subflow') {
                $target = filter_var($operation['target'] ?? null, FILTER_VALIDATE_INT);
                if ($target === false || $target === (int)$index || !isset($paths[$target])) self::invalid('Diagram tujuan tidak valid.');
                $operation['target'] = self::zip(self::get($project, $paths[$target]), static function (ZipArchive $linked) {
                  $linkedRoot = self::package($linked);
                  $processes = array_filter(self::views($linkedRoot)[0], static fn ($process) =>
                    self::children(self::child($process, 'Activities'), 'Activity') !== []);
                  $main = count($processes) === 1 ? reset($processes) : null;
                  return $main?->getAttribute('Id') ?: $linkedRoot->getAttribute('Id');
                });
              }
              self::apply($root, $views[$view], (int)$view === 0, $operation);
            }
          }
          self::put($diagram, 'Diagram.xml', $root->ownerDocument->saveXML());
        }, true);
        self::put($project, $path, $payload);
      }
    }, true);
    if (strlen($result) > self::MAX_BYTES) self::invalid('Ukuran model setelah disimpan melebihi 3 MB.');
    self::read($result);
    return $result;
  }

  private static function views(DOMElement $root): array
  {
    $processes = self::children(self::child($root, 'WorkflowProcesses'), 'WorkflowProcess');
    $views = [$processes];
    foreach ($root->getElementsByTagNameNS($root->namespaceURI ?? '', 'ActivitySet') as $sub) {
      $views[] = [$sub];
    }
    if (count($views) > 100) self::invalid('Model memiliki terlalu banyak subproses.');
    return $views;
  }

  private static function elements(DOMElement $root, array $owners, bool $main): array
  {
    $nodes = $edges = $bands = [];
    foreach ($owners as $owner) {
      array_push($nodes, ...self::children(self::child($owner, 'Activities'), 'Activity'));
      array_push($nodes, ...self::children(self::child($owner, 'DataObjects'), 'DataObject'));
      array_push($nodes, ...self::children(self::child($owner, 'DataStoreReferences'), 'DataStoreReference'));
      array_push($edges, ...self::children(self::child($owner, 'Transitions'), 'Transition'));
      if (!$main) array_push($edges, ...self::children(self::child($owner, 'Associations'), 'Association'));
    }
    if ($main) {
      foreach (self::children(self::child($root, 'Pools'), 'Pool') as $pool) {
        $bands[] = $pool;
        self::lanes($pool, $bands);
      }
      array_push($nodes, ...self::children(self::child($root, 'Artifacts'), 'Artifact'));
      array_push($edges, ...self::children(self::child($root, 'MessageFlows'), 'MessageFlow'));
      array_push($edges, ...self::children(self::child($root, 'Associations'), 'Association'));
    }
    $indexed = [];
    foreach (array_merge($bands, $nodes, $edges) as $item) {
      $id = $item->getAttribute('Id');
      if ($id === '' || isset($indexed[$id])) self::invalid('Diagram memiliki ID kosong atau duplikat.');
      $indexed[$id] = $item;
    }
    if (count($indexed) > 2400) self::invalid('Diagram memiliki lebih dari 2.400 elemen.');
    return [$nodes, $edges, $bands, $indexed];
  }

  private static function lanes(DOMElement $parent, array &$bands): void
  {
    foreach (array_merge(self::children(self::child($parent, 'Lanes'), 'Lane'), self::children($parent, 'Lane')) as $lane) {
      $bands[] = $lane;
      self::lanes($lane, $bands);
    }
  }

  private static function canvas(DOMElement $root, array $owners, bool $main): array
  {
    [$nodes, $edges, $bands] = self::elements($root, $owners, $main);
    $design = ['owners' => [], 'nodes' => [], 'edges' => [], 'bands' => []];
    foreach ($owners as $owner) {
      $design['owners'][] = ['id' => $owner->getAttribute('Id'), 'name' => $owner->getAttribute('Name') ?: 'Proses utama'];
    }
    $absolute = [];
    foreach ($bands as $band) {
      $box = self::bounds($band);
      if (!$box) continue;
      $id = $band->getAttribute('Id');
      $pool = $band->localName === 'Pool';
      $parent = $band->getAttribute('ParentLane') ?: $band->getAttribute('ParentPool');
      if (!$pool && !$parent) {
        $ancestor = $band->parentNode;
        if ($ancestor->localName === 'Lanes') $ancestor = $ancestor->parentNode;
        $parent = $ancestor->getAttribute('Id');
      }
      [$x, $y, $w, $h] = $box;
      $x += $absolute[$parent][0] ?? 0;
      $y += $absolute[$parent][1] ?? 0;
      $absolute[$id] = [$x, $y];
      $design['bands'][] = [
        'id' => $id, 'name' => $band->getAttribute('Name'), 'kind' => $pool ? 'pool' : 'lane',
        'parent' => $parent, 'owner' => $band->getAttribute('Process'),
        'fill' => self::color(self::graphics($band), 'FillColor'), 'stroke' => self::color(self::graphics($band), 'BorderColor'),
        'appearance' => WorkflowAppearance::read($band, self::graphics($band)),
        'visible' => !$pool || $band->getAttribute('BoundaryVisible') !== 'false', 'box' => [$x, $y, $w, $h],
      ];
    }
    $stores = [];
    foreach (self::children(self::child($root, 'DataStores'), 'DataStore') as $entry) $stores[$entry->getAttribute('Id')] = $entry;
    foreach ($nodes as $index => $node) {
      $info = self::graphics($node);
      $event = self::child($node, 'Event');
      $route = self::child($node, 'Route');
      $implementation = self::child($node, 'Implementation');
      $task = self::child($implementation, 'Task');
      $taskType = $task?->firstElementChild?->localName ?? '';
      $taskKind = array_search($taskType, self::TASKS, true);
      $kind = match (true) {
        $node->localName === 'Artifact' => match ($node->getAttribute('ArtifactType')) {
          'Group' => self::editorTag($node, 'ArtifactKind') === 'phase' ? 'phase' : 'group', 'Annotation' => 'annotation', default => 'artifact',
        },
        $node->localName === 'DataObject' => 'dataObject',
        $node->localName === 'DataStoreReference' => 'dataStore',
        self::child($event, 'StartEvent') !== null => 'start',
        self::child($event, 'EndEvent') !== null => 'end',
        $event !== null => 'event',
        $route !== null => match (strtolower($route->getAttribute('GatewayType'))) {
          'parallel' => 'parallel', 'inclusive' => 'inclusive', default => 'exclusive',
        },
        self::child($node, 'BlockActivity') !== null || self::child($implementation, 'SubFlow') !== null => 'subprocess',
        $task !== null && $taskKind !== false => $taskKind,
        default => 'task',
      };
      $eventType = self::child($event, 'StartEvent') ?? self::child($event, 'IntermediateEvent') ?? self::child($event, 'EndEvent');
      $timer = self::child($eventType, 'TriggerTimer');
      $block = self::child($node, 'BlockActivity');
      $subFlow = self::child($implementation, 'SubFlow');
      $store = $stores[$node->getAttribute('DataStoreRef')] ?? null;
      $design['nodes'][] = [
        'id' => $node->getAttribute('Id'), 'name' => $node->getAttribute('Name') ?: ($store?->getAttribute('Name') ?: $node->getAttribute('TextAnnotation')),
        'owner' => $node->localName !== 'Artifact' ? $node->parentNode->parentNode->getAttribute('Id') : '',
        'docs' => (self::child($node, 'Documentation') ?? self::child(self::child($node, 'Object'), 'Documentation')
          ?? self::child(self::child($store, 'Object'), 'Documentation'))?->textContent ?? '',
        'kind' => $kind, 'lane' => $info?->getAttribute('LaneId') ?? '',
        'boundary' => self::child($event, 'IntermediateEvent')?->getAttribute('Target') ?? '',
        'eventTrigger' => $eventType?->getAttribute($kind === 'end' ? 'Result' : 'Trigger') ?? '',
        'interrupting' => strtolower($eventType?->getAttribute('Interrupting') ?? '') !== 'false',
        'timer' => $timer?->getAttribute('TimeCycle') ?: $timer?->getAttribute('TimeDate'),
        'subTarget' => $block?->getAttribute('ActivitySetId') ?: ($subFlow?->getAttribute('Id') ?: $subFlow?->getAttribute('ProcessRef')),
        'subEmbedded' => $block !== null,
        'taskEditable' => ($kind === 'task' && !$node->hasAttribute('ArtifactType') && $node->localName === 'Activity'
          && (!$implementation || self::child($implementation, 'No') || ($task && $taskKind !== false)))
          || ($kind !== 'task' && isset(self::TASKS[$kind])),
        'performanceTreeId' => self::editorTag($node, 'PerformanceTreeId'),
        'linkable' => $subFlow !== null || ($kind === 'task' && $implementation !== null
          && ($task === null || $task->childElementCount === 0)),
        'box' => self::bounds($node) ?? [75 + ($index % 7) * 170, 90 + intdiv($index, 7) * 110, 115, 58],
        'fill' => self::color($info, 'FillColor'), 'stroke' => self::color($info, 'BorderColor'),
        'appearance' => WorkflowAppearance::read($node, $info),
      ];
    }
    foreach ($edges as $edge) {
      [$from, $to] = self::refs($edge);
      $info = self::child(self::child($edge, 'ConnectorGraphicsInfos'), 'ConnectorGraphicsInfo');
      $points = [];
      foreach (self::children($info, 'Coordinates') as $point) $points[] = self::point($point);
      $design['edges'][] = [
        'id' => $edge->getAttribute('Id'), 'from' => $from, 'to' => $to,
        'name' => $edge->getAttribute('Name'), 'kind' => $edge->localName === 'Association'
          && in_array(self::editorTag($edge, 'ConnectorKind'), self::EXTRA_LINKS, true)
          ? self::editorTag($edge, 'ConnectorKind') : $edge->localName,
        'direction' => $edge->getAttribute('AssociationDirection'),
        'condition' => self::child(self::child($edge, 'Condition'), 'Expression')?->textContent ?? '',
        'defaultRoute' => in_array(strtoupper(self::child($edge, 'Condition')?->getAttribute('Type') ?? ''), ['OTHERWISE', 'DEFAULT'], true),
        'points' => $points, 'stroke' => self::color($info, 'BorderColor'),
        'appearance' => WorkflowAppearance::read($edge, $info),
      ];
    }
    return $design;
  }

  private static function apply(DOMElement $root, array $owners, bool $main, array $op): void
  {
    [$nodes, $edges, , $items] = self::elements($root, $owners, $main);
    $id = self::field($op, 'id', 160);
    $action = $op['action'] ?? '';
    $item = $items[$id] ?? null;
    if ($action === 'addPool') {
      if (!$main || $item || !preg_match('/^[a-f0-9-]{36}$/D', $id)) self::invalid('Pool baru tidak valid.');
      $ownerId = self::field($op, 'owner', 36);
      if (!preg_match('/^[a-f0-9-]{36}$/D', $ownerId) || $ownerId === $id) self::invalid('ID proses tidak valid.');
      foreach (self::children(self::child($root, 'WorkflowProcesses'), 'WorkflowProcess') as $existing) {
        if ($existing->getAttribute('Id') === $ownerId) self::invalid('Proses sudah tersedia.');
      }
      $pool = self::append(self::ensure($root, 'Pools', 'WorkflowProcesses'), 'Pool');
      $name = self::field($op, 'name', 250);
      foreach (['Id' => $id, 'Name' => $name, 'Process' => $ownerId, 'BoundaryVisible' => 'true'] as $key => $value) $pool->setAttribute($key, $value);
      self::append($pool, 'Lanes');
      self::writeBox($pool, self::boxInput($op['box'] ?? null));
      $owner = self::append(self::ensure($root, 'WorkflowProcesses', 'ExtendedAttributes'), 'WorkflowProcess');
      $owner->setAttribute('Id', $ownerId);
      $owner->setAttribute('Name', $name);
      return;
    }
    if ($action === 'addNode' || $action === 'addEdge' || $action === 'addLane') {
      if ($item || !preg_match('/^[a-f0-9-]{36}$/D', $id)) self::invalid('ID elemen baru tidak valid.');
      if ($action === 'addNode') {
        $kind = $op['kind'] ?? '';
        $ownerId = self::field($op, 'owner', 160);
        $owner = null;
        foreach ($main ? self::views($root)[0] : $owners as $candidate) {
          if ($candidate->getAttribute('Id') === $ownerId) $owner = $candidate;
        }
        if (isset(self::ARTIFACTS[$kind]) && $main) {
          $item = self::append(self::ensure($root, 'Artifacts', 'WorkflowProcesses'), 'Artifact');
          $item->setAttribute('ArtifactType', self::ARTIFACTS[$kind]);
          if ($kind === 'phase') self::editorTag($item, 'ArtifactKind', 'phase');
        } elseif ($owner && in_array($kind, ['dataObject', 'dataStore'], true)) {
          $tag = $kind === 'dataObject' ? 'DataObject' : 'DataStoreReference';
          $item = self::append(self::ensure($owner, $tag.'s', 'Transitions'), $tag);
          if ($kind === 'dataStore') {
            $store = self::append(self::ensure($root, 'DataStores', 'Pools'), 'DataStore');
            $storeId = self::uuid();
            $store->setAttribute('Id', $storeId);
            $store->setAttribute('Name', self::field($op, 'name', 250));
            $store->setAttribute('IsUnlimited', 'true');
            $item->setAttribute('DataStoreRef', $storeId);
            $item->setAttribute('State', '');
          } else {
            self::append($item, 'Object');
            self::append($item, 'DataField');
          }
        } elseif ($owner && in_array($kind, self::TYPES, true)) {
          $item = self::append(self::ensure($owner, 'Activities'), 'Activity');
          self::append($item, 'Description');
          if ($kind === 'subprocess') {
            if (!$main) self::invalid('Tambahkan subproses dari diagram induk.');
            $sub = self::append(self::ensure($owner, 'ActivitySets', 'Activities'), 'ActivitySet');
            $subId = self::uuid();
            $sub->setAttribute('Id', $subId);
            $sub->setAttribute('Name', self::field($op, 'name', 250));
            self::append($sub, 'Activities');
            self::append($sub, 'Transitions');
            self::append($item, 'BlockActivity')->setAttribute('ActivitySetId', $subId);
          } else {
            self::writeType($item, $kind);
          }
        }
        if (!$item) self::invalid('Jenis elemen atau proses tujuan tidak didukung.');
        $docs = self::field($op, 'docs', 8000);
        if ($item->localName === 'DataObject') {
          self::writeText(self::ensure(self::ensure($item, 'Object'), 'Documentation'), $docs);
        } elseif ($item->localName === 'DataStoreReference') {
          self::writeText(self::ensure(self::ensure($store, 'Object'), 'Documentation'), $docs);
        } else {
          self::writeText(self::ensure($item, 'Documentation', 'ExtendedAttributes'), $docs);
        }
        self::writeBox($item, self::boxInput($op['box'] ?? null));
        self::ensure($item, 'ExtendedAttributes');
        if (in_array($item->localName, ['Activity','DataObject','DataStoreReference'], true)) {
          self::writeLane($item, $items, self::field($op, 'lane', 160));
        }
        if ($kind === 'annotation') $item->setAttribute('TextAnnotation', self::field($op, 'name', 250));
      } elseif ($action === 'addEdge') {
        $from = $items[self::field($op, 'from', 160)] ?? null;
        $to = $items[self::field($op, 'to', 160)] ?? null;
        if (!$from || !$to || $from === $to || !self::bounds($from) || !self::bounds($to)
          || in_array($from, $edges, true) || in_array($to, $edges, true)) self::invalid('Ujung konektor tidak valid.');
        $kind = $op['kind'] ?? 'Transition';
        if ($kind === 'Transition') {
          if ($from->localName !== 'Activity' || $to->localName !== 'Activity' || $from->parentNode !== $to->parentNode) {
            self::invalid('Alur urutan harus menghubungkan dua aktivitas dalam proses yang sama.');
          }
          $item = self::append(self::ensure($from->parentNode->parentNode, 'Transitions'), 'Transition');
          $item->setAttribute('From', $from->getAttribute('Id'));
          $item->setAttribute('To', $to->getAttribute('Id'));
        } elseif (($main && in_array($kind, ['MessageFlow', 'Association'], true)) || in_array($kind, self::EXTRA_LINKS, true)) {
          if ($kind === 'MessageFlow') {
            $fromOwner = self::participant($from);
            $toOwner = self::participant($to);
            if (!$fromOwner || !$toOwner || $fromOwner === $toOwner) self::invalid('Alur pesan harus menghubungkan dua peserta berbeda.');
          }
          $extra = in_array($kind, self::EXTRA_LINKS, true);
          if (in_array($kind, ['DataInputAssociation', 'DataOutputAssociation'], true)) {
            $data = $kind === 'DataInputAssociation' ? $from : $to;
            $activity = $kind === 'DataInputAssociation' ? $to : $from;
            if (!in_array($data->localName, ['DataObject', 'DataStoreReference'], true) || $activity->localName !== 'Activity'
              || self::participant($data) !== self::participant($activity)) self::invalid('Asosiasi data memerlukan aktivitas dan data dalam proses yang sama.');
          }
          if ($kind === 'Dependency' && ($from->localName !== 'Activity' || $to->localName !== 'Activity')) {
            self::invalid('Dependensi visual memerlukan dua aktivitas.');
          }
          $tag = $extra ? 'Association' : $kind;
          $container = $main ? $root : ($owners[0] ?? $root);
          $item = self::append(self::ensure($container, $tag.'s', $main ? 'WorkflowProcesses' : 'ExtendedAttributes'), $tag);
          $item->setAttribute('Source', $from->getAttribute('Id'));
          $item->setAttribute('Target', $to->getAttribute('Id'));
          if ($tag === 'Association') $item->setAttribute('AssociationDirection', $extra ? 'To' : 'None');
          if ($extra) self::editorTag($item, 'ConnectorKind', $kind);
        } else {
          self::invalid('Jenis konektor tidak didukung pada diagram ini.');
        }
        self::writePoints($item, self::connect($from, $to));
        self::ensure($item, 'ExtendedAttributes');
        if ($kind === 'Transition') self::writeCondition($item, self::field($op, 'condition', 4000));
      } else {
        $pool = $items[self::field($op, 'parent', 160)] ?? null;
        if (!$pool || $pool->localName !== 'Pool') self::invalid('Pool untuk lajur baru tidak ditemukan.');
        $poolBox = self::bounds($pool) ?? [0, 0, 900, 420];
        $pool->setAttribute('BoundaryVisible', 'true');
        $lanes = self::ensure($pool, 'Lanes');
        $bottom = 0;
        foreach (self::children($lanes, 'Lane') as $lane) {
          $box = self::bounds($lane);
          if ($box) $bottom = max($bottom, $box[1] + $box[3]);
        }
        $item = self::append($lanes, 'Lane');
        $item->setAttribute('ParentPool', $pool->getAttribute('Id'));
        self::writeBox($item, [50, $bottom, max(80, $poolBox[2] - 50), 130]);
        $poolBox[3] = $bottom > 0 ? max($poolBox[3], $bottom + 130) : $poolBox[3];
        self::writeBox($pool, $poolBox);
        self::append($item, 'Documentation');
        self::append($item, 'ExtendedAttributes');
      }
      $item->setAttribute('Id', $id);
      $item->setAttribute('Name', self::field($op, 'name', 250));
      return;
    }

    if (!$item) self::invalid('Elemen diagram tidak ditemukan.');
    if ($action === 'subflow') {
      $implementation = self::child($item, 'Implementation');
      $task = self::child($implementation, 'Task');
      if ($item->localName !== 'Activity' || !$implementation || self::child($item, 'BlockActivity')
        || ($task && $task->childElementCount > 0)) {
        self::invalid('Tautan subproses hanya dapat dipasang pada aktivitas umum atau subproses eksternal.');
      }
      $target = self::field($op, 'target', 160);
      if ($target === '') self::invalid('Diagram tujuan tidak memiliki ID.');
      $subflow = self::child($implementation, 'SubFlow');
      if (!$subflow) {
        $variant = $task ?? self::child($implementation, 'No');
        if ($variant) $implementation->removeChild($variant);
        $subflow = self::append($implementation, 'SubFlow');
      }
      $subflow->setAttribute('Id', $target);
      if ($subflow->hasAttribute('ProcessRef')) $subflow->setAttribute('ProcessRef', $target);
      return;
    }
    if ($action === 'properties') {
      $name = self::field($op, 'name', 250);
      $item->setAttribute('Name', $name);
      if ($item->getAttribute('ArtifactType') === 'Annotation') $item->setAttribute('TextAnnotation', $name);
      if (array_key_exists('docs', $op)) {
        $subject = $item->localName === 'DataObject' ? self::ensure($item, 'Object') : $item;
        $doc = self::ensure($subject, 'Documentation', 'NodeGraphicsInfos');
        self::writeText($doc, self::field($op, 'docs', 8000));
      }
      if (array_key_exists('taskKind', $op)) {
        $kind = self::field($op, 'taskKind', 12);
        if (!array_key_exists($kind, self::TASKS) || $item->localName !== 'Activity'
          || self::child($item, 'BlockActivity') || self::child($item, 'Event') || self::child($item, 'Route')) self::invalid('Tipe aktivitas tidak valid.');
        $implementation = self::ensure($item, 'Implementation', 'Performers');
        $currentTask = self::child($implementation, 'Task');
        $variant = $currentTask?->firstElementChild;
        if (self::child($implementation, 'SubFlow') || ($variant && !in_array($variant->localName, self::TASKS, true))) {
          self::invalid('Tipe aktivitas impor ini tidak dapat dikonversi.');
        }
        $none = self::child($implementation, 'No');
        if ($none) $implementation->removeChild($none);
        $target = self::ensure($implementation, 'Task');
        if ($variant && $variant->localName !== self::TASKS[$kind]) $target->removeChild($variant);
        if (self::TASKS[$kind] !== '') self::ensure($target, self::TASKS[$kind]);
      }
      if (array_key_exists('performanceTreeId', $op)) {
        if ($item->localName !== 'Activity' || self::child($item, 'Event') || self::child($item, 'Route')) {
          self::invalid('Tautan Pohon Kinerja hanya dapat dipasang pada aktivitas BPMN.');
        }
        $treeId = self::field($op, 'performanceTreeId', 18);
        if ($treeId !== '' && !preg_match('/^[1-9]\d{0,17}$/D', $treeId)) {
          self::invalid('ID Pohon Kinerja tidak valid.');
        }
        self::editorTag($item, 'PerformanceTreeId', $treeId);
      }
      if (array_key_exists('sequenceMode', $op) && $item->localName === 'Transition') {
        $mode = self::field($op, 'sequenceMode', 15);
        if (!in_array($mode, ['normal', 'conditional', 'default'], true)) self::invalid('Jenis alur urutan tidak valid.');
        $condition = self::child($item, 'Condition');
        if ($mode === 'normal') {
          if ($condition) $item->removeChild($condition);
        } elseif ($mode === 'default') {
          $transitions = self::children($item->parentNode, 'Transition');
          foreach ($transitions as $neighbor) {
            $existing = self::child($neighbor, 'Condition');
            if ($neighbor !== $item && $neighbor->getAttribute('From') === $item->getAttribute('From') && in_array(
              strtoupper($existing?->getAttribute('Type') ?? ''), ['OTHERWISE','DEFAULT'], true
            )) $neighbor->removeChild($existing);
          }
          $condition ??= self::ensure($item, 'Condition', 'ConnectorGraphicsInfos');
          $condition->setAttribute('Type', 'OTHERWISE');
          $expression = self::child($condition, 'Expression');
          if ($expression) $condition->removeChild($expression);
        } else {
          $expression = self::field($op, 'condition', 4000);
          if ($expression === '') self::invalid('Isi kondisi untuk alur bersyarat.');
          self::writeCondition($item, $expression);
        }
      } elseif (array_key_exists('condition', $op) && $item->localName === 'Transition') {
        self::writeCondition($item, self::field($op, 'condition', 4000));
      }
      return;
    }
    if ($action === 'style') {
      $edge = in_array($item, $edges, true);
      $info = $edge
        ? self::ensure(self::ensure($item, 'ConnectorGraphicsInfos', 'ExtendedAttributes'), 'ConnectorGraphicsInfo')
        : self::graphics($item);
      if (!$info && self::bounds($item) === null && isset($op['box'])) {
        self::writeBox($item, self::boxInput($op['box']));
        $info = self::graphics($item);
      }
      if (!$info) self::invalid('Elemen tidak memiliki properti tampilan.');
      if (!$info->hasAttribute('ToolId')) $info->setAttribute('ToolId', self::TOOL);
      foreach (['stroke' => 'BorderColor', 'fill' => 'FillColor'] as $key => $attribute) {
        if (!array_key_exists($key, $op) || ($edge && $key === 'fill')) continue;
        $hex = self::field($op, $key, 7);
        if (!preg_match('/^#[0-9a-f]{6}$/iD', $hex)) self::invalid('Warna diagram tidak valid.');
        $info->setAttribute($attribute, (string)(hexdec(substr($hex, 1)) - 0x1000000));
      }
      if (isset($op['appearance'])) {
        if (!is_array($op['appearance'])) self::invalid('Pengaturan gaya tidak valid.');
        $mode = $op['appearance']['fillMode'] ?? null;
        if (!$edge && $mode === 'none') {
          $info->setAttribute('FillColor', (string)(hexdec(substr(self::color($info, 'FillColor') ?? '#ffffff', 1))));
        } elseif (!$edge && in_array($mode, ['solid', 'gradient'], true)) {
          $info->setAttribute('FillColor', (string)(hexdec(substr(self::color($info, 'FillColor') ?? '#ffffff', 1)) - 0x1000000));
        }
        WorkflowAppearance::write($item, $info, self::formatting($info), $op['appearance']);
      }
      return;
    }
    if ($action === 'geometry' && in_array($item, $nodes, true)) {
      $previous = self::bounds($item);
      $box = self::boxInput($op['box'] ?? null);
      self::writeBox($item, $box);
      if (in_array($item->localName, ['Activity', 'DataObject', 'DataStoreReference'], true) && array_key_exists('lane', $op)) {
        self::writeLane($item, $items, self::field($op, 'lane', 160));
      }
      $moved = [$id];
      if ($previous) {
        foreach ($nodes as $node) {
          $event = self::child(self::child($node, 'Event'), 'IntermediateEvent');
          $child = self::bounds($node);
          if (!$child || $event?->getAttribute('Target') !== $id) continue;
          $child[0] += $box[0] - $previous[0];
          $child[1] += $box[1] - $previous[1];
          self::writeBox($node, $child);
          $moved[] = $node->getAttribute('Id');
        }
      }
      foreach ($edges as $edge) {
        [$from, $to] = self::refs($edge);
        if (!in_array($from, $moved, true) && !in_array($to, $moved, true)) continue;
        if (isset($items[$from], $items[$to])) {
          $points = self::connect($items[$from], $items[$to]);
          if ($points) self::writePoints($edge, $points);
        }
      }
      return;
    }
    if ($action === 'delete') {
      if (in_array($item->localName, ['Pool', 'Lane'], true)) self::invalid('Pool dan lajur hanya dapat diganti nama.');
      if (self::child($item, 'BlockActivity')) self::invalid('Hapus subproses tertanam melalui aplikasi Alur Proses.');
      foreach ($nodes as $node) {
        $event = self::child(self::child($node, 'Event'), 'IntermediateEvent');
        if ($event?->getAttribute('Target') === $id) self::invalid('Hapus event batas yang melekat terlebih dahulu.');
      }
      foreach ($edges as $edge) {
        if (in_array($id, self::refs($edge), true)) $edge->parentNode->removeChild($edge);
      }
      $item->parentNode->removeChild($item);
      return;
    }
    self::invalid('Perubahan diagram tidak dikenal.');
  }

  private static function writeType(DOMElement $item, string $kind): void
  {
    if (in_array($kind, ['task', 'user', 'service'], true)) {
      $task = self::append(self::append($item, 'Implementation'), 'Task');
      if ($kind !== 'task') self::append($task, $kind === 'user' ? 'TaskUser' : 'TaskService');
      self::append($item, 'Performers');
    } elseif (in_array($kind, ['exclusive', 'parallel', 'inclusive'], true)) {
      self::append($item, 'Route')->setAttribute('GatewayType', ucfirst($kind));
    } else {
      $tag = ['start' => 'StartEvent', 'end' => 'EndEvent', 'event' => 'IntermediateEvent'][$kind];
      self::append(self::append($item, 'Event'), $tag)->setAttribute($kind === 'end' ? 'Result' : 'Trigger', 'None');
    }
  }

  private static function writeLane(DOMElement $item, array $items, string $id): void
  {
    $info = self::graphics($item);
    if ($id === '') {
      $info->removeAttribute('LaneId');
      return;
    }
    $lane = $items[$id] ?? null;
    $pool = $lane;
    while ($pool && $pool->localName !== 'Pool') $pool = $pool->parentNode instanceof DOMElement ? $pool->parentNode : null;
    if ($lane?->localName !== 'Lane' || !$pool || $pool->getAttribute('Process') !== $item->parentNode->parentNode->getAttribute('Id')) {
      self::invalid('Lajur harus berada dalam proses yang sama.');
    }
    $info->setAttribute('LaneId', $id);
  }

  private static function writeCondition(DOMElement $item, string $value): void
  {
    $condition = self::child($item, 'Condition');
    if ($value === '') {
      if ($condition && $condition->getAttribute('Type') === 'CONDITION') $item->removeChild($condition);
      return;
    }
    $condition ??= self::ensure($item, 'Condition', 'ConnectorGraphicsInfos');
    $condition->setAttribute('Type', 'CONDITION');
    self::writeText(self::ensure($condition, 'Expression'), $value);
  }

  private static function editorTag(DOMElement $item, string $name, ?string $value = null): string
  {
    $name = 'seSendok.'.$name;
    $list = self::child($item, 'ExtendedAttributes');
    foreach (self::children($list, 'ExtendedAttribute') as $entry) {
      if ($entry->getAttribute('Name') === $name) {
        if ($value !== null) $entry->setAttribute('Value', $value);
        return $entry->getAttribute('Value');
      }
    }
    if ($value === null) return '';
    $entry = self::append($list ?? self::ensure($item, 'ExtendedAttributes'), 'ExtendedAttribute');
    $entry->setAttribute('Name', $name);
    $entry->setAttribute('Value', $value);
    return $value;
  }

  private static function participant(DOMElement $item): string
  {
    return match ($item->localName) {
      'Pool' => $item->getAttribute('Process') ?: $item->getAttribute('Id'),
      'Activity', 'DataObject', 'DataStoreReference' => $item->parentNode->parentNode->getAttribute('Id'),
      default => '',
    };
  }

  private static function refs(DOMElement $edge): array
  {
    return $edge->localName === 'Transition'
      ? [$edge->getAttribute('From'), $edge->getAttribute('To')]
      : [$edge->getAttribute('Source'), $edge->getAttribute('Target')];
  }

  private static function connect(DOMElement $from, DOMElement $to): array
  {
    $a = self::bounds($from);
    $b = self::bounds($to);
    if (!$a || !$b) return [];
    $ax = $a[0] + $a[2] / 2;
    $ay = $a[1] + $a[3] / 2;
    $bx = $b[0] + $b[2] / 2;
    $by = $b[1] + $b[3] / 2;
    if (abs($bx - $ax) >= abs($by - $ay)) {
      $start = [$bx >= $ax ? $a[0] + $a[2] : $a[0], $ay];
      $end = [$bx >= $ax ? $b[0] : $b[0] + $b[2], $by];
      $middle = ($start[0] + $end[0]) / 2;
      return [$start, [$middle, $ay], [$middle, $by], $end];
    }
    $start = [$ax, $by >= $ay ? $a[1] + $a[3] : $a[1]];
    $end = [$bx, $by >= $ay ? $b[1] : $b[1] + $b[3]];
    $middle = ($start[1] + $end[1]) / 2;
    return [$start, [$ax, $middle], [$bx, $middle], $end];
  }

  private static function bounds(DOMElement $item): ?array
  {
    $info = self::graphics($item);
    $point = self::child($info, 'Coordinates');
    if (!$point || !$info->hasAttribute('Width') || !$info->hasAttribute('Height')) return null;
    return [...self::point($point), max(12, self::coordinate($info->getAttribute('Width'))), max(12, self::coordinate($info->getAttribute('Height')))];
  }

  private static function boxInput(mixed $box): array
  {
    if (!is_array($box) || !array_is_list($box) || count($box) !== 4) self::invalid('Posisi atau ukuran elemen tidak valid.');
    $numbers = array_map([self::class, 'coordinate'], $box);
    if ($numbers[2] < 12 || $numbers[3] < 12) self::invalid('Lebar dan tinggi minimal 12.');
    return $numbers;
  }

  private static function point(DOMElement $point): array
  {
    return [self::coordinate($point->getAttribute('XCoordinate')), self::coordinate($point->getAttribute('YCoordinate'))];
  }

  private static function coordinate(mixed $value): float
  {
    if (!is_numeric($value) || !is_finite((float)$value) || abs((float)$value) > 100000) self::invalid('Koordinat diagram berada di luar batas.');
    return round((float)$value, 3);
  }

  private static function graphics(DOMElement $item): ?DOMElement
  {
    return self::child(self::child($item, 'NodeGraphicsInfos'), 'NodeGraphicsInfo');
  }

  private static function color(?DOMElement $info, string $attribute): ?string
  {
    $color = $info?->getAttribute($attribute);
    return $color !== null && preg_match('/^-?[0-9]{1,11}$/D', $color)
      ? sprintf('#%06x', ((int)$color) & 0xffffff) : null;
  }

  private static function writeBox(DOMElement $item, array $box): void
  {
    $info = self::graphics($item);
    if (!$info) {
      $info = self::append(self::ensure($item, 'NodeGraphicsInfos', 'ExtendedAttributes'), 'NodeGraphicsInfo');
      $info->setAttribute('ToolId', self::TOOL);
      $info->setAttribute('BorderColor', '-14734432');
      $info->setAttribute('FillColor', '-1');
    }
    [$x, $y, $w, $h] = $box;
    $point = self::ensure($info, 'Coordinates', 'Formatting');
    foreach (['TextX' => [$x, 'XCoordinate'], 'TextY' => [$y, 'YCoordinate']] as $key => [$value, $axis]) {
      if ($info->hasAttribute($key)) $info->setAttribute($key, (string)((float)$info->getAttribute($key) + $value - (float)$point->getAttribute($axis)));
    }
    $point->setAttribute('XCoordinate', (string)$x);
    $point->setAttribute('YCoordinate', (string)$y);
    $info->setAttribute('Width', (string)$w);
    $info->setAttribute('Height', (string)$h);
    self::formatting($info);
  }

  private static function writePoints(DOMElement $item, array $points): void
  {
    $info = self::ensure(self::ensure($item, 'ConnectorGraphicsInfos', 'ExtendedAttributes'), 'ConnectorGraphicsInfo');
    if (!$info->hasAttribute('ToolId')) $info->setAttribute('ToolId', self::TOOL);
    if (!$info->hasAttribute('BorderColor')) $info->setAttribute('BorderColor', '0');
    foreach (self::children($info, 'Coordinates') as $point) $info->removeChild($point);
    $format = self::formatting($info);
    foreach ($points as [$x, $y]) {
      $point = self::append($info, 'Coordinates', $format);
      $point->setAttribute('XCoordinate', (string)$x);
      $point->setAttribute('YCoordinate', (string)$y);
    }
  }

  private static function formatting(DOMElement $info): DOMElement
  {
    $format = self::child($info, 'Formatting');
    if ($format) return $format;
    $format = self::append($info, 'Formatting');
    foreach (['Alignment' => 'Center', 'FontName' => 'Segoe UI', 'SizeFont' => '8', 'Bold' => 'false',
      'Italic' => 'false', 'Strikeout' => 'false', 'Underline' => 'false', 'ColorFont' => '-16777216'] as $name => $value) {
      self::writeText(self::append($format, $name), $value);
    }
    return $format;
  }

  private static function uuid(): string
  {
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
    $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
  }

  private static function field(array $input, string $name, int $limit): string
  {
    $value = $input[$name] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit
      || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value)) self::invalid('Isian diagram tidak valid atau terlalu panjang.');
    return $value;
  }

  private static function writeText(DOMElement $element, string $value): void
  {
    $element->textContent = $value;
  }

  private static function children(?DOMElement $parent, string $tag): array
  {
    $result = [];
    if ($parent) {
      foreach ($parent->childNodes as $child) {
        if ($child instanceof DOMElement && $child->localName === $tag && $child->namespaceURI === $parent->namespaceURI) $result[] = $child;
      }
    }
    return $result;
  }

  private static function child(?DOMElement $parent, string $tag): ?DOMElement
  {
    return self::children($parent, $tag)[0] ?? null;
  }

  private static function append(DOMElement $parent, string $tag, ?DOMElement $before = null): DOMElement
  {
    $name = $parent->prefix ? $parent->prefix.':'.$tag : $tag;
    $child = $parent->ownerDocument->createElementNS($parent->namespaceURI, $name);
    return $parent->insertBefore($child, $before);
  }

  private static function ensure(DOMElement $parent, string $tag, ?string $before = null): DOMElement
  {
    return self::child($parent, $tag) ?? self::append($parent, $tag, $before ? self::child($parent, $before) : null);
  }

  private static function xml(string $bytes): DOMDocument
  {
    $doc = new DOMDocument();
    if (!@$doc->loadXML($bytes, LIBXML_NONET) || $doc->doctype || !$doc->documentElement) self::invalid('XML model Bizagi tidak valid.');
    return $doc;
  }

  private static function package(ZipArchive $zip): DOMElement
  {
    $root = self::xml(self::get($zip, 'Diagram.xml'))->documentElement;
    if ($root->localName !== 'Package' || !str_contains($root->namespaceURI ?? '', 'XPDL')) self::invalid('Diagram.xml bukan paket XPDL Bizagi.');
    return $root;
  }

  private static function diagramPaths(ZipArchive $project): array
  {
    $meta = self::xml(self::get($project, 'ModelInfo.xml'))->documentElement;
    if ($meta->localName !== 'BizAgiModelInfo' || $meta->getAttribute('FilePersistenceVersion') !== '5') {
      self::invalid('Gunakan model Bizagi dengan format penyimpanan versi 5.');
    }
    $paths = [];
    for ($i = 0; $i < $project->numFiles; $i++) {
      $path = $project->getNameIndex($i);
      if (preg_match('/\.diag$/iD', $path)) $paths[] = $path;
    }
    if (!$paths || count($paths) > self::MAX_DIAGRAMS) self::invalid('Paket harus memiliki antara 1 dan '.self::MAX_DIAGRAMS.' diagram.');
    return $paths;
  }

  private static function get(ZipArchive $zip, string $path): string
  {
    $stat = $zip->statName($path, ZipArchive::FL_NOCASE);
    if (!$stat || $stat['size'] < 1 || $stat['size'] > self::MAX_XML) self::invalid('Berkas diagram hilang atau terlalu besar.');
    $bytes = $zip->getFromIndex($stat['index'], self::MAX_XML);
    if ($bytes === false || strlen($bytes) !== $stat['size']) self::invalid('Berkas diagram tidak dapat dibaca.');
    return $bytes;
  }

  private static function put(ZipArchive $zip, string $path, string $bytes): void
  {
    $index = $zip->locateName($path, ZipArchive::FL_NOCASE);
    $name = $index === false ? $path : $zip->getNameIndex($index);
    if (!$zip->addFromString($name, $bytes)) throw new RuntimeException('Gagal menulis arsip BPM.');
  }

  private static function zip(?string $bytes, callable $callback, bool $write = false): mixed
  {
    $file = tempnam(sys_get_temp_dir(), 'alur-bpm-');
    if ($file === false) throw new RuntimeException('Penyimpanan sementara tidak tersedia.');
    $zip = new ZipArchive();
    $open = false;
    try {
      if ($bytes !== null && file_put_contents($file, $bytes) !== strlen($bytes)) throw new RuntimeException('Gagal membaca arsip BPM.');
      $mode = $bytes === null ? ZipArchive::CREATE | ZipArchive::OVERWRITE : ($write ? 0 : ZipArchive::RDONLY);
      if ($zip->open($file, $mode) !== true) self::invalid('File bukan arsip BPM Bizagi yang valid.');
      $open = true;
      $size = 0;
      $names = [];
      if ($zip->numFiles > 1500) self::invalid('Arsip memiliki terlalu banyak entri.');
      for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->statIndex($i);
        $name = strtolower($entry['name']);
        $size += $entry['size'];
        if (isset($names[$name]) || $size > 64 * 1024 * 1024 || $entry['encryption_method'] !== ZipArchive::EM_NONE) {
          self::invalid('Arsip BPM memiliki entri duplikat, terenkripsi, atau melebihi batas ukuran.');
        }
        $names[$name] = true;
      }
      $value = $callback($zip);
      if (!$write) return $value;
      $closed = $zip->close();
      $open = false;
      $result = $closed ? file_get_contents($file) : false;
      if ($result === false) throw new RuntimeException('Arsip BPM gagal disimpan.');
      return $result;
    } finally {
      if ($open) {
        if ($write) $zip->unchangeAll();
        $zip->close();
      }
      unlink($file);
    }
  }

  private static function invalid(string $message): never
  {
    throw new InvalidArgumentException($message);
  }
}
