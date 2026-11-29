import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {normalizeContactQuery,suggestContacts,telephoneUri} from '../src/contacts.js';
import {customerStatement} from '../src/customer-statement.js';
import {rialToWords} from '../src/rial-words.js';
import {paintInvoiceShare,paintReportShare} from '../src/share-card.js';
import {addRecord} from '../src/data.js';
import {unitOptions,parseBaseQuantity,customerBalance} from '../src/domain.js';
import {MemoryDb} from './helpers/memory-db.mjs';

const source=path=>readFileSync(new URL('../'+path,import.meta.url),'utf8');

test('telephone URI opens dialer with normalized Latin digits and rejects malformed numbers',()=>{
 assert.equal(telephoneUri('۰۹۱۲ ۳۴۵-۶۷۸۹'),'tel:09123456789');
 assert.equal(telephoneUri('+۹۸ (۹۱۲) ۳۴۵-۶۷۸۹'),'tel:+989123456789');
 assert.equal(telephoneUri('tel:javascript:alert(1)'),'');
 assert.equal(telephoneUri(''),'');
 assert.equal(telephoneUri('9<script>'),'');
 const app=source('src/app.js');assert.match(app,/href="\$\{esc\(uri\)\}"/);
 assert.match(app,/contactLink\(c\.phone,c\.name\)/);
});

test('customer and supplier suggestions require at least two characters and limit results',()=>{
 const people=[{id:'1',name:'محمد رضا رضایی',phone:'۰۹۱۲۰۰۰۱۱۲۲'}, {id:'2',name:'محمد علی پور'},{id:'3',name:'علی رضایی'}];
 assert.deepEqual(suggestContacts(people,''),[]);
 assert.deepEqual(suggestContacts(people,'م'),[]);
 assert.deepEqual(suggestContacts(people,'محم').map(x=>x.id),['1','2']);
 assert.deepEqual(suggestContacts(people,'رضا محمد').map(x=>x.id),['1']);
 assert.deepEqual(suggestContacts(people,'رضا', {limit:1}).map(x=>x.id),['1']);
 assert.equal(normalizeContactQuery('  كالا يک  '),'کالا یک');
 const app=source('src/app.js');
 assert.match(app,/function partyPicker\(type/);
 assert.match(app,/autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"/);
 assert.doesNotMatch(app,/<select name="customerId"/);
 assert.doesNotMatch(app,/<select name="supplierId"/);
});

test('product creation stores default unit with verified can/pack conversions and existing gram base',async()=>{
 const db=new MemoryDb();
 const product=await addRecord(db,'products',{name:'حلب روغن ۲۰ کیلویی',kind:'gram',primaryUnit:'can',unitConfigs:{can:20000,pack:1000,carton:0},replacementPrice:100000,salePrice:110000});
 assert.equal(product.primaryUnit,'can');
 assert.deepEqual(unitOptions(product).map(x=>x[0]),['kg','pack','can']);
 assert.equal(parseBaseQuantity(product,'can','2').base,40000);
 assert.equal(parseBaseQuantity(product,'kg','2.5').base,2500);
 await assert.rejects(()=>addRecord(db,'products',{name:'بی تبدیل',kind:'gram',primaryUnit:'can',unitConfigs:{can:0}}),/نامعتبر/);
 assert.equal(db.tables.products.size,1,'rejected product is not stored');
});

test('chronological statement reconciles debit and credit including return and unallocated payment',()=>{
 const sales=[{id:'s',customerId:'c',invoiceNo:'851',total:1000000,createdAt:'2026-11-01T10:00:00Z'}];
 const returns=[{id:'r',customerId:'c',invoiceNo:'851',creditNo:'RT-1',total:100000,createdAt:'2026-11-03T09:00:00Z'}];
 const payments=[{id:'p1',customerId:'c',saleId:'s',amount:350000,createdAt:'2026-11-01T10:00:00Z'},
 {id:'p2',customerId:'c',saleId:null,amount:700000,createdAt:'2026-11-05T10:00:00Z',note:'کارت به کارت'}];
 const result=customerStatement('c',sales,payments,returns);
 assert.deepEqual(result.rows.map(x=>x.kind),['invoice','payment','return','payment']);
 assert.deepEqual(result.rows.map(x=>x.balance),[1000000,650000,550000,-150000]);
 assert.equal(result.totalDebit,1000000);assert.equal(result.totalCredit,1150000);
 assert.equal(result.balance,customerBalance('c',sales,payments,returns));
 assert.equal(result.balance,-150000,'negative balance is customer credit');
 assert.equal(customerStatement('other',sales,payments,returns).rows.length,0);
});

test('Persian amount in words matches reference screenshot and preserves English numeric grouping',()=>{
 assert.equal(rialToWords(251940000),'دویست و پنجاه و یک میلیون و نهصد و چهل هزار ریال');
 assert.equal(rialToWords(0),'صفر ریال');
 assert.equal(rialToWords(110),'صد و ده ریال');
 assert.throws(()=>rialToWords(-1),/نامعتبر/);
});

function canvasMock(){
 const texts=[];const ctx={texts,save(){},restore(){},fillRect(){},strokeRect(){},beginPath(){},moveTo(){},lineTo(){},quadraticCurveTo(){},closePath(){},fill(){},stroke(){},measureText(t){return {width:Array.from(String(t)).length*15};},fillText(...args){texts.push(args)}};
 const canvas={width:0,height:0,getContext(){return ctx}};return {canvas,ctx};
}

test('invoice shared image is a full vertical card with blue header, six rows, total and custody clause',()=>{
 const {canvas,ctx}=canvasMock();const amounts=[72000000,37500000,34500000,29440000,29500000,49000000];
 const lines=['آرشیدا','پکن','کنجد','نان حلوا','پودر کاکائو','کپسول هوایی'].map((name,i)=>({productName:name,quantity:[15,5,5,92,1,1][i],unit:'kg',unitPrice:Math.floor(amounts[i]/[15,5,5,92,1,1][i]),amount:amounts[i]}));
 const total=amounts.reduce((s,a)=>s+a,0);assert.equal(total,251940000);
 paintInvoiceShare(canvas,{invoice:{lines,invoiceNo:'851',customerName:'محمد بختیاری قنادی آرش مدنی',total},businessName:'پخش لوازم قنادی',date:'پنجشنبه ۵ آذر ۱۴۰۵',custodyNotice:'تمامی محصولات فوق تا تسویه کامل نزد خریدار امانت می‌باشد'});
 assert.equal(canvas.width,1080);assert.ok(canvas.height>=1600);
 assert.ok(ctx.texts.some(args=>args[0]==='251,940,000 ریال'));
 assert.ok(ctx.texts.some(args=>String(args[0]).includes('نام: محمد بختیاری')));
 assert.ok(ctx.texts.some(args=>String(args[0]).includes('پکن')));
 assert.ok(ctx.texts.some(args=>String(args[0]).includes('جمع محصولات')));
 assert.ok(ctx.texts.some(args=>String(args[0]).includes('دویست و پنجاه و یک میلیون')));
});

test('report image exposes report lines and total, styled like invoice screenshot',()=>{
 const {canvas,ctx}=canvasMock();paintReportShare(canvas,{businessName:'پخش لوازم قنادی',title:'گزارش فروش',date:'۵ آذر ۱۴۰۵',rows:[{title:'فروش مشتری ۱',date:'۱۴۰۵/۰۹/۰۵',amount:500000}],total:500000});
 assert.ok(canvas.height>=1450);assert.ok(ctx.texts.some(x=>x[0]==='500,000 ریال'));assert.ok(ctx.texts.some(x=>String(x[0]).includes('گزارش فروش')));
});

test('new report and statement routes remain available and private customer data stays client-side',()=>{
 const app=source('src/app.js'),sw=source('sw.js');
 assert.match(app,/reports:\[\['sales'/);
 assert.match(app,/function statementContent\(/);
 assert.match(app,/customerStatement\(customer\.id,data\.sales,data\.payments,data\.returns\)/);
 assert.match(app,/data-report-share/);
 assert.match(app,/data-customer-statement/);
 assert.match(app,/paintInvoiceShare/);
 assert.match(app,/paintReportShare/);
 assert.match(sw,/\.\/src\/app\.js/);
});

test('optional primary unit survives encrypted backup and rejects invalid conversion on restore',async()=>{
 const {readAll}=await import('../src/data.js');
 const {validateSnapshot,encryptBackup,decryptBackup}=await import('../src/backup.js');
 const db=new MemoryDb();
 await addRecord(db,'products',{name:'محصول واحد پیش‌فرض حلب',kind:'gram',primaryUnit:'can',unitConfigs:{can:10000},replacementPrice:100000,salePrice:110000});
 const snapshot=await readAll(db);
 assert.equal(validateSnapshot({...snapshot,currency:'IRR',schemaVersion:3}).products,1);
 const backup=await encryptBackup(snapshot,'my-long-test-password');
 const restored=await decryptBackup(backup,'my-long-test-password');
 assert.equal(restored.products[0].primaryUnit,'can');
 const tampered=structuredClone(restored);tampered.products[0].primaryUnit='carton';
 assert.throws(()=>validateSnapshot(tampered),/واحد پیش‌فرض/);
});
