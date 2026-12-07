package com.kamandbeauty.apartmentyar;

import android.Manifest;
import android.app.*;
import android.content.*;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.os.*;
import android.text.InputType;
import android.view.*;
import android.widget.*;
import com.google.firebase.messaging.FirebaseMessaging;
import org.json.*;
import java.text.NumberFormat;
import java.text.SimpleDateFormat;
import java.util.*;
import java.util.concurrent.*;
import java.util.function.Consumer;

public final class MainActivity extends Activity {
 private static final int BG=0xfff2f8f4,WHITE=0xffffffff,INK=0xff193328,MUTED=0xff516e60,GREEN=0xff176747,SOFT=0xffdcf1e4,BORDER=0xffd7e8dc;
 private final ExecutorService io=Executors.newSingleThreadExecutor();
 private SupabaseApi api; private LinearLayout root,body,nav,header; private ScrollView scroll;
 private boolean demo=false,manager=true; private String role="manager",buildingId="",unitId="",buildingName="",phone="",current="overview";
 private JSONArray scopes=new JSONArray(),demoCatalog=new JSONArray(),units=new JSONArray();private JSONObject demoSnapshot;private long pageEpoch=0;
 private long otpRetryAt;
 private boolean busy=false,writing=false,canManage=true;private Consumer<byte[]> selectedImage;private String pendingRole="manager";
 private static final int EXPORT_REPORT=93;
 private List<List<?>> pendingReport;
 private String pendingReportUser="",pendingReportBuilding="";
 private static final List<String> BOARD_SECTIONS=Arrays.asList("general","announcements","rules");
 private static final String[][] SECTIONS={
 {"units","واحدها","units"},{"balances","حساب تفصیلی",""},{"invoices","صورتحساب","invoices"},{"payments","دریافت‌ها","payments"},
 {"funds","صندوق‌ها","accounts"},{"expenses","هزینه‌ها","expenses"},{"charges","اعلام شارژ","charge_periods"},{"transfers","انتقال صندوق","account_transfers"},
 {"checks","چک‌ها","checks"},{"receipts","رسیدها","payment_receipts"},{"reports","گزارش‌ها",""},{"general","اخبار عمومی",""},{"announcements","اخبار ساختمان","announcements"},
 {"polls","نظرخواهی","building_polls"},{"messages","گفتگو","conversations"},{"rules","قوانین آپارتمان‌نشینی","building_rules"},{"spaces","مشاعات","common_spaces"},
 {"reservations","رزرو","space_reservations"},{"repairs","تعمیرات","maintenance_requests"},{"assets","دارایی‌ها","assets"},{"services","سرویس دوره‌ای","service_schedules"},
 {"contractors","پیمانکاران","contractors"},{"staff","اعضا",""},{"notifications","اعلان‌ها","notification_events"}};
 interface Work<T>{T run()throws Exception;}
 @Override public void onCreate(Bundle saved){super.onCreate(saved);api=new SupabaseApi(this);IdealMessagingService.channel(this);chooser();}
 @Override protected void onDestroy(){++pageEpoch;io.shutdownNow();super.onDestroy();}
 private int dp(float n){return (int)(getResources().getDisplayMetrics().density*n+.5f);}
 private GradientDrawable rounded(int color,int radius,boolean border){GradientDrawable d=new GradientDrawable();d.setColor(color);d.setCornerRadius(dp(radius));if(border)d.setStroke(dp(1),BORDER);return d;}
 private TextView text(String content,float size,int color,boolean bold){TextView t=new TextView(this);t.setText(content);t.setTextSize(size);t.setTextColor(color);t.setGravity(Gravity.RIGHT);t.setTypeface(Typeface.DEFAULT,bold?Typeface.BOLD:Typeface.NORMAL);t.setLineSpacing(dp(2),1.08f);return t;}
 private LinearLayout vertical(){LinearLayout v=new LinearLayout(this);v.setOrientation(LinearLayout.VERTICAL);v.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);return v;}
 private LinearLayout row(){LinearLayout l=new LinearLayout(this);l.setOrientation(LinearLayout.HORIZONTAL);l.setGravity(Gravity.CENTER_VERTICAL);l.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);return l;}
 private void space(LinearLayout parent,int value){View s=new View(this);parent.addView(s,new LinearLayout.LayoutParams(1,dp(value)));}
 private void line(LinearLayout p,String s,float size,int color,boolean bold){TextView t=text(s,size,color,bold);p.addView(t,new LinearLayout.LayoutParams(-1,-2));}
 private Button button(String title,boolean primary,Runnable action){Button b=new Button(this);b.setAllCaps(false);b.setText(title);b.setTextSize(14);b.setTextColor(primary?WHITE:GREEN);b.setBackground(rounded(primary?GREEN:SOFT,13,false));b.setMinHeight(dp(46));b.setPadding(dp(10),dp(7),dp(10),dp(7));b.setOnClickListener(v->action.run());return b;}
 private void addButton(LinearLayout p,String title,boolean primary,Runnable action){Button b=button(title,primary,action);LinearLayout.LayoutParams lp=new LinearLayout.LayoutParams(-1,-2);lp.topMargin=dp(6);lp.bottomMargin=dp(3);p.addView(b,lp);}
 private LinearLayout card(LinearLayout parent){LinearLayout l=vertical();l.setPadding(dp(16),dp(15),dp(16),dp(15));l.setBackground(rounded(WHITE,17,true));LinearLayout.LayoutParams lp=new LinearLayout.LayoutParams(-1,-2);lp.topMargin=dp(9);lp.bottomMargin=dp(4);parent.addView(l,lp);return l;}
 private void shell(String title,boolean withNav){
  ++pageEpoch;
  root=vertical();root.setBackgroundColor(BG);root.setFitsSystemWindows(true);setContentView(root);
  if(Build.VERSION.SDK_INT>=23)getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_LIGHT_STATUS_BAR);
  if(Build.VERSION.SDK_INT>=30){root.setOnApplyWindowInsetsListener((v,insets)->{android.graphics.Insets i=insets.getInsets(WindowInsets.Type.systemBars());v.setPadding(i.left,i.top,i.right,i.bottom);return WindowInsets.CONSUMED;});root.requestApplyInsets();}
  header=row();header.setPadding(dp(14),dp(7),dp(14),dp(7));header.setBackgroundColor(WHITE);TextView t=text(title,18,INK,true);header.addView(t,new LinearLayout.LayoutParams(0,dp(48),1));if(withNav){header.addView(button("تغییر ساختمان",false,this::pickScope),new LinearLayout.LayoutParams(-2,dp(44)));}root.addView(header,new LinearLayout.LayoutParams(-1,-2));
  scroll=new ScrollView(this);scroll.setFillViewport(true);body=vertical();body.setPadding(dp(15),dp(14),dp(15),dp(18));scroll.addView(body,new ScrollView.LayoutParams(-1,-2));root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));
  if(withNav){nav=row();nav.setBackgroundColor(WHITE);String[] labels={"خانه","واحدها","مالی","بیشتر","اعلان‌ها"};String[] ids={"overview","units","invoices","more","notifications"};for(int n=0;n<labels.length;n++){final String id=ids[n];Button b=button(labels[n],current.equals(id),()->openSection(id));b.setTextSize(11);LinearLayout.LayoutParams lp=new LinearLayout.LayoutParams(0,dp(53),1);lp.setMargins(dp(3),dp(6),dp(3),dp(6));nav.addView(b,lp);}root.addView(nav);}
 }
 private String fa(long n){return NumberFormat.getInstance(new Locale("fa","IR")).format(n);}
 private String money(long n){return fa(n)+" تومان";}
 private String today(){SimpleDateFormat s=new SimpleDateFormat("yyyy-MM-dd",Locale.US);s.setTimeZone(TimeZone.getTimeZone("Asia/Tehran"));return s.format(new Date());}
 private String digits(String s){StringBuilder out=new StringBuilder();for(char ch:s.toCharArray()){int v=Character.digit(ch,10);out.append(v>=0?(char)('0'+v):ch);}return out.toString();}
 private String safeError(Exception e){String m=String.valueOf(e.getMessage());if(m.contains("phone_provider_disabled")||m.toLowerCase(Locale.ROOT).contains("phone signups are disabled"))return "ورود پیامکی هنوز روی سرور فعال نشده است.";if(m.contains("429"))return "درخواست‌ها زیاد است. کمی صبر کنید و دوباره تلاش کنید.";if(m.contains("expired")||m.contains("otp_expired"))return "کد تأیید نامعتبر یا منقضی شده است.";if(m.contains("401")||m.contains("Authentication"))return "نشست شما منقضی شده یا ورود لازم است.";if(m.contains("403")||m.contains("Not authorized")||m.contains("42501"))return "دسترسی لازم برای این عملیات را ندارید.";if(m.contains("Server configuration"))return "تنظیمات سرور در نسخه نصب‌شده کامل نیست.";if(m.contains("Invalid")||m.contains("400"))return "اطلاعات معتبر نیست یا شرایط ثبت فراهم نیست.";return "ارتباط یا عملیات انجام نشد؛ دوباره تلاش کنید.";}
 private <T> void task(Work<T> work,Consumer<T> success){long token=pageEpoch;busy=true;io.execute(()->{try{T result=work.run();runOnUiThread(()->{if(token!=pageEpoch||isFinishing())return;busy=false;writing=false;success.accept(result);});}catch(Exception error){runOnUiThread(()->{if(token!=pageEpoch||isFinishing())return;busy=false;writing=false;Toast.makeText(this,safeError(error),Toast.LENGTH_LONG).show();line(body,safeError(error),13,MUTED,false);});}});}
 private JSONArray array(Object result){return result instanceof JSONArray?(JSONArray)result:new JSONArray();}
 private List<JSONObject> list(JSONArray arr){List<JSONObject> out=new ArrayList<>();if(arr!=null)for(int i=0;i<arr.length();i++){JSONObject item=arr.optJSONObject(i);if(item!=null)out.add(item);}return out;}
 private void chooser(){demo=false;buildingId="";unitId="";current="overview";shell("آپارتمان‌یار",false);LinearLayout intro=card(body);line(intro,"مدیریت ساده و امن ساختمان",23,GREEN,true);space(intro,8);line(intro,"نسخه بومی اندروید · بدون مرورگر داخلی",13,MUTED,false);for(String[] option:new String[][]{{"manager","مدیر ساختمان"},{"resident","مالک یا ساکن"}}){addButton(intro,option[1],true,()->{pendingRole=option[0];if(api.signedIn())loadRealScopes();else login(false);});}if(api.signedIn())addButton(intro,"خروج از حساب",false,this::logout);if(!api.configured())line(intro,"تنظیمات اتصال نسخه انتشار لازم است.",13,MUTED,false);}
 private String phoneInE164(String input){
  String number=digits(input).replaceAll("[\\s()-]","");
  if(number.startsWith("0098"))return "+"+number.substring(2);
  if(number.matches("98[0-9]{10}"))return "+"+number;
  return number.startsWith("0")?"+98"+number.substring(1):number;
 }
 private void sendLoginCode(){
  task(()->{api.sendOtp(phone);return true;},ok->{
   otpRetryAt=android.os.SystemClock.elapsedRealtime()+60_000;
   login(true);
  });
 }
 private void login(boolean sent){
  shell("ورود امن",false);
  LinearLayout c=card(body);
  line(c,sent?"کد تأیید پیامکی":"شماره موبایل",22,INK,true);
  line(c,sent?"کد شش‌رقمی ارسال‌شده به "+phone:"ورود با رمز یک‌بارمصرف",13,MUTED,false);
  EditText input=new EditText(this);
  input.setSingleLine(true);input.setTextDirection(View.TEXT_DIRECTION_LTR);
  input.setInputType(sent?InputType.TYPE_CLASS_NUMBER:InputType.TYPE_CLASS_PHONE);
  input.setTextSize(19);input.setHint(sent?"کد تأیید":"۰۹۱۲۱۲۳۴۵۶۷");
  if(sent&&android.os.Build.VERSION.SDK_INT>=26)input.setAutofillHints("smsOTPCode");
  if(!sent&&!phone.isEmpty())input.setText(phone);
  c.addView(input);
  addButton(c,sent?"تأیید و ورود":"دریافت کد",true,()->{
   if(busy)return;
   String value=digits(input.getText().toString()).replaceAll("\\s","");
   if(!sent){
    String number=phoneInE164(value);
    if(!number.matches("\\+989[0-9]{9}")){input.setError("شماره موبایل ایران را وارد کنید.");return;}
    phone=number;sendLoginCode();return;
   }
   if(!value.matches("[0-9]{6}")){input.setError("کد شش‌رقمی را وارد کنید.");return;}
   task(()->{api.verify(phone,value);return true;},ok->loadRealScopes());
  });
  if(sent)addButton(c,"ارسال دوباره کد",false,()->{
   if(busy)return;
   long remaining=otpRetryAt-android.os.SystemClock.elapsedRealtime();
   if(remaining>0){
    Toast.makeText(this,"ارسال دوباره پس از "+fa((remaining+999)/1000)+" ثانیه",Toast.LENGTH_SHORT).show();
    return;
   }
   sendLoginCode();
  });
  if(!sent)addButton(c,"ورود مهمان",false,this::loadDemoCatalog);
  addButton(c,sent?"تغییر شماره":"بازگشت",false,()->{if(!busy){if(sent)login(false);else chooser();}});
 }
 private void loadDemoCatalog(){demo=true;role="manager";manager=true;shell("ساختمان‌های نمونه",false);line(body,"دریافت داده ساختگی از Supabase…",14,MUTED,false);task(()->array(api.rpc("list_demo_buildings",new JSONObject(),false)),rows->{demoCatalog=rows;demoChoose();});}
 private void demoChoose(){shell("حساب مهمان",false);line(body,"آقای فلاحی، خوش آمدید",22,GREEN,true);line(body,persianDate(new Date()),13,MUTED,false);line(body,"انتخاب ساختمان نمونه",14,MUTED,false);for(JSONObject b:list(demoCatalog)){LinearLayout c=card(body);line(c,b.optString("name").replace(" (دمو)",""),19,INK,true);line(c,"پنج واحد نمونه · "+b.optString("code"),12,MUTED,false);addButton(c,"ورود به ساختمان",true,()->selectGuestBuilding(b));}addButton(body,"بازگشت",false,this::chooser);}
 private void selectGuestBuilding(JSONObject building){
  buildingId=building.optString("id");buildingName=building.optString("name").replace(" (دمو)","");
  role="manager";manager=true;unitId="";demoSnapshot=null;
  shell("حساب مهمان",false);
  task(()->(JSONObject)api.rpc("read_demo_building",SupabaseApi.obj("b",buildingId,"demo_role","manager","u",null),false),data->{
   demoSnapshot=data;units=data.optJSONArray("units");openSection("overview");
  });
 }
 private void loadRealScopes(){demo=false;manager=pendingRole.equals("manager");role=manager?"manager":"resident";shell("ساختمان‌های من",false);line(body,"در حال دریافت دسترسی‌های حساب…",14,MUTED,false);
  task(()->{if(!manager)return array(api.rpc("my_resident_units",new JSONObject(),true));
   JSONArray b=api.table("buildings?select=id,name,address,code,archived_at&order=name.asc",true);JSONArray m=api.table("building_members?select=building_id,role&user_id=eq."+SupabaseApi.enc(api.userId()),true);Map<String,String> allowed=new HashMap<>();for(JSONObject x:list(m))if(Arrays.asList("manager","accountant","maintenance").contains(x.optString("role"))){String id=x.optString("building_id");if(!allowed.containsKey(id)||x.optString("role").equals("manager"))allowed.put(id,x.optString("role"));}JSONArray filtered=new JSONArray();for(JSONObject x:list(b))if(allowed.containsKey(x.optString("id"))){x.put("membership_role",allowed.get(x.optString("id")));filtered.put(x);}return filtered;},result->{scopes=result;pickScope();});
 }
 private void pickScope(){if(writing)return;if(demo){demoChoose();return;}shell(manager?"ساختمان‌های من":"واحدهای من",false);if(scopes.length()==0)line(body,manager?"هنوز ساختمان مدیریتی ثبت نشده است.":"هنوز واحدی به این حساب متصل نشده است.",15,MUTED,false);
 for(JSONObject x:list(scopes)){LinearLayout c=card(body);String n=manager?x.optString("name"):x.optString("building_name")+" · واحد "+x.optString("unit_number");line(c,n,19,INK,true);if(manager)line(c,x.optString("address"),13,MUTED,false);else line(c,x.optString("kind").equals("owner")?"مالک":"مستأجر",13,MUTED,false);addButton(c,"ورود",true,()->{canManage=manager&&x.optString("membership_role").equals("manager");buildingId=manager?x.optString("id"):x.optString("building_id");buildingName=manager?x.optString("name"):x.optString("building_name");unitId=manager?"":x.optString("unit_id");role=manager?"manager":x.optString("kind").equals("owner")?"owner":"resident";openSection("overview");});}
 if(manager)addButton(body,"ثبت ساختمان جدید",true,()->form("ثبت ساختمان",new String[]{"نام ساختمان","آدرس"},new String[]{"",""},v->mutate(()->api.rpc("create_building",SupabaseApi.obj("p_name",v[0],"p_address",v[1]),true),this::loadRealScopes)));
 addButton(body,"پروفایل کاربری",false,()->profile(this::pickScope));
 addButton(body,"تغییر نقش",false,this::chooser);addButton(body,"خروج",false,this::logout);}
 private void profile(Runnable back){
  shell("پروفایل کاربری",false);
  LinearLayout info=card(body);
  line(info,"شماره تأییدشده",13,MUTED,false);
  line(info,api.signedInPhone(),17,INK,true);
  addButton(info,"بازگشت",false,back);
  task(api::profileName,name->addButton(info,"ویرایش نام",true,()->form(
    "نام و نام خانوادگی",new String[]{"نام و نام خانوادگی"},new String[]{name},values->{
     String value=values[0].trim();
     if(value.isEmpty()||value.length()>120)throw new IllegalArgumentException("Invalid name");
     mutate(()->{api.saveProfile(value);return null;},()->profile(back));
    }
  )));
 }
 private void logout(){if(writing)return;new AlertDialog.Builder(this).setTitle("خروج از حساب").setMessage("از حساب کاربری خارج شوید؟").setNegativeButton("انصراف",null).setPositiveButton("خروج",(d,w)->{task(()->{try{api.rpc("unregister_push_device",SupabaseApi.obj("p_device_key",IdealMessagingService.deviceKey(this)),true);}catch(Exception ignored){}getSharedPreferences("push-settings",MODE_PRIVATE).edit().putBoolean("enabled",false).apply();if(BuildConfig.FCM_CONFIGURED)try{FirebaseMessaging.getInstance().setAutoInitEnabled(false);FirebaseMessaging.getInstance().deleteToken();}catch(Exception ignored){}api.signOut();return true;},x->chooser());}).show();}
 private String title(String id){if(id.equals("payments")&&!manager)return "پرداخت‌های من";for(String[] s:SECTIONS)if(s[0].equals(id))return s[1];return id.equals("more")?"همه امکانات":"داشبورد";}
 private boolean residentAllowed(String s){return Arrays.asList("units","balances","invoices","payments","receipts","general","announcements","polls","messages","rules","spaces","reservations","repairs","notifications").contains(s);}
 private String tableFor(String id){for(String[] s:SECTIONS)if(s[0].equals(id))return s[2];return "";}
 private void openSection(String id){
  if(writing)return;
  current=id;shell("آپارتمان‌یار",true);
  if(demo){renderDemo(id);return;}
  if(id.equals("more")){renderMenu();return;}
  if(id.equals("notifications")){notificationScreen();return;}
  if(id.equals("overview")){loadDashboard();return;}
  if(!manager&&!residentAllowed(id)){line(body,"این بخش در حساب ساکن در دسترس نیست.",13,MUTED,false);return;}
  if(BOARD_SECTIONS.contains(id))renderBoardNavigation();
  line(body,title(id),22,INK,true);
  if(!id.equals("general"))line(body,buildingName,13,MUTED,false);
  if(id.equals("rules"))renderApartmentGuide();
  task(()->loadPage(id),rows->renderRows(id,rows));
 }
 private void renderBoardNavigation(){
  LinearLayout tabs=row();
  for(String section:BOARD_SECTIONS){
   Button tab=button(title(section),current.equals(section),()->openSection(section));
   tab.setTextSize(13);
   LinearLayout.LayoutParams params=new LinearLayout.LayoutParams(0,-2,1);
   params.setMargins(dp(2),dp(4),dp(2),dp(10));
   tabs.addView(tab,params);
  }
  body.addView(tabs);
 }
 private void renderApartmentGuide(){
  LinearLayout guide=card(body);
  line(guide,"راهنمای همسایگی",17,INK,true);
  line(guide,"در ساعات استراحت از صدای بلند و کارهای تعمیراتی غیرضروری خودداری کنید.",14,MUTED,false);
  line(guide,"راهرو و مسیرهای خروج اضطراری را از وسایل شخصی خالی نگه دارید.",14,MUTED,false);
  line(guide,"آسیب یا خرابی مشاعات را به مدیر یا مسئول نگهداری اطلاع دهید.",14,MUTED,false);
  line(body,"مقررات اختصاصی ساختمان",17,INK,true);
 }
 private void renderMenu(){line(body,"امکانات ساختمان",22,INK,true);for(String[] s:SECTIONS)if((manager||residentAllowed(s[0]))&&(!demo||demoHas(s[0])))addButton(body,title(s[0]),false,()->openSection(s[0]));addButton(body,"تغییر نقش و ساختمان",false,this::pickScope);if(!demo){addButton(body,"پروفایل کاربری",false,()->profile(()->openSection("more")));addButton(body,"خروج از حساب",false,this::logout);}}
 private boolean demoHas(String section){if(section.equals("units")||BOARD_SECTIONS.contains(section))return true;if(demoSnapshot==null)return false;for(JSONObject o:list(demoSnapshot.optJSONArray("records")))if(section.equals(o.optString("section")))return true;return false;}
 private void renderDemo(String id){if(demoSnapshot==null){line(body,"اطلاعات حساب مهمان بارگیری نشده است.",14,MUTED,false);return;}if(id.equals("more")){renderMenu();return;}if(id.equals("notifications")){line(body,"اعلان حساب مهمان",20,INK,true);line(card(body),"پس از ورود واقعی امکان فعال کردن اعلان دستگاه وجود دارد.",13,MUTED,false);return;}LinearLayout h=card(body);h.setBackground(rounded(GREEN,19,false));line(h,buildingName,23,WHITE,true);line(h,"آقای فلاحی، خوش آمدید",17,WHITE,true);line(h,persianDate(new Date()),13,WHITE,false);
  if(id.equals("overview")||BOARD_SECTIONS.contains(id))renderBoardNavigation();
  if(id.equals("general")){
   line(body,title(id),21,INK,true);
   LinearLayout news=card(body);
   line(news,"راهنمای اعلان‌های آپارتمان‌یار",17,INK,true);
   line(news,"برای دریافت اعلان‌های ساختمان، تنظیمات اعلان را از حساب خود بررسی کنید.",14,MUTED,false);
   line(news,"خبر نمونه",12,MUTED,false);
   return;
  }
  if(id.equals("overview")){long paid=0,debt=0,expenses=0;for(JSONObject r:list(demoSnapshot.optJSONArray("records"))){long amount=r.optLong("amount");switch(r.optString("section")){case "payments":paid+=amount;break;case "balances":debt+=amount;break;case "expenses":expenses+=amount;break;}}
   if(manager)metric("مانده صندوق",money(demoSnapshot.optJSONObject("building").optLong("opening_cash")+paid-expenses));metric("مانده حساب‌ها",money(debt));metric(manager?"دریافت‌های ثبت‌شده":"پرداخت‌های من",money(paid));metric("تعداد واحد قابل نمایش",fa(units.length()));line(body,"آخرین تغییرات",20,INK,true);for(JSONObject event:list(demoSnapshot.optJSONArray("records")))if(Arrays.asList("receipts","repairs").contains(event.optString("section")))line(card(body),event.optString("title"),15,INK,true);renderMenu();return;}
  if(id.equals("units")){for(JSONObject u:list(units)){LinearLayout c=card(body);line(c,"واحد "+fa(u.optInt("number")),19,INK,true);line(c,fa(u.optInt("area"))+" متر · "+fa(u.optInt("occupants"))+" نفر · طبقه "+fa(u.optInt("floor")),13,MUTED,false);if(manager)line(c,u.optString("owner_label")+" · "+u.optString("tenant_label"),13,INK,false);}return;}
  line(body,title(id),21,INK,true);if(id.equals("rules"))renderApartmentGuide();int count=0;for(JSONObject r:list(demoSnapshot.optJSONArray("records")))if(id.equals(r.optString("section"))){LinearLayout c=card(body);line(c,id.equals("payments")&&!manager?"پرداخت شارژ":r.optString("title"),17,INK,true);line(c,r.optString("detail"),13,MUTED,false);if(!r.isNull("amount"))line(c,money(r.optLong("amount")),18,GREEN,true);line(c,r.optString("status"),11,GREEN,false);count++;}if(count==0)line(body,"برای این نقش داده نمونه‌ای در این بخش وجود ندارد.",13,MUTED,false);}
 private void metric(String name,String value){LinearLayout c=card(body);line(c,name,12,MUTED,false);line(c,value,23,GREEN,true);}
 private void loadDashboard(){LinearLayout h=card(body);h.setBackground(rounded(GREEN,20,false));line(h,buildingName,25,WHITE,true);line(h,"مدیریت ساختمان · "+(manager?"مدیر":role.equals("owner")?"حساب مالک":"حساب ساکن"),13,WHITE,false);
 TextView welcome=text("خوش آمدید",18,WHITE,true);h.addView(welcome);line(h,persianDate(new Date()),13,WHITE,false);
 renderBoardNavigation();
 task(()->{if(manager){JSONArray u=api.table("units?select=id,number&building_id=eq."+SupabaseApi.enc(buildingId)+"&order=number.asc",true);JSONArray tx=api.tableAll("financial_transactions?select=amount,transaction_type&building_id=eq."+SupabaseApi.enc(buildingId)+"&order=id.asc",true);long cash=0;for(JSONObject t:list(tx))cash+=(Arrays.asList("receipt","adjustment_in","transfer_in").contains(t.optString("transaction_type"))?1:-1)*t.optLong("amount");return SupabaseApi.obj("units",u.length(),"cash",cash);}JSONArray b=array(api.rpc("resident_role_balance",SupabaseApi.obj("b",buildingId,"u",unitId,"target_role",role),true));return b.optJSONObject(0)==null?new JSONObject():b.getJSONObject(0);},result->{if(manager){metric("مانده صندوق",money(result.optLong("cash")));metric("تعداد واحدها",fa(result.optLong("units")));}else{metric("بدهی",money(result.optLong("debt")));metric("اعتبار",money(result.optLong("credit")));}line(body,"دسترسی سریع",18,INK,true);for(String id:new String[]{"units","invoices","payments","spaces","repairs"})addButton(body,title(id),false,()->openSection(id));addButton(body,"همه امکانات",true,()->openSection("more"));loadHomeActivity(welcome);});}
 private String persianDate(Date date){
  android.icu.text.DateFormat format=android.icu.text.DateFormat.getDateInstance(
   android.icu.text.DateFormat.FULL,new android.icu.util.ULocale("fa_IR@calendar=persian"));
  format.setTimeZone(android.icu.util.TimeZone.getTimeZone("Asia/Tehran"));
  return format.format(date);
 }
 private void loadHomeActivity(TextView welcome){
  task(()->{
   String name=api.profileName();
   String scope="&building_id=eq."+SupabaseApi.enc(buildingId);
   if(!manager)scope+="&unit_id=eq."+SupabaseApi.enc(unitId);
   List<JSONObject> events=list(api.table("maintenance_requests?select=id,unit_id,title,created_at"+scope+"&order=created_at.desc,id.desc&limit=8",true));
   String payScope=scope+(manager?"":"&responsibility=eq."+role);
   for(JSONObject receipt:list(api.table("payment_receipts?select=id,unit_id,amount,object_path,created_at"+payScope+"&status=neq.uploading&order=created_at.desc,id.desc&limit=8",true))){
    receipt.put("title","اعلام پرداخت شارژ · "+money(receipt.optLong("amount")));events.add(receipt);
   }
   events.sort((left,right)->right.optString("created_at").compareTo(left.optString("created_at")));
   JSONArray visible=new JSONArray();
   for(int i=0;i<Math.min(8,events.size());i++)visible.put(events.get(i));
   JSONArray labels=manager?api.tableAll("units?select=id,number&building_id=eq."+SupabaseApi.enc(buildingId)+"&order=id",true):new JSONArray();
   return SupabaseApi.obj("name",name,"events",visible,"units",labels);
  },result->{
   String name=result.optString("name");if(!name.isEmpty())welcome.setText(name+"، خوش آمدید");
   LinearLayout feed=card(body);line(feed,"آخرین تغییرات",18,INK,true);
   Map<String,String> labels=new HashMap<>();
   for(JSONObject unit:list(result.optJSONArray("units")))labels.put(unit.optString("id"),unit.optString("number"));
   JSONArray events=result.optJSONArray("events");
   if(events==null||events.length()==0)line(feed,"هنوز فعالیتی ثبت نشده است.",14,MUTED,false);
   for(JSONObject item:list(events)){
    String number=labels.get(item.optString("unit_id"));
    line(feed,(number!=null?"واحد "+number+" · ":"")+item.optString("title"),15,INK,true);
    String path=item.optString("object_path","");
    if(!path.isEmpty()&&!item.isNull("object_path"))addButton(feed,"نمایش تصویر فیش",false,()->{
     if(busy)return;
     task(()->api.readReceiptImage(path),bitmap->{
      ImageView image=new ImageView(this);image.setImageBitmap(bitmap);image.setAdjustViewBounds(true);
      new AlertDialog.Builder(this).setTitle("تصویر فیش واریزی").setView(image).setPositiveButton("بستن",null).show();
     });
    });
   }
  });
 }
 private JSONArray loadPage(String id)throws Exception{
  if(id.equals("general"))return array(api.rpc("current_app_announcements",new JSONObject(),true));
  if(id.equals("balances")||id.equals("reports")){if(manager)return array(api.rpc("report_role_balances",SupabaseApi.obj("b",buildingId),true));return array(api.rpc("resident_role_balance",SupabaseApi.obj("b",buildingId,"u",unitId,"target_role",role),true));}
  if(id.equals("staff"))return array(api.rpc("list_staff",SupabaseApi.obj("b",buildingId),true));
  if(id.equals("invoices")&&!manager){JSONArray out=new JSONArray();for(JSONObject row:list(array(api.rpc("resident_invoices",SupabaseApi.obj("b",buildingId,"u",unitId),true))))if(role.equals(row.optString("responsibility")))out.put(row);return out;}
  String table=tableFor(id);if(table.isEmpty())return new JSONArray();String filter="building_id=eq."+SupabaseApi.enc(buildingId);
  if(!manager&&id.equals("units"))filter+="&id=eq."+SupabaseApi.enc(unitId);
  if(!manager&&Arrays.asList("payments","receipts","reservations","repairs","messages").contains(id))filter+="&unit_id=eq."+SupabaseApi.enc(unitId);
  if(!manager&&Arrays.asList("payments","receipts").contains(id))filter+="&responsibility=eq."+role;
  return api.tableAll(table+"?select=*&"+filter+"&order=id.asc",true);
 }
 private String rowTitle(String id,JSONObject r){switch(id){case "units":return "واحد "+r.optString("number");case "balances":return "حساب "+label(r.optString("responsibility"));case "payments":return manager?"دریافت شارژ":"پرداخت شارژ";case "checks":return "چک "+r.optString("number");case "messages":return "گفتگوی ساختمان";case "staff":return label(r.optString("role"));case "reservations":return "رزرو مشاعات";case "receipts":return "اعلام واریزی";case "transfers":return "انتقال صندوق";default:return r.optString("name",r.optString("title",r.optString("period_title",r.optString("invoice_number",title(id)))));}}
 private String label(String s){switch(s){case "manager":return "مدیر";case "accountant":return "حسابدار";case "maintenance":return "تأسیسات";case "resident":case "tenant":return "ساکن";case "owner":return "مالک";case "paid":return "پرداخت شده";case "issued":return "صادر شده";case "partially_paid":return "پرداخت جزئی";case "pending":return "در انتظار";case "approved":return "تأیید شده";case "rejected":return "رد شده";case "draft":return "پیش‌نویس";case "open":return "باز";case "closed":return "پایان یافته";case "published":return "منتشر شده";case "active":return "فعال";default:return s;}}
 private void renderRows(String id,JSONArray rows){if(canManage&&manager&&id.equals("units"))units=rows;renderActions(id);if(rows.length()==0){line(card(body),"هنوز اطلاعاتی ثبت نشده است.",14,MUTED,false);return;}if(id.equals("reports"))addButton(body,"ذخیره گزارش Excel",false,()->exportReport(rows));for(JSONObject r:list(rows)){LinearLayout c=card(body);line(c,rowTitle(id,r),17,INK,true);if(id.equals("units"))line(c,"متراژ "+fa(r.optLong("area"))+" · نفرات "+fa(r.optLong("occupants"))+" · طبقه "+r.optString("floor"),13,MUTED,false);for(String k:new String[]{"description","body","note","reference","phone","due_on","paid_at","occurred_at","published_at","next_due_on","starts_at","status"})if(r.has(k)&&!r.isNull(k)&&!r.optString(k).isEmpty())line(c,k.equals("status")?label(r.optString(k)):r.optString(k),12,MUTED,false);
   if(r.has("principal"))line(c,"مانده: "+money(r.optLong("principal")-r.optLong("discount")+r.optLong("penalty")-r.optLong("paid_amount")),18,GREEN,true);else if(r.has("amount"))line(c,money(r.optLong("amount")),18,GREEN,true);
   if(r.has("debt")){line(c,"بدهی: "+money(r.optLong("debt")),15,GREEN,true);line(c,"اعتبار: "+money(r.optLong("credit")),13,MUTED,false);}if(r.has("responsibility"))line(c,"حساب "+label(r.optString("responsibility")),12,MUTED,false);
   if(canManage&&manager&&id.equals("charges")&&r.optString("status").equals("draft"))addButton(c,"صدور صورتحساب",true,()->confirm("صورتحساب صادر شود؟",()->mutate(()->api.rpc("issue_charge_period",SupabaseApi.obj("p",r.optString("id")),true),()->openSection(id))));
   if(id.equals("messages"))addButton(c,"باز کردن گفتگو",true,()->openConversation(r.optString("id")));
   if(id.equals("polls"))addButton(c,"مشاهده نظرخواهی",true,()->openPoll(r));
   if(manager&&canManage&&id.equals("invoices")&&!Arrays.asList("draft","cancelled").contains(r.optString("status")))addButton(c,"اصلاح تخفیف یا جریمه",false,()->form("اصلاح صورتحساب",new String[]{"تخفیف","جریمه","علت"},new String[]{r.optString("discount","0"),r.optString("penalty","0"),""},v->mutate(()->api.rpc("adjust_invoice",SupabaseApi.obj("b",buildingId,"invoice_id",r.optString("id"),"new_discount",Long.parseLong(v[0]),"new_penalty",Long.parseLong(v[1]),"reason",v[2],"request_id",UUID.randomUUID().toString()),true),()->openSection(id))));
   if(manager&&canManage&&id.equals("checks")&&r.optString("status").equals("pending")){for(String state:new String[]{"cleared","returned","cancelled"})addButton(c,state.equals("cleared")?"وصول یا پرداخت":state.equals("returned")?"برگشت":"لغو چک",false,()->confirm("وضعیت چک ثبت شود؟",()->mutate(()->api.rpc("settle_managed_check",SupabaseApi.obj("b",buildingId,"check_id",r.optString("id"),"new_status",state,"cleared_on",state.equals("cleared")?today():null),true),()->openSection(id))));}
   if(manager&&canManage&&id.equals("reservations")&&r.optString("status").equals("pending"))for(String decision:new String[]{"approved","rejected"})addButton(c,decision.equals("approved")?"تأیید رزرو":"رد رزرو",false,()->confirm("نتیجه رزرو ثبت شود؟",()->mutate(()->api.rpc("review_reservation",SupabaseApi.obj("b",buildingId,"reservation",r.optString("id"),"decision",decision),true),()->openSection(id))));
   if(!manager&&id.equals("reservations")&&r.optString("status").equals("pending"))addButton(c,"اعلام واریز رزرو",false,()->form("شماره پیگیری پرداخت",new String[]{"شماره پیگیری"},new String[]{""},v->mutate(()->api.rpc("submit_space_reservation_payment",SupabaseApi.obj("b",buildingId,"reservation",r.optString("id"),"reference",v[0]),true),()->openSection(id))));
   if(manager&&canManage&&id.equals("repairs"))addButton(c,"بررسی درخواست",false,()->form("وضعیت تعمیر",new String[]{"وضعیت (review/approved/in_progress/completed/rejected)","پاسخ مدیر","مسئول"},new String[]{"review","",""},v->mutate(()->api.rpc("update_maintenance_request",SupabaseApi.obj("b",buildingId,"rid",r.optString("id"),"new_status",v[0],"response",v[1],"assignee",v[2]),true),()->openSection(id))));
   if(manager&&canManage&&id.equals("services"))addButton(c,"ثبت انجام سرویس",false,()->form("ثبت سرویس",new String[]{"تاریخ انجام میلادی","شرح"},new String[]{today(),""},v->mutate(()->api.rpc("complete_service_schedule",SupabaseApi.obj("b",buildingId,"schedule_id",r.optString("id"),"completed_on",v[0],"details",v[1],"request_id",UUID.randomUUID().toString()),true),()->openSection(id))));
   if(manager&&canManage&&id.equals("staff"))addButton(c,"لغو دسترسی عضو",false,()->confirm("دسترسی این عضو حذف شود؟",()->mutate(()->api.rpc("remove_staff",SupabaseApi.obj("b",buildingId,"member_id",r.optString("member_id")),true),()->openSection(id))));
   if(manager&&canManage&&id.equals("receipts")&&r.optString("status").equals("submitted")){addButton(c,"ثبت دریافت بانکی",true,()->pickTable("accounts",a->confirm("واریزی در صندوق و حساب واحد ثبت شود؟",()->mutate(()->api.rpc("post_receipt_payment",SupabaseApi.obj("b",buildingId,"rid",r.optString("id"),"a",a.optString("id")),true),()->openSection(id)))));addButton(c,"رد رسید",false,()->form("رد رسید",new String[]{"علت رد"},new String[]{""},v->mutate(()->api.rpc("review_receipt",SupabaseApi.obj("b",buildingId,"rid",r.optString("id"),"decision","rejected","p_note",v[0]),true),()->openSection(id))));}
   if(id.equals("invoices"))addButton(c,"چاپ صورتحساب",false,()->NativePrint.print(this,rowTitle(id,r),r));
   if(canManage&&manager&&id.equals("units"))addButton(c,"مشخصات و اعضای واحد",false,()->unitDetails(r));
 }
 }
 private void confirm(String message,Runnable fn){new AlertDialog.Builder(this).setTitle("تأیید عملیات").setMessage(message).setNegativeButton("انصراف",null).setPositiveButton("تأیید",(d,w)->fn.run()).show();}
 private void mutate(Work<Object> work,Runnable after){if(busy||writing)return;writing=true;task(work,result->{Toast.makeText(this,"عملیات ثبت شد",Toast.LENGTH_SHORT).show();after.run();});}
 private void form(String heading,String[] labels,String[] defaults,Consumer<String[]> submit){LinearLayout c=vertical();c.setPadding(dp(20),dp(10),dp(20),dp(10));EditText[] fields=new EditText[labels.length];for(int i=0;i<labels.length;i++){line(c,labels[i],13,MUTED,false);EditText e=new EditText(this);e.setTextSize(16);e.setSingleLine(true);e.setText(defaults.length>i?defaults[i]:"");c.addView(e);fields[i]=e;}ScrollView v=new ScrollView(this);v.addView(c);new AlertDialog.Builder(this).setTitle(heading).setView(v).setNegativeButton("انصراف",null).setPositiveButton("ثبت",(d,w)->{String[] values=new String[fields.length];for(int i=0;i<values.length;i++)values[i]=digits(fields[i].getText().toString()).trim();try{submit.accept(values);}catch(Exception e){Toast.makeText(this,"مقادیر فرم را بررسی کنید.",Toast.LENGTH_LONG).show();}}).show();}
 private void choose(String title,List<JSONObject> options,java.util.function.Function<JSONObject,String> format,Consumer<JSONObject> selected){if(options.isEmpty()){Toast.makeText(this,"موردی برای انتخاب وجود ندارد.",Toast.LENGTH_SHORT).show();return;}String[] names=new String[options.size()];for(int i=0;i<names.length;i++)names[i]=format.apply(options.get(i));new AlertDialog.Builder(this).setTitle(title).setItems(names,(d,i)->selected.accept(options.get(i))).setNegativeButton("انصراف",null).show();}
 private void pickTable(String table,Consumer<JSONObject> selected){task(()->api.tableAll(table+"?select=*&building_id=eq."+SupabaseApi.enc(buildingId)+"&order=id.asc",true),rows->choose("انتخاب",list(rows),r->r.optString("name",r.optString("number",r.optString("title","مورد"))),selected));}
 private long amount(String s){long n=Long.parseLong(s.replace(",","").replace("٬",""));if(n<=0||n>1000000000000L)throw new IllegalArgumentException();return n;}
 private void renderActions(String id){
  if(id.equals("units")&&manager&&canManage)addButton(body,"افزودن واحد",true,()->form("واحد جدید",new String[]{"شماره","طبقه","متراژ","تعداد نفرات","پارکینگ","انباری"},new String[]{"","1","80","2","1","1"},v->mutate(()->api.insert("units",SupabaseApi.obj("building_id",buildingId,"number",v[0],"floor",v[1],"area",Double.parseDouble(v[2]),"occupants",Integer.parseInt(v[3]),"parking",Integer.parseInt(v[4]),"storage",Integer.parseInt(v[5]))),()->openSection(id))));
  if(id.equals("transfers")&&manager&&canManage)addButton(body,"انتقال جدید",true,()->pickTable("accounts",source->pickTable("accounts",destination->form("انتقال صندوق",new String[]{"مبلغ تومان","تاریخ میلادی","شرح"},new String[]{"",today(),""},v->mutate(()->api.rpc("create_account_transfer",SupabaseApi.obj("b",buildingId,"source_account",source.optString("id"),"destination_account",destination.optString("id"),"amount",amount(v[0]),"transferred_on",v[1],"note",v[2],"request_id",UUID.randomUUID().toString()),true),()->openSection(id))))));
  if(id.equals("checks")&&manager&&canManage){addButton(body,"چک دریافتی",true,()->pickTable("units",u->pickTable("accounts",a->checkForm("received",u.optString("id"),a.optString("id")))));addButton(body,"چک پرداختی",false,()->pickTable("accounts",a->checkForm("issued",null,a.optString("id"))));}
  if(id.equals("services")&&manager&&canManage)addButton(body,"برنامه دوره‌ای جدید",true,()->pickTable("assets",a->form("برنامه سرویس",new String[]{"عنوان","فاصله روز","موعد میلادی"},new String[]{"","30",today()},v->mutate(()->api.insert("service_schedules",SupabaseApi.obj("building_id",buildingId,"asset_id",a.optString("id"),"title",v[0],"interval_days",Integer.parseInt(v[1]),"next_due_on",v[2],"active",true)),()->openSection(id)))));
  if(id.equals("receipts")&&!manager)addButton(body,"ثبت رسید تصویری",true,()->form("اعلام واریزی",new String[]{"مبلغ تومان","شماره پیگیری","شرح"},new String[]{"","",""},v->pickImage(bytes->{long paid=amount(v[0]);mutate(()->{JSONArray slot=array(api.rpc("create_receipt_upload",SupabaseApi.obj("b",buildingId,"u",unitId,"target_role",role,"amount",paid,"reference",v[1],"note",v[2],"mime_type","image/webp"),true));JSONObject record=slot.getJSONObject(0);api.uploadWebp("apartment-yar-receipts",record.getString("object_path"),bytes);return api.rpc("submit_receipt",SupabaseApi.obj("rid",record.getString("receipt_id")),true);},()->openSection(id));})));
  if(id.equals("funds")&&manager&&canManage)addButton(body,"افزودن صندوق",true,()->form("صندوق جدید",new String[]{"نام صندوق","نوع (cash یا bank)"},new String[]{"","cash"},v->mutate(()->api.rpc("create_account",SupabaseApi.obj("b",buildingId,"account_name",v[0],"account_kind",v[1]),true),()->openSection(id))));
  if(id.equals("charges")&&manager&&canManage)addButton(body,"ساخت دوره شارژ مساوی",true,()->form("دوره شارژ",new String[]{"عنوان","تاریخ صدور میلادی","سررسید میلادی","مبلغ کل تومان"},new String[]{"شارژ ماه جاری",today(),today(),""},v->mutate(()->api.rpc("create_charge_period",SupabaseApi.obj("b",buildingId,"title",v[0],"issued_on",v[1],"due_on",v[2],"total_amount",amount(v[3]),"equal_weight",100,"area_weight",0,"people_weight",0,"parking_weight",0,"storage_weight",0),true),()->openSection(id))));
  if(id.equals("expenses")&&manager&&canManage)addButton(body,"ثبت هزینه",true,()->pickTable("accounts",a->form("ثبت هزینه",new String[]{"عنوان","مبلغ تومان","توضیحات","تاریخ میلادی"},new String[]{"","","",today()},v->mutate(()->api.rpc("record_expense_details",SupabaseApi.obj("b",buildingId,"a",a.optString("id"),"title",v[0],"amount",amount(v[1]),"request_id",UUID.randomUUID().toString(),"category","other","note",v[2],"expense_on",v[3]),true),()->openSection(id)))));
  if(id.equals("payments")&&manager&&canManage)addButton(body,"ثبت دریافت از واحد",true,()->pickTable("units",u->pickTable("accounts",a->form("ثبت دریافت",new String[]{"مبلغ تومان","حساب (owner یا resident)","نام پرداخت‌کننده","توضیح","تاریخ میلادی"},new String[]{"","resident","","",today()},v->mutate(()->api.rpc("record_payment_details",SupabaseApi.obj("b",buildingId,"u",u.optString("id"),"a",a.optString("id"),"amount",amount(v[0]),"method","bank_transfer","request_id",UUID.randomUUID().toString(),"payer_kind",v[1],"payer_name",v[2],"note",v[3],"payment_on",v[4]),true),()->openSection(id))))));
  if(id.equals("announcements")&&manager&&canManage)addButton(body,"انتشار اطلاعیه",true,()->form("اطلاعیه",new String[]{"عنوان","متن"},new String[]{"",""},v->mutate(()->api.rpc("publish_announcement",SupabaseApi.obj("b",buildingId,"u",null,"title",v[0],"body",v[1]),true),()->openSection(id))));
  if(id.equals("rules")&&manager&&canManage)addButton(body,"افزودن قانون",true,()->form("قانون ساختمان",new String[]{"عنوان","متن"},new String[]{"",""},v->mutate(()->api.insert("building_rules",SupabaseApi.obj("building_id",buildingId,"title",v[0],"body",v[1])),()->openSection(id))));
  if(id.equals("polls")&&manager&&canManage)addButton(body,"نظرخواهی جدید",true,()->form("نظرخواهی جدید",new String[]{"عنوان","توضیح","گزینه اول","گزینه دوم"},new String[]{"","","موافق","مخالف"},v->mutate(()->api.rpc("create_building_poll",SupabaseApi.obj("b",buildingId,"p_title",v[0],"p_description",v[1],"p_options",new JSONArray(Arrays.asList(v[2],v[3]))),true),()->openSection(id))));
  if(id.equals("repairs"))addButton(body,"درخواست تعمیر",true,()->form("درخواست تعمیر",new String[]{"عنوان","توضیح"},new String[]{"",""},v->mutate(()->api.rpc("create_maintenance_request",SupabaseApi.obj("b",buildingId,"u",manager?null:unitId,"title",v[0],"category","other","description",v[1],"priority","normal"),true),()->openSection(id))));
  if(id.equals("spaces")&&manager&&canManage)addButton(body,"افزودن مشاع",true,()->form("فضای جدید",new String[]{"نام","توضیح","مسئول نگهداری"},new String[]{"","",""},v->mutate(()->api.insert("common_spaces",SupabaseApi.obj("building_id",buildingId,"name",v[0],"description",v[1],"caretaker",v[2],"status","active")),()->openSection(id))));
  if(id.equals("reservations")&&!manager)addButton(body,"رزرو جدید",true,()->pickTable("common_spaces",s->form("رزرو "+s.optString("name"),new String[]{"تاریخ میلادی yyyy-mm-dd","ساعت شروع","ساعت پایان","تعداد نفر"},new String[]{today(),"18:00","20:00","2"},v->mutate(()->api.rpc("reserve_space_local",SupabaseApi.obj("b",buildingId,"s",s.optString("id"),"u",unitId,"local_date",v[0],"start_time",v[1],"end_time",v[2],"guest_count",Integer.parseInt(v[3])),true),()->openSection(id)))));
  if(id.equals("messages")&&!manager)addButton(body,"گفتگو با مدیر",true,()->task(()->api.rpc("open_resident_conversation",SupabaseApi.obj("b",buildingId,"u",unitId),true),result->openConversation(String.valueOf(result))));
  if(id.equals("staff")&&manager&&canManage)addButton(body,"افزودن عضو مدیریتی",true,()->form("عضو جدید",new String[]{"شماره تأییدشده","نقش (manager/accountant/maintenance)"},new String[]{"","manager"},v->mutate(()->api.rpc("assign_staff",SupabaseApi.obj("b",buildingId,"phone",v[0],"staff_role",v[1]),true),()->openSection(id))));
  if(id.equals("assets")&&manager&&canManage)addButton(body,"دارایی جدید",true,()->form("دارایی",new String[]{"نام","دسته‌بندی","محل نصب"},new String[]{"","",""},v->mutate(()->api.insert("assets",SupabaseApi.obj("building_id",buildingId,"name",v[0],"category",v[1],"location",v[2],"status","active")),()->openSection(id))));
  if(id.equals("contractors")&&manager&&canManage)addButton(body,"پیمانکار جدید",true,()->form("پیمانکار",new String[]{"نام","شماره تماس","تخصص"},new String[]{"","",""},v->mutate(()->api.insert("contractors",SupabaseApi.obj("building_id",buildingId,"name",v[0],"phone",v[1],"specialty",v[2])),()->openSection(id))));
 }
 private void checkForm(String direction,String u,String a){form("ثبت چک",new String[]{"شماره چک","بانک","مبلغ تومان","سررسید میلادی","حساب (owner یا resident)","طرف حساب","یادداشت"},new String[]{"","","",today(),"resident","",""},v->mutate(()->api.rpc("create_managed_check",SupabaseApi.obj("b",buildingId,"direction",direction,"check_number",v[0],"bank_name",v[1],"amount",amount(v[2]),"due_on",v[3],"account_id",a,"unit_id",u,"responsibility",v[4],"counterparty",v[5],"note",v[6],"request_id",UUID.randomUUID().toString()),true),()->openSection("checks")));}
 private void pickImage(Consumer<byte[]> callback){selectedImage=callback;Intent i=new Intent(Intent.ACTION_OPEN_DOCUMENT).setType("image/*").addCategory(Intent.CATEGORY_OPENABLE);startActivityForResult(i,92);}
 private void exportReport(JSONArray data){
  List<List<?>> result=new ArrayList<>();
  result.add(Arrays.asList("واحد","حساب","بدهی (تومان)","اعتبار (تومان)","خالص بدهی (تومان)"));
  for(JSONObject row:list(data))result.add(Arrays.asList(row.optString("unit_number"),
    label(row.optString("responsibility")),row.optLong("debt"),row.optLong("credit"),row.optLong("net_debt")));
  Intent picker=new Intent(Intent.ACTION_CREATE_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE)
   .setType(NativeSpreadsheet.MIME).putExtra(Intent.EXTRA_TITLE,"unit-balances-"+today()+".xlsx");
  pendingReport=result;pendingReportUser=api.userId();pendingReportBuilding=buildingId;
  try{startActivityForResult(picker,EXPORT_REPORT);}
  catch(ActivityNotFoundException error){pendingReport=null;Toast.makeText(this,"فایل‌گردان دستگاه در دسترس نیست.",Toast.LENGTH_LONG).show();}
 }
 @Override protected void onActivityResult(int request,int result,Intent data){
  super.onActivityResult(request,result,data);
  if(request==EXPORT_REPORT){
   List<List<?>> rows=pendingReport;pendingReport=null;
   if(result!=RESULT_OK||data==null||data.getData()==null||rows==null||
      !api.userId().equals(pendingReportUser)||!buildingId.equals(pendingReportBuilding))return;
   android.net.Uri uri=data.getData();
   task(()->{
    try(java.io.OutputStream out=getContentResolver().openOutputStream(uri,"wt")){
     if(out==null)throw new java.io.IOException("No document stream");
     NativeSpreadsheet.write(out,rows);
    }
    return true;
   },saved->Toast.makeText(this,"گزارش Excel ذخیره شد.",Toast.LENGTH_SHORT).show());
   return;
  }
  if(request!=92)return;
  Consumer<byte[]> callback=selectedImage;selectedImage=null;
  if(result==RESULT_OK&&data!=null&&data.getData()!=null&&callback!=null){
   android.net.Uri uri=data.getData();task(()->compressImage(uri),callback);
  }
 }

 private byte[] compressImage(android.net.Uri uri)throws Exception{android.graphics.BitmapFactory.Options opts=new android.graphics.BitmapFactory.Options();opts.inJustDecodeBounds=true;try(java.io.InputStream in=getContentResolver().openInputStream(uri)){android.graphics.BitmapFactory.decodeStream(in,null,opts);}int sample=1;while(Math.max(opts.outWidth,opts.outHeight)/sample>2400)sample*=2;opts.inJustDecodeBounds=false;opts.inSampleSize=sample;android.graphics.Bitmap im;try(java.io.InputStream in=getContentResolver().openInputStream(uri)){im=android.graphics.BitmapFactory.decodeStream(in,null,opts);}if(im==null)throw new java.io.IOException("Invalid image");try{java.io.ByteArrayOutputStream out=new java.io.ByteArrayOutputStream();for(int quality=84;quality>=48;quality-=12){out.reset();if(im.compress(android.graphics.Bitmap.CompressFormat.WEBP,quality,out)&&out.size()<=5242880)return out.toByteArray();}throw new java.io.IOException("Image too large");}finally{im.recycle();}}
 private void unitDetails(JSONObject unit){shell("واحد "+unit.optString("number"),true);line(body,"مشخصات و اعضای واحد",21,INK,true);task(()->api.table("unit_residents?select=*&building_id=eq."+SupabaseApi.enc(buildingId)+"&unit_id=eq."+SupabaseApi.enc(unit.optString("id")),true),rows->{for(JSONObject r:list(rows)){LinearLayout c=card(body);line(c,r.optString("full_name")+" · "+label(r.optString("kind")),17,INK,true);line(c,r.optString("phone"),13,MUTED,false);if(r.isNull("user_id"))addButton(c,"اتصال حساب تأییدشده",true,()->mutate(()->api.rpc("link_unit_resident",SupabaseApi.obj("resident_id",r.optString("id")),true),()->unitDetails(unit)));}addButton(body,"افزودن مالک یا مستأجر",true,()->form("عضو واحد",new String[]{"نام","موبایل","نقش (owner یا tenant)"},new String[]{"","","tenant"},v->mutate(()->api.insert("unit_residents",SupabaseApi.obj("building_id",buildingId,"unit_id",unit.optString("id"),"full_name",v[0],"phone",v[1],"kind",v[2])),()->unitDetails(unit))));addButton(body,"بازگشت",false,()->openSection("units"));});}
 private void openConversation(String cid){shell("گفتگو",true);task(()->api.table("messages?select=id,body,sender_id,created_at&building_id=eq."+SupabaseApi.enc(buildingId)+"&conversation_id=eq."+SupabaseApi.enc(cid)+"&order=created_at.asc",true),rows->{for(JSONObject r:list(rows)){LinearLayout c=card(body);line(c,r.optString("sender_id").equals(api.userId())?"پیام شما":"پیام دریافتی",12,GREEN,true);line(c,r.optString("body"),15,INK,false);}addButton(body,"ارسال پیام",true,()->form("پیام جدید",new String[]{"متن"},new String[]{""},v->mutate(()->api.rpc("send_conversation_message",SupabaseApi.obj("b",buildingId,"c",cid,"body",v[0]),true),()->openConversation(cid))));});}
 private void openPoll(JSONObject p){shell("نظرخواهی",true);line(body,p.optString("title"),22,INK,true);line(body,p.optString("description"),13,MUTED,false);task(()->api.table("building_poll_options?select=id,label,position&building_id=eq."+SupabaseApi.enc(buildingId)+"&poll_id=eq."+SupabaseApi.enc(p.optString("id"))+"&order=position.asc",true),rows->{for(JSONObject choice:list(rows)){if(!manager&&p.optString("status").equals("open"))addButton(body,choice.optString("label"),false,()->confirm("رأی واحد ثبت شود؟",()->mutate(()->api.rpc("vote_building_poll_for_unit",SupabaseApi.obj("poll",p.optString("id"),"selected_option",choice.optString("id"),"voting_unit",unitId),true),()->openSection("polls"))));else line(card(body),choice.optString("label"),15,INK,true);}if(p.optString("status").equals("published")||(manager&&p.optString("status").equals("closed")))addButton(body,"نتیجه تجمیعی",true,()->task(()->array(api.rpc("building_poll_results",SupabaseApi.obj("poll",p.optString("id")),true)),results->{for(JSONObject r:list(results))line(card(body),r.optString("label")+" · "+fa(r.optLong("vote_count"))+" رأی",16,INK,true);}));if(canManage&&manager&&p.optString("status").equals("open"))addButton(body,"پایان رأی‌گیری",true,()->mutate(()->api.rpc("review_building_poll",SupabaseApi.obj("b",buildingId,"poll",p.optString("id"),"decision","close"),true),()->openSection("polls")));if(canManage&&manager&&p.optString("status").equals("closed"))addButton(body,"انتشار نتایج",true,()->mutate(()->api.rpc("review_building_poll",SupabaseApi.obj("b",buildingId,"poll",p.optString("id"),"decision","publish"),true),()->openSection("polls")));});}
 private void notificationScreen(){
  line(body,"مرکز اعلان‌ها",22,INK,true);
  if(!BuildConfig.FCM_CONFIGURED)line(card(body),"برای ارسال پوش اندروید، Firebase این نسخه باید تنظیم شود.",13,MUTED,false);
  else{
   boolean enabled=getSharedPreferences("push-settings",MODE_PRIVATE).getBoolean("enabled",false);
   addButton(body,enabled?"خاموش کردن پوش":"فعال کردن پوش",true,this::togglePush);
   if(enabled)addButton(body,"ارسال اعلان آزمایشی",false,()->{
    if(busy)return;
    task(()->api.rpc("request_notification_test",SupabaseApi.obj("b",buildingId,"p_device_key",IdealMessagingService.deviceKey(this)),true),state->{
     if("device_missing".equals(state))line(body,"دستگاه ثبت نشده است. پوش را دوباره فعال کنید.",13,MUTED,false);
     else line(body,"recent".equals(state)?"اعلان آزمایشی اخیراً درخواست شده است.":"اعلان آزمایشی در صف ارسال قرار گرفت.",13,MUTED,false);
    });
   });
  }
 task(()->api.table("notification_events?select=id,title,body,read_at,created_at&order=created_at.desc&limit=50",true),rows->{for(JSONObject r:list(rows)){LinearLayout c=card(body);line(c,r.optString("body"),15,INK,true);line(c,r.optString("created_at"),11,MUTED,false);}if(rows.length()==0)line(card(body),"اعلان جدیدی ندارید.",14,MUTED,false);addButton(body,"خواندن همه",false,()->mutate(()->api.rpc("mark_notification_read",SupabaseApi.obj("p_id",null),true),()->openSection("notifications")));});}
 private void togglePush(){boolean active=getSharedPreferences("push-settings",MODE_PRIVATE).getBoolean("enabled",false);if(active){task(()->{api.rpc("unregister_push_device",SupabaseApi.obj("p_device_key",IdealMessagingService.deviceKey(this)),true);return true;},x->{getSharedPreferences("push-settings",MODE_PRIVATE).edit().putBoolean("enabled",false).apply();FirebaseMessaging.getInstance().setAutoInitEnabled(false);FirebaseMessaging.getInstance().deleteToken();openSection("notifications");});return;}
  if(Build.VERSION.SDK_INT>=33&&checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=PackageManager.PERMISSION_GRANTED){requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS},41);return;}activatePush();}
 @Override public void onRequestPermissionsResult(int request,String[] permissions,int[] grants){super.onRequestPermissionsResult(request,permissions,grants);if(request==41&&grants.length>0&&grants[0]==PackageManager.PERMISSION_GRANTED)activatePush();}
 private void activatePush(){try{FirebaseMessaging.getInstance().setAutoInitEnabled(true);FirebaseMessaging.getInstance().getToken().addOnSuccessListener(token->task(()->api.rpc("register_push_device",SupabaseApi.obj("p_device_key",IdealMessagingService.deviceKey(this),"p_platform","android","p_endpoint",token,"p_subscription",null),true),result->{getSharedPreferences("push-settings",MODE_PRIVATE).edit().putBoolean("enabled",true).apply();openSection("notifications");})).addOnFailureListener(e->Toast.makeText(this,"فعال‌سازی پوش ممکن نشد",Toast.LENGTH_LONG).show());}catch(Exception e){Toast.makeText(this,"تنظیم Firebase کامل نیست",Toast.LENGTH_LONG).show();}}
 @Override public void onBackPressed(){if(writing)return;if(!buildingId.isEmpty())pickScope();else chooser();}
}
