# احراز هویت و امنیت مستاجر

## مسیر هویت و نشست

ثبت‌نام با ایمیل یا کانال مصوب و قابل دسترسی در ایران، تأیید با توکن کوتاه‌عمر و یک‌بارمصرف، پاسخ غیرشمارش‌پذیر و rate limit بر مبنای identity، IP مورد اعتماد و دستگاه. recovery فقط برای نشانی verified، با reset یک‌بارمصرف، revoke همهٔ نشست‌های قبلی و اعلان به مالک. رمز عبور با `password_hash` و Argon2id پس از benchmark محیط واقعی. اگر Argon2id در دسترس نبود، policy و هزینهٔ جایگزین باید در بازبینی امنیتی تعیین شود. rehash هنگام ورود در صورت تغییر policy.

توکن session opaque با entropy کافی. فقط digest در DB. در TLS، cookie نام مستقل برای PWA و Admin و `Secure`، `HttpOnly`، `SameSite` و host-only. نشست پس از ورود، MFA، تعویض tenant یا ارتقای نقش بچرخد. TTL مطلق، idle timeout، چرخش و revoke در سرور. هر write با CSRF token و Origin معتبر، و درخواست بدون context یا عضویت رد شود. بعد از خروج، cache tenant به‌صورت منطقی قفل شود و token در localStorage نگهداری نشود. تنظیمات cookie پیش‌فرض میزبان جایگزین این قرارداد نیست.

## مجوز داده

tenant فعال از session استخراج و روی هر درخواست، state عضویت و قابلیت entitlement بررسی شود. هر repository فقط tenant context معتبر بپذیرد و همهٔ SQLهای کاربر predicate tenant و binding پارامتر داشته باشند. FK مرکب گیت ثانویه است. `tenant_id` در payload نشانی منبع احراز نیست. سیاست deny-by-default شامل read، list، count، export، attachment، background job، sync/replay و audit است. نقش‌های tenant مثل owner/operator/reader از platform support جدا باشند. endpoint خارج scope با پیام عمومی پاسخ دهد.

برای کاربر unverified، ضبط بازیابی، دعوت یا فروش مجاز نشود. trial با claim یکتا و زمان سرور، paid با تاریخ، gift با مجوز، revoke فوری در API. در replay ابتدا actor و دسترسی tenant را بررسی کنید و سپس نتیجهٔ idempotent را بدهید. logout یا revoke دستگاه، پیش‌نویس‌های محلی را وارد حساب دیگر نمی‌کند. بدون تأیید موفق entitlement در سرور، مالی نهایی نمی‌شود.

## امنیت اجرای وب

CORS در API هم‌مبدأ خاموش باشد. اگر Admin origin مستقل شد، ارتباط همان origin Admin با PHP اختصاصی یا reverse proxy با route مستقل باشد. هیچ wildcard به همراه credential. DTO allowlist، محدودیت اندازه، version و نوع، خروجی context-aware و CSP. routeهای auth/admin/API و پاسخ خصوصی خارج Cache Storage. فیلد فایل عمومی از مسیر اجرا جدا، MIME و اندازه در سرور بررسی و هر read مجوزدار باشد. production خطای جزئی به کلاینت نشان ندهد. لاگ بدون header رمز، token، گیرندهٔ کامل، فایل یا body. واسط MySQL با کاربر محدود TCP معتبر یا socket خصوصی و مجوز تفکیک‌شده برای migration و backup.

آزمون پذیرش شامل cross-tenant ID/فهرست/خروجی، CSRF/CORS، revoke همزمان، session fixation، replay MFA، محدودیت login پشت proxy، entitlement، scope فایل، و جلوگیری از ظاهرشدن دادهٔ tenant دیگر در PWA و audit است. [مستندات امنیت Session در PHP](https://www.php.net/manual/en/session.security.php)
