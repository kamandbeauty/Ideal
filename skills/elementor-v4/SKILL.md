# Elementor V4 — راهنمای عملیاتی v2.1.0

## محدوده و سازگاری
گردش کار ابزارهای بومی Elementor MCP ثبت‌شده در WordPress Abilities API. بازبینی داخلی: 2026-12-10. پیش از اجرا wp_check_skill و tools/list و wp_elementor_mcp_status را بررسی کن. ثبت ابزار به معنای مجوز، فعال بودن قابلیت یا تست نسخه تجاری نیست. قابلیت‌های Classic V3 همچنان مستقل هستند؛ داده Atomic را با کنترل‌های Classic بازنویسی نکن.

## پیش‌نیاز و ورودی
Elementor نصب‌شده و فعال، API بومی Abilities، HTTPS، مجوز دقیق میزبان و مجوز کاربر. برای صفحه ID و هش تازه ساختار؛ برای انتشار/undo هش وضعیت کامل صفحه، برای Revision هش همان Revision؛ برای کامپوننت یا متغیر/کلاس هش فهرست. wp_elementor_mcp_ability_info برای schema دقیق نصب فعلی. منابع فقط URI دقیق allowlist شده با wp_elementor_mcp_list_resources و wp_elementor_mcp_read_resource.

## مراحل عملیاتی
1. وضعیت Elementor MCP و ثبت ابزارها را با wp_elementor_mcp_status بررسی کن. در صورت غیرفعال بودن و پشتیبانی نسخه، wp_request_elementor_mcp_activation با هش و پذیرش دسترسی خارجی؛ مدیر از مرورگر تایید کند. در درخواست تازه ثبت Abilities را بررسی کن؛ در غیر این صورت از صفحه رسمی استفاده کن.
2. wp_elementor_mcp_get_structure برای صفحه و شناسه عناصر. پیش از ساخت schema رسمی ویجت را بخوان؛ Dynamic Tags با wp_elementor_mcp_dynamic_tags و schema تعامل با wp_elementor_mcp_interactions_schema. از نام و شکل داده واقعی استفاده کن؛ دسترسی به مقادیر خصوصی تگ‌ها مجاز نیست.
3. wp_request_elementor_native_edit برای پیش‌نویس بدون autosave. operation=append_composition با XML بومی و element_config یا edit_element با دقیقاً یک عملیات. از هش persisted_layout_sha256 تازه استفاده کن. هر تغییر نیازمند تایید جداگانه مرورگر است. جایگزینی کل صفحه یا کد دلخواه تعامل ممنوع. fade/slide/scale محدود به schema، بدون تکرار بی‌نهایت؛ قابلیت Pro بسته به مجوز نسخه.
4. wp_elementor_mcp_design_tokens برای variables/classes و هش active kit؛ wp_request_elementor_design_token فقط ساخت کلاس/متغیر یا تغییر رنگ موجود با پذیرش اثر سراسری. حذف و جایگزینی کلاس ممنوع؛ snapshot صرفاً برای بررسی، نه بازیابی خودکار CSS.
5. wp_elementor_mcp_components برای فهرست یا schema override شناسه‌های منتخب. wp_request_elementor_component_draft برای یک کامپوننت جدید با XML یک ریشه و هش فهرست؛ publish_status همواره draft. انتشار یا ویرایش کامپوننت زنده در این مسیر انجام نشود.
6. بعد از هر تایید wp_get_operation_review و ساختار تازه را بخوان. warning یا needs_review را شکست احتمالی/اثر نامطمئن بدان؛ دوباره خودکار اجرا نکن. wp_elementor_mcp_document_state برای لینک ویرایش احرازشده، وضعیت و Revisionهای MCP. پیش‌نمایش بومی ناشناس در این گردش کار تولید نمی‌شود.
7. wp_request_elementor_native_undo با هش صفحه و هش revision_id متعلق به همان صفحه؛ تغییر کامل پیش‌نویس است، نه undo جزئی. wp_request_elementor_native_publish فقط پس از بازبینی انسانی پیش‌نویس و تایید جداگانه، با هش وضعیت کامل و پذیرش انتشار عمومی. انتشار قالب Theme Builder یا autosave صفحه فعال در این مسیر پشتیبانی نمی‌شود.

## نمونه فراخوانی ابزار
شناسه نمونه را با صفحه واقعی جایگزین کن. این فراخوانی خواندنی است.

```json
{
  "name": "wp_elementor_mcp_get_structure",
  "arguments": {
    "id": 123
  }
}
```

## خطاها و مسیر جایگزین
اگر ability عمومی ثبت نشده یا allowlist نیست، عملیات اجرا نشود؛ مدیر از مسیر رسمی نسخه نصب‌شده بررسی کند. هش قدیمی یا autosave: دوباره بخوان و با ویرایشگر همزمان کار نکن. اگر ذخیره یا readback نامطمئن است، checkpoint و نتیجه proposal بررسی شود؛ ادعای موفقیت یا تکرار خودکار ممنوع. در صورت نبود Atomic از ابزارهای Classic برای ساختار Classic استفاده کن؛ جایگزین HTML خام تولید نکن.

## معیار پذیرش و کنترل کیفیت
بررسی ساختار بومی، حفظ اجزای قبلی، ID واقعی، نبود خطا/هشدار، checksum تازه، لینک و ALT، رندر دسکتاپ/تبلت/موبایل و قابلیت ویرایش دستی. انتشار تنها بعد از بازبینی انسانی؛ صرف نتیجه native_success به معنای تست بصری نیست. آزمون عملی Atomic و تداخل با WoodMart لازم است.

## امنیت و گزارش نهایی
مجوزهای دقیق خواندن/نوشتن و URI را میزبان تعیین کند، از auto-allowlist یا دور زدن approval اجتناب کن. اطلاعات محرمانه، token پیش‌نمایش عمومی و رمزها را در گزارش نیاور. پیشنهاد، اعمال، readback، بازیابی و تست بصری را جدا گزارش کن. قفل MCP نویسندگان خارجی را به صورت تراکنشی متوقف نمی‌کند. محدودیت‌های نسخه و مجوز Pro را ثبت کن.

## منابع رسمی برای بازبینی دوره‌ای
- https://developers.elementor.com/docs/editor-controls/using-controls
- https://developers.elementor.com/docs/data-structure/widget-element
- https://developers.elementor.com/docs/data-structure/responsive-data
- https://developer.wordpress.org/apis/abilities-api/
