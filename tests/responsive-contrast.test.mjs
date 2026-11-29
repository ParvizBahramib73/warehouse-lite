import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const root = new URL('../', import.meta.url);
const css = readFileSync(new URL('app.css', root), 'utf8');
const app = readFileSync(new URL('src/app.js', root), 'utf8');

function luminance(hex) {
  const channels = hex.replace('#', '').match(/../g).map(x => parseInt(x, 16) / 255);
  const linear = channels.map(x => x <= 0.04045 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4);
  return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
}
function contrast(one, two) {
  const [a, b] = [luminance(one), luminance(two)].sort((x, y) => x - y);
  return (b + 0.05) / (a + 0.05);
}

test('primary button contrast is readable across light and dark themes', () => {
  assert.match(css, /\.btn\.primary\s*\{\s*background:\s*#0b755f;\s*color:\s*#fff;/);
  assert.ok(contrast('#ffffff', '#0b755f') >= 4.5);
});

test('secondary buttons stay readable in dark and automatic night modes', () => {
  assert.match(css, /:root\[data-theme=dark\] \.btn\.soft \{ color: #b7f4d6; \}/);
  assert.match(css, /:root\[data-theme=auto\] \.btn\.soft \{ color: #b7f4d6; \}/);
  assert.ok(contrast('#b7f4d6', '#184a45') >= 4.5);
});

test('invoice print preview uses high-contrast blue for its header and print button', () => {
  assert.match(app, /header\{[^}]*background:#136eaa;color:white/);
  assert.match(app, /\.actions button\{[^}]*background:#136eaa;color:white/);
  assert.doesNotMatch(app, /#4ba6e7/);
  assert.ok(contrast('#ffffff', '#136eaa') >= 4.5);
});

test('empty list status remains readable in both themes', () => {
  assert.match(css, /\.empty strong \{ color: var\(--ink\); \}/);
});
