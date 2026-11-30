# احراز هویت و امنیت مستاجر

## مسیر هویت و نشست

ثبت‌نام با ایمیل یا کانال مصوب و قابل دسترسی در ایران، تأیید با توکن کوتاه‌عمر و یک‌بارمصرف، پاسخ غیرشمارش‌پذیر و rate limit بر مبنای identity، IP مورد اعتماد و دستگاه. recovery فقط برای نشانی verified، با reset یک‌بارمصرف، revoke همهٔ نشست‌های قبلی و اعلان به مالک. رمز عبور با `password_hash` و Argon2id پس از benchmark محیط واقعی. اگر Argon2id در دسترس نبود، policy و هزینهٔ جایگزین باید در بازبینی امنیتی تعیین شود. rehash هنگام ورود در صورت تغییر policy.

توکن session opaque با entropy کافی و فقط digest در DB. در پایلوت، cookie کاربر `__Secure-anbar_session` با `Path=/api/v1` و cookie مدیر `__Secure-anbar_admin` با `Path=/admin`. هر دو host-only بدون Domain، `Secure`، `HttpOnly` و `SameSite=Strict` هستند. Admin API زیر `/admin/api/v1` است. draft MFA با challenge opaque ده‌دقیقه‌ای و مصرف یک‌باره انجام می‌شود. password به‌تنهایی session Admin نمی‌سازد. step-up تازهٔ حداکثر پنج‌دقیقه برای هر scope ممتاز لازم است. realm و lookup نشست جدا هستند. پیشنهاد اولیه عمر مطلق کاربر ۱۲ ساعت و idle ۳۰ دقیقه، مدیر ۴ ساعت و idle ۱۵ دقیقه. session پس از ورود، MFA، تعویض tenant یا ارتقای نقش rotation می‌شود.

همهٔ مسیرهای تغییر‌دهنده فقط `Origin: https://anbar.parvizbahrami.ir` را بپذیرند. write احراز‌شده همچنین CSRF مجزای همان realm با `X-CSRF-Token` لازم دارد. برای pre-session login/recovery/MFA challenge، Origin دقیق و JSON و credential/challenge یک‌بارمصرف مانع ورود cross-site شود. درخواست فاقد Origin در این مسیرهای مرورگر رد می‌شود. cookie path محدودکنندهٔ ارسال cookie است و در برابر XSS هم‌مبدأ مرز isolation نیست. هیچ session token در IndexedDB، localStorage یا export ثبت نشود.

## مجوز داده

tenant فعال از session استخراج و روی هر درخواست، state عضویت و قابلیت entitlement بررسی شود. هر repository فقط tenant context معتبر بپذیرد و همهٔ SQLهای کاربر predicate tenant و binding پارامتر داشته باشند. FK مرکب گیت ثانویه است. `tenant_id` در payload نشانی منبع احراز نیست. سیاست deny-by-default شامل read، list، count، export، attachment، background job، sync/replay و audit است. نقش‌های tenant مثل owner/operator/reader از platform support جدا باشند. endpoint خارج scope با پیام عمومی پاسخ دهد.

برای کاربر unverified، ضبط بازیابی، دعوت یا فروش مجاز نشود. trial با claim یکتا و زمان سرور، paid با تاریخ، gift با مجوز، revoke فوری در API. در replay ابتدا actor و دسترسی tenant را بررسی کنید و سپس نتیجهٔ idempotent را بدهید. logout یا revoke دستگاه، پیش‌نویس‌های محلی را وارد حساب دیگر نمی‌کند. بدون تأیید موفق entitlement در سرور، مالی نهایی نمی‌شود.

## امنیت اجرای وب

CORS در پایلوت هم‌مبدأ خاموش است. worker باید قبل از فعال شدن Admin، `/admin/`، `/api/` و هر درخواست/پاسخ خصوصی را از intercept خارج کند. Admin هیچ asset غیرخودی اجرا نکند؛ CSP جدا با nonce یا سیاست بدون inline، `frame-ancestors 'none'` و `Cache-Control: no-store`. staging باید scope worker قدیمی نصب‌شده و مجوزهای route را برای دو realm بررسی کند. اگر کنترل‌های هم‌مبدأ کافی نبودند، ایجاد origin جدا نیاز به تأیید مالک دارد. DTO allowlist، محدودیت اندازه، version و نوع، escaping، منع اجرای upload، اعتبارسنجی MIME و مجوز read فایل الزامی‌اند. لاگ بدون secret، token، فایل یا body و اتصال MySQL با کاربر محدود و مجوز مستقل migration/backup.

لغو tenant cloud یا عضویت، sessionهای SaaS و مجوز دستگاه همان scope را با security epoch لغو می‌کند. سشن‌های platform مدیر جایگزین scope نیستند و grantهای مربوط لغو می‌شوند. پس از لغو cloud، ورود مجددِ عضو هنوز مجاز فقط read/export را با نشست تازه فعال می‌کند. لغو اختیار پشتیبانی session کاربر را خاتمه نمی‌دهد و فقط grant و context مربوط را باطل می‌کند. جزئیات cache محلی و pending outbox در [سند همگام‌سازی](OFFLINE_SYNC_AND_CONFLICTS.md) است.

آزمون پذیرش شامل cross-tenant ID/فهرست/خروجی، CSRF/CORS، revoke همزمان، session fixation، replay MFA، محدودیت login پشت proxy، entitlement، scope فایل، و جلوگیری از ظاهرشدن دادهٔ tenant دیگر در PWA و audit است. [مستندات امنیت Session در PHP](https://www.php.net/manual/en/session.security.php)
