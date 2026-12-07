# بررسی اولیهٔ پروژه

این پوشه snapshot ریپوی [soroush-a2000/filimo-android-app](https://github.com/soroush-a2000/filimo-android-app) در commit `a6814727aa0c4dcd82bb62dc1394ff30fd957103` است. سورس اصلی و مجوزش حفظ شده‌اند؛ فایل‌های IDE، فایل محلی `local.properties` (که مسیر SDK یک رایانهٔ ویندوزی را داشت) و `.iml` وارد این ریپو نشده‌اند.

## موارد مهم

1. **[بحرانی برای اجرا] تنظیمات backend خالی‌اند.** در `filimo/src/main/java/com/movieboxtv/app/config/Config.java:6,9,15` مقدار `API_URL`، `SECURE_KEY` و `MERCHANT_CODE` خالی است. تا زمانی که تنظیمات معتبر محیط/سرور وارد نشوند، درخواست‌های API و پرداخت راه‌اندازی قابل اتکا نخواهند بود؛ Retrofit نیز برای `baseUrl` به URL معتبر نیاز دارد.
2. **[امنیتی] ترافیک HTTP در کل اپ مجاز شده است.** `filimo/src/main/res/xml/network_security_config.xml:3` مقدار `cleartextTrafficPermitted="true"` دارد. این اجازه می‌دهد درخواست‌های بدون TLS در شبکه شنود یا دستکاری شوند. فقط در صورت نیاز مشخص، آن را به دامنهٔ محدود کنید و API را HTTPS کنید.
3. **[امنیتی/حریم خصوصی] پشتیبان‌گیری داده‌های اپ روشن است.** `filimo/src/main/AndroidManifest.xml:39` مقدار `android:allowBackup="true"` دارد. برای اپی که اطلاعات حساب/نشست دارد، سیاست پشتیبان‌گیری باید ارزیابی و در صورت لزوم محدود شود.
4. **[اعتبارنامه‌ها] کلیدهای سرویس در سورس ثابت هستند.** `Config.java:65` شامل YouTube API key است و `AndroidManifest.xml:50` نیز PushPole token دارد. این مقادیر در کلون عمومی قابل مشاهده‌اند؛ محدودیت دامنه/اپ و سهمیهٔ API را تنظیم و در صورت نیاز کلیدها را rotate کنید. کلیدهای کلاینتی را secret فرض نکنید.
5. **[سازگاری] ذخیره‌سازی از APIهای قدیمی استفاده می‌کند.** Manifest در خطوط 7–8 مجوزهای عمومی storage و در خط 43 `requestLegacyExternalStorage` را فعال می‌کند؛ کدهایی مثل `services/DownloadService.java:93` هم به مسیر عمومی حافظه می‌نویسند. این الگو روی نسخه‌های جدید اندروید با scoped storage محدود می‌شود؛ دانلودها را به MediaStore/SAF یا فضای اختصاصی اپ منتقل و روی دستگاه‌های جدید آزمایش کنید.
6. **[کیفیت/نگهداری] پشتهٔ ساخت و چند وابستگی قدیمی‌اند.** `build.gradle` از Kotlin Gradle plugin `1.5.20`، Gradle/AGP `8.0.1`، `jcenter()` و ExoPlayer `2.10.6` استفاده می‌کند؛ ماژول هم `compileSdkVersion/targetSdkVersion 32` دارد. این ترکیب قدیمی، به‌روزرسانی، دریافت dependencyها و سازگاری با SDKهای جدید را پرریسک می‌کند؛ نسخه‌ها باید هماهنگ و مرحله‌ای ارتقا داده شوند.
7. **[تست خراب] تست instrumentation نام applicationId دیگری را انتظار دارد.** `filimo/src/androidTest/java/ir/codegraphi/filimo/ExampleInstrumentedTest.java:24` انتظار `com.virmana.testexoplayer2` دارد، اما `filimo/build.gradle` مقدار `com.movieboxtv.app` را تنظیم کرده است؛ تست در صورت اجرا شکست می‌خورد.
8. **[قابلیت ساخت] فایل Gradle wrapper executable نیست.** در snapshot فایل `gradlew` با mode `100644` ثبت شده، بنابراین دستور استاندارد `./gradlew` با `Permission denied` متوقف می‌شود؛ mode اجرایی باید ثبت شود یا موقتاً `bash gradlew` استفاده شود.
9. **[پیکربندی] تست‌های موجود عمدتاً نمونه‌ای‌اند.** تست واحد فقط `2 + 2` را بررسی می‌کند و تست اصلی هم package name اشتباه دارد؛ پوشش قابل‌توجهی برای API، احراز هویت، دانلود/پخش یا پرداخت دیده نمی‌شود.

## بررسی‌هایی که انجام شد

- فایل‌های XML موجود در AndroidManifest و پیکربندی امنیت شبکه با parser بررسی شدند و از نظر syntax معتبر بودند.
- اجرای build کامل در این محیط ممکن نشد: Java/JDK و Android SDK نصب نیستند؛ علاوه بر آن، wrapper در snapshot executable نیست. بنابراین هنوز نمی‌توان دربارهٔ موفقیت کامپایل یا صحت runtime حکم قطعی داد.
- `.idea`، فایل‌های `.iml` و `local.properties` محلی عمداً کپی نشده‌اند. تاریخچهٔ Git ریپوی منبع نیز داخل این پوشه embed نشده؛ لینک و commit منبع در بالا ثبت شده‌اند.

این بررسی static/اولیه است، نه audit امنیتی کامل. قبل از انتشار یا اتصال به backend واقعی، موارد بالا و مجوز استفاده از assetها و SDKهای شخص ثالث را بررسی کنید.
