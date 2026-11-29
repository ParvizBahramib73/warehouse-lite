import {customerBalance} from './domain.js';

/** Customer ledger: invoices on debit, receipts and credit notes on credit.
 *  No payment is inferred from a return; credit may exceed outstanding debt.
 */
export function customerStatement(customerId, sales=[], payments=[], returns=[]){
  const records=[];
  for(const s of sales){if(s.customerId!==customerId||s.voided)continue;
    records.push({id:s.id,date:s.createdAt,kind:'invoice',order:0,ref:s.invoiceNo||s.id,
      description:'فاکتور فروش',debit:s.total,credit:0});
  }
  for(const r of returns){if(r.customerId!==customerId)continue;
    records.push({id:r.id,date:r.createdAt,kind:'return',order:1,ref:r.creditNo||r.invoiceNo||r.id,
      description:`مرجوعی فاکتور ${r.invoiceNo||''}`,debit:0,credit:r.total});
  }
  for(const p of payments){if(p.customerId!==customerId)continue;
    records.push({id:p.id,date:p.createdAt,kind:'payment',order:2,ref:p.saleId||p.id,
      description:p.note?`دریافت وجه: ${p.note}`:'دریافت وجه',debit:0,credit:p.amount});
  }
  records.sort((a,b)=>String(a.date||'').localeCompare(String(b.date||''))||a.order-b.order||String(a.id).localeCompare(String(b.id)));
  let balance=0,debit=0,credit=0;
  for(const row of records){
    if(!Number.isSafeInteger(row.debit)||row.debit<0||!Number.isSafeInteger(row.credit)||row.credit<0)throw new Error('مبلغ سند گردش حساب معتبر نیست.');
    balance+=row.debit-row.credit;debit+=row.debit;credit+=row.credit;
    if(![balance,debit,credit].every(Number.isSafeInteger))throw new Error('جمع گردش حساب بیش از حد بزرگ است.');
    row.balance=balance;
  }
  const expected=customerBalance(customerId,sales,payments,returns);
  if(balance!==expected)throw new Error('مانده گردش حساب با سوابق ثبت‌شده مطابقت ندارد.');
  return {rows:records,totalDebit:debit,totalCredit:credit,balance};
}
