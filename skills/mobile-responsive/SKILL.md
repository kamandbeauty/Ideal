# طراحی موبایل — راهنمای عملیاتی v2.0.0

## محدوده و سازگاری
این اسکیل گردش کار ابزارهای ثبت‌شده MCP است؛ اجرا وابسته به نسخه، ابزار و مجوز است. بازبینی محتوای داخلی: 2026-12-08. پیش از اجرا wp_check_skill و tools/list را بررسی کن. ثبت ابزار به معنای مجوز یا تست تمام نسخه‌ها نیست. منابع خارجی برای بازبینی‌اند، نه ادعای بررسی همه نسخه‌های تجاری.

## پیش‌نیاز و ورودی
breakpoint فعال، viewport، RTL و اولویت محتوا.

## مراحل عملیاتی
ستون عمودی موبایل، فونت و spacing/align با suffix واقعی. دکمه قابل لمس، بدون اسکرول ناخواسته و motion مزاحم؛ ترتیب DOM منطقی. عرض نمونه ۳۶۰/۷۶۸/۱۴۴۰ در مرورگر.

## نمونه فراخوانی ابزار
این الگوی آزمایشی است؛ ID و HASH نمونه را با داده تازه واقعی جایگزین کن و schema فعال را کنترل کن. پیش از عملیات نوشتنی مجوز و پیش‌نمایش لازم را بگیر.

```json
{
  "name": "wp_elementor_edit_widget",
  "arguments": {
    "id": 123,
    "expected_sha256": "<HASH>",
    "widget_id": "<ELEMENT_ID>",
    "operation": "update",
    "patch": {
      "style": {
        "padding_mobile": 12,
        "font_size_mobile": 22,
        "align_mobile": "center"
      }
    }
  }
}
```

## خطاها و مسیر جایگزین
کنترل غایب: schema و widget_options؛ CSS تصادفی سراسری نزن.

## معیار پذیرش و کنترل کیفیت
بدون overflow، منو/CTA و متن خوانا؛ تست مرورگر جدا از ذخیره.

## امنیت و گزارش نهایی
فقط سایت و رکوردهای درخواستی را هدف بگیر؛ داده محرمانه را نخوان یا منتشر نکن. تغییر زنده یا مخرب طبق مجوز و approval واقعی؛ در تعارض نسخه یا هش، دوباره بخوان. نتیجه را با وضعیت واقعی ابزار و در صورت امکان بازخوانی ثبت کن؛ پیش‌نویس، پیشنهاد، اعمال و تست را یکسان ندان. موارد ناموفق و آزمایش‌نشده را جداگانه گزارش کن.

## منابع رسمی برای بازبینی دوره‌ای
- https://developers.elementor.com/docs/data-structure/responsive-data
- https://developer.mozilla.org/en-US/docs/Learn_web_development/Core/CSS_layout/Responsive_Design
- https://developer.mozilla.org/en-US/docs/Learn_web_development/Core/Accessibility/CSS_and_JavaScript
