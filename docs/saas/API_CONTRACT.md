# قرارداد پیشنهادی API

مسیر پایه `/api/v1`. HTTPS، JSON UTF-8، UTC ISO 8601، پول IRR و quantity decimal به شکل string. هیچ tenant ارسالی بدون membership پذیرفته نشود. یک tenant فعال از نشست و عضویت معتبر مشتق می‌شود. برای تعویض tenant نشست/نسخهٔ session عوض شود. خطا envelope ثابت `{error:{code,message,request_id,details}}` دارد. جزئیات فقط مجاز و بدون PII/secret است. احراز cookie میزبان‌محور + CSRF و Origin برای نوشتن. پاسخ شخصی `Cache-Control: no-store` و API خارج Service Worker باشد.

| مسیر | قرارداد و مجوز |
|---|---|
| `POST /auth/register`، `POST /auth/verify`، `POST /auth/login`، `POST /auth/recover`، `POST /auth/logout` | هویت verified، محدودسازی و پاسخ‌های غیرشمارش‌پذیر. امنیت session و CSRF طبق سند مربوط. `GET /me` عضویت، tenant فعال و entitlement فعلی را برمی‌گرداند. |
| `POST /auth/tenant-selection`، `GET /devices`، `POST /devices/{id}/revoke` | تعویض context با عضویت معتبر. revoke توکن/نشست دستگاه و توقف replay بعدی. |
| `GET/POST /products`، `/customers`، `/suppliers` و `GET/PATCH /{collection}/{id}` | cursor paging، فیلد صریح و role. PATCH با `If-Match` یا version قرارداد و archive صریح. خواندن cross-tenant با 404 عمومی. |
| `POST /purchases`، `POST /sales/drafts`، `POST /sales/{id}/finalize` | command idempotent. نتیجهٔ فروش نهایی با شماره فاکتور و version فقط بعد از commit. اعتبارسنجی موجودی، قیمت و lot سمت‌سرور. |
| `POST /payments`، `POST /cheques`، `POST /cheques/{id}/transitions`، `POST /returns`، `POST /financial-adjustments` | event/command با مرجع سند و دلیل. عدم PATCH سند قطعی. سقف پرداخت/مرجوعی، تراز مالی و permission دوباره بررسی شود. |
| `GET /inventory`، `GET /invoices/{id}`، `GET /invoices/{id}/payments` | pagination و read policy. سند از مدل مرکزی و نام/قیمت snapshotted ارائه شود. |
| `GET /subscriptions/current` | entitlement فعلی، زمان سرور، قابلیت‌های مجاز، تاریخ پایان؛ read/export هنگام انقضا مطابق سیاست. |
| `GET/POST /consents` | ledger رضایت، purpose مستقل، نسخهٔ notice و scope. revoke explicit با proof از نشست و CSRF. |
| `POST /sync/bootstrap`، `GET /sync/changes?cursor=…`، `POST /sync/operations`، `GET /sync/operations/{operation_id}` | context مصرف‌کننده scoped و consent sync. cursor امضاشده و مقید به tenant/user/schema. push ترتیب فرمان‌ها و نتیجهٔ مستقل هر عملیات. |
| `POST /admin/auth/login`، `POST /admin/auth/mfa`، `POST /admin/sessions/{id}/revoke` | نشست و realm جدا، MFA و محدودیت ورود. |
| `GET/POST /admin/tenants`، `POST /admin/tenants/{id}/subscription-events`، `POST /admin/tenants/{id}/access-grants` | نقش جدا برای حساب، اشتراک و دسترسی موردی. access grant کوتاه، reason/case، scope و consent. |
| `GET /admin/tenants/{id}/data/{collection}`، `POST /admin/tenants/{id}/support-edits`، `GET /admin/audit` | مشاهده/ویرایش با مجوز مستقل، MFA تازه و intent ثبت‌شده. مالی فقط از فرمان اصلاح رسمی یا approval عبور می‌کند. |

برای هر فرمان مالی یا sync، `Idempotency-Key` برابر operation UUID باشد. منبع تراکنشی digest canonical درخواست و نتیجه را با key یکتا ذخیره کند. replay با payload مساوی همان نتیجه را پس از احراز و اجازهٔ دیدن نتیجه برمی‌گرداند. تغییر payload روی همان key برابر 409 است. انقضا در اعمال مجدد مجوز نوشتن در نظر گرفته شود. برای batch sync سقف پیشنهادی ۵۰ عملیات و ۲۵۶ KiB و برای read صفحهٔ ۱۰۰ رکورد است. ظرفیت واقعی staging این سقف‌ها را تعیین می‌کند. وابستگی‌های failed در batch blocked هستند. هر عملیات commit مستقل دارد.

وضعیت‌های قراردادی: 400 بدفرمت، 401 نشست نامعتبر، 403 permission/consent یا entitlement ردشده، 404 شناسهٔ ناموجود یا خارج scope، 409 تعارض/stock/idempotency mismatch، 410 cursor گذشته از retention، 413 سقف payload، 422 خطای دامنه، 429 نرخ درخواست با Retry-After و 503 عدم دسترسی موقت. برای پرهیز از بازنویسی، تعارض همراه با version و مختصر اطلاعات قابل دیدن کاربر برگردد. گیت انتشار شامل قراردادیابی، آزمون multi-tenant، replay و رفتار کاربر read-only است.
