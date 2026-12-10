package ir.studiojaviiid.seriallite;
import android.content.Context;
import org.json.JSONObject;
import java.net.*;
import java.io.*;
import java.nio.charset.StandardCharsets;
import java.util.UUID;
import java.util.concurrent.*;
/** Anonymous best-effort counters. No account, advertising ID or device identifier. */
final class PlaybackStats {
 private final ExecutorService io=new ThreadPoolExecutor(1,1,0L,TimeUnit.MILLISECONDS,new ArrayBlockingQueue<>(12),new ThreadPoolExecutor.DiscardPolicy());
 private final boolean enabled;
 private String session="";private long episode;private int sequence,errors,fallbacks;private boolean finished;
 PlaybackStats(Context context){boolean e=false;try{e=Catalog.cached(context).optBoolean("stats_enabled",false);}catch(Exception ignored){}enabled=e;}
 void begin(long id){episode=id;session=UUID.randomUUID().toString();sequence=0;errors=0;fallbacks=0;finished=false;report(0,false);}
 void error(){errors=Math.min(10,errors+1);}
 void fallback(){fallbacks=Math.min(10,fallbacks+1);}
 void report(long ms,boolean end){if(!enabled||episode<=0||finished)return;if(sequence>0&&ms<=0&&errors==0&&fallbacks==0&&!end)return;
  try{JSONObject j=new JSONObject();j.put("episode",episode);j.put("session",session);j.put("seq",sequence++);j.put("watch_ms",Math.max(0,Math.min(ms,60000)));j.put("errors",errors);j.put("fallbacks",fallbacks);j.put("completed",end);errors=0;fallbacks=0;finished=end;String payload=j.toString();io.execute(()->send(payload));}catch(Exception ignored){}
 }
 private void send(String payload){HttpURLConnection c=null;try{String url=BuildConfig.API_URL.replaceFirst("/+$","")+"/stats";if(!Catalog.https(url))return;c=(HttpURLConnection)new URL(url).openConnection();c.setInstanceFollowRedirects(false);c.setConnectTimeout(5000);c.setReadTimeout(5000);c.setRequestMethod("POST");c.setDoOutput(true);c.setRequestProperty("Content-Type","application/json");byte[] b=payload.getBytes(StandardCharsets.UTF_8);c.setFixedLengthStreamingMode(b.length);try(OutputStream out=c.getOutputStream()){out.write(b);}c.getResponseCode();}catch(Exception ignored){}finally{if(c!=null)c.disconnect();}}
 void close(){io.shutdown();}
}
