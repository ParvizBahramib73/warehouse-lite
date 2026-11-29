const $=selector=>document.querySelector(selector);
const ROOT=$('#app');
const modal=$('#dialog');
const state={me:null,csrf:'',page:'overview',overview:null,accounts:{items:[],total:0},receipts:[],audit:[],query:'',status:'',offset:0,selected:null,collection:'products',data:null,loading:false,navOpen:false};
const NAV=[['overview','نمای کلی','◫'],['accounts','مدیریت مشتریان','♙'],['receipts','اشتراک‌ها و پرداخت‌ها','▤'],['audit','گزارش فعالیت‌ها','◷'],['settings','امنیت و تنظیمات','⚙']];
const collections=[['products','کالاها'],['customers','مشتریان انبار'],['suppliers','تأمین‌کنندگان'],['purchases','خریدها'],['sales','فاکتورها'],['payments','وجوه دریافتی'],['cheques','چک‌ها'],['returns','مرجوعی‌ها'],['movements','گردش کالا'],['priceHistory','تاریخچه قیمت'],['settings','تنظیمات']];
const esc=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const num=x=>new Intl.NumberFormat('en-US').format(Number(x)||0);
const money=x=>num(x)+' ریال';
const prettyDate=x=>{if(!x)return '—';try{return new Intl.DateTimeFormat('fa-IR-u-ca-persian',{year:'numeric',month:'short',day:'numeric',timeZone:'Asia/Tehran'}).format(new Date(x));}catch{return '—';}};
const dateTime=x=>{if(!x)return '—';return prettyDate(x)+'، '+new Date(x).toLocaleTimeString('fa-IR',{hour:'2-digit',minute:'2-digit',timeZone:'Asia/Tehran'});};
const statusName={unassigned:'بدون اشتراک',trial:'آزمایشی',paid:'پولی فعال',gift:'دائمی / هدیه',revoked:'لغوشده',expired:'منقضی'};
const actionName={account_created:'ایجاد حساب',account_updated:'ویرایش حساب',subscription_changed:'تغییر اشتراک',payment_recorded:'ثبت پرداخت',device_created:'فعال‌سازی دستگاه',device_revoked:'لغو دستگاه',sensitive_data_viewed:'مشاهده داده خصوصی'};
function activeStatus(a){return a.plan==='trial'||a.plan==='paid'?a.expires_at&&Date.parse(a.expires_at)<Date.now()?'expired':a.plan:a.plan;}
const badge=(status,label=statusName[status]||status)=>`<span class="badge ${esc(status)}">${esc(label)}</span>`;
function toast(message,error=false){const t=$('#toast');t.textContent=message;t.classList.toggle('error',error);t.hidden=false;clearTimeout(toast.timer);toast.timer=setTimeout(()=>t.hidden=true,5000);}
// Static visual demonstration only. No API, credentials, storage or real data.
const sampleAccounts=[
 {id:'10000000-0000-4000-8000-000000000001',name:'فروشگاه نمونه یک',phone:'شماره آزمایشی',email:'',notes:'حساب نمایشی با اشتراک پولی',plan:'paid',expires_at:new Date(Date.now()+45*86400000).toISOString(),sync_enabled:0,admin_read_consent:0},
 {id:'10000000-0000-4000-8000-000000000002',name:'پخش نمونه دو',phone:'شماره آزمایشی',email:'',notes:'دوره آزمایشی',plan:'trial',expires_at:new Date(Date.now()+18*86400000).toISOString(),sync_enabled:0,admin_read_consent:0},
 {id:'10000000-0000-4000-8000-000000000003',name:'فروشگاه نمونه سه',phone:'شماره آزمایشی',email:'',notes:'اشتراک نمایشی دائمی',plan:'gift',expires_at:null,sync_enabled:0,admin_read_consent:0},
 {id:'10000000-0000-4000-8000-000000000004',name:'فروشگاه نمونه چهار',phone:'شماره آزمایشی',email:'',notes:'حساب پولی نمونه',plan:'paid',expires_at:new Date(Date.now()+76*86400000).toISOString(),sync_enabled:0,admin_read_consent:0}
];
const sampleReceipts=[
 {account_id:sampleAccounts[0].id,account_name:sampleAccounts[0].name,amount_rial:65000000,paid_at:new Date(Date.now()-4*86400000).toISOString(),method:'card',reference:'DEMO-001'},
 {account_id:sampleAccounts[3].id,account_name:sampleAccounts[3].name,amount_rial:55000000,paid_at:new Date(Date.now()-27*86400000).toISOString(),method:'transfer',reference:'DEMO-002'}
];
const sampleAudit=[
 {action:'account_created',actor:'مدیر نمایشی',account_id:sampleAccounts[0].id,created_at:new Date(Date.now()-3*86400000).toISOString()},
 {action:'subscription_changed',actor:'مدیر نمایشی',account_id:sampleAccounts[3].id,created_at:new Date(Date.now()-4*86400000).toISOString()}
];
async function api(path,{method='GET'}={}){
 if(method!=='GET')throw Error('این نسخه فقط پیش‌نمایش است؛ هیچ تغییری ثبت نمی‌شود.');
 if(path==='/me')return {username:'نمایشی',role:'owner',csrf:''};
 if(path==='/overview')return {totalAccounts:sampleAccounts.length,visibleAccounts:0,status:{paid:2,trial:1,gift:1,expired:0,revoked:0,unassigned:0},revenueRial:120000000,revenueMonths:[{month:'1405/04',amount:10000000},{month:'1405/05',amount:21000000},{month:'1405/06',amount:18000000},{month:'1405/07',amount:24000000},{month:'1405/08',amount:19000000},{month:'1405/09',amount:28000000}],recent:sampleAccounts};
 if(path.startsWith('/accounts?')){const u=new URLSearchParams(path.split('?')[1]);const q=(u.get('q')||'').trim().toLowerCase(),st=u.get('status')||'';const matches=sampleAccounts.filter(a=>(!q||a.name.toLowerCase().includes(q))&&(!st||a.plan===st));const offset=Number(u.get('offset')||0);return {items:matches.slice(offset,offset+20),total:matches.length};}
 if(path==='/receipts')return {items:sampleReceipts};
 if(path==='/audit')return {items:sampleAudit};
 if(path.startsWith('/accounts/')){const id=path.split('/')[2],account=sampleAccounts.find(a=>a.id===id);if(!account)throw Error('حساب آزمایشی پیدا نشد.');return {account,status:account.plan,receipts:sampleReceipts.filter(r=>r.account_id===id),devices:[],snapshot:null};}
 throw Error('این قابلیت در پیش‌نمایش فعال نیست.');
}
async function bootstrap(){try{const me=await api('/me');state.me=me;state.csrf=me.csrf;await loadOverview();render();}catch{state.me=null;render();}}
async function loadOverview(){state.overview=await api('/overview');}
async function loadAccounts(){const q=new URLSearchParams({q:state.query,status:state.status,limit:'20',offset:String(state.offset)});state.accounts=await api('/accounts?'+q);}
async function loadPage(){try{state.loading=true;if(state.page==='overview')await loadOverview();else if(state.page==='accounts')await loadAccounts();else if(state.page==='receipts')state.receipts=(await api('/receipts')).items;else if(state.page==='audit')state.audit=(await api('/audit')).items;}catch(e){toast(e.message,true);}finally{state.loading=false;render();}}
function switchPage(page){if(!NAV.some(x=>x[0]===page))return;state.page=page;state.selected=null;state.navOpen=false;loadPage();window.scrollTo({top:0,behavior:'instant'});}
function render(){if(!state.me){ROOT.innerHTML=loginHTML();return;}
 const label=NAV.find(x=>x[0]===state.page)?.[1]||'مدیریت';
 ROOT.innerHTML=`<div class="mobile-top"><strong>◆ مرکز مدیریت انبار من</strong><button class="btn icon" data-menu-toggle aria-label="باز کردن فهرست">☰</button></div><div class="shell">
 <aside class="sidebar ${state.navOpen?'open':''}" id="sidebar" aria-label="بخش‌های پنل">
 <div class="brand"><div class="brand-mark">◆</div><div><div class="brand-name">انبار من</div><small>مرکز مدیریت کسب‌وکار</small></div></div>
 <nav><div class="nav-title">فضای کاری</div><div class="nav-stack">${NAV.map(([id,name,icon],i)=>`${i===3?'<div class="nav-separator"></div>':''}<button class="side-nav ${id===state.page?'active':''}" data-nav="${id}" ${id===state.page?'aria-current="page"':''}><span class="symbol" aria-hidden="true">${icon}</span>${name}</button>`).join('')}</div></nav>
 <div class="sidebar-footer"><strong>دسترسی اختصاصی مالک</strong><br>ورود دومرحله‌ای · تاریخچه اقدامات<br><span>بدون داده واقعی تا آغاز همگام‌سازی</span></div></aside>
 ${state.navOpen?'<div class="sidebar-shade" data-menu-toggle></div>':''}
 <main class="workspace"><div class="demo-banner" role="status"><strong>پیش‌نمایش عمومی — فقط داده ساختگی</strong><span>این صفحه به هیچ کاربر، پرداخت یا پایگاه‌داده واقعی متصل نیست. همه عملیات مدیریتی غیرفعال‌اند.</span></div><header class="topbar"><div class="page-heading"><div class="breadcrumb">مرکز مدیریت <span aria-hidden="true">/</span> ${esc(label)}</div><h1>${esc(label)}</h1></div><div class="top-actions"><button class="btn icon" data-refresh title="بارگذاری مجدد" aria-label="بارگذاری مجدد">↻</button><div class="avatar">م</div><div class="identity"><strong>${esc(state.me.username)}</strong><small>مدیر اصلی</small></div><button class="btn small" data-logout>خروج</button></div></header>
 ${state.loading?'<div class="notice">در حال دریافت آخرین اطلاعات…</div>':''}
 ${renderPage()}
 </main></div>`;
 ROOT.querySelectorAll('[data-bar-height]').forEach(x=>{x.style.height=Math.max(3,Math.min(100,Number(x.dataset.barHeight)||0))+'%';});
 ROOT.querySelectorAll('[data-progress-value]').forEach(x=>{x.style.width=Math.max(0,Math.min(100,Number(x.dataset.progressValue)||0))+'%';});
 if(state.selected)renderDrawer();
}
function loginHTML(){return `<div class="login-shell"><section class="login-art"><div class="art-content"><div class="brand-mark">◆</div><h1>همه‌چیز درباره کسب‌وکارت، در یک نگاه.</h1><p>حساب‌ها، اشتراک‌های آزمایشی، تمدیدها، پرداخت‌های دستی و داده‌هایی که مشتریان با رضایت خود همگام کرده‌اند.</p><div class="security-points"><div>◈ &nbsp; احراز هویت دومرحله‌ای برای مالک</div><div>◷ &nbsp; ثبت تاریخچه همه تغییرات حساس</div><div>⌑ &nbsp; کنترل دسترسی به داده با رضایت مشتری</div></div></div></section><section class="login-main"><div class="login-card"><div class="logo">◆</div><h2>ورود به مرکز مدیریت</h2><p>فقط مالک دارای حساب تأییدشده می‌تواند به اطلاعات مدیریتی دسترسی داشته باشد.</p><form class="login-form" id="login-form">
 ${field('نام کاربری','<input name="username" required autocomplete="username" autofocus placeholder="نام کاربری مالک"/>')}
 ${field('رمز عبور','<input name="password" type="password" required autocomplete="current-password" placeholder="رمز عبور"/>')}
 ${field('کد شش‌رقمی برنامه احراز هویت','<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" minlength="6" autocomplete="one-time-code" required placeholder="000000" dir="ltr"/>')}
 <button class="btn primary full" type="submit">ورود امن به پنل</button></form><div class="login-foot"><div class="login-notice">این سامانه در این مرحله برای نصب آزمایشی آماده شده و هنوز به دامنه یا داده کاربران واقعی متصل نیست.</div><p>دسترسی را فقط پس از راه‌اندازی روی دامنه HTTPS و ایجاد حساب مالک فعال کنید.</p></div></div></section></div>`;}
const field=(title,control,extra='')=>`<div class="field ${extra}"><label>${esc(title)}</label>${control}</div>`;
const nothing=(text)=>`<div class="empty-state"><span class="big">◫</span>${esc(text)}</div>`;
function renderPage(){switch(state.page){case 'overview':return overviewHTML();case 'accounts':return accountsHTML();case 'receipts':return receiptsHTML();case 'audit':return auditHTML();case 'settings':return settingsHTML();default:return '';} }
function overviewHTML(){const d=state.overview;if(!d)return nothing('اطلاعات داشبورد هنوز دریافت نشده است.');
 const stats=[['کل حساب‌ها',num(d.totalAccounts),'♙','کاربران ثبت‌شده'],['اشتراک‌های پولی',num(d.status.paid),'◈','بر اساس وضعیت فعلی'],['دوره‌های آزمایشی',num(d.status.trial),'◷','۳۰ روز از اولین فعال‌سازی'],['دریافت‌های ثبت‌شده',money(d.revenueRial),'▤','صرفاً ثبت دستی؛ نه درگاه بانکی']];
 const months=d.revenueMonths.length?d.revenueMonths:Array.from({length:6},(_,i)=>({month:'—',amount:0}));const max=Math.max(1,...months.map(x=>x.amount));
 const status=Object.entries(d.status).filter(([k])=>k!=='unassigned').map(([key,n])=>`<div><div class="status-row"><span><i class="dot ${esc(key)}"></i>${esc(statusName[key])}</span><b>${num(n)}</b></div><div class="progress-line"><div data-progress="${key}" data-progress-value="${d.totalAccounts?Math.round(n/d.totalAccounts*100):0}"></div></div></div>`).join('');
 return `<div class="notice">اطلاعات مالی و انبار کاربران تا زمان اتصال سرور و اجازه صریح همگام‌سازی نمایش داده نمی‌شوند. <strong>${num(d.visibleAccounts)}</strong> حساب اجازه مشاهده داده داده‌اند.</div>
 <div class="metrics">${stats.map(([name,val,icon,foot])=>`<section class="metric"><div class="head"><span>${name}</span><div class="icon">${icon}</div></div><div class="value">${val}</div><div class="foot">${foot}</div></section>`).join('')}</div>
 <div class="chart-grid"><section class="panel"><div class="panel-heading"><h2>روند دریافت‌های ثبت‌شده</h2><span class="muted small">۶ ماه آخر دارای تراکنش</span></div><div class="bar-chart" role="img" aria-label="نمودار دریافت‌های دستی در ماه‌های اخیر">${months.map(m=>`<div class="bar-col" title="${esc(m.month)}: ${money(m.amount)}"><div class="bar-track"><div class="bar-fill" data-bar-height="${Math.max(2,Math.round(m.amount/max*100))}"></div></div><span class="bar-month mono">${esc(m.month)}</span></div>`).join('')}</div></section>
 <section class="panel"><div class="panel-heading"><h2>وضعیت اشتراک‌ها</h2><span class="muted small">${num(d.totalAccounts)} حساب</span></div><div class="donut-summary">${status}</div><div class="notice small space-top">مجوز هدیه دائمی علی از بخش حساب‌ها قابل تعریف است.</div></section></div>
 <section class="panel"><div class="panel-heading"><h2>حساب‌های اخیراً ثبت‌شده</h2><button class="btn small soft" data-nav="accounts">مدیریت همه مشتریان ←</button></div>${d.recent.length?accountTable(d.recent,true):nothing('هنوز حسابی ثبت نشده است. برای شروع یک حساب آزمایشی بسازید.')}</section>`;
}
function accountTable(items,compact=false){return `<div class="table-frame" tabindex="0" role="region" aria-label="فهرست مشتریان قابل پیمایش افقی"><table class="table"><thead><tr><th>نام مشتری / تماس</th><th>طرح اشتراک</th><th>تاریخ پایان</th><th>داده‌های ابری</th><th>مدیریت</th></tr></thead><tbody>${items.map(a=>`<tr><td><div class="row-name"><span class="row-initial">${esc((a.name||'؟').slice(0,1))}</span><div><strong>${esc(a.name)}</strong><small class="ltr">${esc(a.phone||a.email||'بدون تماس')}</small></div></div></td><td>${badge(activeStatus(a))}</td><td class="nowrap">${a.expires_at?prettyDate(a.expires_at):'—'}</td><td>${a.sync_enabled?(a.admin_read_consent?badge('consent','با اجازه کاربر'):badge('blocked','فقط پشتیبان کاربر')):badge('blocked','آفلاین / متصل نیست')}</td><td class="cell-actions"><button class="btn small soft" data-account="${esc(a.id)}">مشاهده حساب</button></td></tr>`).join('')}</tbody></table></div>`;}
function accountsHTML(){const d=state.accounts;return `<div class="panel"><div class="panel-heading"><div><h2>لیست حساب‌ها و اشتراک‌ها</h2><div class="section-description">افزودن کاربر، پلن آزمایشی ۳۰روزه، هدیه دائمی، تمدید و لغو اشتراک</div></div><button class="btn primary" data-new-account>+ ایجاد حساب مشتری</button></div>
 <form id="accounts-search" class="table-tools"><input class="search" name="q" type="search" aria-label="جست‌وجوی مشتری" placeholder="جست‌وجوی نام، تلفن یا ایمیل..." value="${esc(state.query)}" autocomplete="off"/><select name="status" aria-label="فیلتر وضعیت"><option value="">همه وضعیت‌ها</option>${['trial','paid','gift','expired','revoked','unassigned'].map(x=>`<option value="${x}" ${state.status===x?'selected':''}>${statusName[x]}</option>`).join('')}</select><button class="btn soft" type="submit">جست‌وجو</button></form>
 ${d.items.length?accountTable(d.items):nothing(state.query?'حسابی مطابق جست‌وجوی شما پیدا نشد.':'هنوز حسابی ثبت نشده است.')}
 <div class="pager"><span>${num(d.total)} حساب ثبت‌شده</span><div><button class="btn small" data-pager="previous" ${state.offset===0?'disabled':''}>صفحه قبل</button> <button class="btn small" data-pager="next" ${state.offset+20>=d.total?'disabled':''}>صفحه بعد</button></div></div></div>`;}
function receiptsHTML(){return `<div class="panel"><div class="panel-heading"><div><h2>تاریخچه دریافتی‌ها</h2><p class="section-description">هر پرداخت به‌صورت دستی و با شناسه یکتا ثبت می‌شود؛ این بخش جایگزین تأییدیه بانکی نیست.</p></div><button class="btn soft" data-nav="accounts">ثبت پرداخت از حساب مشتری</button></div>${state.receipts.length?`<div class="table-frame"><table class="table"><thead><tr><th>مشتری</th><th>مبلغ</th><th>تاریخ</th><th>روش دریافت</th><th>ارجاع</th></tr></thead><tbody>${state.receipts.map(x=>`<tr><td><button class="btn small" data-account="${esc(x.account_id)}">${esc(x.account_name)}</button></td><td class="mono">${money(x.amount_rial)}</td><td>${prettyDate(x.paid_at)}</td><td>${esc(({cash:'نقدی',transfer:'انتقال',card:'کارت',other:'سایر'})[x.method]||x.method)}</td><td>${esc(x.reference||'—')}</td></tr>`).join('')}</tbody></table></div>`:nothing('هنوز پرداختی ثبت نشده است.')}</div>`;}
function auditHTML(){return `<div class="panel"><div class="panel-heading"><h2>تاریخچه رویدادهای مدیریتی</h2><span class="muted small">ثبت دسترسی به داده خصوصی کاربران و تغییر اشتراک‌ها</span></div>${state.audit.length?`<div class="table-frame"><table class="table"><thead><tr><th>نوع رویداد</th><th>مدیر</th><th>حساب مرتبط</th><th>زمان</th></tr></thead><tbody>${state.audit.map(x=>`<tr><td><strong>${esc(actionName[x.action]||x.action)}</strong></td><td>${esc(x.actor)}</td><td class="mono small">${esc(x.account_id?.slice(0,12)||'—')}</td><td>${dateTime(x.created_at)}</td></tr>`).join('')}</tbody></table></div>`:nothing('هنوز تغییری ثبت نشده است.')}</div>`;}
function settingsHTML(){return `<div class="panel"><h2>امنیت، کنترل دسترسی و حریم خصوصی</h2><p class="section-description">خلاصه تنظیماتی که برای راه‌اندازی روی هاست شخصی باید رعایت شوند.</p><div class="notice">حساب مدیر فقط روی سرور ایجاد می‌شود و رمز عبور و کلید همگام‌سازی در کد عمومی یا مرورگر ذخیره نمی‌شوند.</div><div class="donut-summary"><div class="status-row"><strong>ورود دومرحله‌ای TOTP</strong>${badge('paid','الزامی')}</div><div class="status-row"><strong>سشن امن با کوکی HttpOnly</strong>${badge('paid','فعال')}</div><div class="status-row"><strong>بررسی درخواست‌ها با CSRF و Origin</strong>${badge('paid','فعال')}</div><div class="status-row"><strong>رمزگذاری AES-256-GCM روی بکاپ‌های همگام‌شده</strong>${badge('paid','پیش‌بینی شده')}</div><div class="status-row"><strong>دسترسی مدیر به داده مشتریان</strong>${badge('trial','فقط با اجازه صریح')}</div><div class="status-row"><strong>همگام‌سازی اپ اصلی</strong>${badge('unassigned','نیازمند راه‌اندازی هاست')}</div></div><div class="notice warn space-top">در این نسخه هنوز اپ «انبار من» اطلاعات IndexedDB را به سرور ارسال نمی‌کند. برای مشاهده داده علی باید نسخه جدید اپ با امکان رضایت و همگام‌سازی، روی میزبان دارای HTTPS راه‌اندازی شود.</div></div>`;}
function renderDrawer(){const d=state.selected;if(!d)return;let existing=$('#account-drawer');existing?.remove();const a=d.account,consent=!!(a.sync_enabled&&a.admin_read_consent),snap=d.snapshot;
 const section=`<div class="drawer-cover" id="account-drawer"><section class="drawer" role="dialog" aria-modal="true" aria-labelledby="drawer-title"><header class="drawer-head"><div><div class="breadcrumb">مشتریان / حساب اختصاصی</div><h2 id="drawer-title">${esc(a.name)}</h2><div class="muted small">شناسه حساب: <code class="mono">${esc(a.id)}</code></div></div><button class="btn icon" data-close-drawer aria-label="بستن">×</button></header>
 <div class="customer-summary"><div class="kv"><span class="muted small">وضعیت اشتراک</span><div class="val">${badge(activeStatus(a))}</div></div><div class="kv"><span class="muted small">تاریخ انقضا</span><div class="val">${prettyDate(a.expires_at)}</div></div><div class="kv"><span class="muted small">دستگاه‌های فعال</span><div class="val">${num(d.devices.filter(x=>!x.revoked_at).length)}</div></div></div>
 <section class="drawer-section"><div class="panel-heading"><h3>مشخصات و مدیریت اشتراک</h3><button class="btn small" data-edit-account>ویرایش مشخصات</button></div><p class="small">تماس: <bdi dir="ltr">${esc(a.phone||'—')}</bdi> · ایمیل: <bdi dir="ltr">${esc(a.email||'—')}</bdi></p><p class="small muted">${esc(a.notes||'بدون یادداشت')}</p><div class="table-tools"><button class="btn primary small" data-set-subscription>مدیریت پلن و تمدید</button><button class="btn soft small" data-add-receipt>ثبت پرداخت دستی</button><button class="btn small" data-new-device>صدور کد دستگاه</button></div></section>
 <section class="drawer-section"><div class="panel-heading"><h3>دستگاه‌های کاربر</h3><span class="muted small">کلید دسترسی فقط هنگام صدور نشان داده می‌شود</span></div>${d.devices.length?d.devices.map(x=>`<div class="status-row spaced-row"><span>${esc(x.label)} <span class="muted small">(${prettyDate(x.created_at)})</span></span>${x.revoked_at?badge('revoked','لغوشده'):`<button class="btn small danger" data-revoke-device="${esc(x.id)}">لغو دسترسی</button>`}</div>`).join(''):nothing('هیچ دستگاهی ثبت نشده است.')}</section>
 <section class="drawer-section"><div class="panel-heading"><h3>پرداخت‌های ثبت‌شده</h3><span class="muted small">${num(d.receipts.length)} رکورد</span></div>${d.receipts.length?d.receipts.map(x=>`<div class="status-row spaced-row"><strong>${money(x.amount_rial)}</strong><span class="muted small">${prettyDate(x.paid_at)} · ${esc(x.reference||x.method)}</span></div>`).join(''):nothing('دریافتی ثبت نشده است.')}</section>
 <section class="drawer-section"><div class="panel-heading"><h3>اطلاعات همگام‌شده مشتری</h3><span>${consent?badge('consent','مجوز مشاهده فعال'):badge('blocked','بدون مجوز مشاهده')}</span></div>
 <div class="notice ${consent?'':'warn'}">${!a.sync_enabled?'کاربر هنوز همگام‌سازی را فعال نکرده است. هیچ داده‌ای از گوشی او در سرور وجود ندارد.':!a.admin_read_consent?'کاربر فقط برای بازیابی خودش همگام‌سازی را فعال کرده؛ مشاهده توسط مدیر مجاز نیست.':'کاربر مشاهده اطلاعات توسط مدیر را تأیید کرده است. هر بار بازکردن داده در تاریخچه ثبت می‌شود.'}</div>
 ${consent&&snap?`<p class="small muted">آخرین همگام‌سازی: ${dateTime(snap.updatedAt)} · نسخه ${num(snap.revision)}</p><div class="seg-tabs">${collections.map(([id,label])=>`<button class="btn small ${state.collection===id?'active':''}" data-collection="${id}">${label} (${num(snap.counts[id]||0)})</button>`).join('')}</div><div id="account-data">${renderDataCards()}</div>`:nothing(snap?'نیازمند اجازه کاربر است.':'هنوز اطلاعاتی همگام نشده است.')}</section>
 </section></div>`;
 ROOT.insertAdjacentHTML('beforeend',section);
}
function renderDataCards(){if(!state.data)return '<div class="empty-state">برای دیدن اطلاعات، یک دسته را انتخاب کنید.</div>';
 if(!state.data.items.length)return nothing('هیچ رکوردی برای این دسته ثبت نشده است.');
 const preferred={customers:['name','phone','address','district'],products:['name','stockBase','salePrice','replacementPrice','primaryUnit'],sales:['invoiceNo','customerName','total','createdAt'],purchases:['supplierName','productName','total','createdAt'],payments:['amount','customerId','createdAt'],cheques:['number','amount','dueDate','status'],returns:['creditNo','total','createdAt']};
 const labels={name:'نام',phone:'تلفن',address:'نشانی',district:'محله',stockBase:'موجودی پایه',salePrice:'قیمت فروش (ریال)',replacementPrice:'قیمت جایگزینی',primaryUnit:'واحد',invoiceNo:'شماره فاکتور',customerName:'مشتری',total:'مبلغ',createdAt:'تاریخ',supplierName:'تأمین‌کننده',productName:'کالا',amount:'مبلغ',customerId:'شناسه مشتری',number:'شماره',dueDate:'سررسید',status:'وضعیت',creditNo:'کد مرجوعی'};
 return `<div class="notice small">${num(state.data.total)} رکورد یافت شد. ${state.data.total>100?'به‌دلیل حفاظت از اطلاعات، فقط ۱۰۰ مورد اول در این صفحه نمایش داده می‌شود.':''}</div><div class="data-cards">${state.data.items.map((r,i)=>{const keys=preferred[state.collection]||Object.keys(r).filter(k=>k!=='imageData').slice(0,5);return `<div class="data-card"><strong>رکورد ${num(i+1)}</strong><dl>${keys.filter(k=>r[k]!==undefined).map(k=>`<dt>${esc(labels[k]||k)}</dt><dd>${esc(typeof r[k]==='object'?JSON.stringify(r[k]).slice(0,150):r[k])}</dd>`).join('')}</dl></div>`;}).join('')}</div>`;
}
function showModal(title,description,body,kind,saveLabel='ذخیره تغییرات'){
 modal.innerHTML=`<div class="panel-heading"><h2 id="dialog-title">${esc(title)}</h2><button class="btn icon small" type="button" data-close-modal aria-label="بستن">×</button></div><p class="desc">${esc(description)}</p><form id="modal-form" data-kind="${esc(kind)}"><div class="form-grid">${body}</div><div class="form-actions"><button type="button" class="btn" data-close-modal>انصراف</button><button class="btn primary" type="submit">${esc(saveLabel)}</button></div></form>`;
 modal.showModal();modal.querySelector('input,select,textarea')?.focus();
}
const inputField=(label,name,value='',opts={})=>field(label,opts.textarea?`<textarea name="${name}" rows="${opts.rows||3}" maxlength="${opts.max||800}">${esc(value)}</textarea>`:`<input name="${name}" type="${opts.type||'text'}" value="${esc(value)}" ${opts.required?'required':''} ${opts.min?`min="${opts.min}"`:''} ${opts.max?`max="${opts.max}"`:''} ${opts.placeholder?`placeholder="${esc(opts.placeholder)}"`:''} autocomplete="off"/>`,opts.wide?'wide':'');
function openNewAccount(){showModal('ایجاد حساب مشتری','حساب جدید بدون اشتراک ایجاد می‌شود. بعد از آن می‌توانید طرح آزمایشی، دائمی یا پولی را تعیین کنید.',inputField('نام مشتری *','name','',{required:true})+inputField('شماره تماس','phone')+inputField('ایمیل','email','',{type:'email'})+inputField('یادداشت داخلی','notes','',{textarea:true,wide:true}), 'new-account','ایجاد حساب');}
function openEditAccount(){const a=state.selected?.account;if(!a)return;showModal('ویرایش مشخصات مشتری','اطلاعات تماس و یادداشت؛ بدون دست‌کاری در داده‌های مالی یا انبار کاربر.',inputField('نام مشتری','name',a.name,{required:true})+inputField('شماره تماس','phone',a.phone)+inputField('ایمیل','email',a.email,{type:'email'})+inputField('یادداشت','notes',a.notes,{textarea:true,wide:true}),'edit-account');}
function openPlan(){const a=state.selected?.account;if(!a)return;showModal('مدیریت اشتراک '+a.name,'۳۰ روز آزمایشی فقط یک‌بار مجاز است. هدیه دائمی برای علی و اشتراک پولی با تاریخ انقضا قابل ثبت‌اند.',field('نوع اشتراک',`<select name="plan" required>${['trial','paid','gift','revoked'].map(x=>`<option value="${x}" ${a.plan===x?'selected':''}>${statusName[x]}</option>`).join('')}</select>`)+inputField('تاریخ پایان پلن پولی','expiresAt',a.expires_at?a.expires_at.slice(0,10):'',{type:'date'})+inputField('توضیح این تغییر','notes','',{textarea:true,wide:true}), 'subscription','ثبت تغییر اشتراک');}
function openPayment(){showModal('ثبت دریافت اشتراک','این یک ثبت دستی است. قبل از ذخیره، واریز واقعی را مستقل از برنامه بررسی کن.',inputField('مبلغ (ریال) *','amountRial','',{required:true,type:'number',min:'1'})+field('روش دریافت',`<select name="method"><option value="transfer">انتقال بانکی</option><option value="card">کارت</option><option value="cash">نقد</option><option value="other">سایر</option></select>`)+inputField('شماره پیگیری / مرجع','reference')+inputField('توضیحات','note','',{textarea:true,wide:true}), 'payment','ثبت دریافت تأییدشده');}
function openDevice(){showModal('ایجاد دسترسی یک دستگاه','کد محرمانه فقط یک بار نشان داده می‌شود. آن را با پیام امن به صاحب حساب تحویل بده؛ در اختیار شخص دیگری قرار نده.',inputField('نام دستگاه (اختیاری)','label','گوشی اصلی'), 'device','ساخت کد دسترسی');}
async function openAccount(id){try{state.data=null;state.collection='products';state.selected=await api('/accounts/'+encodeURIComponent(id));render();}catch(e){toast(e.message,true);}}
async function loadPrivateData(type){if(!state.selected)return;state.collection=type;state.data=null;renderDrawer();try{state.data=await api('/accounts/'+state.selected.account.id+'/data?table='+encodeURIComponent(type));renderDrawer();}catch(e){toast(e.message,true);}}
const formObject=form=>Object.fromEntries(new FormData(form).entries());
async function modalSubmit(form){const kind=form.dataset.kind,formData=formObject(form),id=state.selected?.account.id;
 try{
  if(kind==='new-account'){const account=await api('/accounts',{method:'POST',body:formData});modal.close();await loadPage();await openAccount(account.id);toast('حساب جدید ایجاد شد.');return;}
  if(!id)throw Error('ابتدا حساب مشتری را انتخاب کنید.');
  if(kind==='edit-account')await api('/accounts/'+id,{method:'PATCH',body:formData});
  if(kind==='subscription')await api('/accounts/'+id+'/subscription',{method:'POST',body:formData});
  if(kind==='payment')await api('/accounts/'+id+'/receipts',{method:'POST',headers:{'Idempotency-Key':crypto.randomUUID()},body:{...formData,amountRial:Number(formData.amountRial)}});
  if(kind==='device'){
    const device=await api('/accounts/'+id+'/devices',{method:'POST',body:formData});
    showDeviceToken(device);await openAccount(id);toast('کد دستگاه با موفقیت ایجاد شد.');return;
  }
  modal.close();await loadPage();await openAccount(id);toast('تغییرات با موفقیت ذخیره شدند.');
 }catch(error){toast(error.message,true);}
}
function showDeviceToken(device){modal.innerHTML=`<div class="panel-heading"><h2 id="dialog-title">کد یک‌بارنمایش دستگاه</h2><button type="button" class="btn icon" data-close-modal>×</button></div><div class="notice warn">این کد در پنل دوباره نمایش داده نمی‌شود. پیش از بستن صفحه آن را با روش امن به مالک حساب برسانید.</div><p class="small">${esc(device.label)}</p><div class="secret" id="device-secret">${esc(device.token)}</div><div class="form-actions"><button class="btn soft" data-copy-secret>کپی کد</button><button class="btn primary" data-close-modal>متوجه شدم</button></div>`;if(!modal.open)modal.showModal();}
ROOT.addEventListener('click',async e=>{
 if(e.target.matches('.sidebar-shade')){state.navOpen=false;render();return;}
 const btn=e.target.closest('button');if(!btn)return;
 if(btn.dataset.menuToggle!==undefined){state.navOpen=!state.navOpen;render();return;}
 if(['newAccount','editAccount','setSubscription','addReceipt','newDevice','revokeDevice','logout'].some(k=>btn.dataset[k]!==undefined)){toast('این صفحه فقط پیش‌نمایش است؛ عملیات واقعی غیرفعال است.',true);return;}
 if(btn.dataset.nav){switchPage(btn.dataset.nav);return;}
 if(btn.dataset.refresh!==undefined){loadPage();return;}
 if(btn.dataset.logout!==undefined){try{await api('/logout',{method:'POST'});}catch{}state.me=null;state.selected=null;state.csrf='';render();return;}
 if(btn.dataset.newAccount!==undefined){openNewAccount();return;}
 if(btn.dataset.pager){state.offset+=btn.dataset.pager==='next'?20:-20;state.offset=Math.max(0,state.offset);loadPage();return;}
 if(btn.dataset.account){openAccount(btn.dataset.account);return;}
 if(btn.dataset.closeDrawer!==undefined){state.selected=null;render();return;}
 if(btn.dataset.editAccount!==undefined){openEditAccount();return;}
 if(btn.dataset.setSubscription!==undefined){openPlan();return;}
 if(btn.dataset.addReceipt!==undefined){openPayment();return;}
 if(btn.dataset.newDevice!==undefined){openDevice();return;}
 if(btn.dataset.collection){loadPrivateData(btn.dataset.collection);return;}
 if(btn.dataset.revokeDevice){
  if(!confirm('دسترسی این دستگاه لغو شود؟ این تغییر روی کلید دسترسی سروری اثر فوری دارد.'))return;
  try{const id=state.selected.account.id;await api('/accounts/'+id+'/devices/'+btn.dataset.revokeDevice,{method:'DELETE'});await openAccount(id);toast('دستگاه لغو شد.');}catch(er){toast(er.message,true);}return;
 }
});
ROOT.addEventListener('submit',async e=>{
 if(e.target.id==='login-form'){
  e.preventDefault();const b=e.target.querySelector('button[type=submit]');b.disabled=true;
  const d=formObject(e.target);
  try{const me=await api('/login',{method:'POST',body:d});state.me=me;state.csrf=me.csrf;await loadOverview();render();}
  catch(error){toast(error.message,true);b.disabled=false;}return;
 }
 if(e.target.id==='accounts-search'){e.preventDefault();const d=formObject(e.target);state.query=d.q||'';state.status=d.status||'';state.offset=0;loadPage();}
});
modal.addEventListener('click',async e=>{
 if(e.target.closest('[data-close-modal]')){modal.close();return;}
 if(e.target.closest('[data-copy-secret]')){
  try{await navigator.clipboard.writeText($('#device-secret').textContent);toast('کد دستگاه کپی شد.');}
  catch{toast('کپی خودکار ممکن نیست؛ کد را دستی انتخاب کنید.',true);}return;
 }
});
modal.addEventListener('submit',e=>{e.preventDefault();modalSubmit(e.target);});
modal.addEventListener('close',()=>{ /* Modal contains sensitive one-time device token; clear it immediately */modal.replaceChildren();});
bootstrap();
