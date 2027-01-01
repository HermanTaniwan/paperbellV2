const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
let app;
const confirmations = [];
vm.runInNewContext(fs.readFileSync('assets/app.js', 'utf8'), {
  Vue: { createApp(options) { app = options; return { mount() {} }; } },
  window: { confirm(message) { confirmations.push(message); return true; } },
  document: { addEventListener() {} },
});
async function main() {
  const calls = [];
  const context = Object.assign({}, app.methods, {
    personalReplacement: {}, queueActionKey: '', pageData: { items: [] }, view: 'orders',
    notify() {}, openQueuePanel() {}, async loadQueueWidget() {},
    async confirmOrderNote() { return true; }, stopBlockedCourierPrint() { return false; },
    async api(action, options) { calls.push({ action, body: options.body }); return {}; },
  });
  const session = { id: 10, status: 'waiting_check', odd_job_id: 102 };
  context.openPersonalReplacement(session);
  await context.submitPersonalReplacement();
  assert.equal(calls[0].action, 'personal_manual_action');
  assert.equal(calls[0].body.previous_odd_job_id, 102);
  assert.equal(calls[0].body.sheet_from, 1);
  assert.equal(calls[0].body.sheet_to, 8);
  assert.equal(context.personalReplacement.open, false);
  context.openPersonalReplacement(null, { id: 3, order_sn: 'TEST', selected_printer: 'Personal' });
  await context.submitPersonalReplacement();
  assert.equal(calls[1].action, 'print_order_item');
  assert.equal(calls[1].body.line_id, 3);
  assert.equal(calls[1].body.settings.replacement.sheet_to, 8);
  for (const [from, to] of [[0, 8], [8, 7], [1, 31], [1.5, 8]]) {
    context.openPersonalReplacement(session);
    Object.assign(context.personalReplacement, { sheet_from: from, sheet_to: to });
    await context.submitPersonalReplacement();
  }
  assert.equal(calls.length, 2, 'Invalid ranges reached the API');
  context.openPersonalReplacement(session);
  context.personalReplacement.busy = true;
  await context.submitPersonalReplacement();
  assert.equal(calls.length, 2, 'Double submission reached the API');
  context.filter = 'printed';
  context.queueData = { items: [], manualSessions: [] };
  context.pendingPrintItems = {};
  const line = { id: 4, printed: true, order_sn: 'TEST', selected_printer: 'Personal', print_options: { manual_profile: true, page_from: 1, page_to: 16 } };
  context.personalReplacement.open = false;
  await context.printItem(line);
  assert.equal(calls[2].action, 'print_order_item');
  assert.equal(calls[2].body.settings.replacement.sheet_from, 1);
  assert.equal(calls[2].body.settings.replacement.sheet_to, 8);
  assert.equal(context.personalReplacement.open, false, 'Inline reprint opened another form');
  assert.equal(line.queueing, false);
  line.print_options.page_from = 2;
  line.print_options.page_to = 3;
  await context.printItem(line);
  assert.equal(calls[3].body.settings.replacement.sheet_from, 1);
  assert.equal(calls[3].body.settings.replacement.sheet_to, 2);
  assert.equal(confirmations.length, 0, 'Manual printing opened a confirmation prompt');
  for (const [from, to] of [[0, 16], [1, 61], [17, 16], [1.5, 16]]) {
    Object.assign(line.print_options, { page_from: from, page_to: to });
    await context.printItem(line);
  }
  assert.equal(calls.length, 4, 'Invalid inline pages reached the API');
  context.loadOrders = async () => {};
  await context.manualSessionAction({ id: 20, sheet_count: 30 }, 'continue');
  assert.equal(calls.at(-1).body.operation, 'continue');
  assert.equal(confirmations.length, 0, 'Continuing opened another confirmation');
  line.printed = false;
  Object.assign(line.print_options, { page_from: 1, page_to: 60 });
  await context.printItem(line);
  assert.equal(calls.at(-1).action, 'print_order_item');
  context.mappingPdfPicker = { selected: { id: 7 }, printer: 'Personal', settings: { manual_profile: true, copies: 1 } };
  await context.printMappingPdf();
  assert.equal(calls.at(-1).action, 'print_mapping_pdf');
  assert.equal(confirmations.length, 0, 'Starting a manual print opened a confirmation');
  console.log('Personal replacement: repair request, standalone request, page preview, range validation and submission guard passed.');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
