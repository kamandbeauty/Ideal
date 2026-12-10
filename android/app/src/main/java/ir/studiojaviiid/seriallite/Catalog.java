package ir.studiojaviiid.seriallite;
import android.content.Context;
import android.content.SharedPreferences;
import org.json.*;
import java.io.*;
import java.net.*;
import java.nio.charset.StandardCharsets;
import java.util.*;

final class Catalog {
 static SharedPreferences prefs(Context c){return c.getSharedPreferences("serial",0);}
 static boolean https(String u){try{return "https".equalsIgnoreCase(new URI(u).getScheme())&&new URI(u).getHost()!=null;}catch(Exception e){return false;}}
 static JSONObject cached(Context c)throws JSONException{return new JSONObject(prefs(c).getString("catalog","{}"));}
 static JSONObject fetch(Context c)throws Exception{
  if(!https(BuildConfig.API_URL))throw new IOException("HTTPS required");
  HttpURLConnection h=(HttpURLConnection)new URL(BuildConfig.API_URL).openConnection();
  h.setInstanceFollowRedirects(false);h.setConnectTimeout(10000);h.setReadTimeout(15000);h.setRequestProperty("Accept","application/json");
  SharedPreferences p=prefs(c);String etag=p.getString("etag","");if(!etag.isEmpty())h.setRequestProperty("If-None-Match",etag);
  try {int status=h.getResponseCode();if(status==304){JSONObject old=cached(c);validate(old);return old;}if(status!=200)throw new IOException("HTTP "+status);
   ByteArrayOutputStream b=new ByteArrayOutputStream();try(InputStream in=h.getInputStream()){byte[] buf=new byte[8192];int n;while((n=in.read(buf))!=-1){if(b.size()+n>4*1024*1024)throw new IOException("Catalog too large");b.write(buf,0,n);}}
   String raw=new String(b.toByteArray(),StandardCharsets.UTF_8);JSONObject result=new JSONObject(raw);validate(result);p.edit().putString("catalog",raw).putString("etag",Objects.toString(h.getHeaderField("ETag"),"")).apply();return result;
  }finally{h.disconnect();}
 }
 static void validate(JSONObject j)throws JSONException{if(j.optInt("schema")!=1||j.optJSONArray("episodes")==null)throw new JSONException("Invalid catalog");}
 static List<JSONObject> episodes(JSONObject j){List<JSONObject> out=new ArrayList<>();JSONArray a=j.optJSONArray("episodes");if(a!=null)for(int i=0;i<a.length();i++){JSONObject e=a.optJSONObject(i);if(e!=null&&e.optLong("id")>0&&https(e.optString("url")))out.add(e);}return out;}
 static String label(JSONObject e){String t=e.optString("title").trim();return "قسمت "+e.optInt("number")+(t.isEmpty()?"":"  •  "+t);}
 static boolean blocked(JSONObject j){return j.optBoolean("maintenance")||j.optInt("min_version")>BuildConfig.VERSION_CODE;}
 static long pos(Context c,long id){return prefs(c).getLong("pos."+id,0);}
 static boolean done(Context c,long id){return prefs(c).getBoolean("done."+id,false);}
 static void save(Context c,long id,long pos,boolean done){prefs(c).edit().putLong("pos."+id,Math.max(0,pos)).putBoolean("done."+id,done).apply();}
}
