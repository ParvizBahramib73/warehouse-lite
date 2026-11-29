import {randomBytes, scryptSync, timingSafeEqual, createHash, createHmac, createCipheriv, createDecipheriv, randomUUID} from 'node:crypto';

export const uid = () => randomUUID();
export const token = () => randomBytes(32).toString('base64url');
export const hashToken = input => createHash('sha256').update(String(input)).digest('hex');
export const sha = input => createHash('sha256').update(input).digest('hex');
export function same(a, b) {
  if (typeof a !== 'string' || typeof b !== 'string') return false;
  const ba=Buffer.from(a), bb=Buffer.from(b);
  return ba.length===bb.length && timingSafeEqual(ba, bb);
}
export function passwordHash(value) {
  if (typeof value!=='string'||value.length<14||value.length>256)throw new Error('Password must be 14–256 characters.');
  const salt=randomBytes(24);
  return `scrypt$${salt.toString('base64url')}$${scryptSync(value,salt,64,{N:16384,r:8,p:1}).toString('base64url')}`;
}
export function verifyPassword(value, stored) {
  try {
    const [kind,saltB64,keyB64]=stored.split('$'); if(kind!=='scrypt')return false;
    const salt=Buffer.from(saltB64,'base64url'),expected=Buffer.from(keyB64,'base64url');
    if(salt.length!==24||expected.length!==64||typeof value!=='string'||value.length>256)return false;
    const actual=scryptSync(value,salt,64,{N:16384,r:8,p:1});
    return timingSafeEqual(actual,expected);
  } catch {return false;}
}
export function generateTotpSecret(){return randomBytes(20).toString('hex');}
export function totpCode(secretHex,time=Date.now()){
  const step=Math.floor(time/30000),n=Buffer.alloc(8);n.writeBigUInt64BE(BigInt(step));
  const digest=createHmac('sha1',Buffer.from(secretHex,'hex')).update(n).digest();
  const offset=digest.at(-1)&15;
  return ((digest.readUInt32BE(offset)&0x7fffffff)%1000000).toString().padStart(6,'0');
}
export function verifyTotp(secret, supplied, now=Date.now(), lastAcceptedStep=-1){
  if(typeof supplied!=='string'||!/^[0-9]{6}$/.test(supplied))return -1;
  const current=Math.floor(now/30000);
  for(let step=current-1;step<=current+1;step++){
    if(step<=lastAcceptedStep||step<0)continue;
    if(same(totpCode(secret,step*30000),supplied))return step;
  }
  return -1;
}
export function loadEncryptionKey(hex){
  if(typeof hex!=='string'||!/^[0-9a-f]{64}$/i.test(hex))throw new Error('Missing or invalid ANBAR_DATA_KEY_HEX (32 bytes required).');
  return Buffer.from(hex,'hex');
}
export function seal(payload,key,aad){
  const iv=randomBytes(12),cipher=createCipheriv('aes-256-gcm',key,iv);
  cipher.setAAD(Buffer.from(aad));
  const bytes=Buffer.from(JSON.stringify(payload),'utf8');
  const data=Buffer.concat([cipher.update(bytes),cipher.final()]);
  return {payload:data.toString('base64'),iv:iv.toString('base64'),tag:cipher.getAuthTag().toString('base64'),hash:sha(bytes)};
}
export function unseal(record,key,aad){
  const decipher=createDecipheriv('aes-256-gcm',key,Buffer.from(record.iv,'base64'));
  decipher.setAAD(Buffer.from(aad));decipher.setAuthTag(Buffer.from(record.tag,'base64'));
  const text=Buffer.concat([decipher.update(Buffer.from(record.payload,'base64')),decipher.final()]);
  if(sha(text)!==record.hash)throw new Error('Snapshot checksum mismatch');
  return JSON.parse(text.toString('utf8'));
}
export function normalizeString(value, max=120){return String(value??'').trim().slice(0,max);}
export function iso(timestamp=Date.now()){return new Date(timestamp).toISOString();}
export function safeNumber(n){return Number.isSafeInteger(n)&&n>=0;}
