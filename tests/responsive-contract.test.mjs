import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const root=new URL('../',import.meta.url);
const get=path=>readFileSync(new URL(path,root),'utf8');
const app=get('src/app.js'), css=get('app.css'), sw=get('sw.js');

test('all main sections continue to render with mobile bottom navigation',()=>{
 for(const page of ['dashboard','products','purchases','sales','customers','cheques','reports','settings'])
  assert.match(app,new RegExp(`\\['${page}','`));
 assert.match(app,/class="mobile-nav"/);
 assert.match(css,/@media screen and \(max-width: 760px\)/);
 assert.match(css,/\.section-tabs \{[\s\S]*?scroll-padding-inline/);
 assert.match(css,/\.mob \{ min-height: 54px;/);
});

test('customer, invoice, due and supplier list rows retain readable width',()=>{
 assert.match(css,/\.list-row > \.item-avatar \{ flex: 0 0 41px;/);
 assert.match(css,/\.list-row > \.grow \{\s*flex: 1 1 calc\(100% - 56px\)/);
 assert.match(css,/\.list-row > \.number, \.list-row > \.invoice-side/);
 assert.match(css,/\.list-row > \.actions\.inline-actions/);
 assert.match(css,/\.invoice-actions \.btn \{ flex: 1 1 128px/);
});

test('form fields and dialogs are usable at phone widths without resizing the document',()=>{
 assert.match(css,/\.field input, \.field select, \.field textarea,/);
 assert.match(css,/min-width: 0; max-width: 100%; font-size: 16px;/);
 assert.match(css,/@media screen and \(max-width: 420px\) \{[\s\S]*?\.line-grid \{ grid-template-columns: minmax\(0, 1fr\);/);
 assert.match(css,/\.product-dialog, \.return-dialog, \.jalali-dialog \{/);
 assert.match(css,/max-height: min\(90dvh, calc\(100vh - 20px\)\)/);
 assert.doesNotMatch(css,/html,body\s*\{[^}]*overflow-x:\s*hidden/);
});

test('wide financial and inventory tables scroll internally with accessible hint',()=>{
 assert.match(app,/querySelectorAll\('\.table-wrap, \.report-table-scroll'\)/);
 assert.match(app,/region\.tabIndex=0/);
 assert.match(app,/region\.setAttribute\('aria-label','جدول قابل پیمایش افقی'\)/);
 assert.match(app,/hint\.className='table-swipe-hint'/);
 assert.match(css,/\.table-wrap, \.report-table-scroll \{[\s\S]*?overflow-x: auto/);
 assert.match(css,/\.table-swipe-hint\s*\{/);
});

test('selected mobile tab and bottom nav item stay visible after a re-render',()=>{
 assert.match(app,/\.section-tabs \.tab\.active'\)\?\.scrollIntoView/);
 assert.match(app,/\.mobile-nav \.mob\.active'\)\?\.scrollIntoView/);
 assert.match(app,/inline:'nearest'/);
});

test('share/print invoice preview has mobile scrolling but print page remains full width',()=>{
 assert.match(app,/<div class="invoice-table-scroll" role="region" tabindex="0"/);
 assert.match(app,/@media screen and \(max-width:600px\)/);
 assert.match(app,/table\{min-width:620px\}/);
 assert.match(app,/\.invoice-table-scroll\{overflow:visible\}/);
});

test('responsive changes are purely presentational: DB unchanged and PWA cache version bumped',()=>{
 const d=get('src/data.js');
 assert.match(d,/DB_NAME='warehouse-lite-v02-irr'/);
 assert.match(sw,/v029-\d{8}[a-z]/);
 assert.match(get('package.json'),/"version": "0.2.9"/);
});
