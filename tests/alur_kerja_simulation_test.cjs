const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../public/assets/js/modules/alur-kerja-simulation-worker.js'), 'utf8');
let message;
const posted = [];
const self = {
  addEventListener(type, handler) {
    assert.equal(type, 'message');
    message = handler;
  },
  postMessage(data) { posted.push(data); },
};
vm.runInNewContext(source, {self});
const options = {
  cases: 2, replications: 1, seed: 42, interval: 0, duration: 12, horizon: 0,
  capacity: 1, resources: false, calendars: false, importedArrivals: false,
};
const manual = {name: 'Manual', elements: {}, calendars: {}};
const node = (id, kind) => ({id, owner: 'process', name: id, kind});
const edge = (from, to) => ({from, to, id: from + '/' + to, kind: 'Transition', name: '', condition: ''});
const model = (nodes, flows) => [{key: '0:0', owners: [{id: 'process'}], nodes, edges: flows.map(pair => edge(...pair))}];

function simulate(canvases, overrides = {}, scenario = manual) {
  posted.length = 0;
  message({data: {canvases, canvas: '0:0', scenario, options: {...options, ...overrides}}});
  const final = posted.at(-1);
  assert.ok(!final.error, final.error);
  return final.result;
}

const simple = model([node('start', 'start'), node('work', 'task'), node('end', 'end')],
  [['start', 'work'], ['work', 'end']]);
const sequence = simulate(simple);
assert.equal(sequence.completed, 2);
assert.equal(sequence.cycle, 24);
const queue = simulate(simple, {resources: true, activity: {work: {pool: 'operator', units: 1}}});
assert.equal(queue.completed, 2);
assert.equal(queue.cycle, 36);
assert.equal(queue.activities[0].wait, 12);
assert.equal(queue.resources[0].work, 24);

const parallel = model([
  node('start', 'start'), node('split', 'parallel'), node('first', 'task'), node('second', 'task'),
  node('join', 'parallel'), node('end', 'end'),
], [['start', 'split'], ['split', 'first'], ['split', 'second'], ['first', 'join'], ['second', 'join'], ['join', 'end']]);
const joined = simulate(parallel, {activity: {first: {duration: 5}, second: {duration: 10}}});
assert.equal(joined.completed, 2);
assert.equal(joined.cycle, 20);

const branches = model([
  node('start', 'start'), node('choice', 'exclusive'), node('short', 'task'), node('long', 'task'), node('end', 'end'),
], [['start', 'choice'], ['choice', 'short'], ['choice', 'long'], ['short', 'end'], ['long', 'end']]);
const branchOptions = {cases: 1, trace: true, weights: {'choice/short': 0, 'choice/long': 1}, activity: {long: {duration: 24}}};
const chosen = simulate(branches, branchOptions);
assert.equal(chosen.cycle, 24);
assert.deepEqual(Array.from(chosen.trace, step => step.id), ['start', 'choice', 'long', 'end']);
assert.equal(simulate(branches, branchOptions).cycle, chosen.cycle);

const calendar = {name: 'Kalender', start: 0, calendars: {shift: [[5, 15], [25, 35]]},
  elements: {work: {choices: [{operator: 1}]}, operator: {quantity: [{value: 1, calendars: ['shift']}]}}};
const shift = simulate(simple, {cases: 1, resources: true, calendars: true}, calendar);
assert.equal(shift.completed, 1);
assert.equal(shift.cycle, 27);
assert.equal(shift.activities[0].wait, 5);
assert.equal(shift.activities[0].work, 12);

const linked = model([
  node('start', 'start'),
  {...node('call', 'subprocess'), subTarget: 'child', targetCanvas: '161:0'},
  node('end', 'end'),
], [['start', 'call'], ['call', 'end']]);
linked.push({
  key: '161:0', owners: [{id: 'child'}],
  nodes: [node('child-start', 'start'), node('child-task', 'task'), node('child-end', 'end')]
    .map(item => ({...item, owner: 'child'})),
  edges: [edge('child-start', 'child-task'), edge('child-task', 'child-end')],
});
const called = simulate(linked, {cases: 1, trace: true});
assert.equal(called.completed, 1);
assert.ok(called.trace.some(step => step.canvas === '161:0' && step.id === 'child-task'));

console.log('Alur Kerja simulation passed: queue, calendar, parallel join, weights, reproducible trace and linked subprocess.');
