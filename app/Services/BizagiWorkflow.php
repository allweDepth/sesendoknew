<?php

final class BizagiWorkflow
{
  public const MAX_BYTES = 3 * 1024 * 1024;
  private const MAX_XML = 8 * 1024 * 1024;
  private const XPDL = 'http://www.wfmc.org/2009/XPDL2.2';
  private const TOOL = 'BizAgi_Process_Modeler';
  private const TYPES = ['start', 'end', 'event', 'task', 'user', 'service', 'exclusive', 'parallel', 'inclusive'];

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
      foreach (self::diagramPaths($project) as $index => $path) {
        $package = self::zip(self::get($project, $path), static function (ZipArchive $diagram) use ($index, $includeSimulation) {
          $root = self::package($diagram);
          $views = self::views($root);
          $data = [];
          foreach ($views as $view => $containers) {
            $owner = $containers[0] ?? $root;
            $title = $view === 0 ? $root->getAttribute('Name') : ($owner->getAttribute('Name') ?: $owner->getAttribute('Id'));
            $data[] = self::canvas($root, $containers, $view === 0) + [
              'key' => "$index:$view", 'title' => $title ?: 'Diagram '.($index + 1), 'sub' => $view !== 0,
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
        if ($elementCount > 12000 || count($diagrams) + count($package) > 120) self::invalid('Jumlah elemen atau kanvas dalam proyek terlalu besar.');
        array_push($diagrams, ...$package);
      }
      return $diagrams;
    });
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
        $payload = self::zip(self::get($project, $path), static function (ZipArchive $diagram) use ($edits) {
          $root = self::package($diagram);
          $views = self::views($root);
          foreach ($edits as $view => $operations) {
            if (!isset($views[$view]) || !is_array($operations)) self::invalid('Kanvas tidak ditemukan.');
            foreach ($operations as $operation) {
              if (!is_array($operation)) self::invalid('Perubahan diagram tidak valid.');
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
      array_push($edges, ...self::children(self::child($owner, 'Transitions'), 'Transition'));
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
        'visible' => !$pool || $band->getAttribute('BoundaryVisible') !== 'false', 'box' => [$x, $y, $w, $h],
      ];
    }
    foreach ($nodes as $index => $node) {
      $info = self::graphics($node);
      $event = self::child($node, 'Event');
      $route = self::child($node, 'Route');
      $implementation = self::child($node, 'Implementation');
      $task = self::child($implementation, 'Task');
      $kind = match (true) {
        $node->localName === 'Artifact' => match ($node->getAttribute('ArtifactType')) {
          'Group' => 'group', 'Annotation' => 'annotation', default => 'artifact',
        },
        self::child($event, 'StartEvent') !== null => 'start',
        self::child($event, 'EndEvent') !== null => 'end',
        $event !== null => 'event',
        $route !== null => match (strtolower($route->getAttribute('GatewayType'))) {
          'parallel' => 'parallel', 'inclusive' => 'inclusive', default => 'exclusive',
        },
        self::child($node, 'BlockActivity') !== null || self::child($implementation, 'SubFlow') !== null => 'subprocess',
        self::child($task, 'TaskUser') !== null => 'user',
        self::child($task, 'TaskService') !== null => 'service',
        default => 'task',
      };
      $eventType = self::child($event, 'StartEvent') ?? self::child($event, 'IntermediateEvent') ?? self::child($event, 'EndEvent');
      $timer = self::child($eventType, 'TriggerTimer');
      $block = self::child($node, 'BlockActivity');
      $subFlow = self::child($implementation, 'SubFlow');
      $design['nodes'][] = [
        'id' => $node->getAttribute('Id'), 'name' => $node->getAttribute('Name') ?: $node->getAttribute('TextAnnotation'),
        'owner' => $node->localName === 'Activity' ? $node->parentNode->parentNode->getAttribute('Id') : '',
        'docs' => self::child($node, 'Documentation')?->textContent ?? '',
        'kind' => $kind, 'lane' => $info?->getAttribute('LaneId') ?? '',
        'boundary' => self::child($event, 'IntermediateEvent')?->getAttribute('Target') ?? '',
        'eventTrigger' => $eventType?->getAttribute($kind === 'end' ? 'Result' : 'Trigger') ?? '',
        'interrupting' => strtolower($eventType?->getAttribute('Interrupting') ?? '') !== 'false',
        'timer' => $timer?->getAttribute('TimeCycle') ?: $timer?->getAttribute('TimeDate'),
        'subTarget' => $block?->getAttribute('ActivitySetId') ?: ($subFlow?->getAttribute('Id') ?: $subFlow?->getAttribute('ProcessRef')),
        'box' => self::bounds($node) ?? [75 + ($index % 7) * 170, 90 + intdiv($index, 7) * 110, 115, 58],
        'fill' => self::color($info, 'FillColor'), 'stroke' => self::color($info, 'BorderColor'),
      ];
    }
    foreach ($edges as $edge) {
      [$from, $to] = self::refs($edge);
      $info = self::child(self::child($edge, 'ConnectorGraphicsInfos'), 'ConnectorGraphicsInfo');
      $points = [];
      foreach (self::children($info, 'Coordinates') as $point) $points[] = self::point($point);
      $design['edges'][] = [
        'id' => $edge->getAttribute('Id'), 'from' => $from, 'to' => $to,
        'name' => $edge->getAttribute('Name'), 'kind' => $edge->localName,
        'direction' => $edge->getAttribute('AssociationDirection'),
        'condition' => self::child(self::child($edge, 'Condition'), 'Expression')?->textContent ?? '',
        'defaultRoute' => in_array(strtoupper(self::child($edge, 'Condition')?->getAttribute('Type') ?? ''), ['OTHERWISE', 'DEFAULT'], true),
        'points' => $points, 'stroke' => self::color($info, 'BorderColor'),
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
    if ($action === 'addNode' || $action === 'addEdge' || $action === 'addLane') {
      if ($item || !preg_match('/^[a-f0-9-]{36}$/D', $id)) self::invalid('ID elemen baru tidak valid.');
      if ($action === 'addNode') {
        $kind = $op['kind'] ?? '';
        if (!in_array($kind, self::TYPES, true)) self::invalid('Jenis elemen tidak didukung.');
        $ownerId = self::field($op, 'owner', 160);
        foreach ($owners as $owner) {
          if ($owner->getAttribute('Id') === $ownerId) {
            $item = self::append(self::ensure($owner, 'Activities'), 'Activity');
            break;
          }
        }
        if (!$item) self::invalid('Proses untuk aktivitas baru tidak ditemukan.');
        self::append($item, 'Description');
        self::writeType($item, $kind);
        self::append($item, 'Documentation');
        self::writeBox($item, self::boxInput($op['box'] ?? null));
        self::append($item, 'ExtendedAttributes');
        self::writeLane($item, $items, self::field($op, 'lane', 160));
        self::writeText(self::child($item, 'Documentation'), self::field($op, 'docs', 8000));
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
        } elseif ($main && in_array($kind, ['MessageFlow', 'Association'], true)) {
          if ($kind === 'MessageFlow') {
            $fromOwner = self::participant($from);
            $toOwner = self::participant($to);
            if (!$fromOwner || !$toOwner || $fromOwner === $toOwner) self::invalid('Alur pesan harus menghubungkan dua peserta berbeda.');
          }
          $item = self::append(self::ensure($root, $kind.'s', 'WorkflowProcesses'), $kind);
          $item->setAttribute('Source', $from->getAttribute('Id'));
          $item->setAttribute('Target', $to->getAttribute('Id'));
          if ($kind === 'Association') $item->setAttribute('AssociationDirection', 'None');
        } else {
          self::invalid('Jenis konektor tidak didukung pada diagram ini.');
        }
        self::writePoints($item, self::connect($from, $to));
        self::append($item, 'ExtendedAttributes');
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
    if ($action === 'properties') {
      $item->setAttribute('Name', self::field($op, 'name', 250));
      if (array_key_exists('docs', $op)) {
        $doc = self::child($item, 'Documentation') ?? self::ensure($item, 'Documentation', 'NodeGraphicsInfos');
        self::writeText($doc, self::field($op, 'docs', 8000));
      }
      if (array_key_exists('condition', $op) && $item->localName === 'Transition') {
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
      return;
    }
    if ($action === 'geometry' && in_array($item, $nodes, true)) {
      $previous = self::bounds($item);
      $box = self::boxInput($op['box'] ?? null);
      self::writeBox($item, $box);
      if ($item->localName === 'Activity' && array_key_exists('lane', $op)) {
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

  private static function participant(DOMElement $item): string
  {
    return match ($item->localName) {
      'Pool' => $item->getAttribute('Process') ?: $item->getAttribute('Id'),
      'Activity' => $item->parentNode->parentNode->getAttribute('Id'),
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
    if (!$paths || count($paths) > 32) self::invalid('Paket harus memiliki antara 1 dan 32 diagram.');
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
