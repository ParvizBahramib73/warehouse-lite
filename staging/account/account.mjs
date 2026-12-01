import { accountClient, ApiError, resourceId } from './client.mjs';

const $ = id => document.getElementById(id);
const request = accountClient();
const dates = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short' });
const errors = {
  UNAUTHENTICATED: 'ورود انجام نشد یا نشست منقضی شده است.',
  INVALID_CREDENTIALS: 'ایمیل یا رمز عبور درست نیست.',
  DOMAIN_VALIDATION_FAILED: 'اطلاعات یا کد واردشده معتبر نیست.',
  FORBIDDEN: 'اجازهٔ انجام این عملیات را ندارید.',
  NOT_FOUND: 'این مورد در حساب شما پیدا نشد.',
  RATE_LIMITED: 'تعداد درخواست‌ها زیاد است. بعداً دوباره تلاش کنید.',
  CSRF_REJECTED: 'نشست به‌روز نیست. صفحه را دوباره بارگیری کنید.',
  UNAVAILABLE: 'سرویس حساب موقتاً در دسترس نیست.',
};
const email = ['email', 'ایمیل', 'email', 'email'];
const password = ['password', 'رمز عبور', 'password', 'current-password'];
const newPassword = ['password', 'رمز عبور', 'password', 'new-password'];
const code = ['token', 'کد یک‌بارمصرف ایمیل', 'text', 'one-time-code'];
const views = {
  login: { label: 'ورود به حساب', path: '/auth/login', fields: [email, password] },
  register: { label: 'ایجاد حساب', path: '/auth/register', fields: [['display_name','نام نمایشی','text','name'], email, newPassword],
    next: 'verify', message: 'درخواست ثبت شد. اگر ارسال برای این حساب ممکن باشد، کد تأیید به ایمیل می‌رسد.' },
  verify: { label: 'تأیید حساب', path: '/auth/verify', fields: [code, password],
    next: 'login', message: 'ایمیل تأیید شد. اکنون وارد شوید.', helper: ['resend','ارسال مجدد کد'] },
  resend: { label: 'درخواست کد تأیید', path: '/auth/verification-resend', fields: [email], next: 'verify',
    message: 'درخواست ثبت شد. اگر ارسال برای این حساب ممکن باشد، کد به ایمیل می‌رسد.' },
  recover: { label: 'درخواست بازیابی رمز', path: '/auth/recover', fields: [email], next: 'reset',
    message: 'درخواست ثبت شد. اگر حساب واجد شرایط باشد، کد بازیابی به ایمیل می‌رسد.', helper: ['reset','کد بازیابی دارم'] },
  reset: { label: 'ذخیرهٔ رمز جدید', path: '/auth/reset', fields: [code, ['new_password','رمز جدید','password','new-password']],
    next: 'login', message: 'رمز تغییر کرد و نشست‌های قبلی لغو شدند.' },
};
const feeds = {
  sessions: { path: '/auth/sessions', label: 'نشست‌ها', rows: [], cursor: null },
  devices: { path: '/devices', label: 'دستگاه‌ها', rows: [], cursor: null },
  members: { path: '/tenants/members', label: 'عضویت‌ها', rows: [], cursor: null },
};
let profile = null;
let pendingTenant = null;
let busy = false;

function el(tag, value) {
  const item = document.createElement(tag);
  if (value !== undefined) item.textContent = value;
  return item;
}

function button(label, action, callback) {
  const item = el('button', label);
  item.type = 'button';
  item.addEventListener('click', action === 'request' ? () => run(callback) : callback);
  return item;
}

function notice(message, error = false) {
  $('status').textContent = message;
  $('status').toggleAttribute('data-error', error);
}

function renderView(name, focus = false) {
  const view = views[name];
  const form = el('form');
  const heading = el('h2', view.label);
  for (const [key,label,type,completion] of view.fields) {
    const row = el('label',label);
    const input = el('input');
    input.type = type;
    input.name = key;
    input.autocomplete = completion;
    input.required = true;
    input.maxLength = key === 'token' ? 64 : type === 'email' ? 254 : type === 'password' ? 128 : 100;
    if (type !== 'text' || key === 'token') input.dir = 'ltr';
    if (completion === 'new-password') input.minLength = 12;
    if (key === 'token') input.pattern = '[A-Fa-f0-9]{64}';
    row.append(input);
    form.append(row);
  }
  const submit = el('button', view.label);
  submit.type = 'submit';
  form.append(submit);
  if (view.helper) form.append(button(view.helper[1], 'local', () => renderView(view.helper[0], true)));
  form.addEventListener('submit', event => {
    event.preventDefault();
    const body = Object.fromEntries(new FormData(form));
    if (body.token) body.token = body.token.toLowerCase();
    run(async () => {
      const result = await request(view.path, { body });
      if (name === 'login') setProfile(result);
      else {
        renderView(view.next, true);
        notice(view.message);
      }
    });
  });
  document.querySelectorAll('[data-view]').forEach(item => {
    const active = name === item.dataset.view || (name === 'resend' && item.dataset.view === 'verify') || (name === 'reset' && item.dataset.view === 'recover');
    item.setAttribute('aria-current', String(active));
  });
  $('auth-form').replaceChildren(heading, form);
  if (focus) form.querySelector('input').focus();
}

function clearFeeds() {
  for (const [key,feed] of Object.entries(feeds)) {
    feed.rows = [];
    feed.cursor = null;
    $(key).replaceChildren();
    document.querySelector('[data-load="' + key + '"]').textContent = 'نمایش ' + feed.label;
  }
}

function setProfile(next) {
  if (profile?.user_id !== next?.user_id) {
    pendingTenant = null;
    $('create-tenant').reset();
    $('add-device').reset();
  }
  profile = next;
  clearFeeds();
  $('profile').hidden = !profile;
  $('guest').hidden = !!profile;
  if (!profile) {
    $('tenants').replaceChildren();
    $('entitlement').textContent = '';
    renderView('login');
    notice('برای ادامه وارد حساب شوید.');
    return;
  }
  $('auth-form').replaceChildren();
  const active = profile.memberships.find(item => item.tenant_id === profile.tenant_id);
  $('tenants').replaceChildren(...profile.memberships.map(item => {
    const row = el('li', item.name);
    if (item.tenant_id === profile.tenant_id) row.append(el('strong', 'فعال'));
    else row.append(button('انتخاب', 'request', () => selectTenant(item.tenant_id)));
    return row;
  }));
  $('device-section').hidden = !active;
  $('member-section').hidden = !active?.roles.includes('owner');
  $('entitlement').textContent = !active ? '' : profile.entitlement?.writes_allowed
    ? 'دسترسی نوشتن برای این کسب‌وکار فعال است.' : 'دسترسی نوشتن برای این کسب‌وکار فعال نیست.';
  notice(active ? 'کسب‌وکار فعال: ' + active.name : 'یک کسب‌وکار بسازید یا انتخاب کنید.');
}

async function selectTenant(id, device) {
  const body = { tenant_id: resourceId(id) };
  if (device) body.device_id = resourceId(device);
  setProfile(await mutate('/auth/tenant-selection', body));
}

function mutate(path, body = {}) {
  return request(path, { body, csrf: profile.csrf_token });
}

async function refreshProfile() {
  try {
    setProfile(await request('/auth/me'));
  } catch (error) {
    if (error instanceof ApiError && error.code === 'UNAUTHENTICATED') setProfile(null);
    else throw error;
  }
}

async function loadFeed(key, append = false) {
  const feed = feeds[key];
  const query = append && feed.cursor ? '?cursor=' + resourceId(feed.cursor) : '';
  const result = await request(feed.path + query);
  feed.rows = [...(query ? feed.rows : []), ...result.items];
  feed.cursor = result.next_cursor;
  $(key).replaceChildren(...feed.rows.map(row => {
    const label = key === 'sessions'
      ? (row.current ? 'نشست فعلی' : 'نشست دیگر') + ' · ' + dates.format(new Date(row.created_at))
      : key === 'members' ? (row.user_id === profile.user_id ? 'حساب شما' : row.user_id)
        + ' · ' + row.roles.map(role => ({owner:'مالک', manager:'مدیر', staff:'کارمند'})[role] ?? role).join('، ') : row.label;
    const item = el('li');
    item.append(el('span', label));
    if (row.status === 'revoked') item.append(el('span', 'لغوشده'));
    else if (key !== 'members' || !row.roles.includes('owner')) {
      const actions = el('div');
      actions.className = 'row-actions';
      if (key === 'devices') actions.append(button('استفاده', 'request', () => selectTenant(profile.tenant_id, row.id)));
      actions.append(button('لغو', 'request', async () => {
        const prompt = {sessions:'این نشست لغو شود؟', devices:'این دستگاه و نشست‌های وابسته لغو شوند؟',
          members:'این عضویت و نشست‌های وابسته لغو شوند؟'}[key];
        if (!window.confirm(prompt)) return;
        await mutate(feed.path + '/' + resourceId(key === 'members' ? row.user_id : row.id) + '/revoke');
        if (key === 'members' || (key === 'sessions' && !row.current)) await loadFeed(key);
        else {
          await refreshProfile();
          if (profile && key === 'devices') await loadFeed(key);
        }
      }));
      item.append(actions);
    }
    return item;
  }));
  if (!feed.rows.length) {
    const empty = el('li', 'موردی پیدا نشد.');
    empty.dataset.empty = '';
    $(key).append(empty);
  }
  document.querySelector('[data-load="' + key + '"]').textContent = feed.cursor ? 'موارد بیشتر' : 'تازه‌سازی ' + feed.label;
}

async function run(action) {
  if (busy) return;
  busy = true;
  const buttons = [...document.querySelectorAll('button:not(:disabled)')];
  for (const item of buttons) item.disabled = true;
  try {
    await action();
  } catch (error) {
    if (error instanceof ApiError && error.code === 'UNAUTHENTICATED' && profile) setProfile(null);
    if (!profile && $('guest').hidden) renderUnavailable();
    notice(error instanceof ApiError ? errors[error.code] ?? 'انجام درخواست ممکن نشد.'
      : 'ارتباط با سرویس حساب برقرار نشد. دوباره تلاش کنید.', true);
  } finally {
    busy = false;
    for (const item of buttons) item.disabled = false;
  }
}

function renderUnavailable() {
  $('guest').hidden = false;
  renderView('login');
}

document.querySelectorAll('[data-view]').forEach(item => item.addEventListener('click', () => renderView(item.dataset.view, true)));
document.querySelectorAll('[data-load]').forEach(item => item.addEventListener('click', () => run(() => loadFeed(item.dataset.load, true))));
$('logout').addEventListener('click', () => run(async () => {
  await mutate('/auth/logout');
  setProfile(null);
}));
$('create-tenant').addEventListener('submit', event => {
  event.preventDefault();
  const form = event.currentTarget;
  const name = new FormData(form).get('name').trim();
  run(async () => {
    if (pendingTenant?.name !== name) pendingTenant = { name, operation_id: crypto.randomUUID() };
    const created = await mutate('/tenants', pendingTenant);
    pendingTenant = null;
    form.reset();
    await selectTenant(created.tenant_id);
  });
});
$('add-device').addEventListener('submit', event => {
  event.preventDefault();
  const form = event.currentTarget;
  const label = new FormData(form).get('label').trim();
  run(async () => {
    await mutate('/devices', { label, trusted_cache: false });
    form.reset();
    await loadFeed('devices');
  });
});
void run(refreshProfile);
