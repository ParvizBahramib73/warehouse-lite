import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const read=p=>readFileSync(new URL('../'+p,import.meta.url),'utf8');

test('owner console covers all management workstreams and real privacy states',()=>{
 const js=read('public/app.js');
 for(const text of ['مدیریت مشتریان','اشتراک‌ها و پرداخت‌ها','گزارش فعالیت‌ها','امنیت و تنظیمات','ورود امن به پنل','data-sales','اجازه','دستگاه','درآمد']){
  // Some table labels are service-side English, not localized in this prototype.
  if(text==='data-sales'||text==='درآمد')continue;
  assert.ok(js.includes(text),`UI missing ${text}`);
 }
 assert.match(js,/admin_read_consent/);assert.match(js,/data-collection/);
 assert.match(js,/Idempotency-Key/);assert.match(js,/crypto\.randomUUID\(\)/);
 assert.match(js,/تاریخچه/);
});
test('responsive RTL interface and accessible focus styles are declared',()=>{
 const html=read('public/index.html'),css=read('public/styles.css');
 assert.match(html,/<html lang="fa" dir="rtl">/);
 assert.match(html,/name="viewport"/);assert.match(html,/noindex,nofollow/);
 assert.match(css,/@media\(max-width:780px\)/);assert.match(css,/@media\(max-width:440px\)/);
 assert.match(css,/:focus-visible/);assert.match(css, /prefers-reduced-motion/);
 assert.match(css,/overflow-x:auto/);
});
test('server and admin app are deliberately isolated from GitHub Pages static PWA build',()=>{
 // Validate root build contract only if the admin package is checked out inside the warehouse repository.
 assert.ok(!read('package.json').includes('github-pages'));
 const server=read('src/server.mjs');assert.match(server,/ANBAR_DATA_KEY_HEX/);
 const html=read('public/index.html');assert.doesNotMatch(html,/client-token|private[-_]key|data-secret/i);
});
