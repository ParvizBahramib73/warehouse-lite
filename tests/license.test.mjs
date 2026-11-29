import test from 'node:test';
import assert from 'node:assert/strict';
import {DatabaseSync} from 'node:sqlite';
import {readFileSync} from 'node:fs';
import {webcrypto as nodeCrypto} from 'node:crypto';
import {api,entitlement,trialExpiresAt} from '../license-server/worker.js';
import {verifyGrant,createLicenseClient} from '../src/license-client.js';

const ROOT = new URL('../',import.meta.url);
const NOW = Date.UTC(2026,10,29,12);
const DAY = 86400000;
const ORIGIN='https://parvizbahramib73.github.io';
function memoryDb(){
  const sqlite = new DatabaseSync(':memory:');
  sqlite.exec(readFileSync(new URL('license-server/migrations/0001_licenses.sql',ROOT),'utf8'));
  const db={prepare(sql){const st=sqlite.prepare(sql);let args=[];return {
    bind(...vals){args=vals;return this;},
    first(){return st.get(...args)||null;},
    all(){return {results:st.all(...args)};},
    run(){st.run(...args);return {success:true};}
  };}};
  return {db,sqlite};
}
async function setup(){
 const {db,sqlite}=memoryDb();
 const keys=await nodeCrypto.subtle.generateKey({name:'ECDSA',namedCurve:'P-256'},true,['sign','verify']);
 const jwkPrivate=await nodeCrypto.subtle.exportKey('jwk',keys.privateKey);
 const jwkPublic=await nodeCrypto.subtle.exportKey('jwk',keys.publicKey);
 const env={DB:db,SIGNING_PRIVATE_JWK:JSON.stringify(jwkPrivate),ADMIN_TOKEN:'X'.repeat(40),ALLOWED_ORIGINS:ORIGIN};
 const call=async(path,payload,when=NOW,admin=false,origin=ORIGIN)=>{
  const headers={'Content-Type':'application/json',Origin:origin};
  if(admin)headers.Authorization=`Bearer ${env.ADMIN_TOKEN}`;
  const res=await api(new Request(`https://api.example.com${path}`,{method:'POST',headers,body:JSON.stringify(payload)}),env,when);
  return {status:res.status,body:await res.json()};
 };
 return {db,sqlite,env,jwkPublic,call};
}
const ID_A='7c9b2666-ff15-4e48-93ef-1c01c3792ddd';
const ID_B='4b74d0bb-b8b9-4a73-9e4d-8d4fe48ec9a8';

// Fake clock to validate the passage of time deterministically, without editing phone date.
test('trial starts only once, renewals cannot reset server-side 30-day clock', async()=>{
 const {call,jwkPublic,sqlite}=await setup();
 const first=await call('/v1/activate',{installationId:ID_A});
 assert.equal(first.status,200);assert.equal(first.body.status,'trial');
 assert.equal(first.body.expiresAt,NOW+30*DAY);
 const claims=await verifyGrant(first.body.grant,jwkPublic,ID_A,NOW,nodeCrypto);
 assert.equal(claims?.plan,'trial');
 assert.equal(await verifyGrant(first.body.grant,jwkPublic,ID_B,NOW,nodeCrypto),null);
 const second=await call('/v1/activate',{installationId:ID_A},NOW+3*DAY);
 assert.equal(second.body.expiresAt,NOW+30*DAY);
 const expired=await call('/v1/activate',{installationId:ID_A},NOW+30*DAY+1000);
 assert.equal(expired.body.status,'expired');assert.equal(expired.body.grant,null);
 assert.equal((await call('/v1/status',{installationId:ID_A},NOW+31*DAY)).body.status,'expired');
 sqlite.close();
});

test('admin authorization required, Ali can be gift with permanent server entitlement, revoke works',async()=>{
 const {call,env,jwkPublic,sqlite}=await setup();
 await call('/v1/activate',{installationId:ID_A});
 const unauthorized=await call('/v1/admin/license',{installationId:ID_A,plan:'gift'},NOW,false);
 assert.equal(unauthorized.status,401);
 const gift=await call('/v1/admin/license',{installationId:ID_A,plan:'gift',note:'gift account'},NOW,true);
 assert.equal(gift.body.plan,'gift');
 const checked=await call('/v1/status',{installationId:ID_A},NOW+365*DAY);
 assert.equal(checked.body.status,'gift');
 assert.equal(checked.body.expiresAt,null);
 assert.equal((await verifyGrant(checked.body.grant,jwkPublic,ID_A,NOW+365*DAY,nodeCrypto)).plan,'gift');
 const revoked=await call('/v1/admin/license',{installationId:ID_A,plan:'revoked'},NOW+365*DAY,true);
 assert.equal(revoked.body.plan,'revoked');
 const blocked=await call('/v1/status',{installationId:ID_A},NOW+365*DAY);
 assert.equal(blocked.body.status,'revoked');assert.equal(blocked.body.grant,null);
 sqlite.close();
});

test('paid license validates paid expiry and rejects invalid dates and plans',async()=>{
 const {call,sqlite}=await setup();await call('/v1/activate',{installationId:ID_A});
 assert.equal((await call('/v1/admin/license',{installationId:ID_A,plan:'paid',expiresAt:'garbage'},NOW,true)).status,400);
 assert.equal((await call('/v1/admin/license',{installationId:ID_A,plan:'unlimited'},NOW,true)).status,400);
 const result=await call('/v1/admin/license',{installationId:ID_A,plan:'paid',expiresAt:new Date(NOW+45*DAY).toISOString()},NOW,true);
 assert.equal(result.body.plan,'paid');
 assert.equal((await call('/v1/status',{installationId:ID_A},NOW+44*DAY)).body.status,'paid');
 assert.equal((await call('/v1/status',{installationId:ID_A},NOW+46*DAY)).body.status,'expired');
 sqlite.close();
});

test('API validation: no unknown IDs, no admin access, disallowed origin blocked, exact plan only',async()=>{
 const {call,sqlite,env}=await setup();
 assert.equal((await call('/v1/status',{installationId:ID_B})).body.status,'unregistered');
 assert.equal((await call('/v1/activate',{installationId:'junk'})).status,400);
 assert.equal((await call('/v1/activate',{installationId:ID_A},NOW,false,'https://attacker.example')).status,403);
 assert.equal((await call('/v1/admin/list',{offset:0},NOW,false)).status,401);
 assert.equal((await call('/v1/admin/license',{installationId:ID_B,plan:'gift'},NOW,true)).status,404);
 assert.equal((await call('/v1/activate',{installationId:ID_A})).status,200);
 assert.equal((await call('/v1/admin/list',{offset:0},NOW,true)).body.accounts.length,1);
 const res=await api(new Request('https://api.example.com/v1/status',{method:'OPTIONS',headers:{Origin:ORIGIN}}),env);
 assert.equal(res.status,204);assert.equal(res.headers.get('Access-Control-Allow-Origin'),ORIGIN);
 sqlite.close();
});

test('cached grant is cryptographically bound to installation, not editable to extend a subscription',async()=>{
 const {call,jwkPublic,sqlite}=await setup();
 const r=await call('/v1/activate',{installationId:ID_A});
 const token=r.body.grant;
 assert.ok(await verifyGrant(token,jwkPublic,ID_A,NOW,nodeCrypto));
 const changed=token.slice(0,-7)+'abcdefg';
 assert.equal(await verifyGrant(changed,jwkPublic,ID_A,NOW,nodeCrypto),null);
 assert.equal(await verifyGrant(token,jwkPublic,ID_A,NOW+8*DAY,nodeCrypto),null);
 sqlite.close();
});

test('client offline grace retains signed access; does not grant access when unconfigured',async()=>{
 const {call,jwkPublic,sqlite}=await setup();
 const store=new Map([['anbar-license-install-v1',ID_A]]);
 const storage={getItem:k=>store.get(k)||null,setItem:(k,v)=>store.set(k,v),removeItem:k=>store.delete(k)};
 let clock=NOW,online=true;
 const fetcher=async (url,options)=>{if(!online)throw Error('offline'); const path=new URL(url).pathname;
  const payload=JSON.parse(options.body);const r=await call(path,payload,clock);
  return {ok:r.status>=200&&r.status<300,status:r.status,json:async()=>r.body};};
 const client=createLicenseClient({mode:'enforce',apiBase:'https://api.example.com',publicJwk:jwkPublic},
  {storage,fetcher,now:()=>clock,cryptoAPI:nodeCrypto});
 assert.equal((await client.boot()).state,'unregistered');assert.equal(client.canWrite(),false);
 assert.equal((await client.startTrial()).state,'trial');assert.equal(client.canWrite(),true);
 online=false;clock+=2*DAY;
 assert.equal((await client.refresh()).state,'trial');assert.equal(client.canWrite(),true);
 clock+=10*DAY;
 assert.equal((await client.refresh()).state,'needs_connection');assert.equal(client.canWrite(),false);
 const disabled=createLicenseClient({mode:'off'}, {storage,fetcher,now:()=>clock,cryptoAPI:nodeCrypto});
 assert.equal(disabled.canWrite(),true);assert.equal((await disabled.boot()).state,'disabled');
 sqlite.close();
});

test('no change to existing offline data; backend stores license metadata only',async()=>{
 const {call,sqlite}=await setup();await call('/v1/activate',{installationId:ID_A});
 const cols=sqlite.prepare('PRAGMA table_info(licenses)').all().map(x=>x.name);
 assert.deepEqual(cols,['installation_id','plan','started_at','expires_at','revoked_at','note','created_at','updated_at']);
 sqlite.close();
});
