import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const root=new URL('../',import.meta.url);
const read=path=>readFileSync(new URL(path,root),'utf8');

test('creator link exists only in Settings > Support, never global sidebar or footer',()=>{
 const app=read('src/app.js');
 assert.match(app,/\['support','پشتیبانی'\]/);
 assert.match(app,/if\(sub==='support'\)return card\('پشتیبانی/);
 assert.equal((app.match(/href="\$\{creatorUrl\}"/g)||[]).length,1);
 assert.doesNotMatch(app,/creator-inline|<footer class="app-creator"/);
});
test('purchase expiry remains per supplier lot, and app exposes the same Persian calendar',()=>{
 const data=read('src/data.js'),app=read('src/app.js');
 assert.match(data,/const row=\{id,createdAt:now,productId:p\.id,productName:p\.name,supplierId:s\.id/);
 assert.match(data,/unitLabel:unitLabel\(p,input\.unit\)/);
 assert.match(data,/remainingBase:qty\.base,unitPrice,total,paymentKind,expiryDate/);
 assert.match(app,/تاریخ انقضای همین سری خرید/);
 assert.match(app,/parseJalaliDate/);
});
test('multi-word autocomplete, consecutive multi-line action and keyboard selection survive build',()=>{
 const app=read('src/app.js');
 assert.match(app,/terms\.every\(t=>hay\.includes\(t\)\)/);
 assert.match(app,/افزودن قلم بعدی \(چند قلم\)/);
 assert.match(app,/\[data-product-query\]/);
 assert.match(app,/row\?\.focus\(\)/);
 assert.match(app,/e\.key==='ArrowDown'/);
});
test('invoice lists, domain, backup, offline shell, and DB migration are return-aware',()=>{
 const app=read('src/app.js'),data=read('src/data.js'),backup=read('src/backup.js'),sw=read('sw.js');
 assert.match(app,/\['returns','مرجوعی‌ها'\]/);
 assert.match(app,/data-return-open/);
 assert.match(app,/data-form="return"/);
 assert.match(app,/addSaleReturn\(db/);
 assert.match(data,/DB_VERSION=2/);
 assert.match(data,/'priceHistory','returns'/);
 assert.match(backup,/normalizeSnapshot/);
 assert.match(backup,/buildReturnPlan/);
 assert.match(sw,/src\/returns\.js/);
 assert.match(sw,/const CACHE = `\$\{PREFIX\}v0[0-9]+-/);
});

test('customers section keeps a searchable directory with direct sale entry',()=>{
 const app=read('src/app.js');
 assert.match(app,/\['directory','فهرست مشتری‌ها'\]/);
 assert.match(app,/customer-directory-filter/);
 assert.match(app,/data-customer-sale/);
 assert.match(app,/startSaleForCustomer/);
});

test('customer directory search hides nonmatching rows and opens a sale for the selected customer',()=>{
 const app=read('src/app.js'),css=read('app.css');
 assert.match(app,/function customerDirectoryContent\(/);
 assert.match(app,/data-customer-row/);
 assert.match(app,/normalizeContactQuery\(row\.dataset\.customerRow\)\.includes\(q\)/);
 assert.match(app,/function startSaleForCustomer\(customerId\)/);
 assert.match(app,/if\(hasDraft&&\!confirm\(/);
 assert.match(app,/saleState=\{customerId:customer\.id,customerSearch:customer\.name/);
 assert.match(app,/setPage\('sales','new'\)/);
 assert.match(css,/\.list-row\[hidden\],\.empty\[hidden\]\{display:none!important\}/);
});
