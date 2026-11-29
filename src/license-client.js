// Cryptographically verified, offline-cacheable entitlements for an offline-first PWA.
// This is a casual-use gate, not anti-tampering: publicly delivered JS can be modified.
const STORAGE_ID = 'anbar-license-install-v1';
const STORAGE_GRANT = 'anbar-license-grant-v1';
const DAY = 86400000;
const decoder = new TextDecoder();
const encoder = new TextEncoder();
const readBytes = value => {
  if (!/^[\w-]+$/.test(value)) throw new Error('invalid_grant');
  const b64=value.replace(/-/g,'+').replace(/_/g,'/');
  const bin=atob(b64+'='.repeat((4-b64.length%4)%4));
  return Uint8Array.from(bin,c=>c.charCodeAt(0));
};
const permitted = plan => ['gift','paid','trial'].includes(plan);
export async function verifyGrant(grant, publicJwk, installationId, now=Date.now(), cryptoAPI=crypto) {
  if (!publicJwk || typeof grant!=='string'||grant.length>3500) return null;
  try {
    const parts=grant.split('.'); if(parts.length!==3)return null;
    const header=JSON.parse(decoder.decode(readBytes(parts[0])));
    if(header.alg!=='ES256'||header.typ!=='JWT')return null;
    const claims=JSON.parse(decoder.decode(readBytes(parts[1])));
    const nowSec=Math.floor(now/1000);
    if(claims.iss!=='anbar-license-v1'||claims.aud!=='anbar-man-client'||claims.sub!==installationId||!permitted(claims.plan))return null;
    if(!Number.isSafeInteger(claims.iat)||!Number.isSafeInteger(claims.exp)||claims.exp<=nowSec||claims.iat>nowSec+120)return null;
    if(claims.exp-claims.iat>30*24*3600+120)return null;
    if(claims.licenseExpiresAt!==null && (!Number.isSafeInteger(claims.licenseExpiresAt)||claims.licenseExpiresAt<=now))return null;
    const key=await cryptoAPI.subtle.importKey('jwk',publicJwk,{name:'ECDSA',namedCurve:'P-256'},false,['verify']);
    const good=await cryptoAPI.subtle.verify({name:'ECDSA',hash:'SHA-256'},key,readBytes(parts[2]),encoder.encode(parts[0]+'.'+parts[1]));
    return good?claims:null;
  } catch {return null;}
}
export function createLicenseClient(config, {storage=localStorage,fetcher=fetch,now=Date.now,cryptoAPI=crypto}={}) {
  const mode=config.mode||'off';
  if (!['off','observe','enforce'].includes(mode)) throw new Error('invalid license mode');
  let installationId=storage.getItem(STORAGE_ID);
  if(!installationId){installationId=cryptoAPI.randomUUID();storage.setItem(STORAGE_ID,installationId);}
  let state='unregistered', plan=null,expiresAt=null,verified=null,reason='';
  const enabled=()=>mode!=='off'&&!!config.apiBase&&!!config.publicJwk;
  const liveGrant=()=>!!verified && verified.exp > Math.floor(now()/1000) && (verified.licenseExpiresAt===null || verified.licenseExpiresAt>now());
  const access=()=>({state,plan,expiresAt,installationId,reason,mode,enabled:enabled(),canWrite:mode!=='enforce'||liveGrant()});
  async function updateFromCached(){
    const grant=storage.getItem(STORAGE_GRANT);
    const c=await verifyGrant(grant,config.publicJwk,installationId,now(),cryptoAPI);
    if(!c){verified=null;state='needs_connection';return false;}
    verified=c;plan=c.plan;expiresAt=c.licenseExpiresAt;state=c.plan;return true;
  }
  async function request(path){
    const base=config.apiBase.replace(/\/+$/,'');
    if(!/^https:\/\//.test(base) && !/^http:\/\/localhost(?::\d+)?$/.test(base))throw Error('invalid_api_url');
    const ctl=new AbortController(),timer=setTimeout(()=>ctl.abort(),8000);
    try{
      const res=await fetcher(base+path,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({installationId}),signal:ctl.signal,cache:'no-store'});
      if(!res.ok)throw Error(`server_${res.status}`);
      return await res.json();
    }finally{clearTimeout(timer);}
  }
  async function sync(path){
    if(!enabled()){state=mode==='off'?'disabled':'not_configured';verified=null;return access();}
    try{
      const result=await request(path);
      plan=result.plan||null;expiresAt=result.expiresAt??null;
      if(['gift','paid','trial'].includes(result.status)){
        const c=await verifyGrant(result.grant,config.publicJwk,installationId,now(),cryptoAPI);
        if(!c)throw Error('invalid_server_grant');
        storage.setItem(STORAGE_GRANT,result.grant);
        verified=c;state=c.plan;reason='';
      }else{
        storage.removeItem(STORAGE_GRANT);verified=null;
        state=['revoked','expired','unregistered'].includes(result.status)?result.status:'needs_connection';
      }
    }catch(e){reason=String(e.message||e);await updateFromCached();}
    return access();
  }
  return {get state(){return access();},boot:()=>sync('/v1/status'),refresh:()=>sync('/v1/status'),startTrial:()=>sync('/v1/activate'),canWrite:()=>access().canWrite};
}
export const MILLIS_PER_DAY=DAY;
