const ones=['','یک','دو','سه','چهار','پنج','شش','هفت','هشت','نه'];
const teens=['ده','یازده','دوازده','سیزده','چهارده','پانزده','شانزده','هفده','هجده','نوزده'];
const tens=['','','بیست','سی','چهل','پنجاه','شصت','هفتاد','هشتاد','نود'];
const hundreds=['','صد','دویست','سیصد','چهارصد','پانصد','ششصد','هفتصد','هشتصد','نهصد'];
function threeWords(number){
 const parts=[];const h=Math.floor(number/100);if(h)parts.push(hundreds[h]);
 const rest=number%100;
 if(rest>=10&&rest<20)parts.push(teens[rest-10]);
 else {if(rest>=20)parts.push(tens[Math.floor(rest/10)]);if(rest%10)parts.push(ones[rest%10]);}
 return parts.join(' و ');
}
const scales=['','هزار','میلیون','میلیارد','هزار میلیارد'];
export function rialToWords(amount){
 if(!Number.isSafeInteger(amount)||amount<0)throw new Error('مبلغ ریالی نامعتبر است.');
 if(amount===0)return 'صفر ریال';
 let n=amount,i=0;const parts=[];
 while(n>0){const part=n%1000;if(part)parts.unshift([threeWords(part),scales[i]].filter(Boolean).join(' '));n=Math.floor(n/1000);i++;}
 return parts.join(' و ')+' ریال';
}
