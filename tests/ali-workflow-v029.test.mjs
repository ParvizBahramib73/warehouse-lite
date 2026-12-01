import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {MemoryDb} from './helpers/memory-db.mjs';
import {addRecord,addPurchase,addPurchaseBatch,addSale,readAll,updateCustomer,replaceAll,DB_NAME,DB_VERSION} from '../src/data.js';
import {SIMPLE_UNIT_CHOICES,unitOptions,unitLabel,stockLabel,parseBaseQuantity,customerBalance,invoiceOutstanding} from '../src/domain.js';
import {validateSnapshot,encryptBackup,decryptBackup} from '../src/backup.js';
const source=path=>readFileSync(new URL('../'+path,import.meta.url),'utf8');
const makeProduct=(name,unitChoice,customUnitName='')=>({name,simpleUnit:true,unitChoice,customUnitName,replacementPrice:100000,salePrice:120000});
test('six simple product units use one identical purchase/sale/stock unit without conversion fields',async()=>{
  assert.deepEqual(SIMPLE_UNIT_CHOICES.map(x=>x[0]),['kg','piece','pack','can','carton','custom']);
  for(const [code] of SIMPLE_UNIT_CHOICES){
    const db=new MemoryDb();
    const p=await addRecord(db,'products',makeProduct('محصول '+code,code,code==='custom'?'سطل':''));
    const options=unitOptions(p);
    assert.equal(options.length,1,'only one unit should be available: '+code);
    assert.equal(options[0][0],code==='custom'?'piece':code);
    assert.equal(options[0][1],code==='custom'?'سطل':options[0][1]);
    assert.equal(p.simpleUnit,true);
    const q=parseBaseQuantity(p,options[0][0],code==='kg'?'1.500':'3');
    assert.equal(q.base,code==='kg'?1500:3);
    assert.match(stockLabel(p,code==='kg'?1500:3),new RegExp(code==='custom'?'سطل':code==='kg'?'کیلو':options[0][1]));
    if(code!=='kg'&&code!=='piece'&&code!=='custom')assert.equal(p.unitConfigs[code],1);
    if(code==='custom')assert.equal(parseBaseQuantity(p,'piece','2').base,2,'custom label uses internal piece multiplier of one');
    else if(code!=='piece')await assert.rejects(async()=>parseBaseQuantity(p,'piece','2'),/واحد/);
  }
  const db=new MemoryDb();
  await assert.rejects(()=>addRecord(db,'products',makeProduct('بدون واحد','custom','')),/نام واحد/);
  await assert.rejects(()=>addRecord(db,'products',makeProduct('مجهول','invalid')),/واحد/);
  assert.equal(DB_NAME,'warehouse-lite-v02-irr');assert.equal(DB_VERSION,2);
});
test('atomic batch purchase creates independent lots with expiry, one batch id, accurate stock',async()=>{
  const db=new MemoryDb();
  const supplier=await addRecord(db,'suppliers',{name:'تامین‌کننده'});
  const kilo=await addRecord(db,'products',makeProduct('شکلات','kg'));
  const pack=await addRecord(db,'products',makeProduct('کپسول','pack'));
  const receipt=await addPurchaseBatch(db,{supplierId:supplier.id,paymentKind:'cash',lines:[
    {productId:kilo.id,unit:'kg',quantity:'6.5',unitPrice:'3465000',expiryDate:'2027-01-10'},
    {productId:pack.id,unit:'pack',quantity:'2',unitPrice:'600000',expiryDate:'2027-01-12'}
  ]});
  const s=await readAll(db);
  assert.equal(receipt.purchaseIds.length,2);assert.equal(receipt.total,23722500);
  assert.equal(s.purchases.length,2);assert.equal(s.purchases[0].batchId,s.purchases[1].batchId);
  assert.equal(s.purchases.find(l=>l.productId===kilo.id).quantityBase,6500);
  assert.equal(s.purchases.find(l=>l.productId===pack.id).quantityBase,2);
  assert.equal(s.products.find(p=>p.id===kilo.id).stockBase,6500);
  assert.equal(s.products.find(p=>p.id===pack.id).stockBase,2);
  assert.equal(s.purchases[0].expiryDate,'2027-01-10');
  assert.equal(validateSnapshot({...s,schemaVersion:3,currency:'IRR'}).purchases,2);
});
test('single cheque covers all batch purchase lines exactly once',async()=>{
  const db=new MemoryDb(),supplier=await addRecord(db,'suppliers',{name:'بازرگانی'});
  const p=await addRecord(db,'products',makeProduct('روغن','can'));
  const batch=await addPurchaseBatch(db,{supplierId:supplier.id,paymentKind:'check',chequeNo:'1101',chequeDueDate:'2027-02-01',
    lines:[{productId:p.id,unit:'can',quantity:'1',unitPrice:'1000000'},{productId:p.id,unit:'can',quantity:'3',unitPrice:'1000000'}]});
  const s=await readAll(db);
  assert.equal(s.purchases.length,2);assert.equal(s.movements.length,2);assert.equal(s.cheques.length,1);
  assert.equal(s.cheques[0].amount,4000000);assert.equal(s.cheques[0].purchaseBatchId,batch.batchId);
  assert.equal(s.cheques[0].purchaseId,batch.purchaseIds[0]);
  assert.equal(s.products[0].stockBase,4);
  assert.equal(validateSnapshot({...s,schemaVersion:3,currency:'IRR'}).cheques,1);
});
test('invalid second batch item aborts ALL purchases, movements, stock and cheque changes',async()=>{
  const db=new MemoryDb(),supplier=await addRecord(db,'suppliers',{name:'تامین‌کننده'});
  const p=await addRecord(db,'products',makeProduct('قالب','piece'));
  const before=await readAll(db);
  await assert.rejects(()=>addPurchaseBatch(db,{supplierId:supplier.id,paymentKind:'check',chequeNo:'4',chequeDueDate:'2027-02-01',lines:[
    {productId:p.id,unit:'piece',quantity:'5',unitPrice:'120000'},
    {productId:p.id,unit:'piece',quantity:'1.5',unitPrice:'120000'}]}),/عدد صحیح/);
  assert.deepEqual(await readAll(db),before);
});
test('invoice snapshots customer phone/address and custom unit for print and historical records',async()=>{
  const db=new MemoryDb(),supplier=await addRecord(db,'suppliers',{name:'تامین کننده'});
  const customer=await addRecord(db,'customers',{name:'قنادی نمونه',phone:'09121234567',address:'تهران، خیابان آزادی، پلاک ۱۲'});
  const item=await addRecord(db,'products',makeProduct('شیرینی','custom','سطل'));
  await addPurchase(db,{supplierId:supplier.id,productId:item.id,unit:'piece',quantity:'4',unitPrice:'100000'});
  const sale=await addSale(db,{customerId:customer.id,lines:[{productId:item.id,unit:'piece',quantity:'2',unitPrice:'120000'}],paidAmount:'0'});
  assert.equal(sale.customerPhone,'09121234567');assert.equal(sale.customerAddress,'تهران، خیابان آزادی، پلاک ۱۲');
  assert.equal(sale.lines[0].unitLabel,'سطل');
  assert.equal(sale.total,240000);
  assert.equal(customerBalance(customer.id,[sale],[],[]),240000);
  assert.equal(invoiceOutstanding(sale,[]),240000);
  await updateCustomer(db,{id:customer.id,name:customer.name,phone:'09120000000',address:'آدرس جدید'});
  const after=await readAll(db);
  assert.equal(after.customers[0].address,'آدرس جدید');
  assert.equal(after.sales[0].customerAddress,'تهران، خیابان آزادی، پلاک ۱۲','historical invoice address must remain unchanged');
  const backup=await encryptBackup({...after,currency:'IRR',schemaVersion:3},'safe-password-test');
  const parsed=await decryptBackup(backup,'safe-password-test');
  assert.equal(parsed.sales[0].customerPhone,'09121234567');
  assert.equal(parsed.products[0].customUnitName,'سطل');
  assert.equal(validateSnapshot(parsed).sales,1);
  const restored=new MemoryDb();await replaceAll(restored,parsed);
  assert.equal((await readAll(restored)).products[0].customUnitName,'سطل');
});
test('customer-first sales and multi-purchase UI contracts stay discoverable',()=>{
  const app=source('src/app.js'),share=source('src/share-card.js'),data=source('src/data.js'),sw=source('sw.js');
  assert.match(app,/data-sales-customer/);assert.match(app,/function saleCustomerAccount\(/);
  assert.match(app,/data-sales-add-product/);assert.match(app,/data-sales-account/);
  assert.match(app,/data-sales-product-row/);assert.match(app,/data-sales-catalog/);
  assert.match(app,/customerStatement\(customer.id,data.sales,data.payments,data.returns\)/);
  assert.match(app,/data-form="customer-edit"/);assert.match(app,/name="address"/);
  assert.match(app,/addPurchaseBatch\(db/);assert.match(app,/data-purchase-row/);
  assert.match(app,/SIMPLE_UNIT_CHOICES\.map/);
  assert.doesNotMatch(app,/name="packSize"|name="cartonSize"|name="canSize"|name="kind"\>.*?option/);
  assert.match(app,/contact\.address/);assert.match(app,/contact\.phone/);
  assert.match(share,/clientAddress/);assert.match(share,/clientPhone/);
  assert.match(data,/customerAddress:c.address/);
  assert.match(sw,/v029-\d{8}[a-z]/);
});
