import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const html=readFileSync(new URL('../admin-preview/index.html',import.meta.url),'utf8');
const js=readFileSync(new URL('../admin-preview/app.js',import.meta.url),'utf8');
const css=readFileSync(new URL('../admin-preview/styles.css',import.meta.url),'utf8');

test('admin demo is clearly marked synthetic and excluded from search',()=>{
 assert.match(html,/noindex,nofollow/);
 assert.match(js,/پیش‌نمایش عمومی — فقط داده ساختگی/);
 assert.match(js,/این صفحه فقط پیش‌نمایش است؛ عملیات واقعی غیرفعال است/);
});

test('admin demo is a standalone, network-free mock',()=>{
 assert.match(js,/const sampleAccounts=/);
 assert.match(js,/async function api\(path/);
 for(const pattern of [/\bfetch\s*\(/,/\bindexedDB\b/,/\blocalStorage\b/,/\bsessionStorage\b/,/\bXMLHttpRequest\b/,/\bWebSocket\b/]){
   assert.doesNotMatch(js,pattern);
 }
 assert.match(css,/\.demo-banner/);
 assert.match(html,/\.\/app\.js/);
 assert.match(html,/\.\/styles\.css/);
});
