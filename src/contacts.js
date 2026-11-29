import {normalizeDigits} from './domain.js';

/** Consistent Persian/Arabic name matching; punctuation is whitespace, not a wildcard. */
export function normalizeContactQuery(value){
  return String(value??'').normalize('NFKC').toLocaleLowerCase('fa')
    .replace(/[ي]/g,'ی').replace(/[ك]/g,'ک')
    .replace(/[\u064b-\u065f\u0670]/g,'').replace(/\u200c/g,' ')
    .replace(/\s+/g,' ').trim();
}

/** Never display the entire customer/supplier directory on an empty field. */
export function suggestContacts(items, query, {minChars=2, limit=8}={}){
  const needle=normalizeContactQuery(query);
  if(needle.length<minChars)return [];
  const words=needle.split(' ').filter(Boolean);
  return items.filter(item=>{
    const match=normalizeContactQuery([item.name,item.phone,item.district].filter(Boolean).join(' '));
    return words.every(word=>match.includes(word));
  }).slice(0,limit);
}

/** Safe dial URI: remove separators and bidi marks, allow one leading + only. */
export function telephoneUri(value){
  const original=normalizeDigits(String(value??'')).replace(/[\u200e\u200f\u202a-\u202e\u2066-\u2069]/g,'').trim();
  if(!original)return '';
  const number=original.replace(/[\s()\-–.]/g,'');
  if(!/^\+?[0-9]{3,16}$/.test(number))return '';
  return `tel:${number}`;
}
