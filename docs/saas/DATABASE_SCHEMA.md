# طرح دادهٔ MySQL

## قرارداد فیزیکی

همهٔ جداول با `ENGINE=InnoDB`، `utf8mb4` و UTC ایجاد شوند. MySQL حساب در G0 مقدار پیش‌فرض MyISAM داشت. پس از هر migration، آزمون `information_schema.tables` و آزمون rollback روی staging باید موتور اشتباه را رد کنند. شناسه‌های خارجی opaque UUID و نوع پیشنهادی DB برابر `BINARY(16)` است. هر جدول tenant-scoped کلید اصلی `(tenant_id,id)` یا natural key شامل tenant دارد. تمام FKهای business-to-business از `(tenant_id,foreign_id)` به کلید ترکیبی مقصد ساخته می‌شوند. همهٔ indexهای صف، query و uniqueness تجاری با `tenant_id` شروع شوند. tenant از session و membership مشتق می‌شود.

پول `BIGINT SIGNED` در IRR بدون اعشار است. مبالغ wire رشتهٔ ده‌دهی‌اند تا JS دقت از دست ندهد. فرمان‌ها مثبت و delta دفتر signed است. مقدار استاندارد موجودی `DECIMAL(20,6)` و unit conversion `DECIMAL(20,9)` است. قواعد واحد شمارشی integral، هر conversion snapshot‌شده، ممنوعیت مقدار منفی و محدودهٔ overflow سمت سرور بررسی شوند. گرد کردن یک‌بار در خط با واحد و قاعدهٔ نسخه‌دار صورت گیرد و جمع سند برابر جمع خطوط باشد. شناسهٔ سند، قیمت، مالیات/تخفیف و دقت در contract قبل از G2 تثبیت شوند.

## جداول و قیود

| حوزه | جداول و کلیدهای اصلی | روابط و قیود |
|---|---|---|
| هویت | `users` جهانی با identity نرمال و یکتا، `tenants` با `id`، `memberships` با `(tenant_id,user_id)`، `roles` و `role_permissions` tenant-scoped، کاتالوگ جهانی `permissions` | `membership_roles` با FK ترکیبی به membership و role. عضویت revoked از policy عبور نمی‌کند. حساب global بدون عضویت به دادهٔ تجاری دسترسی ندارد. |
| دستگاه و نشست | `devices(tenant_id,id,user_id,...)`، `sessions(tenant_id,id,user_id,device_id,...)`، `owner_mfa` و نشست platform مجزا | FK membership و FK دستگاه با `(tenant_id,device_id,user_id)` از unique متناظر در devices، تا نشست نتواند دستگاه عضو دیگر همان tenant را ارجاع دهد. digest ذخیره شود، token خام هرگز. |
| اشتراک | `plans` نسخه‌دار، `subscriptions` تاریخچهٔ tenant، `tenant_entitlement(tenant_id,subscription_id,...)` تک ردیف، `subscription_events` | FK ترکیبی entitlement→subscription. یک entitlement قابل اعمال. `trial_claims` claim سراسری یکتا برای هویت تأیید‌شده و نوع trial، با FK tenant و actor. `provider_event_id` یکتا در integration پرداخت. |
| رضایت و Admin | `consent_events`، projection `consent_current`، `admin_access_grants`، `notification_outbox` | به membership و actor معتبر ارجاع دهید. PK projection شامل tenant، user و purpose. scope مؤثر tenant و دستهٔ داده مجزا باشد. هویت platform admin در مرز مستقل ارجاع داده می‌شود. |
| کاتالوگ | `products`، `product_units`، `suppliers`، `customers` | SKU و شمارهٔ مناسب tenant-scoped یکتا. نسخهٔ افزایشی برای optimistic concurrency، archive به‌جای حذف موارد referenced. |
| خرید و lot | `purchases`، `purchase_lines`، `inventory_lots` | purchase→supplier، line→purchase/product، lot→purchase_line/product با FK مرکب. شاهد محصول lot و خط باید با unique مرکب `(tenant_id,id,product_id)` سازگار باشد. انقضا، مقدار، هزینه و unit snapshotted. |
| فروش و فاکتور | `sales`، `invoices`، `invoice_lines`، `sale_lot_allocations` | sale→customer، invoice→sale، line→invoice/product و allocation→line/lot با FK tenant و تطبیق product. شماره فاکتور در tenant یکتا. snapshot عنوان، تماس موردنیاز، واحد، مبلغ و تخصیص. |
| پرداخت و چک | `payments`، `invoice_payment_allocations`، `cheques`، `cheque_events`، `purchase_payment_allocations` | تخصیص به invoice/purchase و payment با FK مرکب. انواع بدهکار/بستانکار صریح و یک طرف حساب معتبر. شماره بانکی با سیاست بانک/حساب scope شود. مبلغ تخصیص‌ها از مبلغ سند تجاوز نکند. |
| مرجوعی و اصلاح | `returns`، `return_lines`، `financial_adjustments` و خطوط اصلاح | FK tenant به sale و invoice line/lot رکورد اصلی. سقف مرجوعی تجمعی زیر lock. سند اصلاحی اصلی، مرجع، دلیل و actor را ثبت کند. ابطال سندِ نهایی اثر معکوس و audit دارد. |
| موجودی و دفتر | `inventory_movements` و `ledger_entries` / `ledger_lines` | append-only. FK tenant به lot/product و سند منبع، با ستون‌های FK صریح یا parent `business_documents` دارای FK زیرنوع. هیچ `source_type/source_id` بدون تضمین مرجع. دفتر تراز بدهکار/بستانکار در همان تراکنش کنترل شود. |
| همگام‌سازی | `idempotency_keys`، `tenant_change_counters`، `change_log`، tombstone و watermark retention | کلید `(tenant_id,operation_id)`، digest درخواست و نتیجه. `change_log(tenant_id,seq)` و تخصیص seq در همان تراکنش، با lock شمارندهٔ هر tenant تا commit. |
| Audit | `audit_events` و جای‌دادن digest/رویدادها در مخزن بیرون از دسترس runtime | شناسه actor، نوع، target، scope، reason، زمان، request id و تغییرات redactشده. بدون secret و PII اضافی. مدیر سامانه و actor تجاری متمایز باشند. |

CLI مهاجرت با credential مستقل. runtime برای دفتر و audit فقط INSERT/SELECT لازم است. UPDATE جداول وضعیت پیش‌نویس از اسناد نهایی جدا شود یا با privilege/رویه و آزمون mutation کنترل شود. آماده‌سازی PDO با native prepares. در تراکنش نهایی entitlement و سند و lotها به ترتیب ثابت lock شوند، موجودی و تراز دوباره محاسبه شوند، idempotency، audit و change event در همان commit نوشته شوند. deadlock با retry محدود و همان operation ID قابل بازیابی است. [InnoDB Locking Reads](https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html)

## نسخه‌بندی و rollback

`001_identity_tenancy`، `002_entitlements_consent`، `003_business_inventory`، `004_ledger_sync_audit` و `005_constraints_indexes` دسته‌های پیشنهادی‌اند. `schema_migrations` global شامل version/checksum/time است. شروع از DB خالی با runner de-duplicated، lock migration، بررسی engine و preflight اندازه/مدت lock. DDL MySQL ممکن است implicit commit کند. هر فایل مرحلهٔ کوچک و قابل بررسی باشد و resume با introspection و check idempotency انجام شود. strategy تغییر نسخه expand/contract همراه با اجرای نسخهٔ قبلی اپ روی schema سازگار است. پس از پذیرش دادهٔ واقعی، down destructive اجرا نشود. forward-fix اولویت دارد. restore به مقصد مستقل با توقف نوشتن و reconciliation و cutover دارای مجوز است.
