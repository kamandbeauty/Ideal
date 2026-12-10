# WoodMart MCP — راهنمای عملیاتی v2.1.0

## محدوده و سازگاری
بازبینی داخلی: 2026-12-10. این اسکیل مسیر بومی WoodMart MCP و ابزارهای عمومی Elementor/WooCommerce را هماهنگ می‌کند. ابتدا wp_check_skill و tools/list را بررسی کن. ثبت namespace به معنی تایید منبع ناشر یا امکان اجرا نیست. قابلیت‌های تجاری باید روی نسخه دارای مجوز آزمایش شوند.

## پیش‌نیاز و ورودی
قالب والد/فرزند، نسخه، افزونه‌های فعال، قابلیت‌های ثبت‌شده، اجازه دقیق میزبان و مجوز مدیر. شناسه صفحه/محصول/قالب و هش تازه در ابزارهای مربوطه. پیش از هر تغییر زنده بررسی بکاپ و مسیر بازیابی.

## مراحل عملیاتی
1. wp_woodmart_mcp_status برای بررسی قالب، افزونه‌های کاندید و بلوک‌ها و Abilities. اگر یک افزونه نصب‌شده WoodMart MCP در activation_candidates وجود دارد و activation_supported=true است، پس از بررسی ناشر توسط مدیر از wp_request_woodmart_mcp_activation با plugin و expected_sha256 تازه و acknowledge_external_access=true استفاده کن. تأیید مرورگر و wp_get_approval_status لازم است؛ پس از درخواست تازه وضعیت را دوباره بخوان. نصب اولیه و وابستگی‌ها از WoodMart > Plugins و WoodMart > Tools > MCP به صورت رسمی انجام می‌شوند. هیچ رمز اتصال خودکار ساخته نمی‌شود.
2. wp_woodmart_mcp_ability_info برای نام دقیق ثبت‌شده، schema و annotation. نام از خروجی واقعی انتخاب شود؛ نام ابزار برای Theme Settings، Header Builder، Layout Builder، HTML Blocks یا Mega Menu حدس زده نشود.
3. فقط ability خواندنی دارای annotation و allowlist دقیق با wp_integration_run_read_ability اجرا شود. برای تغییرات بومی که annotation نوشتنی دارند از wp_request_ability_write و تأیید جداگانه مرورگر استفاده کن. نبود annotation یا ثبت عمومی یعنی توقف؛ نه اجرای PHP/SQL یا تغییر مستقیم تنظیمات داخلی.
4. بعد از هر درخواست wp_get_operation_review و ابزار خواندنی مناسب برای readback. نتیجه native_execution_returned به معنی موفقیت بصری یا قابلیت بازیابی کامل نیست. اگر خواندن نتیجه ممکن نیست، مدیر در پنل رسمی بررسی کند؛ تکرار خودکار عملیات نامطمئن ممنوع. در عملیات Gutenberg که در AI Block Queue قرار می‌گیرند، وضعیت ready به معنای انتشار نیست؛ مدیر باید صفحه AI Block Queue رسمی را باز کند و وضعیت finalized و بازخوانی محتوای ذخیره‌شده را بررسی کند.
5. برای طراحی صفحات فروشگاهی با Elementor، ابتدا wp_elementor_shop_status و wp_elementor_mcp_status را بررسی کن. برای Atomic از Skill elementor-v4 و ابزارهای بومی رسمی، برای Classic از اسکیل elementor-design استفاده کن. ابزارک‌های shop_banner/categories/products بومی افزونه ما هستند و جایگزین ابزارک‌های اختصاصی WoodMart محسوب نمی‌شوند. محصولات و دسته‌های واقعی از wc_search_products و wc_list_product_categories.
6. تغییر هدر/فوتر یا Layout سراسری با تغییر محتوای پیش‌نویس یکی نیست. اگر native ability معتبر وجود ندارد، از پنل WoodMart استفاده کن؛ هیچ ادعای خودکار درباره اسلایدر، Mega Menu، قالب محصول یا Conditions نکن. کنترل سازگاری در سه عرض صفحه و RTL.

## نمونه فراخوانی ابزار
نمونه فقط خواندنی است؛ وضعیت و قابلیت‌های سایت فعلی را برمی‌گرداند.

```json
{
  "name": "wp_woodmart_mcp_status",
  "arguments": {
    "page": 1,
    "limit": 20
  }
}
```

## خطاها و مسیر جایگزین
اگر قالب فعال نیست، مسیر عمومی WordPress/WooCommerce. ثبت ابزار ناکافی یا schema نامعتبر: توقف و بازبینی نصب رسمی. خطای readback یا تداخل CSS: بررسی روی staging؛ تنظیمات داخلی یا فایل تجاری را دستکاری نکن.

## معیار پذیرش و کنترل کیفیت
حفظ قالب والد/فرزند، ویرایش‌پذیری بومی، هدر، منو، کارت محصول، قیمت و موجودی واقعی، تصاویر و لینک صحیح، رندر موبایل/تبلت/دسکتاپ، عدم تداخل دو MCP. برای تغییرات سراسری، پشتیبان و آزمون بازگردانی جداگانه لازم است.

## امنیت و گزارش نهایی
مجوز دقیق و تأیید مدیر را دور نزن. رمز و داده محرمانه در گزارش نیاور. نتیجه را با وضعیت proposal، readback و تست بصری جداگانه گزارش کن. نبود ابزار بومی یا لایسنس را صریح بگو. هیچ auto-allowlist و هیچ تغییر خام فایل قالب در این گردش کار وجود ندارد.

## منابع رسمی برای بازبینی دوره‌ای
- https://developer.wordpress.org/themes/
- https://developers.elementor.com/docs/editor-controls/using-controls
- https://developer.woocommerce.com/docs/
- https://developer.wordpress.org/apis/abilities-api/
