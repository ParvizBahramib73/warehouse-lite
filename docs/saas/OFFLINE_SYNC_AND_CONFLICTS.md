# همگام‌سازی آفلاین و حل تعارض

## دادهٔ محلی

DB SaaS پیشنهادی `anbar-saas-v1--<opaque-tenant>--<opaque-user>` است. نام قدیمی `warehouse-lite-v02-irr` در SaaS خوانده، مهاجرت، آپلود یا حذف نمی‌شود. DB SaaS شامل entities scoped، drafts، outbox، conflicts و metadata/schema/cursor است. namespace روی دستگاه مشترک با context و منقضی‌شدن local session محافظت شود. IndexedDB اقدامات کاربر را پایدار می‌کند و امنیتی در برابر فرد دارای کنترل همان پروفایل مرورگر تضمین نمی‌کند. payload و retention محلی به کمینهٔ لازم محدود شود.

## چرخهٔ عملیات

1. در یک تراکنش IndexedDB، پیش‌نویس محلی و outbox با operation UUID، payload نسخه‌دار، `baseVersion`، device context، زمان محلی و وابستگی ثبت شوند. مالی آفلاین پیش‌نویس است. شماره فاکتور یا موجودی قطعی از سرور می‌آید. stock reservation در G1 انتخاب نشده است.
2. پس از اتصال، نشست و consent معتبر بررسی شود. در صورت revoke، صف متوقف و draft نگه داشته شود. عملیات وابسته به ترتیب ارسال شوند. retry محدود و backoff با jitter برای خطای گذرا، و توقف در 401/403 یا conflict. هر بار همان operation ID و payload. در حالت timeout تأیید server status یا retry idempotent لازم است.
3. روی سرور یک تراکنش برای هر عملیات. authorization، entitlement، version، lot stock و audit بررسی شوند. idempotency و change event در commit مشترک ثبت شوند. Pull cursor opaque بخواند. اعمال دستهٔ پاسخ، حذف همراه با tombstone و به‌روزرسانی cursor در یک تراکنش محلی انجام شود.
4. bootstrap محدود با خواندن سازگار و watermark. برای حجم کم فهرست scoped در یک read transaction ثابت تولید شود. برای حجم بالا server-side materialization خصوصی و کوتاه‌عمر با pagination و مجوز مجدد هر صفحه لازم است. پس از bootstrap، رسیدن به watermark و pull حوادث جدید تأیید شود. در 410 یا schema mismatch، cache قابل بازسازی است. draftها و operationهای تأییدنشده قبل از rebuild حفظ و reconcile شوند.

## سیاست تعارض

| حالت | رفتار |
|---|---|
| شناسهٔ تکراری با payload برابر | نتیجهٔ اولیه با بررسی scope. عملیات دوباره روی ledger نوشته نشود. |
| تغییر همزمان کاتالوگ | 409 و مقایسهٔ version. کاربر اختلاف را حل و عملیات اصلاحی با ID تازه صادر کند. |
| محصول حذف/آرشیو یا version تبدیل واحد تغییر کرده | draft روی موجودیت قدیمی علامت‌گذاری شود. تأیید همان payload خودکار انجام نشود. |
| دو دستگاه روی یک lot | server lock و validate. فقط مقدار در دسترس قابلیت commit دارد. مورد ردشده draft می‌ماند و باید اصلاح شود. |
| فروش، پرداخت، مرجوعی یا چک قطعی | بدون last-write-wins. اصلاح با adjustment/reversal/void مجاز، شناسهٔ جدید، دلیل و audit. |
| revoke یا پایان پلن بین ارسال و قبول | سرور در تراکنش تصمیم می‌گیرد. پیش‌نویس باقی بماند و علت و مسیر پیگیری نشان داده شود. |

cursor شامل tenant، membership و schema version است. شمارندهٔ تغییرات هر tenant در تراکنش lock می‌شود تا صفحات pull عملیات دیر commit را جا نیندازند. tombstone تا پایان retention و نیاز دستگاه‌ها باقی بماند. merge مبتنی بر snapshot کامل عملیات روزانه نیست. امکانات export و recovery راه مستقل دارند. تست پذیرش شامل قطع شبکه حین commit، retry نتیجه، دو دستگاه، سوءترتیب، revocation و بازیابی cache بدون ازدست‌دادن draft است.
