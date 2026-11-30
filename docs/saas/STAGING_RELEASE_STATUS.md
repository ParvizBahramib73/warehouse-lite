# وضعیت شاخهٔ staging انبار من

مبنای شاخهٔ `feature/saas-staging-release`، نسخهٔ `0.2.9` با master ثبت‌شدهٔ `8639dd37fe58bc808cb0a290b5dab6a190f5bab3` و زیربنای PR ۸ است. بستهٔ ساخته‌شده با `npm run build:staging-candidate` برای بازبینی است. بخش `public` پوستهٔ PWA و بخش `private` فایل‌های PHP و migration را دارد. `manifest.json` برای هر فایل SHA-256 و برای مبنای ساخت SHA کامیت را ثبت می‌کند.

## پوشش API

`node scripts/api-coverage.mjs` فهرست کامل عملیات OpenAPI و انطباق method/path و operationId را با رجیستری برنامه گزارش می‌کند. در ویندوز می‌توان مسیر باینری را در `ANBAR_PHP` تعیین کرد. `--require-complete` هنگام وجود عملیات پیاده‌سازی‌نشده وضعیت غیرصفر می‌دهد.

| عملیات | مسیر | شاهد آزمون |
|---|---|---|
| `infra_health` | `GET /api/v1/health` | اجرا بدون DB |
| `infra_readiness` | `GET /api/v1/ready` | دیتابیس خالی، migration فعلی و checksum ناسازگار |
| `auth_login` | `POST /api/v1/auth/login` | کاربر تأییدشده، خطای یکسان، cookie امن، Origin، محدودیت نرخ و چرخش توکن |
| `auth_me` | `GET /api/v1/auth/me` | دادهٔ هویت و عضویت همان کاربر، انقضای idle، مشاهدهٔ دو هویت مصنوعی |
| `auth_logout` | `POST /api/v1/auth/logout` | CSRF، لغو نشست و انقضای cookie |

پوشش فعلی ۵ از ۸۹ عملیات است. ۸۴ عملیات در گزارش ماشینی پیاده‌سازی‌نشده‌اند. نشست فعلی اختیار انتخاب tenant یا مجوز عملیات تجاری ندارد. تبادل نشست Admin و کاربر، ثبت‌نام، فراموشی رمز، ارسال واقعی ایمیل، تیم‌ها، دستگاه‌ها، همگام‌سازی، API تجاری، اشتراک، Super Admin و پشتیبانی مجاز در ادامهٔ کار نیازمند پیاده‌سازی و آزمون هستند.

## شواهد هاست در ۳۰ نوامبر ۲۰۲۶

- `VERIFIED` دامنهٔ جدا، DNS، اتصال TLS معتبر و docroot جدا برای `staging-anbar.parvizbahrami.ir` ایجاد شدند. `/admin/` و `/api/v1/health` قبل از استقرار به درخواست ناشناس `401` با challenge `Basic` و هدر `X-Robots-Tag: noindex, nofollow` پاسخ دادند. ریشهٔ خالی `403` بود. cPanel اجبار HTTPS را روشن نشان داد و درخواست آزمایشی HTTP بیرونی `403` داد.
- `VERIFIED` MultiPHP برای staging خانوادهٔ `ea-php84` و برای دو دامنهٔ زنده `ea-php81` موروثی را نشان داد. هر دو سایت زنده پس از تغییرات staging پاسخ `200` دادند.
- `FAILED` cron واقعی در `21:03:01 UTC` نشان داد `/usr/bin/php` در محیط job پیدا نمی‌شود، پیش‌فرض cPanel PHP `8.1.35` است و باینری نسخه‌دار PHP `8.4.28` با SAPI `cli` دارد. PDO، pdo_mysql، OpenSSL، mbstring، intl، curl، fileinfo، session، bcmath و Argon2id فعال بودند. `sodium` در هر دو باینری غیرفعال بود. در اجرای 8.4، open_basedir در CLI تنظیم نشده بود. آزمون پوشهٔ خصوصی، مالکیت، فایل 0600، قفل و cleanup گذشت. job حذف و فایل‌های موقت از مسیر فعال خارج شدند.
- `VERIFIED` phpMyAdmin روی دیتابیس خالی staging، `8.0.46-cll-lve`، MyISAM پیش‌فرض، `InnoDB TRANSACTIONS=YES` و `@@session.max_user_connections=0` را برای نشست خود نشان داد. برای اتصال PDO با حساب runtime و اعمال migration هنوز شاهد هاست وجود ندارد.
- `BLOCKED` در ابزارهای cPanel مشاهده‌شده کنترل نصب/فعال‌سازی sodium برای PHP 8.4 دیده نشد. نسخه و INI وب، اجرای دستی CLI و تست Web probe هنوز تأیید نشده‌اند.

## تصمیم استقرار و rollback

تا عبور از آزمون‌های محصول و امنیت و تأیید PHP وب و cron، بستهٔ بازبینی روی staging بارگذاری نمی‌شود. اطلاعات مجوزهای محدود، هویت‌های دیتابیس، bootstrap مالک، SMTP و مقصد بکاپ باید پیش از استقرار تکمیل شوند. برای استقرار آتی SHA و manifest فعال را نگه دارید، بستهٔ پیشین را بیرون docroot حفظ کنید و در rollback فایل‌های انتشار را به بستهٔ دارای checksum پیشین برگردانید. سازگاری schema با آن بسته را پیش از بازکردن دسترسی آزمون کنید و در صورت ناسازگاری، نوشته‌ها را متوقف و اصلاح forward انجام دهید. تمرین بازیابی فقط روی دیتابیس مستقل خالی انجام شود.
