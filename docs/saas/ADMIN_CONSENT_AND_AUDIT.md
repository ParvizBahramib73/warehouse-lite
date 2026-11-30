# رضایت کاربر و کنترل Super Admin

## سه اختیار مستقل

| Purpose | پیش‌فرض و scope | قطع دسترسی |
|---|---|---|
| `cloud_service` | پیش از ثبت اولین سند ابری، مالک tenant شرایط و پردازش ضروری SaaS را با نسخهٔ notice می‌پذیرد. پردازش عملیاتی شامل ذخیره و sync مجاز و backup است. scope پشتیبانی از آن ناشی نمی‌شود. | در لغو سراسری، وضعیت `paused_read_only`، توقف sync/write، revoke session/دستگاه و لغو grantهای پشتیبانی. |
| `admin_view` | خاموش. scope دستهٔ داده، tenant، پروندهٔ پشتیبانی و بازهٔ زمانی مشخص. دسترسی account management جدای PII تجاری است | توقف مشاهدهٔ جدید و لغو grant مرتبط. Audit و اعلان باقی بمانند. |
| `admin_edit` | خاموش. رویداد و scope مجزا از view. ویرایش با محدودیت permission و policy لازم دارد | همهٔ grantهای ویرایش با revoke یا انقضا بی‌اثر شوند. |

اگر workflow اصلاح به preview نیاز دارد، هر دو اختیار view/edit لازم‌اند. owner معتبر tenant اختیارها را در scope مجاز اعطا یا لغو می‌کند. نقش مشتری نهایی، مالی و ادمین از نظر مجوز جدا می‌مانند. `cloud_service_events` و `consent_events` تاریخچهٔ append-only با tenant، subject، actor، purpose، scope، notice version/hash، UTC، grant/revoke و request ID هستند. state آخر هنگام عمل و در commit دوباره سنجیده می‌شود.

| سناریو | دسترسی و داده |
|---|---|
| sync دستگاه خاموش شود | push/pull و replay همان دستگاه متوقف و مجوز sync آن لغو شود. سایر دستگاه‌ها و دادهٔ سرور باقی بمانند. عملیات دستیِ صریح و آنلاین در صورت tenant فعال و مجوز مناسب مجاز است. |
| مالک پردازش ابری tenant را متوقف کند | tenant SaaS فقط‌خواندنی است و به local-only تبدیل نمی‌شود. write و bootstrap/push/pull مسدود شوند. نشست‌ها و device capabilities در scope tenant باطل شوند. بعد از ورود مجدد، اعضای مجاز فقط read/export دارند. |
| بازفعال‌سازی | پذیرش صریح notice جاری، ورود و مجوز دستگاه جدید. اختیار پشتیبانی باید دوباره اعطا شود. صف محلی پس از احراز مجدد و تأیید صریح کاربر بازبینی شود. |
| export یا حذف | مالک verified با step-up می‌تواند export tenant در قالب مستند و لینک یک‌بارمصرف کوتاه‌عمر بگیرد. سقف retention، grace period و قالب نهایی به تصویب مالک سرویس نیاز دارد. حذف، یک درخواست ثبت‌شده و تأییدشده پس از فرصت export، بررسی hold/الزام نگهداری و انقضای دوره است. revoke عادی حذف فوری ایجاد نمی‌کند. زمان حذف اصل و پایان چرخهٔ backup ثبت و به مالک اطلاع داده شود. |

## فرایند Admin

MFA اجباری برای حساب platform. مسیر بازیابی MFA با actor تأییدکننده، step-up و session revocation. نقش‌های حساب و اشتراک، مشاهده، ویرایش و audit تفکیک شوند. grant در یک support case ثبت می‌شود و حالت‌های requested، approved، revoked و expired دارد. درخواست شامل tenant، scope دسته/رکورد، purpose، دلیل و TTL حداکثر ۳۰ دقیقه است. approver جدا از درخواست‌کننده با MFA تازه و اختیار scope تصمیم می‌گیرد. فقط نشست درخواست‌کنندهٔ همان case و دارای step-up تازه می‌تواند grant approved را به کار ببرد. بستن case، revoke رضایت، pause tenant، revoke session یا انقضا فوراً grant را مسدود می‌کند. مدیریت حساب یا پلن دسترسی به فاکتور ایجاد نمی‌کند. UI کاربر وضعیت و تاریخچهٔ مجوز و اعلان موردی را ارائه می‌کند.

هر read حساس با پیش‌شرط ممیزی و هر write با audit در همان تراکنش اجرا می‌شود. before/after فقط فیلد تغییرکرده و redactشده را ثبت کند. رویداد actor/approver، tenant، case/grant، reason، scope، زمان، outcome و request ID دارد. هر read/edit موفق یک اعلان در outbox ثبت می‌کند. برای read، ثبت audit و enqueue پیش از ارسال پاسخ و به‌صورت اتمیک لازم است. شکست ممیزی، عمل ممتاز را fail-closed می‌کند. ویرایش عادی allowlist و optimistic version دارد. اصلاح مالی بعد از تصویب سیاست مالک فقط با فرمان adjustment/reversal/void و پیوند به سند اصلی و تأیید جدا مجاز است. مستقیم در جدول مالی تغییر ایجاد نمی‌شود.

لغو و retention backup باید با مالک تصویب شود. restore قدیمی نباید grant لغوشده را برگرداند. پس از restore، consent/revoke و مجوزها پیش از بازکردن ترافیک reconcile شوند. آزمون هر ترکیب سه consent، revocation حین کار، scope دسترسی، مالی append-only و عدم انتشار اطلاعات اضافه در رخداد ضروری است.
