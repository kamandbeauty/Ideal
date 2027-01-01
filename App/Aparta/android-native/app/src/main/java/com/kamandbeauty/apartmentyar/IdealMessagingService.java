package com.kamandbeauty.apartmentyar;
import android.Manifest;
import android.app.*;
import android.content.*;
import android.content.pm.PackageManager;
import android.os.Build;
import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;
import java.util.UUID;

public final class IdealMessagingService extends FirebaseMessagingService {
    static final String CHANNEL="building_updates";
    static String deviceKey(Context context){android.content.SharedPreferences p=context.getSharedPreferences("push-settings",MODE_PRIVATE);String id=p.getString("device_key","");if(id.isEmpty()){id=UUID.randomUUID().toString();p.edit().putString("device_key",id).apply();}return id;}
    static void channel(Context context){if(Build.VERSION.SDK_INT>=26){NotificationChannel c=new NotificationChannel(CHANNEL,"اعلان‌های ساختمان",NotificationManager.IMPORTANCE_DEFAULT);c.setLockscreenVisibility(Notification.VISIBILITY_PRIVATE);context.getSystemService(NotificationManager.class).createNotificationChannel(c);}}
    @Override public void onNewToken(String token){
      if(!getSharedPreferences("push-settings",MODE_PRIVATE).getBoolean("enabled",false))return;
      java.util.concurrent.Executors.newSingleThreadExecutor().execute(()->{
       try{SupabaseApi api=new SupabaseApi(this);if(api.signedIn())api.rpc("register_push_device",SupabaseApi.obj("p_device_key",deviceKey(this),"p_platform","android","p_endpoint",token,"p_subscription",null),true);}catch(Exception ignored){}
      });
    }
    @Override public void onMessageReceived(RemoteMessage message){
      if(!getSharedPreferences("push-settings",MODE_PRIVATE).getBoolean("enabled",false))return;
      if(Build.VERSION.SDK_INT>=33&&checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS)!=PackageManager.PERMISSION_GRANTED)return;
      channel(this);Intent intent=new Intent(this,MainActivity.class).addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP|Intent.FLAG_ACTIVITY_SINGLE_TOP);
      PendingIntent pending=PendingIntent.getActivity(this,0,intent,PendingIntent.FLAG_UPDATE_CURRENT|PendingIntent.FLAG_IMMUTABLE);
      RemoteMessage.Notification payload=message.getNotification();
      String body=payload==null||payload.getBody()==null?"اعلان جدیدی دارید.":payload.getBody();
      Notification.Builder b=Build.VERSION.SDK_INT>=26?new Notification.Builder(this,CHANNEL):new Notification.Builder(this);
      b.setSmallIcon(R.drawable.ic_notification).setContentTitle("آپارتمان‌یار").setContentText(body).setAutoCancel(true).setContentIntent(pending).setVisibility(Notification.VISIBILITY_PRIVATE);
      getSystemService(NotificationManager.class).notify((int)(System.currentTimeMillis()&0x7fffffff),b.build());
    }
}
