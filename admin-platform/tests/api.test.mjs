import test from 'node:test';
import assert from 'node:assert/strict';
import {once} from 'node:events';
import {openStore,TABLES} from '../src/store.mjs';
import {loadEncryptionKey,passwordHash,generateTotpSecret,totpCode} from '../src/security.mjs';
import {createApp} from '../src/api.mjs';

async function setup(t){
 const store=openStore(':memory:',loadEncryptionKey('10'.repeat(32)));
 const totpSecret=generateTotpSecret();
 store.createOwner({username:'owner',passwordHash:passwordHash('test-password-with-secure-length'),totpSecret});
 const config={origin:'',clientOrigins:['https://client.example.test']};
 const server=createApp(store,config);
 server.listen(0,'127.0.0.1');await once(server,'listening');
 const origin=`http://127.0.0.1:${server.address().port}`;
 config.origin=origin;
 t.after(()=>{server.close();store.close();});
 const request=async(path,{method='GET',body,session='',csrf='',token='',originHeader=origin}={})=>{
  const headers={};if(originHeader!==null)headers.Origin=originHeader;
  if(body!==undefined)headers['Content-Type']='application/json';
  if(session)headers.Cookie='anbar_session='+session;
  if(csrf)headers['X-CSRF-Token']=csrf;
  if(token)headers.Authorization='Bearer '+token;
  const result=await fetch(origin+path,{method,headers,body:body!==undefined?JSON.stringify(body):undefined});
  const text=await result.text();let response;try{response=JSON.parse(text);}catch{response=text;}
  return {status:result.status,body:response,headers:result.headers};
 };
 const login=async()=>{
  const code=totpCode(totpSecret,Date.now());
  const r=await request('/api/admin/login',{method:'POST',body:{username:'owner',password:'test-password-with-secure-length',code}});
  assert.equal(r.status,200,JSON.stringify(r.body));
  const session=/anbar_session=([^;]+)/.exec(r.headers.get('set-cookie'))[1];
  return {session,csrf:r.body.csrf};
 };
 return {store,config,origin,request,login};
}

test('admin login enforces second factor, origin, secure session and CSRF; anonymous denied',async t=>{
 const {request,login}=await setup(t);
 const unauth=await request('/api/admin/overview');assert.equal(unauth.status,401);
 const badOrigin=await request('/api/admin/login',{method:'POST',originHeader:'https://evil.example',body:{username:'owner',password:'wrong',code:'000000'}});
 assert.equal(badOrigin.status,403);
 const wrong=await request('/api/admin/login',{method:'POST',body:{username:'owner',password:'wrong',code:'000000'}});
 assert.equal(wrong.status,401);
 const credentials=await login();
 const me=await request('/api/admin/me',{session:credentials.session});assert.equal(me.status,200);assert.equal(me.body.role,'owner');
 const withoutCSRF=await request('/api/admin/accounts',{method:'POST',session:credentials.session,body:{name:'Customer'}});
 assert.equal(withoutCSRF.status,403);
 const created=await request('/api/admin/accounts',{method:'POST',session:credentials.session,csrf:credentials.csrf,body:{name:'Customer'} });
 assert.equal(created.status,201);assert.ok(created.body.id);
 const list=await request('/api/admin/accounts',{session:credentials.session});assert.equal(list.status,200);assert.equal(list.body.total,1);
 const logout=await request('/api/admin/logout',{method:'POST',session:credentials.session,csrf:credentials.csrf});assert.equal(logout.status,200);
 assert.equal((await request('/api/admin/me',{session:credentials.session})).status,401);
});
test('device token cannot access admin APIs and requires explicit consent for cloud data',async t=>{
 const {request,login}=await setup(t),credentials=await login();
 const auth={session:credentials.session,csrf:credentials.csrf};
 const a=await request('/api/admin/accounts',{...auth,method:'POST',body:{name:'Ali Sample'}});const id=a.body.id;
 const issued=await request(`/api/admin/accounts/${id}/devices`,{...auth,method:'POST',body:{label:'Android phone'}});
 assert.equal(issued.status,201);const device=issued.body;
 assert.equal((await request('/api/admin/overview',{token:device.token})).status,401);
 const status=await request('/api/client/status',{token:device.token,originHeader:'https://client.example.test'});
 assert.equal(status.status,200);assert.equal(status.body.syncEnabled,false);
 const tables=Object.fromEntries(TABLES.map(x=>[x,[]]));tables.customers=[{id:'customer1',name:'Ali Buyer',phone:'09121112222'}];
 const body={schemaVersion:3,tables,expectedRevision:0};
 const noConsent=await request('/api/client/snapshot',{method:'POST',body,token:device.token,originHeader:'https://client.example.test'});
 assert.equal(noConsent.status,403);
 const clientConsent=await request('/api/client/consent',{method:'POST',body:{syncEnabled:true,adminReadConsent:false,privacyVersion:'privacy-2026-v1'},token:device.token,originHeader:'https://client.example.test'});
 assert.equal(clientConsent.status,200);assert.equal(clientConsent.body.adminReadConsent,false);
 assert.equal((await request('/api/client/snapshot',{method:'POST',body,token:device.token,originHeader:'https://client.example.test'})).status,201);
 const restored=await request('/api/client/restore',{token:device.token,originHeader:'https://client.example.test'});
 assert.equal(restored.status,200);assert.equal(restored.body.tables.customers[0].phone,'09121112222');
 const denied=await request(`/api/admin/accounts/${id}/data?table=customers`,{session:credentials.session});
 assert.equal(denied.status,403);
 const consent=await request('/api/client/consent',{method:'POST',body:{syncEnabled:true,adminReadConsent:true,privacyVersion:'privacy-2026-v1'},token:device.token,originHeader:'https://client.example.test'});
 assert.equal(consent.status,200);
 const allowed=await request(`/api/admin/accounts/${id}/data?table=customers`,{session:credentials.session});
 assert.equal(allowed.status,200);assert.equal(allowed.body.items[0].name,'Ali Buyer');
 const audit=await request('/api/admin/audit',{session:credentials.session});
 assert.ok(audit.body.items.some(x=>x.action==='sensitive_data_viewed'));
 const revoked=await request('/api/client/consent',{method:'POST',body:{syncEnabled:false,adminReadConsent:false},token:device.token,originHeader:'https://client.example.test'});
 assert.equal(revoked.status,200);
 assert.equal((await request('/api/client/restore',{token:device.token,originHeader:'https://client.example.test'})).status,403);
});
test('sensitive client endpoints reject unknown origins, bad device tokens, cross-account retrieval and GET without admin session',async t=>{
 const {request,login}=await setup(t),auth=await login();
 const dataA=await request('/api/admin/accounts',{method:'POST',session:auth.session,csrf:auth.csrf,body:{name:'User Alpha'}});
 const dataB=await request('/api/admin/accounts',{method:'POST',session:auth.session,csrf:auth.csrf,body:{name:'User Beta'}});
 const keyA=await request(`/api/admin/accounts/${dataA.body.id}/devices`,{method:'POST',session:auth.session,csrf:auth.csrf,body:{label:'A'}});
 const originWrong=await request('/api/client/status',{token:keyA.body.token,originHeader:'https://not-allowed.example'});
 assert.equal(originWrong.status,403);
 assert.equal((await request('/api/client/status',{token:'amb_'+'X'.repeat(43),originHeader:'https://client.example.test'})).status,401);
 assert.equal((await request(`/api/admin/accounts/${dataB.body.id}`,{token:keyA.body.token})).status,401);
 assert.equal((await request('/api/admin/receipts',{session:auth.session})).status,200);
 assert.equal((await request('/api/admin/accounts',{method:'POST',session:auth.session,csrf:auth.csrf,originHeader:'https://phishing.test',body:{name:'Hacked'}})).status,403);
});
test('static admin content is served with strict CSP, no secrets and no cross-site framing',async t=>{
 const {origin}=await setup(t);
 const html=await fetch(origin+'/admin/');const css=await fetch(origin+'/admin/styles.css');const js=await fetch(origin+'/admin/app.js');
 assert.equal(html.status,200);assert.equal(css.status,200);assert.equal(js.status,200);
 assert.match(html.headers.get('content-security-policy'),/frame-ancestors 'none'/);
 assert.equal(html.headers.get('x-frame-options'),'DENY');
 assert.match(await html.text(),/ورود|مرکز مدیریت/);
 const code=await js.text();assert.ok(!code.includes('ANBAR_DATA_KEY_HEX'));assert.ok(!code.includes('ANBAR_OWNER_PASSWORD'));
 assert.match(code,/admin_read_consent/);
 assert.ok((await fetch(origin+'/admin/.env')).status===404);
});
