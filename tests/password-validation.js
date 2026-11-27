'use strict';
// Runs the actual shared browser script against form controls, without a web server.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
let checks = 0;
function validate(passwordValue, maxBytes, confirmationValue = passwordValue) {
  const password = {value: passwordValue, dataset: maxBytes ? {maxBytes: String(maxBytes)} : {}, setCustomValidity(message) { this.error = message; }};
  const confirmation = {value: confirmationValue, setCustomValidity(message) { this.error = message; }};
  const handlers = {};
  const form = {querySelector(selector) { return selector === '[name="password"]' ? password : confirmation; }, addEventListener(name, handler) { handlers[name] = handler; }};
  const document = {querySelector() { return null; }, querySelectorAll(selector) { return selector === 'form[data-validate]' ? [form] : []; }, addEventListener() {}};
  vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../public/assets/js/app.js'), 'utf8'), {document, TextEncoder, window: {addEventListener() {}, matchMedia() { return {matches: true}; }}});
  handlers.input();
  return {password: password.error, confirmation: confirmation.error};
}
for (const [label, value, limit, rejected] of [
  ['80-byte administrator login', 'a'.repeat(80), null, false],
  ['80-byte administrator new password', 'a'.repeat(80), 512, false],
  ['72-byte customer password', 'a'.repeat(72), 72, false],
  ['73-byte customer password', 'a'.repeat(73), 72, true],
  ['multibyte customer password over 72 bytes', '界'.repeat(25), 72, true],
  ['bcrypt fallback administrator limit', 'a'.repeat(73), 72, true],
  ['server maximum login size', 'a'.repeat(513), null, true],
]) {
  assert.equal(Boolean(validate(value, limit).password), rejected, label);
  console.log('PASS: ' + label); checks++;
}
assert.ok(validate('abcdefghijkl', 72, 'different-value').confirmation);
checks++;
console.log(`${checks} browser password checks passed.`);
