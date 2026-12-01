import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {MemoryDb} from './helpers/memory-db.mjs';
import {parseBaseQuantity,lineTotal,calcSuggestedPrice,validDate,customerBalance,invoiceOutstanding} from '../src/domain.js';
import {addRecord,addPurchase,addPurchaseBatch,addSale,addSaleReturn,addPayment,addBulkProducts,readAll,replaceAll,updateCustomer,updateProduct,updateSettings,setChequeStatus,DB_NAME} from '../src/data.js';
import {buildReturnPlan,returnProfitDelta} from '../src/returns.js';
import {validateSnapshot} from '../src/backup.js';
import {customerStatement} from '../src/customer-statement.js';

const fixture=JSON.parse(readFileSync(new URL('./fixtures/domain/golden.json',import.meta.url),'utf8'));
const byId=Object.fromEntries(fixture.rules.map(rule=>[rule.id,rule]));
const scenario=id=>byId[id].scenario;
const number=value=>Number(value);
const legacyProduct=product=>({...product,unitConfigs:Object.fromEntries(Object.entries(product.unitConfigs||{}).map(([key,value])=>[key,number(value)]))});

test('D01–D20 fixed fixture trace separates executable domain checks from pending MySQL acceptance',()=>{
  assert.deepEqual(fixture.rules.map(rule=>rule.id),Array.from({length:20},(_,i)=>`D${String(i+1).padStart(2,'0')}`));
  assert.equal(fixture.source_commit,'8639dd37fe58bc808cb0a290b5dab6a190f5bab3');
  for(const rule of fixture.rules)assert.ok(rule.cases.length||rule.scenario,`${rule.id} has fixed inputs`);
});
for(const rule of fixture.rules){
  for(const item of rule.cases.filter(item=>item.legacy_domain)){
    test(`golden parity ${rule.id}/${item.id}`,()=>{
      const [a,b,c]=item.args;
      const run=()=>{
        switch(item.operation){
          case 'quantity':{const value=parseBaseQuantity(legacyProduct(a),b,c);return {base:String(value.base),thousandths:String(value.thousandths)};}
          case 'lineTotal':return String(lineTotal(a,number(b)));
          case 'suggestedPrice':return String(calcSuggestedPrice(a,b));
          case 'date':return validDate(a);
          default:throw new Error('Unhandled legacy operation '+item.operation);
        }
      };
      if(item.error)assert.throws(run);else assert.deepEqual(run(),item.expect);
    });
  }
}
async function setup({custom=false}={}){
  const db=new MemoryDb();
  const supplier=await addRecord(db,'suppliers',{name:'تأمین‌کننده ساختگی'});
  const customer=await addRecord(db,'customers',scenario('D10').customer);
  const product=await addRecord(db,'products',custom
    ? {name:'کالای ساختگی',simpleUnit:true,unitChoice:'custom',customUnitName:scenario('D10').customLabel,replacementPrice:'100',salePrice:'120'}
    : {name:'کالای ساختگی',kind:'piece',replacementPrice:'100',salePrice:'120'});
  return {db,supplier,customer,product};
}
const purchaseInput=(ctx,quantity='5',unitPrice='100')=>({supplierId:ctx.supplier.id,productId:ctx.product.id,unit:'piece',quantity,unitPrice,paymentKind:'cash'});

test('D05/D17 purchase seed preserves manual price and does not create price history',async()=>{
  const ctx=await setup();
  await addPurchase(ctx.db,purchaseInput(ctx,'1','60'));
  let state=await readAll(ctx.db);
  assert.equal(state.products[0].replacementPrice,100);
  assert.equal(state.products[0].salePrice,120);
  assert.equal(state.priceHistory.length,0);
  const zero=await addRecord(ctx.db,'products',{name:'قیمت اولیه صفر',kind:'piece',replacementPrice:'0',salePrice:'0'});
  await addPurchase(ctx.db,{...purchaseInput(ctx,'1','101'),productId:zero.id});
  state=await readAll(ctx.db);
  const seeded=state.products.find(product=>product.id===zero.id);
  assert.equal(seeded.replacementPrice,101);
  assert.equal(seeded.salePrice,112);
  assert.equal(state.priceHistory.length,0);
});
test('D08 batch golden creates separate lots; bad second row restores all stores',async()=>{
  const ctx=await setup(),golden=scenario('D08');
  const base={supplierId:ctx.supplier.id,paymentKind:'cash',lines:golden.lines.map(line=>({...line,productId:ctx.product.id}))};
  const result=await addPurchaseBatch(ctx.db,base);
  assert.equal(result.total,number(golden.total));
  const state=await readAll(ctx.db);
  assert.equal(state.purchases.length,golden.lots);
  assert.equal(state.movements.length,golden.lots);
  assert.equal(state.products[0].stockBase,number(golden.stock));
  await assert.rejects(()=>addPurchaseBatch(ctx.db,{...base,lines:[base.lines[0],{...base.lines[1],quantity:golden.invalidSecondQuantity}]}));
  assert.deepEqual(await readAll(ctx.db),state);
});
test('D09 three lines produce one exact batch cheque; missing due date has no partial effects',async()=>{
  const ctx=await setup(),golden=scenario('D09');
  const input={supplierId:ctx.supplier.id,paymentKind:'check',chequeNo:golden.number,chequeDueDate:golden.dueDate,lines:golden.lines.map(line=>({...line,productId:ctx.product.id}))};
  const result=await addPurchaseBatch(ctx.db,input),state=await readAll(ctx.db);
  assert.equal(state.cheques.length,golden.cheques);
  assert.equal(state.cheques[0].amount,number(golden.total));
  assert.equal(state.cheques[0].status,golden.status);
  assert.equal(state.cheques[0].purchaseBatchId,result.batchId);
  await assert.rejects(()=>addPurchaseBatch(ctx.db,{...input,chequeDueDate:''}));
  assert.deepEqual(await readAll(ctx.db),state);
});
test('D10 invoice freezes customer and custom unit after customer and prices change',async()=>{
  const ctx=await setup({custom:true}),golden=scenario('D10');
  await addPurchase(ctx.db,purchaseInput(ctx));
  const sale=await addSale(ctx.db,{customerId:ctx.customer.id,lines:[{productId:ctx.product.id,unit:'piece',quantity:golden.quantity,unitPrice:golden.unitPrice}],paidAmount:'0'});
  await updateCustomer(ctx.db,{id:ctx.customer.id,...golden.updatedCustomer});
  await updateProduct(ctx.db,{id:ctx.product.id,replacementPrice:'300',salePrice:'400'});
  const state=await readAll(ctx.db),posted=state.sales[0];
  assert.deepEqual(posted,sale);
  assert.equal(posted.customerPhone,golden.customer.phone);
  assert.equal(posted.customerAddress,golden.customer.address);
  assert.equal(posted.lines[0].unitLabel,golden.customLabel);
  assert.equal(posted.total,number(golden.total));
});
test('D11 payment limits and wrong-customer invoice link reject without partial writes',async()=>{
  const ctx=await setup(),golden=scenario('D11');
  await addPurchase(ctx.db,purchaseInput(ctx));
  const input={customerId:ctx.customer.id,lines:[{productId:ctx.product.id,unit:'piece',quantity:'1',unitPrice:golden.invoiceTotal}],paidAmount:'0'};
  const before=await readAll(ctx.db);
  await assert.rejects(()=>addSale(ctx.db,{...input,paidAmount:golden.initialOver}));
  assert.deepEqual(await readAll(ctx.db),before);
  const sale=await addSale(ctx.db,input);
  assert.equal((await readAll(ctx.db)).payments.length,golden.initialZeroReceipts);
  const payment={customerId:ctx.customer.id,saleId:sale.id,method:'cash'};
  await assert.rejects(()=>addPayment(ctx.db,{...payment,amount:golden.laterZero}));
  const other=await addRecord(ctx.db,'customers',{name:'مشتری دیگر ساختگی'});
  await assert.rejects(()=>addPayment(ctx.db,{...payment,customerId:other.id,amount:'1'}));
  await addPayment(ctx.db,{...payment,amount:golden.laterValid});
  const valid=await readAll(ctx.db);
  await assert.rejects(()=>addPayment(ctx.db,{...payment,amount:golden.laterOver}));
  assert.deepEqual(await readAll(ctx.db),valid);
});
test('D12 fixed unallocated credit changes customer balance without paying an invoice',()=>{
  const g=scenario('D12'),sales=g.sales.map((total,i)=>({id:`s${i}`,customerId:'c',total:number(total)}));
  const payments=[{customerId:'c',saleId:'s0',amount:number(g.linkedPayments)},{customerId:'c',saleId:null,amount:number(g.unallocatedPayments)}];
  assert.equal(customerBalance('c',sales,payments),number(g.customerBalance));
  assert.equal(invoiceOutstanding(sales[0],payments),number(g.invoiceOutstanding));
});
test('D13 full 4x4 legacy setter matrix matches the approved compatibility fixture',async()=>{
  for(const item of byId.D13.cases){
    const db=new MemoryDb(),[from,to]=item.args;
    db.tables.cheques.set('c',{id:'c',status:from});
    if(item.expect){await setChequeStatus(db,'c',to);assert.equal((await readAll(db)).cheques[0].status,to);}
    else{await assert.rejects(()=>setChequeStatus(db,'c',to));assert.equal((await readAll(db)).cheques[0].status,from);}
  }
});
test('D14 return residual fixture gives 33,33,34 and rejects a fourth return',()=>{
  const g=scenario('D14'),product={id:'p',kind:'piece'},sale={id:'s',lines:[{productId:'p',productName:'ساختگی',unit:'piece',quantityBase:number(g.whole),amount:number(g.total),replacementCost:number(g.replacementCost)}],allocations:[{purchaseId:'lot',productId:'p',quantityBase:number(g.whole),acquisitionCost:number(g.acquisitionCost)}]},prior=[];
  for(let i=0;i<g.parts.length;i++){
    const plan=buildReturnPlan(sale,prior,[product],[{lineIndex:0,quantity:g.parts[i]}],{restock:true,reason:'مرجوعی ساختگی'});
    assert.equal(plan.total,number(g.credits[i]));
    assert.equal(plan.replacementCostReversed,number(g.replacementAttributed[i]));
    assert.equal(plan.acquisitionCostReversed,number(g.acquisitionAttributed[i]));
    prior.push({...plan,saleId:sale.id});
  }
  assert.throws(()=>buildReturnPlan(sale,prior,[product],[{lineIndex:0,quantity:'1'}],{restock:true,reason:'اضافی'}));
});
test('D15 credit-only and restock have different inventory/cost effects without editing the invoice',async()=>{
  const ctx=await setup(),g=scenario('D15');
  await addPurchase(ctx.db,purchaseInput(ctx,g.openingQuantity));
  const sale=await addSale(ctx.db,{customerId:ctx.customer.id,lines:[{productId:ctx.product.id,unit:'piece',quantity:g.soldQuantity,unitPrice:g.soldUnitPrice}],paidAmount:'0'});
  const input={saleId:sale.id,lines:[{lineIndex:0,quantity:g.returnQuantity}],reason:'مرجوعی ساختگی'};
  const creditOnly=await addSaleReturn(ctx.db,{...input,restock:false});
  assert.equal(creditOnly.total,number(g.credit));
  assert.equal(creditOnly.acquisitionCostReversed,0);
  assert.equal((await readAll(ctx.db)).products[0].stockBase,number(g.creditOnlyStock));
  await addSaleReturn(ctx.db,{...input,restock:true});
  const state=await readAll(ctx.db);
  assert.equal(state.products[0].stockBase,number(g.afterRestockStock));
  assert.equal(state.movements.filter(move=>move.sourceType==='return').length,g.returnMovementCount);
  assert.deepEqual(state.sales[0],sale);
  assert.equal(state.payments.length,0);
});
test('D16 fixed opening inventory: zero creates no lot and duplicate row rolls back',async()=>{
  const db=new MemoryDb(),g=scenario('D16');
  await addBulkProducts(db,g.rows);
  const state=await readAll(db);
  assert.equal(state.products.length,g.products);
  assert.equal(state.purchases.length,g.lots);
  assert.equal(state.purchases[0].quantityBase,number(g.quantity));
  assert.equal(state.purchases[0].total,number(g.cost));
  assert.equal(state.purchases[0].supplierId,null);
  assert.equal(state.movements[0].sourceType,'opening');
  await assert.rejects(()=>addBulkProducts(db,[{...g.rows[0],name:'جدید ساختگی'},g.rows[1]]));
  assert.deepEqual(await readAll(db),state);
});
test('D17 price event records both old/new values and ignores no-op and image-only changes',async()=>{
  const ctx=await setup(),g=scenario('D17'),input={id:ctx.product.id,replacementPrice:g.newReplacement,salePrice:g.newSale};
  await updateProduct(ctx.db,input);
  let state=await readAll(ctx.db),event=state.priceHistory[0];
  assert.equal(state.priceHistory.length,g.eventsAfterPriceChange);
  assert.deepEqual([event.oldReplacement,event.oldSale,event.newReplacement,event.newSale],[g.oldReplacement,g.oldSale,g.newReplacement,g.newSale].map(number));
  await updateProduct(ctx.db,input);
  assert.equal((await readAll(ctx.db)).priceHistory.length,g.eventsAfterNoop);
  await updateProduct(ctx.db,{...input,imageData:'',lowBase:'2'});
  assert.equal((await readAll(ctx.db)).priceHistory.length,g.eventsAfterImageOnly);
});
test('D18 expiry setting fixed boundary values are accepted or rejected',async()=>{
  const db=new MemoryDb(),g=scenario('D18');
  for(const value of g.validExpiryWarningDays)assert.equal((await updateSettings(db,{expiryWarningDays:value})).expiryWarningDays,number(value));
  for(const value of g.invalidExpiryWarningDays)await assert.rejects(()=>updateSettings(db,{expiryWarningDays:value}));
});
test('D19 fixed report arithmetic and chronological ledger agree on customer credit',()=>{
  const g=scenario('D19'),returns=g.returns.map((r,i)=>({...Object.fromEntries(Object.entries(r).map(([key,value])=>[key,number(value)])),id:`r${i}`,saleId:'s',customerId:'c',createdAt:'2026-11-30T00:00:00Z'}));
  const sales=[{id:'s',customerId:'c',total:number(g.gross),createdAt:'2026-11-30T00:00:00Z'}],payments=[{id:'p',saleId:'s',customerId:'c',amount:number(g.payments),createdAt:'2026-11-30T00:00:00Z'}];
  assert.equal(number(g.gross)-returns.reduce((n,r)=>n+r.total,0),number(g.net));
  assert.equal(number(g.gross)-number(g.historicalCost)-returns.reduce((n,r)=>n+returnProfitDelta(r,'acquisition'),0),number(g.historicalProfit));
  assert.equal(number(g.gross)-number(g.replacementCost)-returns.reduce((n,r)=>n+returnProfitDelta(r),0),number(g.replacementProfit));
  assert.equal(customerBalance('c',sales,payments,returns),number(g.balance));
  assert.equal(invoiceOutstanding(sales[0],payments,returns),number(g.invoiceOutstanding));
  const statement=customerStatement('c',sales,payments,returns);
  assert.equal(statement.balance,number(g.balance));
  assert.deepEqual(statement.rows.map(row=>row.kind),['invoice','return','return','payment']);
});
test('D20 corrupted legacy backups fail before replacing synthetic stores; legacy namespace stays separate',async()=>{
  const db=new MemoryDb(),g=scenario('D20');
  await addBulkProducts(db,[{name:'افتتاحیه آزمایشی',kind:'piece',stock:g.openingQuantity,lastBuyPrice:'100',replacementPrice:'120'}]);
  const original=await readAll(db),snapshot={...original,schemaVersion:g.schemaVersion,currency:g.currency};
  assert.ok(validateSnapshot(snapshot));
  assert.equal(DB_NAME,g.legacyDatabase);
  for(const [table,field,value] of [['products','stockBase',g.stockCorruption],['purchases','remainingBase',g.lotCorruption],['movements','deltaBase',g.movementCorruption]]){
    const bad=structuredClone(snapshot);bad[table][0][field]=number(value);
    assert.throws(()=>validateSnapshot(bad));
    await assert.rejects(()=>replaceAll(db,bad));
    assert.deepEqual(await readAll(db),original);
  }
});
