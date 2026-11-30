# راهنمای قرارداد API

[OpenAPI 3.1](openapi.yaml) مرجع مسیر، عملیات، schema، header، مجوز و پاسخ است. [قواعد دامنه D01–D20](DOMAIN_RULES.md) مرجع محاسبه و معیار پذیرش‌اند. این قرارداد طراحی است و در میزبان هنوز endpointهای آن در دسترس نیستند.

## Context و امنیت

- API مشتری `/api/v1` و Admin `/admin/api/v1`. endpoint هویت مشتری `GET /api/v1/auth/me` است و هویت Admin از `GET /admin/api/v1/auth/me` می‌آید. `/me` بدون پیشوند وجود ندارد.
- Tenant فعال و member از نشست مشتری استخراج می‌شوند. انتخاب tenant با عضویت معتبر و چرخش cookie است. Admin به tenant صریح از مسیر و role/case/grant محدود می‌شود. درخواست فایل، فهرست، export و cursor نیز scope دارند.
- همهٔ writeهای مرورگر Origin دقیق با HTTPS دارند. write احراز‌شده همچنین CSRF همان realm. Admin login ابتدا challenge کوتاه و one-time می‌دهد. مرحلهٔ MFA به‌تنهایی پس از challenge معتبر cookie Admin صادر می‌کند. user step-up و Admin MFA step-up endpoint جدا دارند. پاسخ شخصی و auth/admin/API خارج Cache Storage و `no-store` هستند.
- سقف‌های اولیه در OpenAPI درج شده‌اند. سقف batch sync، ۵۰ فرمان و ۲۵۶ KiB است. `Retry-After` برای 429/503، سقف صفحه ۱۰۰. سقف‌ها در staging تأیید و روی ingress و backend اعمال شوند.

## تراکنش و کنترل همزمانی

مقدار canonical موجودی و پول IRR رشتهٔ صحیح‌اند. رشتهٔ مقدار ورودی مجازِ کیلو حداکثر سه رقم اعشار دارد. مبلغ، هزینه، قیمت پیشنهادی، بهای lot و مانده از سرور می‌آیند. قطعی‌کردن فروش stock و دفتر عملیاتی را یکجا ثبت می‌کند. خرید دسته‌ای برای check یک چک کل دسته می‌سازد. receipt می‌تواند unallocated باشد یا کامل به یک فاکتور همان مشتری تخصیص یابد. اعتباری که از مرجوعی ایجاد می‌شود خودبه‌خود به پول نقد یا پرداخت فاکتور دیگر تبدیل نمی‌شود. در خلاصهٔ credit، `available_credit_irr = max(0, -balance_irr)` است. `unallocated_receipts_irr` جمع دریافت‌های بی‌تخصیص و `linked_overpayment_irr` جمع مثبتِ مازاد دریافت تخصیص‌یافته و credit نسبت به مبلغ هر فاکتور است. دو رقم آخر اجزای توضیحی‌اند و الزاماً با اعتبار نهایی برابر نیستند.

فرمان مالی مستقیم `Idempotency-Key` دارد و sync همین ID را در هر item می‌فرستد. digest همان payload و نتیجه در commit ذخیره شود. replay همان payload پس از کنترل actor/scope، نتیجهٔ اول را می‌دهد. payload متفاوت با همان key برابر 409 است. mutation دارای `If-Match` به قوی‌ترین ETag منبع نیاز دارد؛ header غایب 428 و version قدیمی 409. برای مرجوعی نسخهٔ **aggregate فاکتور** لازم است. receipt متصل یا return موفق نسخهٔ aggregate را افزایش می‌دهد. receipt بدون فاکتور نسخهٔ آن را تغییر نمی‌دهد.

فرمان sync از همان use case و policy مستقیم استفاده می‌کند و برای return شناسهٔ invoice را از payload می‌گیرد. هر item تراکنش مستقل و نتیجهٔ applied/conflict/rejected/blocked دارد. cursor opaque به scope actor/tenant و schema متصل، ترتیب بر اساس commit sequence و expiry با 410 است. bootstrap در صفحهٔ آخر `resume_changes_cursor` می‌دهد. `next_page_cursor` فقط در صفحه‌های غیرنهایی مقدار دارد. هیچ snapshot backup کاربر جایگزین CRUD یا عملیات عادی sync نمی‌شود.

فرمان approval برای اصلاح مالی محصول خارج از حالت فعال v1 است تا مالک سیاست void/reversal/adjustment را تصویب کند. مسیر support edit فقط allowlist کاتالوگ و طرف حساب را تغییر می‌دهد. خواندن حساس به approval فعال، رضایت view و step-up نیاز دارد و قبل از پاسخ audit و اعلان را ثبت می‌کند. edit به رضایت و grant edit جدا نیاز دارد. owner مجاز tenant می‌تواند export نسخه‌دار را با step-up درخواست کند و دانلود کوتاه‌عمر یک‌بارمصرف در نشست همان owner انجام می‌شود.
