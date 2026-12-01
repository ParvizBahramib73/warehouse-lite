# وضعیت شاخهٔ staging انبار من

مبنای شاخهٔ `feature/saas-staging-release`، نسخهٔ `0.2.9` با master ثبت‌شدهٔ `8639dd37fe58bc808cb0a290b5dab6a190f5bab3` و زیربنای PR ۸ است. بستهٔ ساخته‌شده با `npm run build:staging-candidate` برای بازبینی است. بخش `public` پوستهٔ PWA و بخش `private` فایل‌های PHP و migration را دارد. `manifest.json` برای هر فایل SHA-256 و برای مبنای ساخت SHA کامیت را ثبت می‌کند.

## پوشش API

`node scripts/api-coverage.mjs` فهرست کامل عملیات OpenAPI و انطباق method/path و operationId را با رجیستری برنامه گزارش می‌کند. در ویندوز می‌توان مسیر باینری را در `ANBAR_PHP` تعیین کرد. `--require-complete` هنگام وجود عملیات پیاده‌سازی‌نشده وضعیت غیرصفر می‌دهد.

| عملیات | مسیر | شاهد آزمون |
|---|---|---|
| `infra_health` | `GET /api/v1/health` | اجرا بدون DB |
| `infra_readiness` | `GET /api/v1/ready` | دیتابیس خالی، migration فعلی و checksum ناسازگار |
| چرخهٔ هویت | `register`, `verify`, `verification-resend`, `recover`, `reset` زیر `/api/v1/auth/` | پاسخ عمومی، محدودیت نرخ، کد یک‌بارمصرف و انقضا، رقابت واقعی دو اتصال، Fake Mailer |
| نشست | `login`, `me`, `logout`, `tenant-selection`, `sessions`, `sessions/{session_id}/revoke` زیر `/api/v1/auth/` | Origin، CSRF، Argon2id، انقضا، cookie امن، چرخش، نشست مختص عضویت و لغو نشست |
| مستأجر و مالک | `POST /api/v1/tenants`, `GET /api/v1/tenants/members`, `POST /api/v1/tenants/members/{user_id}/revoke` | ایجاد idempotent دو مستأجر، نقش مالک، فهرست محدود و لغو عضو غیرمالک همراه لغو نشست همان مستأجر |
| دستگاه و اشتراک | `GET/POST /api/v1/devices`, `POST /api/v1/devices/{device_id}/revoke`, `GET /api/v1/subscriptions/current` | جداسازی، ثبت و لغو دستگاه و نشست وابسته، خواندن entitlement همان مستأجر |

پوشش فعلی ۲۰ از ۹۵ عملیات است. ۷۵ عملیات در گزارش ماشینی باقی مانده‌اند. دعوت و پذیرش عضو، همگام‌سازی، API تجاری، اعمال trial و تمدید، Super Admin و پشتیبانی مجاز در مراحل بعدی قرار دارند. Fake Mailer فقط آزمون transport را پوشش می‌دهد. ارسال و تحویل با SMTP واقعی روی staging جداگانه بررسی می‌شود.

بستهٔ بازبینی staging صفحهٔ `/account/` را برای جریان ثبت‌نام، تأیید ایمیل، بازیابی، نشست، کسب‌وکار، عضویت و دستگاه دارد. نسخهٔ عادی PWA از همان مسیر ساخت قبلی تولید می‌شود. حساب و پاسخ‌های API به فهرست cache آفلاین اضافه نشده‌اند. برای راه‌اندازی بسته از [راهنمای انتشار staging](STAGING_ACCOUNT_DEPLOYMENT.md) استفاده کنید.

## شواهد هاست در ۳۰ نوامبر ۲۰۲۶

- `VERIFIED` دامنهٔ جدا، DNS، اتصال TLS معتبر و docroot جدا برای `staging-anbar.parvizbahrami.ir` ایجاد شدند. `/admin/` و `/api/v1/health` قبل از استقرار به درخواست ناشناس `401` با challenge `Basic` و هدر `X-Robots-Tag: noindex, nofollow` پاسخ دادند. ریشهٔ خالی `403` بود. cPanel اجبار HTTPS را روشن نشان داد و درخواست آزمایشی HTTP بیرونی `403` داد.
- `VERIFIED` MultiPHP برای staging خانوادهٔ `ea-php84` و برای دو دامنهٔ زنده `ea-php81` موروثی را نشان داد. هر دو سایت زنده پس از تغییرات staging پاسخ `200` دادند.
- `FAILED` cron واقعی در `21:03:01 UTC` نشان داد `/usr/bin/php` در محیط job پیدا نمی‌شود، پیش‌فرض cPanel PHP `8.1.35` است و باینری نسخه‌دار PHP `8.4.28` با SAPI `cli` دارد. PDO، pdo_mysql، OpenSSL، mbstring، intl، curl، fileinfo، session، bcmath و Argon2id فعال بودند. `sodium` در هر دو باینری غیرفعال بود. در اجرای 8.4، open_basedir در CLI تنظیم نشده بود. آزمون پوشهٔ خصوصی، مالکیت، فایل 0600، قفل و cleanup گذشت. job حذف و فایل‌های موقت از مسیر فعال خارج شدند.
- `VERIFIED` phpMyAdmin روی دیتابیس خالی staging، `8.0.46-cll-lve`، MyISAM پیش‌فرض، `InnoDB TRANSACTIONS=YES` و `@@session.max_user_connections=0` را برای نشست خود نشان داد. برای اتصال PDO با حساب runtime و اعمال migration هنوز شاهد هاست وجود ندارد.
- `HOST-REPORTED` پاسخ تیکت اعلام کرد sodium روی سرویس اشتراکی قابل فعال‌سازی نیست. صف ایمیل اکنون از OpenSSL AES-256-GCM با nonce تصادفی و tag کامل استفاده می‌کند. خواندن صف قدیمی Secretbox همچنان در محیط دارای sodium ممکن است. بررسی جدید روی هاست باید AES-256-GCM را برای Web SAPI و PHP نسخه‌دار cron جداگانه اثبات کند.
- `PASSED` اجرای Cron در `2026-12-01 07:19:01 UTC` با PHP `8.4.28` و SAPI `cli`، حضور OpenSSL، غیرفعال‌بودن sodium، رمزنگاری/رمزگشایی AES-256-GCM و رد دست‌کاری را تأیید کرد. گزارش موقت خصوصی و job پس از بررسی جمع شدند. Web SAPI و ارسال واقعی ایمیل همچنان جداگانه نیاز به آزمون دارند.

## تصمیم استقرار و rollback

تا عبور از آزمون‌های محصول و امنیت و تأیید PHP وب و cron، بستهٔ بازبینی روی staging بارگذاری نمی‌شود. اطلاعات مجوزهای محدود، هویت‌های دیتابیس، bootstrap مالک، SMTP و مقصد بکاپ باید پیش از استقرار تکمیل شوند. برای استقرار آتی SHA و manifest فعال را نگه دارید، بستهٔ پیشین را بیرون docroot حفظ کنید و در rollback فایل‌های انتشار را به بستهٔ دارای checksum پیشین برگردانید. سازگاری schema با آن بسته را پیش از بازکردن دسترسی آزمون کنید و در صورت ناسازگاری، نوشته‌ها را متوقف و اصلاح forward انجام دهید. تمرین بازیابی فقط روی دیتابیس مستقل خالی انجام شود.
