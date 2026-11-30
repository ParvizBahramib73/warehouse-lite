# ADR 001 · میزبان و بک‌اند انبار من

**وضعیت** · پیشنهاد برای بازبینی G1. گیت G0 برای راه‌اندازی بک‌اند باز است.

**خط مبنا** · ممیزی تولید ۳۰ نوامبر ۲۰۲۶، Anbar زنده v0.2.7، سورس پایه `8639dd37fe58bc808cb0a290b5dab6a190f5bab3`.

## تصمیم

PHP 8.4 + PDO_MYSQL + MySQL 8.0/InnoDB روی سرویس فعلی میهن‌وب‌هاست، هدف پایلوت محدود است. API کاربر هم‌مبدأ با PWA خواهد بود. هر جدول تراکنشی باید صریحاً `ENGINE=InnoDB` داشته باشد. گزینهٔ فعلی موجب انتشار خودکار، تغییر PHP یا ایجاد دیتابیس نمی‌شود. اگر قابلیت اتصال، بازیابی، ظرفیت یا شبکهٔ خروجی در G0/G4 تأیید نشود، همین طرح PHP/MySQL روی میزبان جدا ارزیابی شود. Node.js/SQLite فعلی prototype است. پشتیبانی از فرایند Node پایدار در این حساب تأیید نشده و schema فعلی آن یک نسخهٔ کامل دادهٔ کاربر را در snapshot نگه می‌دارد. از پنل فعلی می‌توان برای طراحی رابط و قرارداد استفاده کرد.

## شواهد فقط‌خواندنی G0

| مورد | نتیجه | وضعیت |
|---|---|---|
| PHP وب Anbar | MultiPHP Manager و INI Editor نسبت‌دادن `ea-php81 (Inherited/Outdated)` را نشان دادند. PHP 8.4 در فهرست قابل انتخاب است. ستون PHP-FPM برای Anbar فعال نبود. handler و نسخهٔ patch مؤثر PHP 8.4 وب اثبات نشده‌اند | انتساب فعلی VERIFIED · هدف NOT VERIFIED |
| افزونه‌ها | PDO، pdo_mysql، OpenSSL، sodium، mbstring، intl، curl، fileinfo و session برای SAPI وب 8.4 از UI قابل تأیید نبودند | NOT VERIFIED |
| محدودیت‌های PHP | Basic Mode دامنه Anbar برای انتساب فعلی: `memory_limit=280M`، `max_execution_time=60`، `max_input_time=60`، `max_input_vars=1000`، `upload_max_filesize=100M`، `post_max_size=100M`، `file_uploads=On`، `allow_url_fopen=On`، `display_errors=On`. `session.gc_maxlifetime=1440` ثانیه و مسیر session مربوط به ea-php81 نمایش داده شد. مقادیر مؤثر HTTP، تنظیمات session cookie و مقادیر PHP 8.4 معلوم نیستند | نمایش INI فعلی VERIFIED · مقادیر اجرایی 8.4 NOT VERIFIED |
| دسترسی خصوصی | پوشه‌های account home بالای `public_html` قبلاً در File Manager مشاهده شدند. محدودیت `open_basedir`، UID handler، مجوز مؤثر خواندن/نوشتن و ایزوله‌بودن مسیر برای PHP 8.4 نامعلوم است | NOT VERIFIED |
| MySQL | phpMyAdmin: `8.0.46-cll-lve`، `max_connections=151`، `max_user_connections=0` در نمای متغیرهای سرور، `max_allowed_packet=268435456`، `wait_timeout=28800`، `innodb_flush_log_at_trx_commit=1`، `log_bin=OFF`. default engine **MyISAM** است و Engines وجود InnoDB را تأیید کرد | متغیرهای مشاهده‌شده VERIFIED · سقف مؤثر account/user، DB quota و اتصال PDO NOT VERIFIED |
| Cron/CLI | Cron Jobs پیش‌تنظیم هر دقیقه، نمونهٔ `/usr/local/bin/php` و الگوی `/usr/local/bin/ea-phpXX` را نشان داد. حداقل اجرایی سرویس، مسیر واقعی 8.4 و افزونه‌های CLI تأیید نشده‌اند | UI VERIFIED · اجرا NOT VERIFIED |
| شبکهٔ خروجی PHP | `allow_url_fopen` از روی INI خوانده شد. دسترسی واقعی DNS و TLS خروجی از محیط PHP/Web یا Cron تأیید نشده است | NOT VERIFIED |
| بکاپ میزبان | Backup صفحهٔ بازیابی دیتابیس دارد و Account Backups هیچ بکاپ خودکار در دسترس نشان نداد. retention، off-site، SLA و restore واقعی DB تأیید نشده‌اند. `log_bin=OFF` در نمای MySQL است، بنابراین PITR میزبان مبنای طراحی نیست | UI VERIFIED · قابلیت عملی NOT VERIFIED |
| سرویس و سقف | فروشنده «هاست سی پنل ایران – هاست دو گیگابایت سی پنل ایران» نشان داد. snapshot ممیزی cPanel: حدود ۱٫۹۵ GB فضای قابل استفاده، RAM ۲ GB، CPU ۱۰۰٪، I/O ۱۶ MB/s، EP ۶۰ و NPROC ۱۵۰. SKU «Plan 4»، inode و سقف‌های DB/CGI حساب معلوم نیستند | عنوان و سقف‌های نمایش داده‌شده VERIFIED · SKU و حدود عملی NOT VERIFIED |

`max_user_connections=0` مقدار global مشاهده‌شده است. سقف حساب/کاربر، کنترل CloudLinux، سهم هر اپ و SLA را از آن استنتاج نکنید. اتصال SSL در صفحهٔ phpMyAdmin برای همان اتصال نمایش داده نشد. اگر میزبان DB محلی است، socket/شبکهٔ خصوصی و مجوز حداقلی لازم است. هر اتصال TCP غیرمحلی باید اعتبار گواهی را بررسی کند. در PHP تولید `display_errors` خاموش و error logging خصوصی الزامی است. [راهنمای INI سی‌پنل](https://docs.cpanel.net/cpanel/software/multiphp-ini-editor-for-cpanel/) · [PDO_MYSQL](https://www.php.net/manual/en/ref.pdo-mysql.php)

## شرط بستن گیت

پاسخ مکتوب میزبان دربارهٔ موارد باز، سپس تأیید با آزمون staging دارای مجوز برای PHP 8.4 وب، PDO/InnoDB، مسیر خصوصی، PHP CLI/Cron، DNS/TLS خروجی و backup/restore لازم است. در این مرحله هیچ تنظیمی اعمال، probe روی هاست اجرا، یا DB/user ایجاد نشده است. طرح استاندارد داخلی Personal Product Studio در منابعی که ممیزی قبلی توانست بررسی کند در دسترس نبود. تصمیم‌های امنیت، داده و release در این پوشه بر اساس شرح کار و شواهد فعلی‌اند.
