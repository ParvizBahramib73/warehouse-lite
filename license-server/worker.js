// Anbar Man licensing backend, Cloudflare Workers + D1, no paid dependencies.
// Only license metadata is stored here; customer, inventory and invoices stay on device.
const DAY = 86400000;
const ISSUER = 'anbar-license-v1';
const AUDIENCE = 'anbar-man-client';
const ID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const te = new TextEncoder();

export const trialExpiresAt = (startedAt) => startedAt + 30 * DAY;
export function entitlement(row, now) {
  if (!row) return 'unregistered';
  if (row.revoked_at !== null) return 'revoked';
  if (row.plan === 'gift') return 'gift';
  if (row.expires_at === null || row.expires_at <= now) return 'expired';
  return row.plan === 'trial' ? 'trial' : 'paid';
}
const encode64url = (bytes) => {
  let bin = '';
  for (let i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
  return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
};
const encodeJSON = obj => encode64url(te.encode(JSON.stringify(obj)));
const safeEqual = (a, b) => {
  if (typeof a !== 'string' || typeof b !== 'string') return false;
  // Avoid providing a useful timing oracle for valid-length admin tokens.
  const n = Math.max(a.length, b.length); let diff = a.length ^ b.length;
  for (let i = 0; i < n; i++) diff |= (a.charCodeAt(i) || 0) ^ (b.charCodeAt(i) || 0);
  return diff === 0;
};
const VALID_PLANS = new Set(['trial','paid','gift','revoked']);
const cleanOrigin = origin => {
  try {
    const u = new URL(origin);
    return u.origin === origin && ['http:', 'https:'].includes(u.protocol) ? origin : null;
  } catch { return null; }
};
const allowedOrigins = (env) => new Set(String(env.ALLOWED_ORIGINS || '').split(',').map(x => x.trim()).filter(x => cleanOrigin(x)));
function corsHeaders(origin, env) {
  return origin && allowedOrigins(env).has(origin) ? {
    'Access-Control-Allow-Origin': origin,
    'Access-Control-Allow-Methods': 'POST, OPTIONS',
    'Access-Control-Allow-Headers': 'Content-Type, Authorization',
    'Access-Control-Max-Age': '600',
    'Vary': 'Origin'
  } : {'Vary': 'Origin'};
}
function response(body, code, origin, env) {
  return new Response(JSON.stringify(body), {status: code, headers:{
    'Content-Type':'application/json; charset=utf-8',
    'Cache-Control':'no-store', 'X-Content-Type-Options':'nosniff',
    ...corsHeaders(origin, env)
  }});
}
async function bodyJSON(request) {
  const len = Number(request.headers.get('content-length') || 0);
  if (len > 2048) throw new Error('invalid_body');
  const raw = await request.text();
  if (raw.length > 2048) throw new Error('invalid_body');
  try {const x = JSON.parse(raw); if (!x || Array.isArray(x) || typeof x !== 'object') throw Error(); return x;}
  catch {throw new Error('invalid_body');}
}
const readLicense = (db, id) => db.prepare('SELECT * FROM licenses WHERE installation_id=?').bind(id).first();
async function issueGrant(row, env, now) {
  if (!env.SIGNING_PRIVATE_JWK) throw new Error('signing_not_configured');
  const key = await crypto.subtle.importKey('jwk', JSON.parse(env.SIGNING_PRIVATE_JWK), {name:'ECDSA',namedCurve:'P-256'},false,['sign']);
  const leaseMs = row.plan === 'gift' ? 30 * DAY : 7 * DAY;
  const expire = row.expires_at === null ? now + leaseMs : Math.min(row.expires_at, now + leaseMs);
  const payload = {
    iss: ISSUER, aud: AUDIENCE, sub: row.installation_id,
    plan: row.plan, iat: Math.floor(now/1000), exp: Math.floor(expire/1000),
    licenseExpiresAt: row.expires_at
  };
  const head = encodeJSON({typ:'JWT',alg:'ES256'});
  const body = encodeJSON(payload);
  const signed = `${head}.${body}`;
  const sig = new Uint8Array(await crypto.subtle.sign({name:'ECDSA',hash:'SHA-256'},key,te.encode(signed)));
  return `${signed}.${encode64url(sig)}`;
}
export async function api(request, env, now=Date.now()) {
  const url = new URL(request.url);
  const origin = request.headers.get('origin');
  if (url.pathname === '/health' && request.method === 'GET') return response({ok:true,service:'anbar-license'},200,origin,env);
  if (request.method === 'OPTIONS') {
    if (!origin || !allowedOrigins(env).has(origin)) return response({error:'origin_not_allowed'},403,origin,env);
    return new Response(null,{status:204,headers:corsHeaders(origin,env)});
  }
  if (!['/v1/activate','/v1/status','/v1/admin/license','/v1/admin/list'].includes(url.pathname)) return response({error:'not_found'},404,origin,env);
  if (request.method !== 'POST') return response({error:'method_not_allowed'},405,origin,env);
  if (origin && !allowedOrigins(env).has(origin)) return response({error:'origin_not_allowed'},403,origin,env);
  if (!env.DB || !env.SIGNING_PRIVATE_JWK) return response({error:'service_not_configured'},503,origin,env);
  const isAdmin = url.pathname.startsWith('/v1/admin/');
  if (isAdmin) {
    if (!env.ADMIN_TOKEN || !safeEqual(request.headers.get('authorization'), `Bearer ${env.ADMIN_TOKEN}`))
      return response({error:'unauthorized'},401,origin,env);
  }
  let body;
  try {body=await bodyJSON(request);}catch{return response({error:'invalid_body'},400,origin,env);}
  if (url.pathname === '/v1/admin/list') {
    const offset = Number(body.offset || 0);
    if (!Number.isSafeInteger(offset)||offset<0||offset>100000) return response({error:'invalid_offset'},400,origin,env);
    const rows = await env.DB.prepare('SELECT installation_id,plan,started_at,expires_at,revoked_at,note,updated_at FROM licenses ORDER BY updated_at DESC LIMIT 50 OFFSET ?').bind(offset).all();
    return response({accounts:rows.results||[],nextOffset:offset+(rows.results||[]).length},200,origin,env);
  }
  const installationId=String(body.installationId||'').trim();
  if (!ID_RE.test(installationId)) return response({error:'invalid_installation_id'},400,origin,env);
  if (url.pathname === '/v1/admin/license') {
    const plan=body.plan;
    if (!VALID_PLANS.has(plan)) return response({error:'invalid_plan'},400,origin,env);
    const note=String(body.note||'').trim();if(note.length>160)return response({error:'invalid_note'},400,origin,env);
    const existing=await readLicense(env.DB,installationId);
    if (!existing) return response({error:'account_not_found'},404,origin,env);
    let expiresAt=null,revokedAt=null;
    if (plan==='paid') {
      const parsed=Date.parse(String(body.expiresAt||''));
      if (!Number.isFinite(parsed)||parsed<=now||parsed>now+5*365*DAY) return response({error:'invalid_expiration'},400,origin,env);
      expiresAt=parsed;
    }
    if (plan==='trial') expiresAt=existing.started_at+30*DAY; // cannot reset trial by toggling it
    if (plan==='revoked') revokedAt=now;
    await env.DB.prepare('UPDATE licenses SET plan=?, expires_at=?, revoked_at=?,note=?,updated_at=? WHERE installation_id=?')
      .bind(plan,expiresAt,revokedAt,note,now,installationId).run();
    return response({ok:true,installationId,plan,expiresAt},200,origin,env);
  }
  if (url.pathname === '/v1/activate') {
    // Idempotent first activation: refreshing the page does not restart the trial.
    // DEVICE-BASED TRIAL ONLY. Without verified identity, a reinstall can create a new ID.
    await env.DB.prepare('INSERT OR IGNORE INTO licenses (installation_id,plan,started_at,expires_at,revoked_at,note,created_at,updated_at) VALUES (?,?,?,?,NULL,?,?,?)')
      .bind(installationId,'trial',now,trialExpiresAt(now),'',now,now).run();
  }
  const row=await readLicense(env.DB,installationId);
  const status=entitlement(row,now);
  const active=['trial','paid','gift'].includes(status);
  let grant=null;
  if (active) {try{grant=await issueGrant(row,env,now);}catch{return response({error:'signing_failed'},503,origin,env);}}
  return response({status,plan:row?.plan||null,serverTime:now,expiresAt:row?.expires_at??null,grant},200,origin,env);
}
export default {fetch(request, env) {
  return api(request,env).catch(()=>response({error:'internal_error'},500,request.headers.get('origin'),env));
}};
