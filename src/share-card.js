import {rialToWords} from './rial-words.js';
import {UNITS} from './domain.js';

export const SHARE_CARD_WIDTH=1080;
const ink='#28343b',muted='#60727c',line='#dfe9ef',blue='#4ba6e7',pale='#f0f4f7';
const number=value=>new Intl.NumberFormat('en-US',{maximumFractionDigits:0}).format(value||0);
const string=value=>String(value??'');
function rounded(ctx,x,y,w,h,r,color){
  const radius=Math.min(r,h/2,w/2);
  ctx.fillStyle=color;ctx.beginPath();ctx.moveTo(x+radius,y);
  ctx.lineTo(x+w-radius,y);ctx.quadraticCurveTo(x+w,y,x+w,y+radius);
  ctx.lineTo(x+w,y+h-radius);ctx.quadraticCurveTo(x+w,y+h,x+w-radius,y+h);
  ctx.lineTo(x+radius,y+h);ctx.quadraticCurveTo(x,y+h,x,y+h-radius);
  ctx.lineTo(x,y+radius);ctx.quadraticCurveTo(x,y,x+radius,y);ctx.closePath();ctx.fill();
}
function lineAt(ctx,x1,y1,x2,y2){ctx.beginPath();ctx.moveTo(x1,y1);ctx.lineTo(x2,y2);ctx.stroke();}
function text(ctx,str,x,y,{size=27,bold=false,color=ink,align='right',maxWidth=Infinity}={}){
  ctx.save();ctx.fillStyle=color;ctx.textAlign=align;ctx.textBaseline='middle';ctx.direction='rtl';
  ctx.font=`${bold?'bold ':''}${size}px Tahoma, Arial, sans-serif`;
  if(Number.isFinite(maxWidth))ctx.fillText(string(str),x,y,maxWidth);else ctx.fillText(string(str),x,y);ctx.restore();
}
function wrapped(ctx,value,maxWidth,maxLines=2,size=26){
  ctx.save();ctx.font=`${size}px Tahoma, Arial, sans-serif`;
  const chars=Array.from(string(value));const lines=[];let current='';
  for(const char of chars){if(ctx.measureText(current+char).width>maxWidth && current){lines.push(current);current=char;}else current+=char;}
  if(current)lines.push(current);ctx.restore();
  if(lines.length<=maxLines)return lines;
  const result=lines.slice(0,maxLines);result[maxLines-1]=result[maxLines-1].slice(0,-2)+'…';return result;
}
function base(ctx,canvas,{title,businessPhone='',documentNumber='',date='',client='',clientPhone='',clientAddress='',heading='صورتحساب فروش',rowsCount=0,bottomSpace=650}){
  const rowHeight=112,top=378+(clientPhone||clientAddress?106:0),headHeight=72;
  const footerStart=top+headHeight+rowsCount*rowHeight;
  const height=Math.max(1450,footerStart+bottomSpace);
  canvas.width=SHARE_CARD_WIDTH;canvas.height=height;
  ctx.fillStyle='#ffffff';ctx.fillRect(0,0,canvas.width,canvas.height);
  ctx.fillStyle=blue;ctx.fillRect(0,0,canvas.width,213);
  text(ctx,title,540,75,{size:44,bold:true,color:'#fff',align:'center',maxWidth:975});
  if(businessPhone)text(ctx,businessPhone,540,135,{size:24,color:'#fff',align:'center'});
  rounded(ctx,32,156,1016,178+(clientPhone||clientAddress?106:0),48,'#ffffff');
  ctx.strokeStyle=line;ctx.lineWidth=2;lineAt(ctx,64,242,1016,242);
  text(ctx,`نام: ${client}`,1014,207,{size:30,bold:true,maxWidth:710});
  text(ctx,heading,66,207,{size:24,bold:true,align:'left',maxWidth:218});
  text(ctx,`شماره: ${documentNumber}`,1014,287,{size:26,maxWidth:540});
  text(ctx,`تاریخ: ${date}`,64,287,{size:25,align:'left',maxWidth:440});
  if(clientPhone)text(ctx,'تلفن مشتری: '+clientPhone,1014,348,{size:24,maxWidth:900});
  if(clientAddress){
    const lines=wrapped(ctx,'نشانی مشتری: '+clientAddress,905,2,23);
    for(const [i,value] of lines.entries())text(ctx,value,1014,385+i*27,{size:23,maxWidth:910});
  }
  return {top,headHeight,rowHeight,footerStart,height};
}
function table(ctx,frame,{heads,cols,rows,paintRow}){
  const x=32,w=1016,y=frame.top,header=frame.headHeight,rowH=frame.rowHeight;
  rounded(ctx,x,y,w,header+rows.length*rowH,20,'#fff');
  ctx.lineWidth=2;ctx.strokeStyle=line;
  ctx.strokeRect(x,y,w,header+rows.length*rowH);
  ctx.fillStyle='#f4f9fb';ctx.fillRect(x+2,y+2,w-4,header-4);
  const start=x+w;let right=start;
  for(let i=0;i<cols.length;i++){
    const width=cols[i],left=right-width;
    text(ctx,heads[i],(right+left)/2,y+header/2,{align:'center',size:25,bold:true,maxWidth:width-12});
    if(i<cols.length-1)lineAt(ctx,left,y,left,y+header+rows.length*rowH);
    right=left;
  }
  for(let i=0;i<rows.length;i++){
    const rowY=y+header+i*rowH;
    if(i%2===1){ctx.fillStyle='#fbfdfe';ctx.fillRect(x+2,rowY+1,w-4,rowH-2);}
    lineAt(ctx,x,rowY,x+w,rowY);
    paintRow(rows[i],i,rowY,rowH,start,cols);
  }
}
function center(ctx,val,right,width,y,maxWidth=width-18){text(ctx,val,right-width/2,y,{size:27,align:'center',maxWidth});}
function pill(ctx,label,value,y){rounded(ctx,32,y,1016,96,48,pale);text(ctx,label,1000,y+48,{size:28,bold:true});text(ctx,value,72,y+48,{size:30,bold:true,align:'left',maxWidth:690});}
function totalBlock(ctx,amount,y){
  text(ctx,'جمع کل',540,y,{size:31,align:'center'});
  text(ctx,`${number(amount)} ریال`,540,y+95,{size:53,bold:true,color:'#171e24',align:'center',maxWidth:990});
  for(const [i,line] of wrapped(ctx,rialToWords(amount),900,2,27).entries())text(ctx,line,540,y+157+i*39,{size:26,color:muted,align:'center'});
}

/** Canvas for the phone's native image-sharing sheet; presentation follows the supplied screenshot. */
export function paintInvoiceShare(canvas,{invoice,businessName,businessPhone='',date,returnsTotal=0,note='',custodyNotice=''}){
  if(!canvas?.getContext||!invoice?.lines)throw new Error('اطلاعات فاکتور برای ساخت تصویر ناقص است.');
  const ctx=canvas.getContext('2d');if(!ctx)throw new Error('ساخت تصویر در این مرورگر پشتیبانی نمی‌شود.');
  const frame=base(ctx,canvas,{title:businessName,businessPhone,documentNumber:invoice.invoiceNo,date,client:invoice.customerName,clientPhone:invoice.customerPhone||'',clientAddress:invoice.customerAddress||'',rowsCount:invoice.lines.length,bottomSpace:returnsTotal>0?760:650});
  const columns=[350,110,135,208,213];
  table(ctx,frame,{heads:['عنوان','مقدار','واحد','قیمت واحد','قیمت کل'],cols:columns,rows:invoice.lines,
    paintRow:(r,i,y,h,right,c)=>{
      const titleLines=wrapped(ctx,`${i+1} - ${r.productName}`,c[0]-30,2,27);
      titleLines.forEach((t,k)=>text(ctx,t,right-22,y+h/2+(k-(titleLines.length-1)/2)*34,{size:27,maxWidth:c[0]-35}));
      const x=right-c[0];center(ctx,r.quantity,x,c[1],y+h/2);
      center(ctx,r.unitLabel||UNITS[r.unit]||r.unit,x-c[1],c[2],y+h/2);
      center(ctx,number(r.unitPrice),x-c[1]-c[2],c[3],y+h/2);
      center(ctx,number(r.amount),x-c[1]-c[2]-c[3],c[4],y+h/2);
    }});
  const y=frame.footerStart+58;
  pill(ctx,'جمع محصولات',`${number(invoice.total)} ریال`,y);
  if(returnsTotal>0)pill(ctx,'مرجوعی ثبت‌شده',`${number(returnsTotal)} ریال`,y+114);
  pill(ctx,'نوع فاکتور','فاکتور فروش',y+(returnsTotal>0?228:114));
  const totalY=y+(returnsTotal>0?370:256);
  totalBlock(ctx,Math.max(0,invoice.total-returnsTotal),totalY);
  if(custodyNotice){text(ctx,custodyNotice,540,frame.height-108,{size:19,color:muted,align:'center',maxWidth:1000});}
  if(note){text(ctx,note,540,frame.height-65,{size:18,color:muted,align:'center',maxWidth:1000});}
  return canvas;
}

/** A consistent export for summary/ledger reports. */
export function paintReportShare(canvas,{businessName,title,date,rows,total,label='جمع کل'}){
  const ctx=canvas.getContext('2d');if(!ctx)throw new Error('مرورگر از تصویر گزارش پشتیبانی نمی‌کند.');
  const frame=base(ctx,canvas,{title:businessName,documentNumber:'گزارش',date,client:title,rowsCount:rows.length});
  const widths=[530,240,246];
  table(ctx,frame,{heads:['شرح','تاریخ / سند','مبلغ (ریال)'],cols:widths,rows,
    paintRow:(r,i,y,h,right,c)=>{
      wrapped(ctx,r.title,c[0]-40,2,27).forEach((t,k,arr)=>text(ctx,t,right-20,y+h/2+(k-(arr.length-1)/2)*34,{size:26,maxWidth:c[0]-40}));
      center(ctx,r.date,right-c[0],c[1],y+h/2);
      center(ctx,number(r.amount),right-c[0]-c[1],c[2],y+h/2);
    }});
  pill(ctx,label,`${number(total)} ریال`,frame.footerStart+60);
  totalBlock(ctx,Math.max(0,total),frame.footerStart+245);
  return canvas;
}
