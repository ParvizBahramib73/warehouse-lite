# رضایت کاربر و کنترل Super Admin

## سه اختیار مستقل

| Purpose | پیش‌فرض و scope | قطع دسترسی |
|---|---|---|
| `cloud_sync` | خاموش. اجازهٔ ارسال دادهٔ SaaS در tenant مجاز؛ جدا از onboarding محلی. هر دادهٔ قدیمی علی از مسیر خارج است | توقف push/pull و revoke token مرتبط. retention/export و درخواست حذف طبق سیاست مصوب. |
| `admin_view` | خاموش. scope دستهٔ داده، tenant، پروندهٔ پشتیبانی و بازهٔ زمانی مشخص. دسترسی account management جدای PII تجاری است | توقف مشاهدهٔ جدید و لغو grant مرتبط. Audit و اعلان باقی بمانند. |
| `admin_edit` | خاموش. رویداد و scope مجزا از view. ویرایش با محدودیت permission و policy لازم دارد | همهٔ grantهای ویرایش با revoke یا انقضا بی‌اثر شوند. |

رضایت‌های Admin به دادهٔ موجود روی سرور و scope مجاز محدودند. رضایت sync به تنهایی مجوز پشتیبانی نمی‌دهد. consent مستقل edit به‌تنهایی دادهٔ گسترده‌ای برای view باز نمی‌کند. اگر workflow برای اصلاح نیاز به preview دارد، هر دو اختیار لازم‌اند. `consent_events` تاریخچهٔ append-only با tenant، subject user، actor، purpose، scope، notice version/hash، ثبت UTC، grant/revoke و request id است. در transaction از state آخر خوانده شده و روی commit فرمان دوباره سنجیده شود. برای داده‌های مشترک tenant، مالکِ مجاز و قواعد نمایندگی user و پوشش دستهٔ داده قبل از G3 تعریف شوند.

## فرایند Admin

MFA اجباری برای حساب platform. مسیر بازیابی MFA با actor تأییدکننده، step-up و session revocation. نقش‌های حساب و اشتراک، مشاهده، ویرایش و audit تفکیک شوند. دسترسی موقت با دلیل، case و scope، TTL کم و step-up تازه. در عملیات حساس تأیید نفر دوم. مدیریت حساب یا پلن اجازهٔ مشاهدهٔ فاکتور و اطلاعات تماس ایجاد نمی‌کند. UI کاربر نسخهٔ اطلاعیه، اختیارها، revoke، گزارش دسترسی و اعلان موردی را نشان دهد.

ویرایش عمومی بر اساس allowlist و optimistic version است و before/after حداقلی ثبت می‌شود. دادهٔ قطعی مالی با adjustment، reversal یا void از مسیر دامنه اصلاح می‌شود. audit کاربری که اقدام و تأیید کرده، tenant، reason، policy، scope، زمان، outcome و request ID دارد. log بدون payload کامل و secret است. write مسیر audit ممنوعیت UPDATE/DELETE داشته باشد و مقصد مستقل برای تشخیص دستکاری تعریف شود. شکست audit در عمل ممتاز باید عمل را fail-closed کند. اطلاع‌رسانی پس از commit از outbox قابل retry ارسال شود.

لغو و retention backup باید با مالک تصویب شود. restore قدیمی نباید grant لغوشده را برگرداند. پس از restore، consent/revoke و مجوزها پیش از بازکردن ترافیک reconcile شوند. آزمون هر ترکیب سه consent، revocation حین کار، scope دسترسی، مالی append-only و عدم انتشار اطلاعات اضافه در رخداد ضروری است.
