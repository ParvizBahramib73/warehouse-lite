# همگام‌سازی آفلاین و حل تعارض

## دادهٔ محلی

DB SaaS پیشنهادی `anbar-saas-v1--<opaque-tenant>--<opaque-user>` است. `warehouse-lite-v02-irr` در SaaS خوانده، اسکن، مهاجرت، آپلود یا حذف نمی‌شود. namespacing فقط تفکیک داده است. اسکریپت همان origin یا فرد دارای کنترل پروفایل می‌تواند به IndexedDB دسترسی پیدا کند و نام DB یک مرز امنیتی نیست. server context هر سند با tenant، membership و opaque device کنترل شود. cache هر کلاینت شامل entities، drafts، outbox، conflicts و cursor همان scope است.

| وضعیت محلی | رفتار |
|---|---|
| اولین ورود | احراز آنلاین و عضویت فعال. پیش‌فرض دستگاه مشترک یا ناشناخته است و هیچ دادهٔ خصوصی در IndexedDB یا SW cache به‌صورت دائمی ذخیره نمی‌شود. در حالت مشترک، cache فقط حافظه و draft آفلاین پس از بستن تب تضمین نمی‌شود. |
| ثبت دستگاه مورد اعتماد | opt-in با اطلاع‌رسانی و اعتبار آنلاین. cache شخصی، drafts و outbox با AES-GCM و AAD شامل tenant/user/schema/key version رمز شوند. data key تصادفی با کلید مشتق‌شده از گذرواژهٔ محلی جدا wrap شود. کلید unwrap شده فقط در حافظه. storage encryption مکمل CSP و کنترل دستگاه است و کد همان origin پس از unlock همچنان می‌تواند داده را بخواند. |
| logout/تعویض tenant | API نشست را revoke کند. حالت محلی و کلید از همهٔ تب‌های همان context پاک و تب با channel همگام شود. اگر آفلاین است، قفل محلی فوری است و logout سرور با اولین اتصال همان تب انجام می‌شود. tenant بعدی context و cache مستقل را پس از احراز می‌گیرد. پاسخ fetch قدیمی پس از تعویض scope اعمال نشود. |
| outbox پس از خروج یا revoke | هیچ replay خودکار. draft رمز‌شده با metadata کمینه تا مهلت مصوب می‌ماند. اگر وضعیت commit نامعلوم بود، پس از احراز همان actor/tenant و فعال‌بودن sync، operation status با ID قبلی reconcile شود. ادامه فقط با تأیید صریح کاربر و همان payload/key؛ در revoke دائمی یا تغییر عضو، همگام‌سازی ممنوع. |
| قفل و نگهداری | زمان قفل محلی پیشنهادی ۱۵ دقیقه غیرفعال و اجازهٔ استفادهٔ آفلاین ۲۴ ساعت از آخرین تأیید آنلاین؛ پس از آن داده قفل بماند. پیشنهاد cache ۷ روز و draft تأییدنشده ۳۰ روز با اخطار و حذف صریح دستگاه. پیش از حذف draft، هشدار و امکان بررسی/خروجی مجاز برای همان حساب. گم‌شدن گذرواژه باعث از دست رفتن draft تأییدنشده می‌شود، سرور منبع بازیابی دادهٔ تأییدشده است. |

رویداد revoke در حالی که دستگاه کاملاً آفلاین است فوراً به دستگاه نمی‌رسد. در اولین اتصال، device auth مجدد و sync policy قبل از unlock فراتر از اعتبار محلی بررسی شوند. SW فقط asset عمومی نسخه‌دار را cache کند و scope قدیمی قبل از انتشار Admin/API تست شود. [سیاست origin در IndexedDB](https://developer.mozilla.org/en-US/docs/Web/API/IndexedDB_API/Basic_Terminology)

## چرخهٔ عملیات

1. در یک تراکنش IndexedDB، پیش‌نویس محلی و outbox با operation UUID، payload نسخه‌دار، `baseVersion`، device context، زمان محلی و وابستگی ثبت شوند. مالی آفلاین پیش‌نویس است. شماره فاکتور یا موجودی قطعی از سرور می‌آید. stock reservation در G1 انتخاب نشده است.
2. پس از اتصال، نشست، entitlement، tenant cloud و sync دستگاه بررسی شوند. در pause/revoke صف متوقف شود و draft رمز‌شده حفظ شود. عملیات وابسته به ترتیب ارسال شوند. retry محدود و backoff با jitter برای خطای گذرا، و توقف در 401/403 یا conflict. هر بار همان operation ID و payload. در حالت timeout تأیید server status یا retry idempotent لازم است.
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
