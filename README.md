# انبار من | Anbar Man — 0.2.9

Offline-first Persian warehouse / purchasing / invoicing application (PWA).

**Developed by [Parviz Bahrami | پرویز بهرامی](https://parvizbahramib73.github.io/personal-brand-website/)**.

## Live application

https://parvizbahramib73.github.io/warehouse-lite/

The previous 0.1.8 program has been replaced on the main URL **at the user's request**, because the owner confirmed there is **no real business data** in the older installation. The previous code remains recoverable from commit `ad1fe0522fb6e85d28ea052de8b274a89b4507d8`. The v0.2 preview remains available independently at `/preview/v0.2/`.

## Features

- Solar Hijri (Jalali/Iranian) calendar for purchase lots, invoice settlement and cheque dates; ISO dates stored internally for sorting and comparisons
- English numerals and 3-digit comma grouping in all monetary display/entry fields, integer **IRR/rial** storage
- User-edited replacement cost, suggested sales price (10% default markup), three inventory valuations, profit snapshots
- Purchase lots with expiry warnings, stock quantities, multiunit products, image details
- A5/A4 invoices, image sharing, fixed custody clause and settlement date
- Supplier cheques, customer payments, overdue invoices, direct dial links, search suggestions
- Submenus, themes, preferences, encrypted backup/export and validated replacement restore
- Bulk stock import from CSV/pasted rows with review before commit (not AI OCR)

## Upgrading and storage

- New root v0.2.3 uses IndexedDB name `warehouse-lite-v02-irr`, **not** the legacy v0.1.8 Toman database (`warehouse-lite-v01`) nor the `/preview/v0.2/` database (`warehouse-lite-feedback-preview-v02`). These databases are on the same origin but are deliberately separated. No legacy Toman -> Rial migration runs.
- The web manifest keeps the root app identity `./` for installed-PWA continuity; the service worker removes only its own old version cache and the legacy root shell cache, not the preview's caches.
- Old 0.1.8 backups are not importable into v0.2.3. v0.2 IRR backup format can be restored with validation and explicit user confirmation; however a live second-device restore test remains **NOT RUN**.
- Data lives on **one device/browser** with no backend/synchronization. Export encrypted backups regularly and keep copies off the device.

## Verification and limitations

Run `npm test` (Node.js 22) and `npm run build` for the static bundle. Real Android, full browser E2E, second-device restore, inventory refunds/voids and accountant acceptance are **NOT VERIFIED**. Removal of the preview label is branding, not a claim of accounting certification. The former v0.1.8 visit-route management screen is not present in this v0.2.3 generation; it can be recovered from git history. Validate financial workflows with synthetic data before entering production records.

No real customer, invoice, supplier or business information is committed to this repository.


## مرجوعی فاکتورها در نسخه 0.2.3

- از «فروش ← فاکتورها ← ثبت مرجوعی» اقلام و مقدار مرجوعی را انتخاب کنید؛ امکان مرجوعی جزئی و چند قلم در یک سند وجود دارد.
- برای **کالای سالم**، موجودی به همان دوره‌های خرید اولیه برمی‌گردد. تاریخ انقضای دوره حفظ می‌شود و کالای منقضی قابل فروش نیست.
- برای **کالای آسیب‌دیده**، فقط بستانکاری مشتری ایجاد می‌شود و موجودی تغییر نمی‌کند.
- فاکتور اصلی و پرداخت‌های قبلی دست‌نخورده می‌مانند؛ سند اعتباری مستقل و گردش موجودی ثبت می‌شوند. بازپرداخت وجه نقد به‌صورت خودکار انجام نمی‌شود.
- نسخه جدید جدول مرجوعی را به دیتابیس قبلی اضافه می‌کند و پشتیبان‌های ریالی نسخه 0.2.1 بدون سوابق مرجوعی را می‌پذیرد.
- جست‌وجوی محصولات در خرید و فروش، با نوشتن چند حرف یا چند واژه و انتخاب پیشنهاد انجام می‌شود. دکمه «افزودن قلم بعدی (چند قلم)» امکان ثبت چند کالا در یک فاکتور را فراهم می‌کند.
- نام و پیوند شخصی سازنده فقط در «تنظیمات ← پشتیبانی» نمایش داده می‌شود.

پیش از ورود اطلاعات حساس، یک خرید و فروش ساختگی با مرجوعی سالم و آسیب‌دیده، پشتیبان و بازیابی را در دستگاه اصلی بررسی کنید.


## v0.2.3 — بازخورد جدید علی

- لمس شماره تلفن مشتری/تأمین‌کننده لینک `tel:` را به شماره‌گیر گوشی باز می‌کند (ممکن است برای شماره‌گیری نهایی تأیید دستگاه لازم باشد).
- واحد پیش‌فرض خرید و فروش هنگام تعریف/ویرایش محصول قابل انتخاب است: عدد، کیلو، بسته، حلب یا کارتن. واحدهای بسته‌بندی فقط با ثبت مقدار تبدیل به عدد/کیلو معتبر می‌شوند. موجودی تاریخی و ساختار اصلی IndexedDB تغییر نمی‌کند.
- فرم خرید، فروش، دریافت و ثبت چک، مشتری یا تأمین‌کننده را پس از نوشتن حداقل دو حرف جست‌وجو و حداکثر هشت پیشنهاد نشان می‌دهد؛ فهرست کامل پیش‌فرض نمایش داده نمی‌شود.
- ویژگی‌های autocomplete، autocorrect و spellcheck ورودی‌های برنامه غیرفعال شده‌اند؛ پیشنهادهای **صفحه‌کلید Android/Gboard** تحت کنترل کامل وب‌اپ نیستند و ممکن است لازم باشد در تنظیمات صفحه‌کلید غیرفعال شوند.
- تصویر قابل اشتراک‌گذاری فاکتور بازطراحی شد: سربرگ آبی، اطلاعات مشتری و سند، جدول خوانا، جمع اصلی/مرجوعی و مبلغ به حروف. تمام مبالغ با ارقام لاتین و جداکننده سه‌رقمی باقی می‌مانند.
- بخش «گزارش‌ها» با جدول فروش، موجودی و مطالبات، خروجی تصویر (حداکثر ۲۵ ردیف اول با جمع کل)، و چاپ/PDF کامل اضافه شد.
- «مشتریان ← گردش حساب» به‌ترتیب تاریخ، ستون بدهکار برای فاکتور و ستون بستانکار برای دریافت و مرجوعی با مانده تجمعی نمایش می‌دهد. دریافت وجه فرضی از مرجوعی ایجاد نمی‌شود.

### سازگاری و آزمون

پایگاه داده `warehouse-lite-v02-irr` و نام جدول‌ها/نسخه دیتابیس `2` حفظ می‌شوند. `primaryUnit` یک ترجیح اختیاری در رکورد کالا است و در پشتیبان رمزگذاری‌شده همان فرمت نسخه ۳ ذخیره می‌شود. آزمایش واقعی Chrome/Android و مرورگر نصب‌شده باید با اطلاعات آزمایشی انجام شود.


## v0.2.4 — خوانایی آیکون‌ها در حالت شب

- چهار آیکون کارت‌های داشبورد و نمادهای منوی موبایل/دسکتاپ با SVG محلی و بدون وابستگی به فونت سیستم نمایش داده می‌شوند.
- رنگ زمینه و خودِ آیکون به‌صورت جدا برای حالت روشن، تاریک و تطبیق خودکار با گوشی تنظیم شده است.
- در نوار پایین، رنگ نمادهای عادی و انتخاب‌شده با کنتراست بالا نمایش داده می‌شوند.
- نسخه کش آفلاین ارتقا یافت؛ داده‌های IndexedDB تغییر نکرده‌اند.
- عملکرد نهایی نمایش روی گوشی واقعی علی همچنان نیاز به بررسی دستی دارد.


## v0.2.5 — بهبود حالت خالی جدول‌ها

- آیکون مربعی و خامِ حالت خالی با یک تصویرک تمیزتر و هماهنگ با تم برنامه جایگزین شد.
- رنگ و کنتراست این آیکون برای تم روشن، شب و حالت خودکار تنظیم شد.
- فقط ظاهر حالت خالی بهتر شده و داده‌ها، محاسبات و ساختار صفحات تغییری نکرده‌اند.


## v0.2.6 — فهرست مشتری‌ها و فروش مستقیم

- زیرمنوی تازه «فهرست مشتری‌ها» به بخش مشتریان اضافه شد.
- جست‌وجو بر اساس نام، تلفن و محله انجام می‌شود و می‌توان مستقیم از همان‌جا وارد ثبت فروش برای همان مشتری شد.
- دکمه «ثبت فروش» به کارت‌های حساب مشتریان هم اضافه شد تا مسیر فروش سریع‌تر شود.
- حالت خالی لیست‌ها نیز با آیکون تمیزتر و هماهنگ‌تر نمایش داده می‌شود.


## v0.2.7 — سازگاری موبایل

جزئیات ماتریس تست: [RESPONSIVE_QA_FA.md](RESPONSIVE_QA_FA.md).

- بازآرایی ردیف‌های مشتری، تأمین‌کننده، فاکتور، چک و هشدارها در عرض گوشی بدون فشردن نام‌ها در ستون‌های باریک.
- فرم‌های خرید، فروش و ثبت کالا در تلفن با کنترل‌های بزرگ و امکان خواندن مبالغ؛ فرم چندقلمی در گوشی باریک یک‌ستونه می‌شود.
- جدول‌های کالا، خرید، گزارش‌ها، چک و گردش حساب به‌صورت جداگانه قابل پیمایش افقی هستند و راهنمای پیمایش دارند.
- تب‌ها در گوشی‌های باریک به چند ردیف قابل لمس تبدیل می‌شوند و منوی پایین، بخش فعال را بعد از تغییر صفحه در دید نگه می‌دارد.
- جزئیات کالا، مرجوعی، تقویم و پیش‌نمایش چاپ فاکتور برای عرض گوشی بازآرایی شدند.
- نسخه PWA cache تغییر کرد، مدل داده IndexedDB و محاسبات مالی تغییر نکردند.
- بررسی با Chromium در حالت نمایشی 320 تا 1024 پیکسل انجام می‌شود؛ تست واقعی اندروید باید جدا انجام شود.

## v0.2.9 — درخواست‌های علی (۲۹ نوامبر ۲۰۲۶)

- کالای جدید فقط **یک واحد** برای موجودی، خرید و فروش دارد: کیلو، عدد، بسته، حلب، کارتن یا واحد دلخواه. فیلدهای تبدیل بسته/کارتن/حلب از فرم کالای جدید حذف شده‌اند. برای جلوگیری از خراب‌شدن سندهای قدیمی، محصولات قبلی همچنان با واحدها و تبدیل‌های ثبت‌شده‌شان سازگار می‌مانند.
- خرید چندقلمی از **یک تأمین‌کننده** در یک تراکنش اتمیک؛ هر قلم انقضا و سری خرید مستقل، یک چک اختیاری به جمع خرید.
- مسیر فروش مشتری‌محور: همه مشتریان و جست‌وجو، حساب اختصاصی با مانده قبلی، فاکتورهای قبلی، گردش بدهکار/بستانکار، دریافت‌ها و مرجوعی‌ها. افزودن کالا از کاتالوگ موجودی واقعی و قیمت ثبت‌شده.
- فیلد نشانی مشتری قابل ثبت و اصلاح است؛ در چاپ فاکتور و تصویر اشتراک، تلفن و نشانیِ ثبت‌شده هنگام فروش درج می‌شوند تا سند قدیمی بعد از ویرایش اطلاعات مشتری تغییر نکند.
- نام دیتابیس IndexedDB و schema بدون مهاجرت باقی مانده است. **هیچ داده‌ای خودکار حذف نمی‌شود**؛ کاربر می‌تواند داده تست را خودش پاک کند. قابلیت لایسنس آزمایشی PR #3 در این انتشار ادغام نشده است.
