'use strict';

class EventQueue {
  heap = [];
  order = 0;

  static before(a, b) {
    return a.at < b.at || (a.at === b.at && (a.stage < b.stage || (a.stage === b.stage && a.order < b.order)));
  }

  push(at, stage, action) {
    const task = {at, stage, action, order: this.order++};
    let index = this.heap.length;
    this.heap.push(task);
    while (index > 0) {
      const parent = (index - 1) >> 1;
      if (!EventQueue.before(task, this.heap[parent])) break;
      this.heap[index] = this.heap[parent];
      index = parent;
    }
    this.heap[index] = task;
  }

  pop() {
    const first = this.heap[0], last = this.heap.pop();
    if (!this.heap.length) return first;
    let index = 0;
    while (index * 2 + 1 < this.heap.length) {
      let next = index * 2 + 1;
      if (next + 1 < this.heap.length && EventQueue.before(this.heap[next + 1], this.heap[next])) next++;
      if (!EventQueue.before(this.heap[next], last)) break;
      this.heap[index] = this.heap[next];
      index = next;
    }
    this.heap[index] = last;
    return first;
  }
}

function reference(id) {
  return String(id || '').trim().replace(/^Id_/i, '').toLowerCase();
}

function seeded(seed) {
  let state = seed >>> 0;
  return () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let z = Math.imul(state ^ state >>> 15, state | 1);
    z ^= z + Math.imul(z ^ z >>> 7, z | 61);
    return ((z ^ z >>> 14) >>> 0) / 4294967296;
  };
}

function sample([type, a, b, c, d], random) {
  const u = random();
  switch (type) {
    case 'constant': return a;
    case 'uniform': return a + (b - a) * u;
    case 'exponential': return -a * Math.log1p(-u);
    case 'triangular': return u * (c - a) <= b - a ? a + Math.sqrt(u * (c - a) * (b - a))
      : c - Math.sqrt((1 - u) * (c - a) * (c - b));
    case 'weibull': return b * Math.pow(-Math.log1p(-u), 1 / a);
    case 'normal':
    case 'lognormal': {
      for (let attempt = 0; attempt < 100; attempt++) {
        const z = Math.sqrt(-2 * Math.log1p(-random())) * Math.cos(2 * Math.PI * random());
        const value = a + b * z;
        if (type === 'lognormal') return Math.exp(value) * c;
        if (value >= c && (d === null || value <= d)) return value;
      }
      return Math.max(c, Math.min(d ?? Infinity, a));
    }
    default: throw new Error('Distribusi waktu BPSim tidak dikenal.');
  }
}

function timerMinutes(value) {
  const match = String(value || '').match(/^(?:R(\d*)\/)?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?)?$/);
  if (!match || !match.slice(2).some(part => part !== undefined)) return null;
  const [, recurrence, weeks, days, hours, minutes, seconds] = match;
  return {minutes: (+weeks || 0) * 10080 + (+days || 0) * 1440 + (+hours || 0) * 60 + (+minutes || 0) + (+seconds || 0) / 60,
    count: recurrence === undefined ? 1 : (recurrence === '' ? Infinity : Math.max(1, +recurrence))};
}

function mapList(map, key, item) {
  if (!map.has(key)) map.set(key, []);
  map.get(key).push(item);
}

function createGraph(canvases, current, scenario) {
  const elements = new Map(Object.entries(scenario.elements || {}));
  const graphs = new Map();
  const graphsByCanvas = new Map();
  const allNodes = new Map();
  const bucket = canvas => canvas.key.split(':')[0];
  for (const canvas of canvases) {
    for (const owner of canvas.owners) {
      const nodes = canvas.nodes.filter(node => node.owner === owner.id);
      if (!nodes.length) continue;
      const graph = {nodes: new Map(), incoming: new Map(), outgoing: new Map(), joins: new Map(), starts: []};
      for (const raw of nodes) {
        const node = {...raw, graph, canvasKey: canvas.key, boundaries: [], messages: [], options: bucket(canvas) === current.split(':')[0] ? elements.get(reference(raw.id)) || {} : {}};
        graph.nodes.set(node.id, node);
        allNodes.set(bucket(canvas) + '/' + reference(node.id), node);
        if (node.kind === 'start' && !node.boundary) graph.starts.push(node);
      }
      for (const node of graph.nodes.values()) {
        const parent = graph.nodes.get(node.boundary);
        if (parent) parent.boundaries.push(node);
      }
      for (const raw of canvas.edges) {
        if (raw.kind !== 'Transition' || !graph.nodes.has(raw.from) || !graph.nodes.has(raw.to)) continue;
        const edge = {...raw, from: graph.nodes.get(raw.from), to: graph.nodes.get(raw.to),
          options: bucket(canvas) === current.split(':')[0] ? elements.get(reference(raw.id)) || {} : {}};
        mapList(graph.incoming, raw.to, edge);
        mapList(graph.outgoing, raw.from, edge);
      }
      graphs.set(bucket(canvas) + '/' + reference(owner.id), graph);
      mapList(graphsByCanvas, canvas.key, {id: reference(owner.id), graph});
    }
  }

  for (const canvas of canvases) {
    for (const edge of canvas.edges) {
      if (edge.kind !== 'MessageFlow') continue;
      const source = allNodes.get(bucket(canvas) + '/' + reference(edge.from));
      const target = allNodes.get(bucket(canvas) + '/' + reference(edge.to));
      if (source && target) {
        target.receives = true;
        source.messages.push(target);
      }
    }
    for (const node of canvas.nodes) {
      if (!node.subTarget) continue;
      const source = allNodes.get(bucket(canvas) + '/' + reference(node.id));
      const candidates = graphsByCanvas.get(node.targetCanvas) ?? [];
      const child = node.targetCanvas
        ? candidates.find(item => item.id === reference(node.subTarget))?.graph
          ?? (candidates.length === 1 ? candidates[0].graph : null)
        : graphs.get(bucket(canvas) + '/' + reference(node.subTarget));
      if (source && child) source.child = child;
    }
  }
  const selected = canvases.find(canvas => canvas.key === current);
  const starts = selected.owners.flatMap(owner => graphs.get(bucket(selected) + '/' + reference(owner.id))?.starts || [])
    .filter(node => !node.receives);
  return {starts, nodes: [...allNodes.values()]};
}

function reachable(join, incoming) {
  const map = new Map();
  for (const edge of incoming) {
    const pending = [edge.from], seen = new Set([join.id]);
    for (let next = 0; next < pending.length; next++) {
      const node = pending[next];
      if (seen.has(node.id)) continue;
      seen.add(node.id);
      for (const prior of join.graph.incoming.get(node.id) || []) pending.push(prior.from);
    }
    seen.delete(join.id);
    map.set(edge.id, seen);
  }
  return map;
}

function resultCounter(map, id, name) {
  if (!map.has(id)) map.set(id, {id, name, visits: 0, wait: 0, work: 0, cost: 0});
  return map.get(id);
}

function runSimulation(canvases, canvas, scenario, options, progress = () => {}) {
  const {cases, replications, seed, interval, duration, horizon, startId, resources, calendars, importedArrivals} = options;
  if (!Number.isInteger(cases) || cases < 1 || !Number.isInteger(replications) || replications < 1 || replications > 25
    || cases * replications > 20000 || !Number.isSafeInteger(seed) || seed < 0 || seed > 4294967295
    || ![interval, duration, horizon].every(value => Number.isFinite(value) && value >= 0)) {
    throw new Error('Gunakan maksimal 20.000 kasus total, 25 replikasi, dan nilai waktu yang valid.');
  }
  const graph = createGraph(canvases, canvas, scenario);
  const starts = startId ? graph.starts.filter(node => node.id === startId) : graph.starts;
  if (!starts.length) throw new Error('Diagram perlu event Mulai yang dapat menerima kasus dari luar.');
  if (startId && !starts.some(node => node.id === startId)) throw new Error('Event Mulai terpilih tidak tersedia.');

  const notes = new Set(scenario.notes || []);
  const statistics = new Map(), routes = new Map(), resourceStats = new Map();
  const result = {name: scenario.name, currency: scenario.currency, cases: cases * replications, completed: 0,
    cycle: 0, cost: 0, delivered: 0, interrupted: 0, subprocesses: 0, trace: []};
  let processed = 0;
  const origin = scenario.start ?? 0;
  const calendarWindows = new Map(Object.entries(scenario.calendars || {}).map(([id, windows]) => [id, mergeWindows(windows)]));
  if (calendars && !calendarWindows.size) notes.add('Skenario ini tidak memiliki kalender BPSim yang dapat digunakan.');

  for (let repeat = 0; repeat < replications; repeat++) {
    const busy = new Map(), waiting = new Set();
    const queue = new EventQueue();
    const random = seeded((seed + Math.imul(repeat, 2654435761)) >>> 0);
    let dispatchAt = Infinity;

    function activeLimit(limits, at, fallback) {
      const base = (limits || []).filter(item => !item.calendars.length).at(-1)?.value;
      const matching = (limits || []).filter(item => item.calendars.length
        && (!calendars || item.calendars.some(id => currentWindow(calendarWindows.get(id), at)))).at(-1);
      return calendars ? matching?.value ?? base ?? (limits?.length ? 0 : fallback)
        : base > 0 ? base : matching?.value ?? base ?? fallback;
    }

    function capacity(id, at) {
      const pool = scenario.elements?.[id];
      return activeLimit(pool?.availability, at, 1) > 0
        ? Math.max(0, activeLimit(pool?.quantity, at, options.capacity || 1)) : 0;
    }

    function nextChange(choices, at) {
      let first = Infinity;
      for (const id of choices) {
        const pool = scenario.elements?.[id];
        for (const limit of [...(pool?.quantity || []), ...(pool?.availability || [])]) {
          for (const ref of limit.calendars) {
            const window = upcomingWindow(calendarWindows.get(ref), at);
            if (window) first = Math.min(first, window[0] > at ? window[0] : window[1]);
          }
        }
      }
      return first;
    }

    function workEnds(at, minutes, demand) {
      if (!calendars || !demand.length) return at + minutes;
      for (let step = 0; step < 4000; step++) {
        const change = nextChange(demand.map(([id]) => id), at);
        if (demand.every(([id, units]) => capacity(id, at) >= units)) {
          if (at + minutes <= change) return at + minutes;
          minutes -= change - at;
        }
        if (!Number.isFinite(change)) return Infinity;
        at = change;
      }
      return Infinity;
    }

    function scheduleDispatch(at) {
      if (!waiting.size || !Number.isFinite(at) || at > dispatchAt || at > limit) return;
      if (at === dispatchAt) return;
      dispatchAt = at;
      queue.push(at, 2, () => {
        if (dispatchAt !== at) return;
        dispatchAt = Infinity;
        const sorted = [...waiting].sort((a, b) => (b.node.options.priority ?? 0) - (a.node.options.priority ?? 0)
          || a.ready - b.ready || a.order - b.order);
        let next = Infinity;
        for (const token of sorted) {
          if (!token.scope.tokens.has(token)) { waiting.delete(token); continue; }
          const demand = token.choices.find(choice => choice.every(([id, units]) => capacity(id, at) - (busy.get(id) || 0) >= units));
          if (demand) {
            const end = workEnds(at, token.duration, demand);
            if (Number.isFinite(end)) {
              waiting.delete(token);
              startWork(token, at, end, demand);
              continue;
            }
          }
          if (calendars) next = Math.min(next, nextChange(token.choices.flat().map(([id]) => id), at));
        }
        scheduleDispatch(next);
      });
    }

    function createScope(instance, parent = null, childGraph = null) {
      const scope = {instance, parent, childGraph, tokens: new Set(), parked: new Map(), ended: false, closed: false};
      if (!parent) instance.scope = scope;
      return scope;
    }

    function spawn(scope, node, at, edge = null) {
      if (scope.closed) return;
      const token = {node, scope, edge, order: queue.order, parked: false};
      scope.tokens.add(token);
      queue.push(at, 1, () => enter(token, at));
    }

    function release(token, at) {
      if (!token.lease) return;
      for (const [id, units] of token.lease.demand) busy.set(id, (busy.get(id) || 0) - units);
      token.lease = null;
      scheduleDispatch(at);
    }

    function closeScope(scope, at, terminate = false, notifyParent = true) {
      if (scope.closed || (!terminate && scope.tokens.size)) return;
      scope.closed = true;
      for (const token of scope.tokens) {
        waiting.delete(token);
        release(token, at);
        if (token.child) closeScope(token.child, at, true, false);
      }
      scope.tokens.clear();
      if (!notifyParent) return;
      if (scope.parent && scope.parent.scope.tokens.has(scope.parent)) {
        if (scope.ended) {
          result.subprocesses++;
          leave(scope.parent, at);
        } else {
          scope.parent.scope.tokens.delete(scope.parent);
          closeScope(scope.parent.scope, at);
        }
      } else if (!scope.parent && scope.ended) {
        result.completed++;
        result.cycle += at - scope.instance.at;
      }
    }

    function choose(node) {
      const edges = node.graph.outgoing.get(node.id) || [];
      if (!['exclusive', 'inclusive'].includes(node.kind)) return edges;
      const eligible = [], fallback = [];
      for (const edge of edges) {
        if (edge.defaultRoute || /^(?:condition:\s*)?(?:otherwise|default)$/i.test(edge.condition.trim())) {
          fallback.push(edge);
          continue;
        }
        const override = options.weights?.[edge.id];
        const condition = edge.options.condition;
        if (override === undefined && (edge.options.unsupportedCondition || (edge.condition && condition === undefined && edge.options.probability === undefined))) {
          notes.add('Ekspresi kondisi tidak dievaluasi. Cabang tanpa nilai eksplisit memakai bobot bawaan; atur bobot untuk skenario tertentu.');
        }
        if (override === undefined && condition === false) continue;
        const weight = override ?? edge.options.probability ?? 1;
        if (weight > 0) eligible.push({edge, weight, explicit: override !== undefined || edge.options.probability !== undefined,
          condition: override === undefined && condition === true});
      }
      if (!eligible.length) return fallback.slice(0, 1);
      if (node.kind === 'inclusive') {
        const matched = eligible.filter(item => item.condition || !item.explicit || random() < Math.min(1, item.weight)).map(item => item.edge);
        return matched.length ? matched : fallback.slice(0, 1);
      }
      const conditional = eligible.find(item => item.condition);
      if (conditional) return [conditional.edge];
      let draw = random() * eligible.reduce((total, item) => total + item.weight, 0);
      return [(eligible.find(item => (draw -= item.weight) < 0) || eligible.at(-1)).edge];
    }

    function leave(token, at) {
      const {scope, node} = token;
      if (!scope.tokens.delete(token)) return;
      if (options.trace && repeat === 0 && scope.instance.number === 0 && result.trace.length < 500) {
        result.trace.push({id: node.id, canvas: node.canvasKey, name: node.name || node.kind, time: at - scope.instance.at});
      }
      for (const target of node.messages) {
        const instance = scope.instance;
        const receiver = [...scope.tokens].find(candidate => candidate.node === target && candidate.awaiting);
        if (receiver) {
          receiver.awaiting = false;
          queue.push(at, 1, () => enter(receiver, at, true));
          result.delivered++;
        } else if (target.kind === 'start') {
          spawn(instance.scope, target, at);
          result.delivered++;
        } else {
          instance.messages.set(target.id, (instance.messages.get(target.id) || 0) + 1);
        }
      }
      if (node.kind === 'end') scope.ended = true;
      if (node.kind === 'end' && /terminate/i.test(node.eventTrigger)) { closeScope(scope, at, true); return; }
      for (const edge of choose(node)) {
        if (['exclusive', 'inclusive', 'parallel'].includes(node.kind)) {
          resultCounter(routes, edge.id, (node.name || 'Gateway') + ' → ' + (edge.name || edge.to.name || 'Alur')).visits++;
        }
        const transfer = edge.options.transfer ? sample(edge.options.transfer, random) : 0;
        if (Number.isFinite(transfer)) spawn(scope, edge.to, at + transfer, edge);
      }
      drainJoins(scope, at);
      closeScope(scope, at);
    }

    function drainJoins(scope, at) {
      for (const [node, parked] of scope.parked) {
        const active = parked.filter(token => scope.tokens.has(token));
        const incoming = node.graph.incoming.get(node.id) || [];
        if (!active.length) { scope.parked.delete(node); continue; }
        const batch = [];
        let hold = false;
        for (const edge of incoming) {
          const token = active.find(item => item.edge === edge);
          if (token) batch.push(token);
          else if (node.kind === 'parallel') { hold = true; break; }
          else {
            if (!node.graph.joins.has(node.id)) node.graph.joins.set(node.id, reachable(node, incoming));
            const upstream = node.graph.joins.get(node.id).get(edge.id);
            if ([...scope.tokens].some(item => item.node !== node && upstream.has(item.node.id))) { hold = true; break; }
          }
        }
        if (!hold && batch.length) {
          for (const token of batch) scope.tokens.delete(token);
          scope.parked.set(node, active.filter(item => !batch.includes(item)));
          const merged = {node, scope, order: queue.order, joined: true};
          scope.tokens.add(merged);
          queue.push(at, 1, () => enter(merged, at));
        }
      }
    }

    function armBoundary(token, at) {
      for (const boundary of token.node.boundaries) {
        const timer = timerMinutes(boundary.timer);
        const imported = boundary.options.durations?.[0];
        if (!timer && !imported) {
          notes.add('Boundary event selain timer belum disimulasikan.');
          continue;
        }
        const delay = imported ? sample(imported, random) : timer.minutes;
        if (!(delay > 0) || !Number.isFinite(delay)) continue;
        const fire = (date, remaining) => {
          if (!token.scope.tokens.has(token)) return;
          if (boundary.interrupting) {
            release(token, date);
            token.scope.tokens.delete(token);
            if (token.child) closeScope(token.child, date, true);
            result.interrupted++;
          }
          spawn(token.scope, boundary, date);
          if (!boundary.interrupting && remaining > 1) queue.push(date + delay, 0, () => fire(date + delay, remaining - 1));
        };
        queue.push(at + delay, 0, () => fire(at + delay, timer?.count ?? 1));
      }
    }

    function startWork(token, at, end, demand) {
      for (const [id, units] of demand) busy.set(id, (busy.get(id) || 0) + units);
      token.lease = {demand};
      armBoundary(token, at);
      queue.push(end, 0, () => {
        if (!token.scope.tokens.has(token)) return;
        const {node, duration: minutes} = token;
        const activity = resultCounter(statistics, node.id, node.name || 'Aktivitas');
        activity.visits++;
        activity.wait += at - token.ready;
        activity.work += minutes;
        let cost = resources ? (node.options.fixed || 0) + (node.options.hourly || 0) * minutes / 60 : 0;
        for (const [id, units] of demand) {
          const usage = resultCounter(resourceStats, id, scenario.poolNames?.[id] || id);
          const pool = scenario.elements?.[id];
          const amount = (pool?.fixed || 0) * units + (pool?.hourly || 0) * units * minutes / 60;
          usage.visits++;
          usage.work += units * minutes;
          usage.cost += amount;
          cost += amount;
        }
        activity.cost += cost;
        result.cost += cost;
        release(token, end);
        leave(token, end);
      });
    }

    function enter(token, at, delivered = false) {
      const {node, scope} = token;
      if (!scope.tokens.has(token)) return;
      if (node.receives && node.kind !== 'start' && !delivered) {
        const queued = scope.instance.messages.get(node.id) || 0;
        if (!queued) { token.awaiting = true; return; }
        scope.instance.messages.set(node.id, queued - 1);
        result.delivered++;
      }
      if (!token.joined && ['parallel', 'inclusive'].includes(node.kind) && (node.graph.incoming.get(node.id)?.length ?? 0) > 1) {
        mapList(scope.parked, node, token);
        drainJoins(scope, at);
        return;
      }
      if (node.kind === 'subprocess' && node.child?.starts.length) {
        let depth = 0;
        for (let parent = scope.parent; parent; parent = parent.scope.parent) depth++;
        if (depth >= 24) throw new Error('Rangkaian subproses melampaui kedalaman simulasi.');
        token.child = createScope(scope.instance, token, node.child);
        armBoundary(token, at);
        for (const start of node.child.starts.filter(item => !item.receives)) spawn(token.child, start, at);
        if (!token.child.tokens.size) closeScope(token.child, at);
        return;
      }
      if (!['task', 'user', 'service', 'subprocess'].includes(node.kind)) {
        if (node.eventTrigger && !/^(none|message|timer|terminate)$/i.test(node.eventTrigger)) {
          notes.add('Pemicu event lanjutan diperlakukan sebagai jalur biasa.');
        }
        const timer = node.kind === 'event' && !node.boundary ? timerMinutes(node.timer) : null;
        if (timer?.minutes > 0) queue.push(at + timer.minutes, 0, () => { if (scope.tokens.has(token)) leave(token, at + timer.minutes); });
        else leave(token, at);
        return;
      }
      if (node.kind === 'subprocess') notes.add('Subproses tanpa diagram tertaut memakai durasi aktivitas.');
      const override = options.activity?.[node.id];
      if (node.options.unsupportedDuration && override?.duration === undefined) {
        throw new Error('Durasi ekspresi BPSim pada "' + (node.name || 'Aktivitas') + '" membutuhkan durasi manual.');
      }
      if (node.options.unsupportedResources && resources && !override?.pool) {
        throw new Error('Tetapkan sumber daya manual untuk "' + (node.name || 'Aktivitas') + '" atau matikan kapasitas sumber daya.');
      }
      token.duration = override?.duration ?? (node.options.durations || [['constant', duration]])
        .reduce((total, item) => total + sample(item, random), 0);
      if (!Number.isFinite(token.duration) || token.duration < 0) throw new Error('Durasi aktivitas tidak valid.');
      token.ready = at;
      const choices = override?.pool ? [{[override.pool]: override.units || 1}] : node.options.choices;
      token.choices = resources && choices?.length ? choices.map(choice => Object.entries(choice)) : [[]];
      if (token.choices.every(choice => !choice.length)) startWork(token, at, at + token.duration, []);
      else { waiting.add(token); scheduleDispatch(at); }
    }

    const limit = horizon > 0 ? origin + horizon : Infinity;
    const feeds = starts.map(node => ({node, at: origin, count: node.options.count ?? Infinity}));
    let arrived = 0;
    for (; arrived < cases; arrived++) {
      const available = feeds.filter(feed => feed.count > 0);
      if (!available.length) break;
      const feed = available.reduce((first, candidate) => candidate.at < first.at ? candidate : first);
      if (feed.at > limit) break;
      const instance = {at: feed.at, number: arrived, messages: new Map()};
      spawn(createScope(instance), feed.node, feed.at);
      const spacing = importedArrivals && feed.node.options.arrival ? sample(feed.node.options.arrival, random) : interval;
      feed.at += Number.isFinite(spacing) ? spacing : Infinity;
      if (importedArrivals) feed.count--;
      // In the absence of a time interval, distribute simultaneous arrivals across starts.
      feeds.push(feeds.splice(feeds.indexOf(feed), 1)[0]);
    }
    if (arrived < cases) notes.add('Sebagian kasus tidak masuk pada batas waktu atau kuota kedatangan skenario.');

    while (queue.heap.length) {
      const event = queue.pop();
      if (event.at > limit) break;
      if (++processed > 250000) throw new Error('Simulasi melampaui batas 250.000 kejadian. Periksa perulangan atau kurangi kasus.');
      event.action();
    }
    if (waiting.size) notes.add('Sebagian aktivitas berhenti dalam antrean kapasitas atau kalender.');
    progress((repeat + 1) / replications);
  }
  if (result.trace.length === 500) notes.add('Jejak yang ditampilkan dibatasi hingga 500 langkah pertama.');
  if (result.completed < result.cases) notes.add('Kasus yang belum selesai dapat tertahan pada konektor, gateway, atau batas waktu skenario.');
  return {...result, activities: [...statistics.values()], routes: [...routes.values()],
    resources: [...resourceStats.values()], notes: [...notes]};
}

function mergeWindows(windows) {
  const merged = [];
  for (const pair of windows) {
    const last = merged.at(-1);
    if (last && last[1] >= pair[0]) last[1] = Math.max(last[1], pair[1]);
    else merged.push([...pair]);
  }
  return merged;
}

function upcomingWindow(windows, time) {
  if (!windows?.length) return null;
  let left = 0, right = windows.length;
  while (left < right) {
    const center = (left + right) >> 1;
    if (windows[center][1] <= time) left = center + 1;
    else right = center;
  }
  return windows[left] || null;
}

function currentWindow(windows, time) {
  const window = upcomingWindow(windows, time);
  return window && window[0] <= time ? window : null;
}

self.addEventListener('message', ({data}) => {
  try {
    const {canvases, canvas, scenario, comparison, options} = data;
    const first = runSimulation(canvases, canvas, scenario, options, value => self.postMessage({progress: value * (comparison ? 0.5 : 1)}));
    const second = comparison
      ? runSimulation(canvases, canvas, comparison, options, value => self.postMessage({progress: 0.5 + value * 0.5})) : null;
    self.postMessage({result: first, comparison: second});
  } catch (error) {
    self.postMessage({error: error.message || 'Simulasi tidak dapat dijalankan.'});
  }
});
