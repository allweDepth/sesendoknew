<?php

/** Reads BPSim values as data. Imported expressions never run in the browser. */
final class WorkflowSimulationScenarios
{
  private const NUMERIC = ['NumericParameter', 'FloatingParameter', 'IntegerParameter'];
  private const TIME = [
    'ms' => 1 / 60000, 'millisecond' => 1 / 60000, 's' => 1 / 60, 'sec' => 1 / 60, 'second' => 1 / 60,
    'm' => 1, 'min' => 1, 'minute' => 1, 'h' => 60, 'hr' => 60, 'hour' => 60,
    'd' => 1440, 'day' => 1440, 'w' => 10080, 'week' => 10080,
  ];

  public static function read(DOMElement $root): array
  {
    if ($root->localName !== 'BPSimData') throw new InvalidArgumentException('Format BPSim tidak dikenal.');
    $entries = array_slice(self::children($root, 'Scenario'), 0, 40);
    $ids = [];
    foreach ($entries as $index => $entry) {
      $id = $entry->getAttribute('id');
      if ($id !== '') $ids[$id] ??= $index;
    }
    $loaded = [];
    $stack = [];
    $resolve = static function (int $index) use (&$resolve, &$loaded, &$stack, $entries, $ids): array {
      if (isset($loaded[$index])) return $loaded[$index];
      $entry = $entries[$index];
      $parent = $entry->getAttribute('inherits');
      $scenario = [
        'cases' => 100, 'replications' => 1, 'seed' => 42, 'interval' => 0.0, 'unit' => 'min',
        'start' => null, 'horizon' => null, 'currency' => '', 'elements' => [], 'calendars' => [], 'notes' => [],
      ];
      $stack[$index] = true;
      if ($parent !== '') {
        if (isset($ids[$parent]) && !isset($stack[$ids[$parent]])) $scenario = $resolve($ids[$parent]);
        else $scenario['notes'][] = 'Pewarisan skenario BPSim tidak lengkap atau melingkar.';
      }
      $loaded[$index] = self::scenario($entry, $scenario, $index);
      unset($stack[$index]);
      return $loaded[$index];
    };
    return array_map($resolve, array_keys($entries));
  }

  private static function scenario(DOMElement $entry, array $scenario, int $index): array
  {
    $scenario['id'] = 'bpsim-'.$index;
    $scenario['name'] = mb_substr($entry->getAttribute('name') ?: 'Skenario BPSim '.($index + 1), 0, 160);
    $parameters = self::first($entry, 'ScenarioParameters');
    $unit = $parameters?->getAttribute('baseTimeUnit') ?: $scenario['unit'];
    $scenario['unit'] = $unit;
    $scenario['currency'] = $parameters?->getAttribute('baseCurrencyUnit') ?: $scenario['currency'];
    $unsupported = [];
    foreach (['replication' => ['replications', 1, 25], 'seed' => ['seed', 0, 4294967295]] as $attribute => [$key, $min, $max]) {
      $value = self::number($parameters?->getAttribute($attribute));
      if ($value !== null && $value >= $min) $scenario[$key] = (int)min($max, $value);
    }
    $start = self::first(self::first($parameters, 'Start'), 'DateTimeParameter')?->getAttribute('value');
    if ($start) {
      try { $scenario['start'] = (new DateTimeImmutable($start, new DateTimeZone('UTC')))->getTimestamp() / 60; }
      catch (Exception) { $unsupported[] = 'waktu mulai'; }
    }
    if ($horizon = self::first($parameters, 'Duration')) {
      $value = self::time($horizon, $unit);
      if ($value && $value[0] === 'constant' && $value[1] > 0) $scenario['horizon'] = $value[1];
      else $unsupported[] = 'batas waktu skenario';
    }

    foreach (array_slice(self::children($entry, 'Calendar'), 0, 40) as $calendar) {
      $id = $calendar->getAttribute('id');
      $windows = self::calendar($calendar->textContent, $scenario['start'], $scenario['horizon']);
      if ($id !== '' && $windows !== null) $scenario['calendars'][$id] = $windows;
      else $unsupported[] = 'aturan kalender iCalendar lanjutan';
    }

    $triggers = [];
    foreach (array_slice(self::children($entry, 'ElementParameters'), 0, 5000) as $entryParameters) {
      $key = self::reference($entryParameters->getAttribute('elementRef'));
      if ($key === '') continue;
      $settings = $scenario['elements'][$key] ?? [];
      $controls = self::first($entryParameters, 'ControlParameters');
      $timing = self::first($entryParameters, 'TimeParameters');
      $resources = self::first($entryParameters, 'ResourceParameters');
      $cost = self::first($entryParameters, 'CostParameters');
      $priority = self::first($entryParameters, 'PriorityParameters');

      foreach (['TriggerCount' => 'count', 'Probability' => 'probability'] as $tag => $field) {
        if (!$parameter = self::first($controls, $tag)) continue;
        $value = self::constant($parameter);
        if ($value === null || ($field === 'count' && ($value <= 0 || floor($value) !== $value))) $unsupported[] = $tag;
        else {
          $settings[$field] = $value;
          if ($field === 'count') $triggers[$key] = (int)min($value, 20000);
        }
      }
      if ($arrival = self::first($controls, 'InterTriggerTimer')) {
        $value = self::time($arrival, $unit);
        if ($value !== null) {
          $settings['arrival'] = $value;
          if ($value[0] === 'constant') $scenario['interval'] = $value[1];
        } else $unsupported[] = 'pola kedatangan';
      }
      if ($condition = self::first($controls, 'Condition')) {
        $value = self::flag($condition);
        if ($value !== null) $settings['condition'] = $value;
        else $settings['unsupportedCondition'] = true;
      }
      if ($timing) {
        $times = [];
        foreach (self::children($timing) as $parameter) {
          $value = self::time($parameter, $unit);
          if ($value && in_array($parameter->localName, ['ProcessingTime', 'SetupTime', 'ValidationTime', 'ReworkTime'], true)) {
            $times[] = $value;
          } elseif ($value && $parameter->localName === 'TransferTime') {
            $settings['transfer'] = $value;
          } else {
            $unsupported[] = $parameter->localName;
            if ($parameter->localName === 'ProcessingTime' && !$value) $settings['unsupportedDuration'] = true;
          }
        }
        if ($times) $settings['durations'] = $times;
      }

      if ($selection = self::first($resources, 'Selection')) {
        $expression = self::first($selection, 'ExpressionParameter')?->getAttribute('value') ?: '';
        $choices = self::resourceSelection($expression);
        if ($choices !== null) $settings['choices'] = $choices;
        else $settings['unsupportedResources'] = true;
      }
      foreach (['Quantity' => 'quantity', 'Availability' => 'availability'] as $tag => $field) {
        $parameter = self::first($resources, $tag);
        if (!$parameter) continue;
        $limits = [];
        foreach (self::children($parameter) as $limit) {
          $value = self::numeric($limit) ?? self::booleanValue($limit);
          if ($value === null) {
            $unsupported[] = $tag;
            continue;
          }
          $refs = preg_split('/\s+/', trim($limit->getAttribute('validFor')), -1, PREG_SPLIT_NO_EMPTY);
          if (array_diff($refs, array_keys($scenario['calendars']))) $unsupported[] = 'kalender kapasitas yang tidak didukung';
          $limits[] = ['value' => (float)$value, 'calendars' => $refs];
        }
        if ($limits) $settings[$field] = $limits;
      }
      foreach (['FixedCost' => 'fixed', 'UnitCost' => 'hourly'] as $tag => $field) {
        if (!$parameter = self::first($cost, $tag)) continue;
        $value = self::constant($parameter);
        $input = self::children($parameter)[0] ?? null;
        $currency = $input?->getAttribute('currencyUnit');
        $factor = $field === 'hourly' ? self::unit($input?->getAttribute('timeUnit') ?: 'hour') : 60;
        if ($value !== null && $factor && (!$currency || !$scenario['currency'] || $currency === $scenario['currency'])) {
          $settings[$field] = $value * 60 / $factor;
          if ($currency) $scenario['currency'] = $currency;
        } else $unsupported[] = 'tarif atau konversi mata uang';
      }
      if ($order = self::first($priority, 'Priority')) {
        $value = self::constant($order);
        if ($value !== null) $settings['priority'] = $value;
        else $unsupported[] = 'ekspresi prioritas';
      }
      if (self::flag(self::first($priority, 'Interruptible')) === true) $unsupported[] = 'preempsi prioritas';
      if (self::children(self::first($entryParameters, 'PropertyParameters'))) $unsupported[] = 'aturan data kasus';
      if ($settings) $scenario['elements'][$key] = $settings;
    }
    if ($triggers) $scenario['cases'] = min(20000, array_sum($triggers));
    if (self::children(self::first($parameters, 'PropertyParameters'))) $unsupported[] = 'properti kasus awal';
    if ($unsupported) $scenario['notes'][] = 'Parameter BPSim yang belum didukung: '.implode(', ', array_unique($unsupported)).'.';
    $scenario['notes'] = array_values(array_unique($scenario['notes']));
    return $scenario;
  }

  public static function reference(string $id): string
  {
    return strtolower(preg_replace('/^Id_/i', '', trim($id)));
  }

  public static function duration(string $value): ?float
  {
    if (!preg_match('/^P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?)?$/D', $value, $parts) || count($parts) < 2) {
      return null;
    }
    return (float)($parts[1] ?? 0) * 10080 + (float)($parts[2] ?? 0) * 1440
      + (float)($parts[3] ?? 0) * 60 + (float)($parts[4] ?? 0) + (float)($parts[5] ?? 0) / 60;
  }

  private static function time(DOMElement $parameter, string $unit): ?array
  {
    $values = self::children($parameter);
    if (count($values) !== 1 || $values[0]->hasAttribute('validFor')) return null;
    $value = $values[0];
    if ($value->localName === 'DurationParameter') {
      $minutes = self::duration($value->getAttribute('value'));
      return $minutes === null ? null : ['constant', $minutes];
    }
    $factor = self::unit($value->getAttribute('timeUnit') ?: $unit);
    if ($factor === null) return null;
    $number = self::numeric($value);
    if ($number !== null) return ['constant', $number * $factor];
    $get = static fn ($key): ?float => self::number($value->getAttribute($key));
    $min = $get('min');
    $max = $get('max');
    $mean = $get('mean');
    $mode = $get('mode');
    $deviation = $get('standardDeviation');
    return match ($value->localName) {
      'UniformDistribution' => $min !== null && $max !== null && $min <= $max ? ['uniform', $min * $factor, $max * $factor] : null,
      'TriangularDistribution' => $min !== null && $mode !== null && $max !== null && $min <= $mode && $mode <= $max
        ? ['triangular', $min * $factor, $mode * $factor, $max * $factor] : null,
      'ExponentialDistribution', 'NegativeExponentialDistribution' => $mean > 0 ? ['exponential', $mean * $factor] : null,
      'NormalDistribution' => $mean !== null && $deviation !== null ? ['normal', $mean * $factor, $deviation * $factor, 0, null] : null,
      'TruncatedNormalDistribution' => $mean !== null && $deviation !== null && $min !== null && $max !== null && $min <= $max
        ? ['normal', $mean * $factor, $deviation * $factor, $min * $factor, $max * $factor] : null,
      'LogNormalDistribution' => $mean !== null && $deviation !== null ? ['lognormal', $mean, $deviation, $factor] : null,
      'WeibullDistribution' => $get('shape') > 0 && $get('scale') > 0
        ? ['weibull', $get('shape'), $get('scale') * $factor] : null,
      default => null,
    };
  }

  private static function resourceSelection(string $raw): ?array
  {
    if (strlen($raw) > 4096 || trim($raw) === '') return null;
    $alternatives = [];
    $demand = [];
    $offset = 0;
    while (preg_match('/\G\s*bpsim:getResource\(\s*(["\x27])([^"\x27]{1,160})\1\s*,\s*([1-9]\d{0,3})\s*\)\s*/i', $raw, $match, 0, $offset)) {
      $id = self::reference($match[2]);
      $demand[$id] = ($demand[$id] ?? 0) + (int)$match[3];
      $offset += strlen($match[0]);
      if ($offset === strlen($raw)) {
        $alternatives[] = $demand;
        return $alternatives;
      }
      if (!preg_match('/\G(and\b|or\b|\|\||&&|\|)\s*/i', $raw, $join, 0, $offset)) return null;
      if (in_array(strtolower($join[1]), ['or', '||'], true)) {
        $alternatives[] = $demand;
        $demand = [];
      }
      $offset += strlen($join[0]);
    }
    return null;
  }

  private static function calendar(string $text, ?float $scenarioStart, ?float $horizon): ?array
  {
    if (strlen($text) > 120000 || str_contains($text, 'BEGIN:VTIMEZONE')) return null;
    $text = preg_replace('/\r?\n[ \t]/', '', $text);
    $result = [];
    $events = [];
    preg_match_all('/BEGIN:VEVENT\s*(.*?)\s*END:VEVENT/s', $text, $events);
    foreach ($events[1] as $event) {
      $properties = [];
      foreach (preg_split('/\r?\n/', $event) as $line) {
        $pair = explode(':', $line, 2);
        if (count($pair) !== 2) continue;
        $name = explode(';', $pair[0], 2)[0];
        $properties[$name][] = $pair;
      }
      if (isset($properties['RECURRENCE-ID']) || isset($properties['RDATE'])) return null;
      if (($properties['STATUS'][0][1] ?? '') === 'CANCELLED') continue;
      $start = self::calendarDate($properties['DTSTART'][0] ?? []);
      $end = self::calendarDate($properties['DTEND'][0] ?? [], $start?->getTimezone());
      $length = $end && $start ? ($end->getTimestamp() - $start->getTimestamp()) / 60
        : self::duration($properties['DURATION'][0][1] ?? '');
      if (!$start || $length === null || $length <= 0) return null;
      $rule = [];
      foreach (explode(';', $properties['RRULE'][0][1] ?? '') as $part) {
        $pair = explode('=', $part, 2);
        if (count($pair) === 2) $rule[$pair[0]] = $pair[1];
      }
      if (array_diff(array_keys($rule), ['FREQ', 'BYDAY', 'INTERVAL', 'COUNT', 'UNTIL', 'WKST'])
        || !in_array($rule['FREQ'] ?? '', ['', 'DAILY', 'WEEKLY'], true)) return null;
      $date = $start;
      $interval = max(1, (int)($rule['INTERVAL'] ?? 1));
      $count = max(1, (int)($rule['COUNT'] ?? 4000));
      $until = self::calendarDate(['UNTIL', $rule['UNTIL'] ?? ''], $start->getTimezone());
      $days = isset($rule['BYDAY']) ? explode(',', $rule['BYDAY']) : (($rule['FREQ'] ?? '') === 'WEEKLY' ? [strtoupper(substr($start->format('D'), 0, 2))] : []);
      $excluded = [];
      foreach ($properties['EXDATE'] ?? [] as [$attribute, $values]) {
        foreach (explode(',', $values) as $excludedDate) {
          $exception = self::calendarDate([$attribute, $excludedDate], $start->getTimezone());
          if ($exception) $excluded[$exception->getTimestamp()] = true;
        }
      }
      $maxTime = ($scenarioStart ?? ($start->getTimestamp() / 60)) + min(525600, $horizon ?? 525600);
      $weekStart = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7][$rule['WKST'] ?? 'MO'] ?? 1;
      $offset = ((int)$start->format('N') - $weekStart + 7) % 7;
      for ($day = 0, $occurrence = 0; $day < 20000 && $occurrence < $count && count($result) < 4000; $day++, $date = $date->modify('+1 day')) {
        $at = $date->getTimestamp() / 60;
        if ($at > $maxTime || ($until && $date > $until)) break;
        $eligible = ($rule['FREQ'] ?? '') === 'WEEKLY' ? intdiv($day + $offset, 7) % $interval === 0 : $day % $interval === 0;
        if ($eligible && (!$days || in_array(strtoupper(substr($date->format('D'), 0, 2)), $days, true))) {
          $occurrence++;
          if (!isset($excluded[$date->getTimestamp()]) && ($scenarioStart === null || $at + $length > $scenarioStart)) {
            $result[] = [$at, $at + $length];
          }
        }
        if (!$rule) break;
      }
    }
    usort($result, static fn ($a, $b) => $a[0] <=> $b[0]);
    return $result;
  }

  private static function calendarDate(array $property, ?DateTimeZone $default = null): ?DateTimeImmutable
  {
    [$attribute, $value] = $property + ['', ''];
    if (!preg_match('/^\d{8}(?:T\d{6}Z?)?$/D', $value)) return null;
    try {
      preg_match('/;TZID=([^;]+)/', $attribute, $timeZone);
      $utc = str_ends_with($value, 'Z');
      $zone = $utc ? new DateTimeZone('UTC') : (isset($timeZone[1]) ? new DateTimeZone(trim($timeZone[1], '"')) : ($default ?? new DateTimeZone('UTC')));
      return DateTimeImmutable::createFromFormat(str_contains($value, 'T') ? '!Ymd\THis' : '!Ymd', rtrim($value, 'Z'), $zone) ?: null;
    } catch (Exception) {
      return null;
    }
  }

  private static function children(?DOMElement $parent, ?string $tag = null): array
  {
    $result = [];
    if ($parent) {
      foreach ($parent->childNodes as $node) {
        if ($node instanceof DOMElement && $node->localName !== 'ResultRequest' && ($tag === null || $tag === $node->localName)) $result[] = $node;
      }
    }
    return $result;
  }

  private static function first(?DOMElement $node, string $tag): ?DOMElement
  {
    return self::children($node, $tag)[0] ?? null;
  }

  private static function number(?string $value): ?float
  {
    return is_numeric($value) && is_finite((float)$value) && (float)$value >= 0 ? (float)$value : null;
  }

  private static function numeric(DOMElement $node): ?float
  {
    return in_array($node->localName, self::NUMERIC, true) ? self::number($node->getAttribute('value')) : null;
  }

  private static function constant(?DOMElement $parameter): ?float
  {
    $values = self::children($parameter);
    return count($values) === 1 && !$values[0]->hasAttribute('validFor') ? self::numeric($values[0]) : null;
  }

  private static function booleanValue(DOMElement $node): ?bool
  {
    return $node->localName === 'BooleanParameter' ? filter_var($node->getAttribute('value'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
  }

  private static function flag(?DOMElement $parameter): ?bool
  {
    $values = self::children($parameter);
    return count($values) === 1 && !$values[0]->hasAttribute('validFor') ? self::booleanValue($values[0]) : null;
  }

  private static function unit(string $raw): ?float
  {
    return self::TIME[strtolower($raw)] ?? self::TIME[rtrim(strtolower($raw), 's')] ?? null;
  }
}
