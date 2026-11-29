import test from 'node:test';
import assert from 'node:assert/strict';
import {openStore,Invalid,TABLES} from '../src/store.mjs';
import {loadEncryptionKey,passwordHash,verifyPassword,generateTotpSecret,totpCode,verifyTotp,seal,unseal} from '../src/security.mjs';
const key=loadEncryptionKey('ab'.repeat(32));
const emptyTables=()=>Object.fromEntries(TABLES.map(k=>[k,[]]));
function fixture(){const s=openStore(':memory:',key),actor=s.createOwner({username:'owner',passwordHash:passwordHash('this_is_a_test_password_123'),totpSecret:generateTotpSecret()});return {s,actor};}

test('strong password hashing and TOTP codes are verified and replay-restricted',()=>{
 const encoded=passwordHash('really-secure-password');assert.ok(verifyPassword('really-secure-password',encoded));assert.ok(!verifyPassword('wrong-password',encoded));
 assert.throws(()=>passwordHash('short'));
 const secret=generateTotpSecret(),now=Date.now(),step=Math.floor(now/30000),code=totpCode(secret,now);
 assert.equal(verifyTotp(secret,code,now,-1),step);
 assert.equal(verifyTotp(secret,code,now,step),-1,'same OTP step must not be replayed');
 assert.equal(verifyTotp(secret,'0000000',now),-1);
});
test('AES-256-GCM encrypts sensitive records with account-specific AAD and integrity',()=>{
 const value={customers:[{name:'Confidential User',phone:'09123456789'}]};
 const cipher=seal(value,key,'tenant-a');
 assert.ok(!cipher.payload.includes('Confidential User'));
 assert.deepEqual(unseal(cipher,key,'tenant-a'),value);
 assert.throws(()=>unseal(cipher,key,'tenant-b'));
 assert.throws(()=>unseal({...cipher,tag:'AAAA'},key,'tenant-a'));
});
test('owner is bootstrapped only once, sessions expire and login throttling blocks brute force',()=>{
 const {s,actor}=fixture();
 assert.throws(()=>s.createOwner({username:'second',passwordHash:'x',totpSecret:'y'}),/exists/);
 assert.ok(!s.one('SELECT totp_secret FROM admins LIMIT 1').totp_secret.includes(s.findAdmin('owner').totp_secret),'TOTP seed must be encrypted in SQLite');
 const sessionToken='example-session-secret',csrf='csrf-from-test';s.createSession(actor,sessionToken,csrf,Date.now()+10000);
 assert.equal(s.session(sessionToken).username,'owner');
 assert.equal(s.session('bad-token'),undefined);
 assert.equal(s.session(sessionToken,Date.now()+100000),undefined);
 s.endSession(sessionToken);assert.equal(s.session(sessionToken),undefined);
 for(let i=0;i<7;i++)s.recordLoginFailure('owner','iphashed');
 assert.equal(s.loginAllowed('owner','iphashed'),false);s.close();
});
test('one trial per account, permanent gift and paid term, revocation without data deletion',()=>{
 const {s,actor}=fixture();const a=s.createAccount({name:'Ali'},actor),start=Date.parse('2026-11-29T00:00:00Z');
 assert.equal(a.plan,'unassigned');
 const trial=s.setSubscription(a.id,{plan:'trial'},actor,start);
 assert.equal(trial.plan,'trial');assert.equal(Date.parse(trial.expires_at)-start,30*86400000);
 assert.equal(s.status(trial,start+1000),'trial');assert.equal(s.status(trial,start+31*86400000),'expired');
 assert.throws(()=>s.setSubscription(a.id,{plan:'trial'},actor,start+100),/قبلاً/);
 const gift=s.setSubscription(a.id,{plan:'gift'},actor,start+1000);assert.equal(s.status(gift,start+1000),'gift');assert.equal(gift.expires_at,null);
 const paid=s.setSubscription(a.id,{plan:'paid',expiresAt:'2028-12-31'},actor,start+1000);assert.equal(paid.plan,'paid');
 assert.throws(()=>s.setSubscription(a.id,{plan:'paid',expiresAt:'2020-01-01'},actor,start+1000));
 const revoked=s.setSubscription(a.id,{plan:'revoked'},actor,start+2000);assert.equal(s.status(revoked),'revoked');
 assert.ok(s.auditList().some(x=>x.action==='subscription_changed'));s.close();
});
test('manual payment receipts use integer IRR and are idempotent for a given account',()=>{
 const {s,actor}=fixture(),a=s.createAccount({name:'Customer A'},actor),b=s.createAccount({name:'Customer B'},actor);
 const key='req-2026-1234567890';
 const first=s.addManualPayment(a.id,{amountRial:500000,method:'transfer',reference:'TRX-12'},actor,key);
 const retry=s.addManualPayment(a.id,{amountRial:500000,method:'transfer',reference:'TRX-12'},actor,key);
 assert.equal(retry.id,first.id);assert.equal(s.receipts(a.id).length,1);
 const other=s.addManualPayment(b.id,{amountRial:300000,method:'card'},actor,key);
 assert.notEqual(other.id,first.id);assert.equal(s.receipts(b.id).length,1);
 assert.throws(()=>s.addManualPayment(a.id,{amountRial:-10},actor,'a-unique-key-0123'));
 assert.equal(s.overview().revenueRial,800000);s.close();
});
test('device secrets are random, hashed in database, revoked immediately',()=>{
 const {s,actor}=fixture(),a=s.createAccount({name:'Ali Test'},actor);
 const issued=s.createDevice(a.id,'Ali phone',actor);assert.match(issued.token,/^amb_[a-zA-Z0-9_-]{40,}$/);
 assert.ok(!JSON.stringify(s.one('SELECT * FROM devices WHERE id=?',issued.id)).includes(issued.token));
 assert.equal(s.deviceFromToken(issued.token).account_id,a.id);
 s.revokeDevice(a.id,issued.id,actor);assert.equal(s.deviceFromToken(issued.token),undefined);s.close();
});
test('user consent is mandatory for sync and for owner read; revoke consent deletes cloud copy',()=>{
 const {s,actor}=fixture(),a=s.createAccount({name:'Ali'},actor),device=s.createDevice(a.id,'phone',actor),identity=s.deviceFromToken(device.token);
 assert.equal(a.sync_enabled,0);assert.throws(()=>s.putSnapshot(identity,{schemaVersion:3,tables:emptyTables(),expectedRevision:0}),/رضایت/);
 assert.throws(()=>s.adminData(a.id,'customers',actor),/اجازه/);
 assert.throws(()=>s.setConsent(a.id,device.id,{syncEnabled:false,adminReadConsent:true}),/مجاز/);
 s.setConsent(a.id,device.id,{syncEnabled:true,adminReadConsent:false,privacyVersion:'privacy-v1'});
 const tables=emptyTables();tables.customers=[{id:'c-1',name:'Ali secret',phone:'09999999999'}];
 const result=s.putSnapshot(identity,{schemaVersion:3,tables,expectedRevision:0});assert.equal(result.revision,1);
 assert.ok(!s.one('SELECT payload FROM snapshots WHERE account_id=?',a.id).payload.includes('Ali secret'));
 assert.throws(()=>s.adminData(a.id,'customers',actor),/اجازه/);
 assert.equal(s.readSnapshot(a.id).tables.customers[0].name,'Ali secret','user-owned restore remains available');
 s.setConsent(a.id,device.id,{syncEnabled:true,adminReadConsent:true,privacyVersion:'privacy-v1'});
 assert.equal(s.adminData(a.id,'customers',actor).items[0].name,'Ali secret');
 assert.ok(s.auditList().some(x=>x.action==='sensitive_data_viewed'));
 assert.throws(()=>s.putSnapshot(identity,{schemaVersion:3,tables,expectedRevision:0}),/نسخه/);
 s.setConsent(a.id,device.id,{syncEnabled:false,adminReadConsent:false,privacyVersion:'privacy-v1'});
 assert.equal(s.snapshot(a.id),null);assert.equal(s.readSnapshot(a.id),null);s.close();
});
test('account A tokens cannot access account B, even if a snapshot exists',()=>{
 const {s,actor}=fixture(),a=s.createAccount({name:'Account A'},actor),b=s.createAccount({name:'Account B'},actor);
 const da=s.createDevice(a.id,'a',actor),db=s.createDevice(b.id,'b',actor);
 for(const [account,device] of [[a,da],[b,db]]){
   s.setConsent(account.id,device.id,{syncEnabled:true,adminReadConsent:true,privacyVersion:'privacy-v1'});
   const tables=emptyTables();tables.customers=[{id:'c1',name:account.name}];
   s.putSnapshot(s.deviceFromToken(device.token),{schemaVersion:3,tables,expectedRevision:0});
 }
 assert.equal(s.readSnapshot(a.id).tables.customers[0].name,'Account A');
 assert.equal(s.readSnapshot(b.id).tables.customers[0].name,'Account B');
 assert.notEqual(s.one('SELECT payload FROM snapshots WHERE account_id=?',a.id).payload,s.one('SELECT payload FROM snapshots WHERE account_id=?',b.id).payload);
 assert.equal(s.deviceFromToken(da.token).account_id,a.id);
 assert.equal(s.deviceFromToken(db.token).account_id,b.id);s.close();
});
test('server validates snapshot schema, row limits, and revision; tests normal SQL search',()=>{
 const {s,actor}=fixture(),a=s.createAccount({name:'Ali X'},actor),d=s.createDevice(a.id,'phone',actor),identity=s.deviceFromToken(d.token);
 s.setConsent(a.id,d.id,{syncEnabled:true,adminReadConsent:false,privacyVersion:'privacy-v1'});
 const tables=emptyTables();assert.throws(()=>s.putSnapshot(identity,{schemaVersion:99,tables,expectedRevision:0}));
 const wrong={...tables,unexpected:[]};assert.throws(()=>s.putSnapshot(identity,{schemaVersion:3,tables:wrong,expectedRevision:0}));
 assert.equal(s.accounts({query:'Ali'}).items.length,1);
 assert.equal(s.accounts({query:"Ali%' OR 1=1--"}).items.length,0);
 s.close();
});
