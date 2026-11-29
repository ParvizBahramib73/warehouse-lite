import {createServer} from 'node:http';
import {readFileSync} from 'node:fs';
import {URL} from 'node:url';
import {join} from 'node:path';
import {fileURLToPath} from 'node:url';
import {token,hashToken,passwordHash,verifyPassword,verifyTotp,same} from './security.mjs';
import {Invalid,TABLES} from './store.mjs';

const root=fileURLToPath(new URL('../public/', import.meta.url));
const staticFiles=new Map([
  ['/admin/','index.html'],['/admin/index.html','index.html'],
  ['/admin/app.js','app.js'],['/admin/styles.css','styles.css']
]);
const types={'index.html':'text/html; charset=utf-8','app.js':'text/javascript; charset=utf-8','styles.css':'text/css; charset=utf-8'};
function secureHeaders(contentType='application/json; charset=utf-8'){
  return {'Content-Type':contentType,'Cache-Control':'no-store','X-Content-Type-Options':'nosniff',
    'Referrer-Policy':'no-referrer','X-Frame-Options':'DENY','Cross-Origin-Resource-Policy':'same-origin',
    'Permissions-Policy':'camera=(), microphone=(), geolocation=(), payment=()',
    'Content-Security-Policy':"default-src 'none';script-src 'self';style-src 'self';img-src 'self' data:;connect-src 'self';font-src 'self';frame-ancestors 'none';form-action 'self';base-uri 'none'"};
}
function answer(res,body,status=200,extra={}){res.writeHead(status,{...secureHeaders(),...extra});res.end(JSON.stringify(body));}
function fail(message,status=400){throw new Invalid(message,status);}
async function readJson(req,limit=30000){
  if(!(req.headers['content-type']||'').startsWith('application/json'))fail('درخواست باید JSON باشد.',415);
  let bytes=0;const bufs=[];
  for await(const part of req){bytes+=part.length;if(bytes>limit)fail('حجم داده بیش از حد مجاز است.',413);bufs.push(part);}
  try{const value=JSON.parse(Buffer.concat(bufs).toString('utf8'));if(!value||typeof value!=='object'||Array.isArray(value))throw Error();return value;}
  catch{fail('ساختار JSON نامعتبر است.');}
}
const match=(pathname,regex)=>pathname.match(regex);
const sid=req=>/\banbar_session=([^;]+)/.exec(req.headers.cookie||'')?.[1]||'';
const ipHash=req=>hashToken(String(req.socket.remoteAddress||'unknown'));
const rawBearer=req=>/^(?:Bearer)\s+([a-zA-Z0-9_-]{40,150})$/.exec(req.headers.authorization||'')?.[1];
const methods=new Set(['POST','PATCH','DELETE','PUT']);
const uuid='[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
const DUMMY_PASSWORD_HASH=passwordHash('fixed-dummy-timing-password');

export function createApp(store,config){
  const secureCookie=()=>config.origin.startsWith('https://');
  const cookie=(value,age)=>`anbar_session=${value}; Path=/api/admin; HttpOnly; SameSite=Strict; ${secureCookie()?'Secure; ':''}Max-Age=${age}`;
  function cors(req,res){
    const origin=req.headers.origin||'';
    if(!config.clientOrigins?.includes(origin))return false;
    res.setHeader('Access-Control-Allow-Origin',origin);
    res.setHeader('Access-Control-Allow-Headers','Authorization, Content-Type');
    res.setHeader('Access-Control-Allow-Methods','GET, POST, OPTIONS');
    res.setHeader('Vary','Origin');
    return true;
  }
  return createServer(async(req,res)=>{
    try{
      const u=new URL(req.url,'http://internal.invalid'),path=u.pathname,method=req.method||'GET';
      if(config.origin.startsWith('https://'))res.setHeader('Strict-Transport-Security','max-age=31536000; includeSubDomains');
      if(method==='GET'&&staticFiles.has(path)){
        const file=staticFiles.get(path),body=readFileSync(join(root,file));
        const headers=secureHeaders(types[file]);headers['Cache-Control']='no-store';
        res.writeHead(200,headers);res.end(body);return;
      }
      if(method==='GET'&&path==='/health')return answer(res,{ok:true,service:'anbar-admin'});
      if(path.startsWith('/api/client/')){
        const allowed=cors(req,res);
        if(method==='OPTIONS'){res.writeHead(allowed?204:403,{'Cache-Control':'no-store'});res.end();return;}
        if(req.headers.origin&&!allowed)fail('Origin is not allowed',403);
        const secret=rawBearer(req);if(!secret)fail('مجوز دستگاه لازم است.',401);
        const device=store.deviceFromToken(secret);if(!device)fail('مجوز دستگاه نامعتبر یا لغو شده است.',401);
        const account=store.account(device.account_id);
        const operation=path.split('/').at(-1);
        if(!store.clientRateAllowed(device.id,operation))fail('درخواست‌های این دستگاه بیش از حد مجاز است.',429);
        if(method==='GET'&&path==='/api/client/status')return answer(res,{accountId:account.id,plan:account.plan,status:store.status(account),expiresAt:account.expires_at,revision:store.snapshot(account.id)?.revision??0,syncEnabled:!!account.sync_enabled,adminReadConsent:!!account.admin_read_consent});
        if(method==='POST'&&path==='/api/client/consent'){
          const body=await readJson(req);
          const current=store.setConsent(device.account_id,device.id,body);
          return answer(res,{syncEnabled:!!current.sync_enabled,adminReadConsent:!!current.admin_read_consent});
        }
        if(method==='POST'&&path==='/api/client/snapshot'){
          const body=await readJson(req,5*1024*1024);
          return answer(res,store.putSnapshot(device,body),201);
        }
        if(method==='GET'&&path==='/api/client/restore'){
          if(!account.sync_enabled)fail('همگام‌سازی فعال نیست.',403);
          const snapshot=store.readSnapshot(account.id);
          if(!snapshot)fail('پشتیبان ابری موجود نیست.',404);
          return answer(res,snapshot);
        }
        fail('مسیر ناشناخته است.',404);
      }
      if(!path.startsWith('/api/admin/'))fail('مسیر ناشناخته است.',404);
      if(methods.has(method)){
        if(req.headers.origin!==config.origin)fail('درخواست با دامنه پنل مطابقت ندارد.',403);
      }
      if(method==='POST'&&path==='/api/admin/login'){
        const body=await readJson(req,3000);
        const username=String(body.username||'').slice(0,50);
        if(!store.loginAllowed(username,ipHash(req)))fail('تلاش ورود بیش از حد؛ بعداً دوباره تلاش کنید.',429);
        const user=store.findAdmin(username);
        const passwordVerified=verifyPassword(body.password,user?.password_hash||DUMMY_PASSWORD_HASH);
        const passwordOK=!!user&&passwordVerified;
        const step=passwordOK?verifyTotp(user.totp_secret,String(body.code||''),Date.now(),user.last_totp_step):-1;
        if(!passwordOK||step<0){store.recordLoginFailure(username,ipHash(req));fail('نام کاربری، رمز عبور یا کد دومرحله‌ای نادرست است.',401);}
        store.loginSuccess(user.id,step);
        const sessionToken=token(),csrf=token();
        store.createSession(user.id,sessionToken,csrf,Date.now()+12*60*60*1000);
        return answer(res,{ok:true,username:user.username,csrf},200,{'Set-Cookie':cookie(sessionToken,12*60*60)});
      }
      const auth=store.session(sid(req));
      if(!auth||auth.role!=='owner')fail('برای دسترسی به پنل وارد شوید.',401);
      if(methods.has(method)&&!same(req.headers['x-csrf-token']||'',auth.csrf))fail('توکن محافظت درخواست نامعتبر است.',403);
      if(method==='GET'&&path==='/api/admin/me')return answer(res,{username:auth.username,role:auth.role,csrf:auth.csrf});
      if(method==='POST'&&path==='/api/admin/logout'){
        store.endSession(sid(req));return answer(res,{ok:true},200,{'Set-Cookie':cookie('',0)});
      }
      if(method==='GET'&&path==='/api/admin/overview')return answer(res,store.overview());
      if(method==='GET'&&path==='/api/admin/accounts')return answer(res,store.accounts({query:u.searchParams.get('q')||'',status:u.searchParams.get('status')||'',limit:Number(u.searchParams.get('limit')||30),offset:Number(u.searchParams.get('offset')||0)}));
      if(method==='POST'&&path==='/api/admin/accounts'){
        const payload=await readJson(req);return answer(res,store.createAccount(payload,auth.admin_id),201);
      }
      if(method==='GET'&&path==='/api/admin/audit')return answer(res,{items:store.auditList(Number(u.searchParams.get('limit')||100))});
      if(method==='GET'&&path==='/api/admin/receipts')return answer(res,{items:store.recentReceipts(100)});
      let parts=match(path,new RegExp(`^/api/admin/accounts/(${uuid})(?:/(subscription|receipts|devices|consents|snapshot|data))?(?:/(${uuid}))?$`));
      if(parts){
        const [,id,resource,subid]=parts,account=store.account(id);
        if(!account)fail('حساب یافت نشد.',404);
        if(method==='GET'&&!resource)return answer(res,{account,status:store.status(account),receipts:store.receipts(id),devices:store.devices(id),snapshot:store.snapshot(id)});
        if(method==='PATCH'&&!resource)return answer(res,store.updateAccount(id,await readJson(req),auth.admin_id));
        if(resource==='subscription'&&method==='POST')return answer(res,store.setSubscription(id,await readJson(req),auth.admin_id));
        if(resource==='receipts'&&method==='POST'){
          const body=await readJson(req);
          const key=req.headers['idempotency-key'];return answer(res,store.addManualPayment(id,body,auth.admin_id,key),201);
        }
        if(resource==='devices'&&method==='POST'){
          const body=await readJson(req);return answer(res,store.createDevice(id,body.label,auth.admin_id),201);
        }
        if(resource==='devices'&&subid&&method==='DELETE'){
          store.revokeDevice(id,subid,auth.admin_id);return answer(res,{ok:true});
        }
        if(resource==='consents'&&method==='GET')return answer(res,{items:store.all('SELECT created_at,sync_enabled,admin_read_consent,privacy_version FROM consents WHERE account_id=? ORDER BY created_at DESC LIMIT 30',id)});
        if(resource==='snapshot'&&method==='GET')return answer(res,{snapshot:store.snapshot(id)});
        if(resource==='data'&&method==='GET'){
          const collection=u.searchParams.get('table')||'products';
          if(!TABLES.includes(collection))fail('داده نامعتبر است.');
          return answer(res,store.adminData(id,collection,auth.admin_id));
        }
      }
      fail('مسیر ناشناخته است.',404);
    }catch(err){
      const status=err.status&&Number.isInteger(err.status)?err.status:500;
      if(status>=500)console.error('[anbar-admin] request failed:',err.message); // never log request body or data
      if(!res.headersSent)answer(res,{error:status===500?'خطای داخلی سرور':err.message},status);
      else res.end();
    }
  });
}
