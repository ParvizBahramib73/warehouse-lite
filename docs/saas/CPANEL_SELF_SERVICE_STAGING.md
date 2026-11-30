# راه‌اندازی staging بدون تیکت پشتیبانی · cPanel self-service

**هدف:** ایجاد یک محیط آزمایشی مستقل برای Anbar با امکانات خود cPanel؛ بدون تغییر دو دامنهٔ زنده و بدون نیاز به پشتیبانی، تا جایی که قابلیت‌های حساب اجازه می‌دهند.

**مرز ایمنی:** این راهنما فقط محیط staging را ایجاد می‌کند. آن را به production تبدیل نکنید. هیچ migration یا restore کل حساب اجرا نشود. دیتابیس staging خالی است و IndexedDB قدیمی علی نباید خوانده، منتقل، تغییر یا حذف شود.

## چرا ممیزی قبلی BLOCKED شد؟

ممیزی قبلی فقط‌خواندنی بود و وجود staging از قبل را جست‌وجو کرد. پیدا نکردن staging از قبل، ثابت نمی‌کند cPanel امکان ساخت آن را ندارد. cPanel معمولاً ابزارهای self-service برای ساخت domain/subdomain، docroot جدا، دیتابیس، کاربر، حفاظت پوشه و انتخاب PHP دارد؛ ممکن است هرکدام در Feature Manager سرویس غیرفعال شده باشند. ابتدا خود UI حساب را امتحان می‌کنیم. فقط اگر یک ابزار واقعاً غایب یا با خطا رد شد، همان قابلیت خاص نیازمند پشتیبانی خواهد بود.

## معماری پیشنهادی staging

| جزء | مقدار |
|---|---|
| Hostname | `staging-anbar.parvizbahrami.ir` |
| Document root | یک مسیر جدید و مستقل در home؛ هرگز docroot دو سایت فعلی را share نکند |
| PHP | PHP 8.4 فقط برای staging |
| Database | دیتابیس خالی مجزا، با پیشوند خود cPanel |
| Web access | HTTPS و Directory Privacy (HTTP Basic Auth) |
| Private config/reports | پوشهٔ مجزا در home، بیرون تمام docrootها، mode `0700` |
| Data | فقط fixture ساختگی؛ بدون دادهٔ واقعی و بدون import IndexedDB |

این subdomain یک origin جدا می‌سازد؛ در نتیجه Service Worker اپ زنده روی آن scope ندارد.

## مرحله ۰ — ثبت وضعیت پیش از هر تغییر

1. در cPanel وارد **Domains** شو و فقط مشاهده کن که دکمهٔ **Create A New Domain** موجود است یا نه.
2. در **Zone Editor** ببین DNS دامنه توسط همین cPanel مدیریت می‌شود یا خیر؛ هیچ رکورد موجود را ویرایش یا حذف نکن.
3. از صفحهٔ **General Information** یا **Shared IP Address** مقدار IP هاست را یادداشت کن؛ این مقدار محرمانه نیست، اما در گزارش عمومی لازم نیست.
4. از **MultiPHP Manager** تنظیم فعلی هر دو دامنهٔ زنده را یادداشت کن. فعلاً چیزی را تغییر نده.
5. اگر ابزار Domains در دسترس نیست یا cPanel می‌گوید سقف دامنه پر است، توقف کن و فقط همان پیام را گزارش بده. هنوز هیچ تغییر تولیدی انجام نشده است.

## مرحله ۱ — ساخت subdomain و docroot مستقل

در cPanel:

1. **Domains → Create A New Domain** را باز کن.
2. در Domain بنویس: `staging-anbar.parvizbahrami.ir`.
3. گزینهٔ **Share document root** را حتماً خاموش/تیک آن را بردار.
4. یک document root جدید انتخاب کن. اگر cPanel مسیر سفارشی می‌پذیرد، از مسیر مجزا مانند `/home/CPANEL_USER/staging-anbar/public` استفاده کن. مقدار `CPANEL_USER` فقط نمونه است؛ نام واقعی حساب را از cPanel جایگزین کن.
5. مسیر نباید `public_html`، `public_html/anbar` یا مسیر مشترک سایت شخصی باشد.
6. Domain را ایجاد کن و سپس فهرست Domains را دوباره بخوان. docroot واقعی را ثبت کن.

اگر گزینهٔ share document root فعال بماند، یا cPanel مسیر مستقل را نپذیرد، ادامه نده.

## مرحله ۲ — DNS فقط برای hostname جدید

ابتدا بررسی کن آیا cPanel هنگام ساخت domain رکورد DNS را خودکار ایجاد کرده است.

- اگر رکورد A برای `staging-anbar` به IP همین هاست ایجاد شده، دوباره رکورد نساز.
- اگر DNS zone در همین cPanel مدیریت می‌شود و رکورد وجود ندارد، **Zone Editor → Manage → Add Record → A** را باز کن و فقط رکورد جدید `staging-anbar` را به IP فعلی هاست اضافه کن.
- اگر nameserver دامنه در پنل دیگری مدیریت می‌شود، همین یک رکورد A را در همان DNS provider بساز؛ nameserverها را تغییر نده.
- هیچ رکورد `@ / parvizbahrami.ir / anbar` را تغییر نده.

پس از resolve شدن hostname به هاست، SSL آن را صادر کن.

## مرحله ۳ — SSL و قفل staging

1. در **SSL/TLS Status** یا **SSL/TLS Certificates**، فقط hostname جدید را بررسی و در صورت نیاز AutoSSL/Let's Encrypt را برای همان hostname اجرا کن.
2. قبل از ادامه، HTTPS معتبر را در مرورگر تأیید کن.
3. سپس **Security → Directory Privacy** را باز کن و docroot staging را password-protect کن.
4. نام کاربری/رمز Basic Auth باید تصادفی و جدا از حساب کاربری SaaS باشد.
5. در پنجرهٔ Incognito بدون رمز درخواست بفرست؛ انتظار پاسخ احراز هویت `401` است و نباید محتوای سایت یا فایل staging دیده شود.
6. اگر LiteSpeed به‌جای challenge پاسخ 404 داد، حفاظت را خاموش نکن. این رفتار در برخی تنظیمات LiteSpeed/cPanel ممکن است؛ خطای 401 را طبق راهنمای cPanel با یک `401.html` ساده در docroot staging تنظیم و دوباره آزمایش کن. صفحهٔ 401 نباید حاوی دادهٔ حساس باشد.

**ترتیب مهم:** SSL را قبل از فعال‌کردن Directory Privacy صادر کن تا challenge صدور گواهی به مشکل نخورد.

## مرحله ۴ — PHP فقط برای staging

1. در **Software → MultiPHP Manager** فقط ردیف `staging-anbar.parvizbahrami.ir` را انتخاب کن.
2. نسخهٔ `ea-php84` را برای همین hostname انتخاب کن و Apply بزن.
3. دو دامنهٔ زنده را انتخاب نکن. PHP آن‌ها باید دست‌نخورده بماند.
4. در **MultiPHP INI Editor**، اگر لازم بود تنظیمات فقط hostname staging را مشاهده/تنظیم کن؛ ابتدا مقادیر فعلی را ثبت کن.
5. هیچ handler دستی در `.htaccess` دامنه‌های زنده اضافه نکن. MultiPHP Manager ابزار دامنه‌محور cPanel است.
6. فعال بودن افزونه‌ها را از روی فهرست UI فرض نکن؛ بعداً runtime probe واقعی PHP Web و CLI آن را اثبات می‌کند.

## مرحله ۵ — پوشهٔ خصوصی

در File Manager به home account برو، نه به public_html.

1. یک پوشه مانند `anbar-private` بساز.
2. داخل آن `staging` بساز.
3. مسیر نهایی باید بیرون **تمام** docrootهای حساب باشد؛ برای نمونه `/home/CPANEL_USER/anbar-private/staging`.
4. Permission پوشهٔ staging را `0700` قرار بده.
5. این پوشه نباید زیر subdomain یا public_html باشد. هیچ فایل config، رمز، dump یا گزارش خصوصی را داخل docroot نگذار.
6. اگر File Manager اجازهٔ ساخت/تغییر permission نداد، آن مرحله را BLOCKED گزارش کن؛ permission را بازتر نکن.

## مرحله ۶ — دیتابیس staging خالی

در **Databases → Database Wizard**:

1. دیتابیس جدید با نامی مانند `anbar_stage` بساز؛ cPanel ممکن است prefix حساب را خودکار اضافه کند.
2. یک کاربر مستقل مانند `anbar_probe` بساز و رمز قوی تولیدشده توسط Password Generator را در password manager نگه دار.
3. کاربر را فقط به همین دیتابیس متصل کن و برای مرحلهٔ بررسی اولیه فقط `SELECT` را بده؛ از ALL PRIVILEGES برای کاربر probe استفاده نکن.
4. دیتابیس باید خالی بماند. هیچ جدول، fixture، dump یا دادهٔ علی را import نکن.
5. نام واقعی DB، username یا password را در GitHub، اسکرین‌شات عمومی یا چت نفرست.

برای migrationهای بعدی، کاربر DDL جداگانه با مجوز محدود به همین دیتابیس staging ساخته می‌شود. کاربر runtime نیز جدا و با حداقل مجوزهای تأییدشده خواهد بود. این سه نقش را یکی نکن.

## مرحله ۷ — PHP CLI و Cron

- اگر cPanel Terminal فعال است، ابتدا فقط نسخهٔ CLI را با `/usr/bin/php -v` مشاهده کن؛ مسیر اعلام‌شدهٔ میزبان را نسخهٔ 8.4 فرض نکن.
- اگر Terminal فعال نیست، فعلاً cron نساز. پس از تأیید docroot، PHP و private path، یک job موقتِ غیرحساس و کوتاه برای probe ساخته و بلافاصله پس از دریافت گزارش حذف می‌شود.
- مسیر cron باید PHP 8.4 واقعی باشد. مسیر اعلام‌شدهٔ `/usr/bin/php` فقط host-reported است.
- برای این مرحله هیچ job دائمی، migration یا ایمیل واقعی تنظیم نکن.

## معیار پایان self-service provisioning

وقتی موارد زیر برقرار شدند، بدون تیکت پشتیبانی می‌توانیم G0 staging را ادامه دهیم:

- [ ] hostname مستقل ساخته شده و DNS آن به هاست resolve می‌شود.
- [ ] docroot مستقل و غیرمشترک تأیید شده است.
- [ ] SSL معتبر و HTTPS فعال است.
- [ ] درخواست ناشناس با Basic Auth در سطح وب‌سرور رد می‌شود.
- [ ] PHP 8.4 فقط برای staging انتخاب شده است.
- [ ] پوشهٔ خصوصی بیرون تمام docrootها با mode `0700` موجود است.
- [ ] دیتابیس staging خالی و user probe فقط SELECT دارد.
- [ ] مسیر PHP CLI 8.4 واقعی شناسایی شده است.

پس از آن، ابزارهای موجود در `backend/ops/` را اجرا می‌کنیم. هیچ‌کدام از آزمون‌های CI نباید با credentialهای CI روی cPanel اجرا شوند.

## اگر یک قابلیت در cPanel غیرفعال بود

فقط همان مورد را جداگانه تصمیم‌گیری می‌کنیم:

| قابلیت غایب | جایگزین/اقدام |
|---|---|
| Create Domain یا سهمیهٔ subdomain | ابتدا امکان ساخت subdomain در کنترل‌پنل DNS/هاست را بررسی؛ اگر Feature Manager آن را بسته، فقط همان مورد به پشتیبانی نیاز دارد. |
| Zone Editor | رکورد A را در DNS provider فعلی دامنه اضافه کن؛ nameserver را تغییر نده. |
| AutoSSL | بررسی کن آیا گواهی موجود wildcard/subdomain را پوشش می‌دهد؛ در غیر این صورت فقط صدور گواهی برای hostname staging لازم است. |
| Directory Privacy | از قفل وب‌سرور معادل یا allowlist دسترسی استفاده کن؛ صرفاً login داخل PHP کافی نیست. اگر هیچ‌کدام ممکن نبود، staging عمومی نکن. |
| MultiPHP Manager | اگر PHP 8.4 برای دامنه قابل انتخاب نیست، همین قابلیت نیاز به میزبان دارد؛ handler دستی را حدس نزن. |
| MySQL Database Wizard | اگر ساخت DB/user از UI ممکن نیست، همان قابلیت محدود را درخواست کن؛ از DB production برای تست استفاده نکن. |
| Private path/open_basedir | از مسیرهای عمومی یا chmod بازتر استفاده نکن؛ تا تعیین مسیر امن، Web probe و secrets متوقف بمانند. |
| Cron/Terminal | برای probe اولیه ممکن است اجرای CLI از Cron موقت استفاده شود؛ اگر هر دو غایب‌اند، فقط تست cron/CLI می‌ماند BLOCKED و توسعهٔ محلی ادامه می‌یابد. |

## یادآوری

این staging روی همان حساب میزبانی قرار می‌گیرد و برای آزمون کنترل‌شده مناسب است؛ جداسازی کامل زیرساختی از سایت شخصی ایجاد نمی‌کند. اگر بعدها نیاز به تست restore کل حساب، بار سنگین یا دادهٔ حساس واقعی داشتیم، آن تست باید روی محیط/حساب جدا باشد. بازیابی کل حساب میهن‌وب‌هاست هرگز روش rollback اپلیکیشن نیست.
