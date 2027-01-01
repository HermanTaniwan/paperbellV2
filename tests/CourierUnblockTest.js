const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
let app, confirmed = true;
vm.runInNewContext(fs.readFileSync('assets/app.js', 'utf8'), {
  Vue: { createApp(options) { app = options; return { mount() {} }; } },
  window: { confirm() { return confirmed; } },
  document: { addEventListener() {} },
});
async function main() {
  const calls = [], messages = [];
  let ordersReloaded = 0, labelsReloaded = 0, fail = false;
  const context = Object.assign({}, app.methods, {
    view: 'orders',
    notify(message, type) { messages.push({ message, type }); },
    async api(action, options) {
      calls.push({ action, body: options.body });
      if (fail) throw new Error('Server unavailable');
      return { ok: true };
    },
    async loadOrders() { ordersReloaded++; },
    async loadLabels() { labelsReloaded++; },
  });
  const row = { order_sn: 'BLOCKED', courier_print_warning: 'Kurir diblokir' };
  confirmed = false;
  await context.unblockOrder(row);
  assert.equal(calls.length, 0);
  assert.equal(context.isCourierPrintBlocked(row), true);
  confirmed = true;
  row.unblocking = true;
  await context.unblockOrder(row);
  assert.equal(calls.length, 0);
  row.unblocking = false;
  fail = true;
  await context.unblockOrder(row);
  assert.equal(context.isCourierPrintBlocked(row), true);
  assert.equal(row.unblocking, false);
  assert.equal(messages.at(-1).type, 'error');
  fail = false;
  await context.unblockOrder(row);
  assert.equal(context.isCourierPrintBlocked(row), false);
  assert.equal(row.unblocking, false);
  assert.equal(ordersReloaded, 1);
  context.view = 'labels';
  row.courier_print_warning = 'Kurir diblokir';
  await context.unblockOrder(row);
  assert.equal(labelsReloaded, 1);
  assert.ok(calls.every(call => call.action === 'unblock_order' && call.body.order_sn === 'BLOCKED'));
  console.log('PASS: unblock confirmation, duplicate guard, errors, and order/label refresh without printing.');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
