# شواهد اجرای G2-A · زیربنای PHP/MySQL

تاریخ: ۳۰ نوامبر ۲۰۲۶. دامنهٔ این گزارش پیاده‌سازی مستقل و دادهٔ مصنوعی در [PR شمارهٔ ۸](https://github.com/ParvizBahramib73/warehouse-lite/pull/8) است. PR روی شاخهٔ طراحی G1 قرار دارد و Draft می‌ماند. هیچ deploy، تغییر PHP/DNS/SSL هاست، ساخت دیتابیس تولید یا دسترسی به IndexedDB کاربر انجام نشده است.

## اجرای ثبت‌شدهٔ MySQL واقعی

- Source commit: `46bc33f382ee9f2f3d4f90f846316652eed6e76e`.
- G1 base: `8de8d4ab7016afc267744a4bd70d360f485ed06d`.
- PR merge commit آزموده‌شده: `0377290aabac90abb19959bae95330f093131268`.
- [GitHub Actions run 46475410227](https://github.com/ParvizBahramib73/warehouse-lite/actions/runs/46475410227)، job `142048154789`، نتیجه `success`.
- محیط: Ubuntu 24.04، PHP 8.4.28، MySQL 8.0.46، Node 22.23.5.
- زمان ثبت خروجی suiteها: ۳۰ نوامبر ۲۰۲۶، ساعت ۱۷:۳۸ UTC، برابر با ۲۱:۰۸ تهران.
- MySQL داخل CI مستقل و دورریختنی بود. موتور پیش‌فرض همان سرور آزمایشی عمداً MyISAM شد تا الزام صریح InnoDB اثبات شود. این تنظیم روی هاست مالک اجرا نشد.

| بررسی | نتیجهٔ اجرا | چه چیزی اثبات شد |
|---|---|---|
| PHP syntax | موفق | فایل‌های PHP موجود در commit آزموده‌شده parse شدند |
| fixtureهای دامنهٔ PHP | ۶۳/۶۳ | حساب صحیح ریال/مقدار، FEFO، سهم هزینه و قواعد ثابت انتخاب‌شده |
| CLI runtime probe | موفق | allowlist خروجی، opt-in نوشتن، مرز مسیر، mode خصوصی، lock و cleanup |
| template وب موقت | ۵۶/۵۶ | رد درخواست نامعتبر، محدودیت مسیر/زمان/مجوز و گزارش خصوصی؛ با state مصنوعی وب‌سرور |
| migration | ۱۸/۱۸؛ ۶۰ جدول | InnoDB، قفل migration، checksum، ادامه پس از checkpoint و توقف در drift/حالت مبهم DDL |
| tenant/تراکنش/رقابت | ۱۲۰/۱۲۰ | دو tenant مصنوعی، FK مرکب، rollback کامل، idempotency، انقضای دسترسی، journal/projection و دو process مستقلِ هم‌پوشان |
| مجوز کاربر runtime | ۴۰/۴۰ | ثبت مجاز با حساب واقعاً محدود و رد تغییر/حذف سوابق، خواندن ایمیل/هش رمز و دسترسی ممتاز |
| خالی‌بودن مقصد restore | ۲/۲ | مقصد جدا و خالی پیش از import |
| dump/restore مستقل | ۱۳۴/۱۳۴ | schema/engine، شمارش و digest داده‌های همهٔ جدول‌ها، binary/JSON و تطبیق موجودی هر دو tenant |
| آزمون‌های JS ریشه | ۱۰۶/۱۰۶ | ۶۷ آزمون قبلی و ۳۹ آزمون parity/MemoryDb جدید |
| preview | ۱۵/۱۵ | regression پیش‌نمایش |
| build ریشه و preview | هر دو موفق | ساخت بستهٔ فعلی؛ backend وارد allowlist بستهٔ PWA نشده است |

تعدادهای بالا بعضاً assertion و بعضاً test case هستند؛ با هم به‌عنوان یک شمار کل جمع نمی‌شوند. D01–D20 به fixture و معیار پذیرش وصل شده‌اند؛ این به معنای وجود handler کامل همهٔ عملیات آن قواعد نیست.

## بررسی تکمیلی ابزار وب

در همان روز، `backend/ops/tests/staging-web-probe-test.py` با PHP 8.4.28 هم محلی و هم در CI بالا اجرا شد: **۵۶ assertion موفق در هر اجرا**. template غیرفعال پیش‌فرض، رد method/token/هویت/زمان نامعتبر، محدودیت مسیر و mode، نبود write در درخواست ردشده، گزارش خصوصی، cleanup و عدم بازنویسی گزارش قبلی بررسی شدند.

TLS و `REMOTE_USER` در این تست state مصنوعی router خصوصی بودند. این شاهد، احراز وب‌سرور، HTTPS یا PHP واقعی cPanel را اثبات نمی‌کند. template فقط برای اجرای موقت طبق [runbook هاست](HOSTING_STAGING_RUNBOOK.md) آماده است.

## روش restore و مرز ادعا

CI از `anbar_test_integration` با `--single-transaction` و بدون DDL همزمان dump گرفت و فقط به `anbar_test_restore` خالی import کرد. dump مصنوعی با mode خصوصی در runner قرار گرفت و پس از گام آزمون حذف شد. مقایسه شامل fingerprint ساختار، دادهٔ دودویی/JSON بدون تبدیل زیان‌بار و reconciliation دو tenant بود.

این نتیجه **restore واقعی میزبان، مقصد خارج از هاست، رمزگذاری، زمان‌بندی، retention یا دستیابی به RPO/RTO را تأیید نمی‌کند**. suiteهای محافظت‌شدهٔ `anbar_test_*` اسکریپت provisioning حساب cPanel نیستند؛ guard آن‌ها برای نام دارای پیشوند حساب حذف نمی‌شود.

## اصلاح‌هایی که اجرای واقعی آشکار کرد

- context مربوط به service port در job environment معتبر نبود؛ پورت ثابت و مستقل CI جایگزین شد.
- نام ستون `last_value` در query شماره‌گذاری فاکتور نیاز به quote داشت؛ اصلاح شد و suite کامل تراکنش/رقابت پس از آن گذشت.
- lint pipeline به وجود `rg` در runner تکیه داشت؛ به `find` و shell fail-closed تغییر یافت تا نبود ابزار باعث موفقیت کاذب نشود.

## مرزهای باقی‌مانده

1. auth مرورگر، ارسال ایمیل، MFA، session/CSRF/origin، Admin و تمام ۸۷ عملیات OpenAPI هنوز پیاده‌سازی کامل نشده‌اند. `TenantContext` فقط هویت از پیش احرازشده می‌پذیرد؛ خودش login نیست. تنها route عمومی health غیرحساس است.
2. خرید/فروش داخلی، اثبات محدود تراکنش است. قیمت فروش این مرحله از catalog می‌آید؛ قیمت توافقی/تخفیف legacy و مجوز آن پیش از اتصال API باید تکمیل شود. receipt بعدی، return، transition چک، اصلاح/ابطال، If-Match/version، outbox/sync و اتصال PWA باقی‌اند.
3. D06 عمداً rounding مستقل هزینهٔ legacy را حفظ می‌کند؛ تغییر سیاست مالی پنهان انجام نشده است. دادهٔ تجاری تولید از صفر آغاز می‌شود و importer دادهٔ آزمایشی علی وجود ندارد.
4. [شواهد هاست](HOSTING_EVIDENCE.md) پاسخ پشتیبانی را از مشاهدهٔ واقعی جدا می‌کند. وب/CLI/cron واقعی، بسط‌های PHP شامل bcmath، مسیر خصوصی، PDO، egress، منابع و بازیابی مستقل staging همچنان نیاز به شاهد دارند.
5. اجرای MySQL در sandbox محلی به‌علت محدودیت socket ممکن نشد؛ موفقیت MySQL این گزارش از GitHub Actions است. از این محدودیت برای ادعای آزمون محلی یا دورزدن محیط استفاده نشده است.

شرح قابلیت‌ها و محدودیت‌ها: [backend/README.md](../../backend/README.md). مراحل بعدیِ وابسته به cPanel: [HOSTING_STAGING_RUNBOOK.md](HOSTING_STAGING_RUNBOOK.md).
