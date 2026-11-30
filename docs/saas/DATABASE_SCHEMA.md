# طرح دادهٔ MySQL

## قرارداد فیزیکی

همهٔ جداول با `ENGINE=InnoDB`، `utf8mb4` و UTC ایجاد شوند. MySQL حساب در G0 مقدار پیش‌فرض MyISAM داشت. پس از هر migration، آزمون `information_schema.tables` و آزمون rollback روی staging باید موتور اشتباه را رد کنند. شناسه‌های خارجی opaque UUID و نوع پیشنهادی DB برابر `BINARY(16)` است. هر جدول tenant-scoped کلید اصلی `(tenant_id,id)` یا natural key شامل tenant دارد. تمام FKهای business-to-business از `(tenant_id,foreign_id)` به کلید ترکیبی مقصد ساخته می‌شوند. همهٔ indexهای صف، query و uniqueness تجاری با `tenant_id` شروع شوند. tenant از session و membership مشتق می‌شود.

پول `BIGINT SIGNED` در IRR و مقدار پایهٔ مثبت، قیمت و ضریب تبدیل با `BIGINT` صحیح‌اند. delta و ماندهٔ حساب signed هستند. `DECIMAL` برای مقدار canonical یا تبدیل لازم نیست: فقط ورودی کیلو تا سه رقم اعشار دارد و به گرم تبدیل می‌شود. شمارشی و بسته/کارتن/حلب اعداد صحیح و ضرایب مثبت صحیح‌اند. روی wire مقدارهای بزرگ به شکل رشته می‌آیند. cap سازگاری `9007199254740991` برای فیلدها و جمع‌هایی که از UI عبور می‌کنند اعمال و حاصل‌ضرب میانی با حساب دقیق و دامنهٔ بزرگ‌تر بررسی شود. قواعد گردکردن و مبنای قیمت در [D01 تا D07](DOMAIN_RULES.md) است. snapshot خط شامل label/code واحد، `factor_base`، مقدار ورودی نرمال، `quantity_base`، `input_thousandths`، نوع پایه، قیمت و مبلغ است. درخواست خط، مبلغ و موجودی را تعیین نمی‌کند.

## جداول و قیود

| حوزه | جداول و کلیدهای اصلی | روابط و قیود |
|---|---|---|
| هویت | `users` جهانی با identity نرمال و یکتا، `tenants` با `id`، `memberships` با `(tenant_id,user_id)`، `roles` و `role_permissions` tenant-scoped، کاتالوگ جهانی `permissions` | `membership_roles` با FK ترکیبی به membership و role. عضویت revoked از policy عبور نمی‌کند. حساب global بدون عضویت به دادهٔ تجاری دسترسی ندارد. |
| دستگاه و نشست | `devices(tenant_id,id,user_id,...)`، `sessions(tenant_id,id,user_id,device_id,...)`، `owner_mfa` و نشست platform مجزا | FK membership و FK دستگاه با `(tenant_id,device_id,user_id)` از unique متناظر در devices، تا نشست نتواند دستگاه عضو دیگر همان tenant را ارجاع دهد. digest ذخیره شود، token خام هرگز. |
| اشتراک | `plans` نسخه‌دار، `subscriptions` تاریخچهٔ tenant، `tenant_entitlement(tenant_id,subscription_id,...)` تک ردیف، `subscription_events` | FK ترکیبی entitlement→subscription. یک entitlement قابل اعمال. `trial_claims` claim سراسری یکتا برای هویت تأیید‌شده و نوع trial، با FK tenant و actor. `provider_event_id` یکتا در integration پرداخت. |
| رضایت و Admin | `cloud_service_events` و projection `tenant_cloud_state`، `consent_events` و `consent_current`، `support_cases`، `admin_access_grants`، `notification_outbox` | پردازش SaaS با tenant و actor ثبت می‌شود. دو اختیار پشتیبانی با purpose مستقل و FK معتبر؛ کلید projection شامل tenant، دسته و purpose با subject ثبت‌شده. grant به case، scope، actor و نسخهٔ رضایت ارجاع دارد. |
| کاتالوگ | `products`، `product_units`، `product_price_history`، `media_objects`، `tenant_settings`، `suppliers`، `customers` | نسخه برای optimistic concurrency، archive برای موجودیت referenced. SKU فعلی در سورس یکتا نیست؛ production uniqueness پیش‌فرض فرض نشود. `media_objects` metadata، مالک tenant، MIME، checksum، اندازه و کلید ذخیره‌سازی خصوصی دارد. `products` ستون stock authoritative ندارد. |
| خرید و lot | `purchases`، `purchase_lines`، `inventory_lots` | header→supplier، supplier تهی فقط برای opening. line→header/product و lot→line/product با FK مرکب شامل محصول. `quantity_base` و مبلغ اولیه snapshot ثابت خط است. `remaining_base` projection عملیاتی است. |
| فروش و فاکتور | `sales`، `sale_draft_lines`، `invoices`، `invoice_lines`، `sale_lot_allocations`، `invoice_sequences` | یک فاکتور نهایی در هر sale. اتمیک با تخصیص‌ها و رسید اولیه. allocation canonical در سطح sale/product/lot و دارای `allocation_order`، مبنای مرجوعی legacy. شمارهٔ عمومی `(tenant_id,number)` یکتا؛ `invoice_sequences` شمارندهٔ داخلی جدا به‌ازای tenant/روز تجاری/نوع سند، lock در همان تراکنش. تغییر قالب عمومی نیازمند تصمیم مالک. |
| پرداخت و چک | `payments`، `invoice_payment_allocations`، `cheques`، `cheque_events` | هر رسید v1 صفر یا یک تخصیص کامل به فاکتور همان مشتری دارد. FK مرکب `(tenant_id,id,customer_id)` در دو طرف و unique روی receipt allocation. مبلغ تخصیص حداکثر ماندهٔ فاکتور. چک ممکن است مستقل یا مرتبط با header خرید باشد. FK tenant/supplier و unique برای چک متصل به خرید. چک تجاری معادل دریافت مشتری نیست. |
| مرجوعی و اصلاح | `returns`، `return_lines`، `financial_adjustments` و خطوط اصلاح | FK tenant به sale و invoice line/lot رکورد اصلی. سقف مرجوعی تجمعی زیر lock. سند اصلاحی اصلی، مرجع، دلیل و actor را ثبت کند. ابطال سندِ نهایی اثر معکوس و audit دارد. |
| موجودی و دفتر | `inventory_movements`، `inventory_balances`، `customer_account_events` | حرکت append-only، یک lot مشخص و مرجع معتبر به خط خرید/تخصیص فروش/تخصیص مرجوعی/رویداد اصلاح مصوب. جهت و مقدار به سند مرجع قفل است. `inventory_balances` projection سریع و rebuildable است. رخداد حساب مشتری operational و ارجاع‌دار به فاکتور، دریافت یا یادداشت بستانکار است. |
| همگام‌سازی | `idempotency_keys`، `tenant_change_counters`، `change_log`، tombstone و watermark retention | کلید `(tenant_id,operation_id)`، digest درخواست و نتیجه. `change_log(tenant_id,seq)` و تخصیص seq در همان تراکنش، با lock شمارندهٔ هر tenant تا commit. |
| Audit | `audit_events` و جای‌دادن digest/رویدادها در مخزن بیرون از دسترس runtime | شناسه actor، نوع، target، scope، reason، زمان، request id و تغییرات redactشده. بدون secret و PII اضافی. مدیر سامانه و actor تجاری متمایز باشند. |

### نگاشت هر ۱۱ store

| IndexedDB | جداول مقصد | نقش داده و قواعد متناظر |
|---|---|---|
| `products` | `products, product_units, media_objects, inventory_balances` | کاتالوگ/واحد مرجع و stock محاسبه‌شده؛ D01–D06 |
| `suppliers` | `suppliers` | طرف خرید و چک؛ D08، D13 |
| `customers` | `customers, customer_account_events` | طرف فاکتور و گردش مشتق از سند؛ D10–D12 |
| `purchases` | `purchases, purchase_lines, inventory_lots, cheques` | header دسته، lot و قیمت اصلی، چک کل دسته؛ D06–D09، D16 |
| `sales` | `sales, sale_draft_lines, invoices, invoice_lines, sale_lot_allocations, invoice_sequences` | پیش‌نویس جدا و سند نهایی snapshot؛ D07، D10–D11، D19 |
| `payments` | `payments, invoice_payment_allocations, customer_account_events` | receipt مرجع، تخصیص صفر/یک، اعتبار و گردش؛ D11–D12 |
| `movements` | `inventory_movements, inventory_balances` | حرکت canonical در سطح lot، موجودی سریع projection؛ D06–D08، D15–D16 |
| `cheques` | `cheques, cheque_events` | اصل چک و تاریخچهٔ تغییر؛ وضعیت فعلی projection آخرین event؛ D09، D13 |
| `settings` | `tenant_settings` و ترجیح محلی user/device | margin/هشدار/اطلاعات فاکتور در scope tenant؛ theme محلی؛ D05، D18 |
| `priceHistory` | `product_price_history` | رویداد old/new و actor؛ D17 |
| `returns` | `returns, return_lines, return_lot_allocations, customer_account_events` | credit note و تخصیص به lot اصلی؛ D12، D14–D15، D19 |

### مرجع یگانهٔ موجودی

حرکت‌های ثبت‌شده در `inventory_movements` تنها مرجع مقدار موجودی‌اند. برای هر lot از صفر شروع کنید و opening/purchase مثبت، sale منفی و restock مثبت را جمع بزنید. `inventory_lots.remaining_base` نسخهٔ محاسبه‌شدهٔ همان جمع برای قفل و FEFO است. `inventory_balances.on_hand_base` جمع lotها برای محصول و جایگزین `products.stock` است. مقدار قابل فروش با تاریخ روز تهران از lotهای غیرمنقضی محاسبه شود. مقدار cached قابل فروش بدون تاریخ ارزیابی نگهداری نشود. credit-only هیچ حرکت ندارد. شناسهٔ طبیعی حرکت از نوع سند، allocation و lot یکتا باشد.

در تراکنش نهایی، ترتیب lock ثابت `tenant → document → product ids → lot ids`، سپس بررسی FEFO و موجودی و نوشتن سند، حرکت و هر دو projection در همان commit انجام شود. برای اصلاح، حرکت جبرانی با مرجع و مجوز ثبت شود. job تطبیق read-only با watermark سازگار به ازای lot و محصول مقایسه می‌کند: `SUM(delta_base)` برابر remaining و مجموع remainingها برابر on-hand. snapshot پایگاه در حال تغییر برای مقایسه نباید از بازه‌های مختلف خوانده شود. اگر اختلاف مشاهده شد، write موجودی scope معیوب را متوقف، alert و گزارش سند/حرکت ایجاد کنید. بازسازی projection فقط از journal، به‌صورت scoped، دارای audit و آزمون تکرارپذیری. فقدان حرکت با صفرکردن یا وصلهٔ بی‌سند درمان نشود. تست پذیرش با mismatch عمدی، stock منفی، rollback و دو نویسندهٔ همزمان.

### محدودهٔ حسابداری

دفتر **عملیاتی append-only** برای فاکتور فروش، پرداخت، بستانکاری مرجوعی، اصلاح مجاز و گزارش مانده کافی است. رویداد `customer_account_events` projection قابل بازسازی از اسناد نهایی با unique مرجع هر رویداد است. ماندهٔ فاکتور از allocation و credit note و ماندهٔ مشتری از جمع رویدادها محاسبه شوند. ثبت فاکتور و receipt و اثر هر کدام در همان commit انجام شود. اضافه‌دریافت بدون تخصیص و اعتبار ناشی از مرجوعی جدا گزارش شوند. جابه‌جایی اعتبار قدیمی یا refund برداشت خودکار ندارد. دفترکل double-entry، حساب‌های رسمی، مالیات خودکار و ترازنامه وارد v1 نمی‌شوند. ERP یا انطباق مالی رسمی، نیاز و گیت جدا خواهد داشت. اسناد قطعی با فرمان اصلاح دارای مرجع/دلیل و مجوز اصلاح شوند.

CLI مهاجرت با credential مستقل. runtime برای حرکت، audit و رویداد مالی فقط INSERT/SELECT لازم دارد. اسناد نهایی privilege جدا از UPDATE پیش‌نویس دارند. PDO native prepares، بازبینی entitlement/consent و ثبت idempotency، audit و change event در همان commit. deadlock با retry محدود و همان operation ID بازیابی شود. [InnoDB Locking Reads](https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html)

## نسخه‌بندی و rollback

`001_identity_tenancy`، `002_entitlements_consent`، `003_business_inventory`، `004_ledger_sync_audit` و `005_constraints_indexes` دسته‌های پیشنهادی‌اند. `schema_migrations` global شامل version/checksum/time است. شروع از DB خالی با runner de-duplicated، lock migration، بررسی engine و preflight اندازه/مدت lock. DDL MySQL ممکن است implicit commit کند. هر فایل مرحلهٔ کوچک و قابل بررسی باشد و resume با introspection و check idempotency انجام شود. strategy تغییر نسخه expand/contract همراه با اجرای نسخهٔ قبلی اپ روی schema سازگار است. پس از پذیرش دادهٔ واقعی، down destructive اجرا نشود. forward-fix اولویت دارد. restore به مقصد مستقل با توقف نوشتن و reconciliation و cutover دارای مجوز است.
