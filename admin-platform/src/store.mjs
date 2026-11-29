import {DatabaseSync} from 'node:sqlite';
import {mkdirSync,readFileSync,chmodSync} from 'node:fs';
import {dirname} from 'node:path';
import {fileURLToPath} from 'node:url';
import {uid,token,hashToken,sha,seal,unseal,iso,normalizeString,safeNumber} from './security.mjs';

export const TABLES=['products','suppliers','customers','purchases','sales','payments','movements','cheques','priceHistory','returns','settings'];
const schema=readFileSync(new URL('../schema.sql',import.meta.url),'utf8');
const permittedPlan=new Set(['trial','paid','gift','revoked']);
export class Invalid extends Error{constructor(message,code=400){super(message);this.status=code;}}

export function openStore(file=':memory:', key){
  if(file!==':memory:')mkdirSync(dirname(file),{recursive:true,mode:0o700});
  const db=new DatabaseSync(file,{timeout:4000});
  if(file!==':memory:')chmodSync(file,0o600);
  db.exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=4000;');
  if(file!==':memory:')db.exec('PRAGMA journal_mode=WAL;');
  db.exec(schema);
  return new Store(db,key);
}
export class Store{
  constructor(db,key){this.db=db;this.key=key;}
  close(){this.db.close();}
  all(sql,...params){return this.db.prepare(sql).all(...params);}
  one(sql,...params){return this.db.prepare(sql).get(...params);}
  exec(sql,...params){return this.db.prepare(sql).run(...params);}
  tx(fn){this.db.exec('BEGIN IMMEDIATE');try{const result=fn();this.db.exec('COMMIT');return result;}catch(e){this.db.exec('ROLLBACK');throw e;}}
  createOwner({username,passwordHash,totpSecret}){
    if(this.one('SELECT id FROM admins LIMIT 1'))throw new Invalid('Owner account already exists',409);
    const id=uid();this.exec('INSERT INTO admins(id,username,password_hash,totp_secret,created_at) VALUES(?,?,?,?,?)',id,username,passwordHash,JSON.stringify(seal({secret:totpSecret},this.key,'admin-totp:'+id)),iso());return id;
  }
  findAdmin(username){const row=this.one('SELECT * FROM admins WHERE username=?',username);if(!row)return null;return {...row,totp_secret:unseal(JSON.parse(row.totp_secret),this.key,'admin-totp:'+row.id).secret};}
  recordLoginFailure(username,clientHash,now=Date.now()){
    this.exec('INSERT INTO failed_logins(username,client_hash,at) VALUES(?,?,?)',username,clientHash,now);
    this.exec('DELETE FROM failed_logins WHERE at<?',now-3600000);
  }
  loginAllowed(username,clientHash,now=Date.now()){
    return this.one('SELECT COUNT(*) AS n FROM failed_logins WHERE (username=? OR client_hash=?) AND at>?',username,clientHash,now-15*60000).n<7;
  }
  loginSuccess(id,step,now=Date.now()){
    this.tx(()=>{this.exec('UPDATE admins SET last_totp_step=?,last_login=? WHERE id=?',step,iso(now),id);this.exec('DELETE FROM failed_logins WHERE username=(SELECT username FROM admins WHERE id=?)',id);});
  }
  createSession(adminId,sessionToken,csrf,expiresAt){
    this.exec('INSERT INTO sessions(id,admin_id,csrf,expires_at,created_at) VALUES(?,?,?,?,?)',hashToken(sessionToken),adminId,csrf,expiresAt,iso());
  }
  session(token,now=Date.now()){
    return this.one('SELECT a.id as admin_id,a.username,a.role,s.csrf,s.expires_at FROM sessions s JOIN admins a ON a.id=s.admin_id WHERE s.id=? AND s.expires_at>?',hashToken(token),now);
  }
  endSession(token){this.exec('DELETE FROM sessions WHERE id=?',hashToken(token));}
  audit(actor,action,accountId=null,details={}){
    this.exec('INSERT INTO audit(id,admin_id,action,account_id,details_json,created_at) VALUES(?,?,?,?,?,?)',uid(),actor,action,accountId,JSON.stringify(details),iso());
  }
  auditList(limit=100){return this.all('SELECT a.id,a.action,a.account_id,a.created_at,a.details_json,u.username AS actor FROM audit a JOIN admins u ON u.id=a.admin_id ORDER BY a.created_at DESC LIMIT ?',Math.max(1,Math.min(300,limit)));}
  createAccount({name,phone='',email='',notes=''},actor){
    name=normalizeString(name,100);if(name.length<2)throw new Invalid('نام مشتری حداقل دو حرف باشد.');
    const id=uid(),now=iso();
    this.tx(()=>{
      this.exec('INSERT INTO accounts(id,name,phone,email,notes,plan,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)',id,name,normalizeString(phone,30),normalizeString(email,150),normalizeString(notes,1000),'unassigned',now,now);
      this.audit(actor,'account_created',id,{name});
    });return this.account(id);
  }
  account(id){return this.one('SELECT * FROM accounts WHERE id=?',id);}
  accounts({query='',status='',limit=30,offset=0}={}){
    limit=Math.max(1,Math.min(100,Number(limit)||30));offset=Math.max(0,Math.min(100000,Number(offset)||0));
    const q=`%${String(query).trim().slice(0,100).replace(/[\\%_]/g, '\\$&')}%`;
    let where='WHERE (name LIKE ? ESCAPE \'\\\' OR phone LIKE ? ESCAPE \'\\\' OR email LIKE ? ESCAPE \'\\\')',args=[q,q,q];
    if(status&&['trial','paid','gift','revoked','expired','unassigned'].includes(status)){
      if(status==='expired')where+=' AND plan IN (\'trial\',\'paid\') AND expires_at<=?';
      else where+=' AND plan=?';
      args.push(status==='expired'?iso():status);
    }
    const total=this.one(`SELECT COUNT(*) AS n FROM accounts ${where}`,...args).n;
    return {total,items:this.all(`SELECT a.*, (SELECT COUNT(*) FROM devices d WHERE d.account_id=a.id AND d.revoked_at IS NULL) AS devices FROM accounts a ${where} ORDER BY a.created_at DESC LIMIT ? OFFSET ?`,...args,limit,offset)};
  }
  updateAccount(id,{name,phone,email,notes},actor){
    const prev=this.account(id);if(!prev)throw new Invalid('حساب یافت نشد.',404);
    const next={name:normalizeString(name??prev.name,100),phone:normalizeString(phone??prev.phone,30),email:normalizeString(email??prev.email,150),notes:normalizeString(notes??prev.notes,1000)};
    if(next.name.length<2)throw new Invalid('نام نامعتبر است.');
    this.tx(()=>{this.exec('UPDATE accounts SET name=?,phone=?,email=?,notes=?,updated_at=? WHERE id=?',next.name,next.phone,next.email,next.notes,iso(),id);this.audit(actor,'account_updated',id,{fields:Object.keys(next)});});
    return this.account(id);
  }
  status(row,now=Date.now()){
    if(!row)return 'unknown';if(row.plan==='revoked')return 'revoked';
    if(row.plan==='gift')return 'gift';
    if((row.plan==='paid'||row.plan==='trial')&&(!row.expires_at||Date.parse(row.expires_at)<=now))return 'expired';
    return row.plan;
  }
  setSubscription(id,{plan,expiresAt,notes=''},actor,now=Date.now()){
    if(!permittedPlan.has(plan))throw new Invalid('طرح اشتراک نامعتبر است.');
    const account=this.account(id);if(!account)throw new Invalid('حساب یافت نشد.',404);
    let started=account.trial_started_at,expires=null;
    if(plan==='trial'){
      if(started)throw new Invalid('دوره آزمایشی این حساب قبلاً استفاده شده است.',409);
      started=iso(now);expires=iso(now+30*86400000);
    }else if(plan==='paid'){
      if(typeof expiresAt!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(expiresAt))throw new Invalid('تاریخ پایان اشتراک معتبر نیست.');
      const parsed=Date.parse(expiresAt+'T23:59:59Z');
      if(!Number.isFinite(parsed)||new Date(parsed).toISOString().slice(0,10)!==expiresAt||parsed<=now)throw new Invalid('تاریخ انقضا باید در آینده باشد.');
      expires=iso(parsed);
    }
    const previous=account.plan;
    this.tx(()=>{
      this.exec('UPDATE accounts SET plan=?,trial_started_at=?,expires_at=?,updated_at=? WHERE id=?',plan,started,expires,iso(now),id);
      this.audit(actor,'subscription_changed',id,{from:previous,to:plan,expiresAt:expires,notes:normalizeString(notes,500)});
    });return this.account(id);
  }
  addManualPayment(id,{amountRial,method='transfer',reference='',note='',paidAt},actor,idempotencyKey){
    const account=this.account(id);if(!account)throw new Invalid('حساب یافت نشد.',404);
    if(!safeNumber(amountRial)||amountRial===0||amountRial>1e12)throw new Invalid('مبلغ ریالی نامعتبر است.');
    if(!['cash','transfer','card','other'].includes(method))throw new Invalid('روش دریافت نامعتبر است.');
    if(!idempotencyKey||!/^[-_a-zA-Z0-9]{12,100}$/.test(idempotencyKey))throw new Invalid('شناسه یکتای درخواست الزامی است.');
    return this.tx(()=>{
      const scopeKey=id+':'+idempotencyKey;
      const existing=this.one('SELECT value FROM idempotency WHERE k=? AND admin_id=?',scopeKey,actor);
      if(existing)return JSON.parse(existing.value);
      const record={id:uid(),account_id:id,amount_rial:amountRial,method,reference:normalizeString(reference,80),note:normalizeString(note,300),paid_at:paidAt&&Number.isFinite(Date.parse(paidAt))?new Date(paidAt).toISOString():iso(),created_at:iso()};
      this.exec('INSERT INTO receipts(id,account_id,amount_rial,method,reference,note,paid_at,created_at) VALUES(?,?,?,?,?,?,?,?)',...Object.values(record));
      this.exec('INSERT INTO idempotency(k,admin_id,value,created_at) VALUES(?,?,?,?)',scopeKey,actor,JSON.stringify(record),iso());
      this.audit(actor,'payment_recorded',id,{amountRial,method,receiptId:record.id});return record;
    });
  }
  receipts(id){return this.all('SELECT * FROM receipts WHERE account_id=? ORDER BY paid_at DESC LIMIT 100',id);}
  recentReceipts(limit=100){return this.all('SELECT r.*,a.name AS account_name FROM receipts r JOIN accounts a ON a.id=r.account_id ORDER BY r.paid_at DESC LIMIT ?',Math.max(1,Math.min(300,limit)));}
  createDevice(id,label,actor){
    if(!this.account(id))throw new Invalid('حساب یافت نشد.',404);
    const raw=`amb_${token()}`;const device={id:uid(),label:normalizeString(label||'دستگاه کاربر',70)};
    this.tx(()=>{this.exec('INSERT INTO devices(id,account_id,label,token_hash,created_at) VALUES(?,?,?,?,?)',device.id,id,device.label,hashToken(raw),iso());this.audit(actor,'device_created',id,{deviceId:device.id,label:device.label});});
    return {...device,token:raw};
  }
  revokeDevice(accountId,deviceId,actor){
    if(this.exec('UPDATE devices SET revoked_at=? WHERE id=? AND account_id=? AND revoked_at IS NULL',iso(),deviceId,accountId).changes!==1)throw new Invalid('دستگاه فعال یافت نشد.',404);
    this.audit(actor,'device_revoked',accountId,{deviceId});
  }
  devices(id){return this.all('SELECT id,label,created_at,revoked_at,last_seen_at FROM devices WHERE account_id=? ORDER BY created_at DESC',id);}
  deviceFromToken(raw){return this.one('SELECT d.*,a.plan,a.expires_at,a.name,a.sync_enabled,a.admin_read_consent,a.privacy_version FROM devices d JOIN accounts a ON a.id=d.account_id WHERE d.token_hash=? AND d.revoked_at IS NULL',hashToken(raw));}
  clientRateAllowed(deviceId,operation,now=Date.now()){
    const limits={status:120,consent:20,snapshot:6,restore:30};
    const max=limits[operation]||10,slot=Math.floor(now/60000);
    return this.tx(()=>{
      this.exec('INSERT INTO client_rate(device_id,operation,time_slot,hits) VALUES(?,?,?,1) ON CONFLICT(device_id,operation,time_slot) DO UPDATE SET hits=hits+1',deviceId,operation,slot);
      // Delete stale buckets to avoid unbounded growth.
      this.exec('DELETE FROM client_rate WHERE time_slot<?',slot-120);
      return this.one('SELECT hits FROM client_rate WHERE device_id=? AND operation=? AND time_slot=?',deviceId,operation,slot).hits<=max;
    });
  }
  setConsent(accountId,deviceId,{syncEnabled,adminReadConsent,privacyVersion},now=Date.now()){
    if(typeof syncEnabled!=='boolean'||typeof adminReadConsent!=='boolean')throw new Invalid('موافقت‌نامه نامعتبر است.');
    if(adminReadConsent&&!syncEnabled)throw new Invalid('اجازه مشاهده مدیر بدون همگام‌سازی مجاز نیست.');
    if(syncEnabled&&(typeof privacyVersion!=='string'||privacyVersion.length<4||privacyVersion.length>40))throw new Invalid('نسخه اطلاعیه حریم خصوصی الزامی است.');
    return this.tx(()=>{
      this.exec('UPDATE accounts SET sync_enabled=?,admin_read_consent=?,privacy_version=?,consent_at=?,updated_at=? WHERE id=?',Number(syncEnabled),Number(adminReadConsent),syncEnabled?privacyVersion:null,iso(now),iso(now),accountId);
      this.exec('INSERT INTO consents(id,account_id,device_id,sync_enabled,admin_read_consent,privacy_version,created_at) VALUES(?,?,?,?,?,?,?)',uid(),accountId,deviceId,Number(syncEnabled),Number(adminReadConsent),syncEnabled?privacyVersion:null,iso(now));
      if(!syncEnabled)this.exec('DELETE FROM snapshots WHERE account_id=?',accountId);
      return this.account(accountId);
    });
  }
  putSnapshot(device,body,now=Date.now()){
    const account=this.account(device.account_id);
    if(!account?.sync_enabled)throw new Invalid('همگام‌سازی با رضایت کاربر فعال نشده است.',403);
    if(!body||body.schemaVersion!==3||typeof body.tables!=='object'||Array.isArray(body.tables))throw new Invalid('ساختار فایل همگام‌سازی نامعتبر است.');
    const keys=Object.keys(body.tables);
    if(keys.length===0||keys.some(x=>!TABLES.includes(x)))throw new Invalid('جدول ناشناخته در اطلاعات.',400);
    if(!TABLES.every(name=>Array.isArray(body.tables[name])))throw new Invalid('همه جدول‌های الزامی ارسال نشده‌اند.',400);
    const counts={};let num=0;
    for(const key of TABLES){
      const rows=body.tables[key];
      if(rows.length>5000)throw new Invalid('تعداد ردیف‌ها بیش از حد مجاز است.');
      for(const row of rows){if(!row||typeof row!=='object'||Array.isArray(row)||typeof row.id!=='string'||row.id.length>140)throw new Invalid('ردیف نامعتبر است.');}
      num+=rows.length;counts[key]=rows.length;
    }
    if(num>12000)throw new Invalid('تعداد کل ردیف‌ها بیش از حد مجاز است.');
    const current=this.one('SELECT revision FROM snapshots WHERE account_id=?',device.account_id);
    const expected=body.expectedRevision??0;
    if(!Number.isSafeInteger(expected)||expected<0||expected!==(current?.revision||0))throw new Invalid('نسخه اطلاعات تغییر کرده؛ ابتدا داده را همگام کنید.',409);
    const next=expected+1;
    const sealed=seal({schemaVersion:3,tables:body.tables},this.key,device.account_id);
    this.tx(()=>{
      this.exec('INSERT INTO snapshots(account_id,revision,payload,iv,tag,hash,counts_json,updated_at) VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(account_id) DO UPDATE SET revision=excluded.revision,payload=excluded.payload,iv=excluded.iv,tag=excluded.tag,hash=excluded.hash,counts_json=excluded.counts_json,updated_at=excluded.updated_at',device.account_id,next,sealed.payload,sealed.iv,sealed.tag,sealed.hash,JSON.stringify(counts),iso(now));
      this.exec('UPDATE devices SET last_seen_at=? WHERE id=?',iso(now),device.id);
    });
    return {revision:next,counts,updatedAt:iso(now)};
  }
  snapshot(accountId){const s=this.one('SELECT * FROM snapshots WHERE account_id=?',accountId);return s?{revision:s.revision,updatedAt:s.updated_at,counts:JSON.parse(s.counts_json)}:null;}
  readSnapshot(accountId){const s=this.one('SELECT * FROM snapshots WHERE account_id=?',accountId);if(!s)return null;return {revision:s.revision,...unseal(s,this.key,accountId)};}
  adminData(accountId,collection,actor){
    const a=this.account(accountId);if(!a)throw new Invalid('حساب یافت نشد.',404);
    if(!a.sync_enabled||!a.admin_read_consent)throw new Invalid('کاربر اجازه دسترسی مدیر به اطلاعات را نداده است.',403);
    if(!TABLES.includes(collection))throw new Invalid('نوع داده نامعتبر است.',400);
    const snapshot=this.readSnapshot(accountId);
    if(!snapshot)return {total:0,items:[],revision:null};
    const items=snapshot.tables[collection]||[];
    this.audit(actor,'sensitive_data_viewed',accountId,{collection,count:items.length});
    return {total:items.length,items:items.slice(0,100),revision:snapshot.revision};
  }
  overview(now=Date.now()){
    const rows=this.all('SELECT plan,expires_at,sync_enabled,admin_read_consent FROM accounts');
    const status={trial:0,paid:0,gift:0,revoked:0,expired:0,unassigned:0};
    for(const a of rows)status[this.status(a,now)]=(status[this.status(a,now)]||0)+1;
    const revenues=this.all("SELECT substr(paid_at,1,7) AS month,SUM(amount_rial) AS amount FROM receipts GROUP BY substr(paid_at,1,7) ORDER BY month DESC LIMIT 6");
    const total=this.one('SELECT COALESCE(SUM(amount_rial),0) AS n FROM receipts').n;
    return {totalAccounts:rows.length,status,revenueRial:total,revenueMonths:revenues.reverse(),syncedAccounts:rows.filter(x=>x.sync_enabled).length,visibleAccounts:rows.filter(x=>x.sync_enabled&&x.admin_read_consent).length,recent:this.all('SELECT id,name,plan,expires_at,created_at,sync_enabled,admin_read_consent FROM accounts ORDER BY created_at DESC LIMIT 7')};
  }
}
