package com.kamandbeauty.apartmentyar;

import android.content.Context;
import org.json.JSONArray;
import org.json.JSONObject;
import org.json.JSONTokener;
import java.io.*;
import java.net.*;
import java.nio.charset.StandardCharsets;

final class SupabaseApi {
    private final SessionStore store;
    private JSONObject session;
    SupabaseApi(Context context){store=new SessionStore(context);session=store.read();}
    boolean configured(){return BuildConfig.SUPABASE_URL.startsWith("https://")&&!BuildConfig.SUPABASE_ANON_KEY.isEmpty();}
    synchronized boolean signedIn(){return session!=null&&!session.optString("access_token").isEmpty();}
    synchronized String userId(){JSONObject user=session==null?null:session.optJSONObject("user");return user==null?"":user.optString("id");}
    static JSONObject obj(Object... pairs){JSONObject result=new JSONObject();try{for(int i=0;i<pairs.length;i+=2)result.put(String.valueOf(pairs[i]),pairs[i+1]==null?JSONObject.NULL:pairs[i+1]);return result;}catch(Exception e){throw new IllegalArgumentException("Invalid request");}}
    static String enc(String s){try{return URLEncoder.encode(s,"UTF-8");}catch(Exception e){throw new IllegalArgumentException("Invalid value");}}
    synchronized String signedInPhone(){
        JSONObject user=session==null?null:session.optJSONObject("user");
        if(user==null)return "";
        String phone=user.optString("phone");
        return phone.isEmpty()||phone.startsWith("+")?phone:"+"+phone;
    }
    synchronized String profileName()throws Exception{
        JSONArray profiles=table("profiles?select=full_name&id=eq."+enc(userId()),true);
        JSONObject profile=profiles.optJSONObject(0);
        if(profile!=null&&!profile.optString("full_name").trim().isEmpty())return profile.optString("full_name");
        JSONObject user=session==null?null:session.optJSONObject("user");
        JSONObject metadata=user==null?null:user.optJSONObject("user_metadata");
        return metadata==null?"":metadata.optString("full_name");
    }
    synchronized void saveProfile(String name)throws Exception{
        call("POST","/rest/v1/profiles?on_conflict=id",obj("id",userId(),"full_name",name),true,true);
    }
    synchronized void sendOtp(String phone)throws Exception{call("POST","/auth/v1/otp",obj("phone",phone,"create_user",true),false,false);}
    synchronized void verify(String phone,String code)throws Exception{
        JSONObject result=(JSONObject)call("POST","/auth/v1/verify",obj("phone",phone,"token",code,"type","sms"),false,false);
        persist(result);
    }
    private void persist(JSONObject result)throws Exception{
        if(result.optString("access_token").isEmpty()||result.optString("refresh_token").isEmpty())throw new IOException("Session unavailable");
        session=result;store.save(result);
    }
    private void refresh()throws Exception{
        if(session==null)throw new IOException("Authentication required");
        JSONObject result=(JSONObject)call("POST","/auth/v1/token?grant_type=refresh_token",obj("refresh_token",session.optString("refresh_token")),false,false);
        persist(result);
    }
    synchronized void signOut(){try{if(signedIn())call("POST","/auth/v1/logout",null,true,false);}catch(Exception ignored){}finally{session=null;store.clear();}}
    synchronized Object rpc(String name,JSONObject payload,boolean auth)throws Exception{return call("POST","/rest/v1/rpc/"+name,payload==null?new JSONObject():payload,auth,true);}
    synchronized JSONArray table(String path,boolean auth)throws Exception{return (JSONArray)call("GET","/rest/v1/"+path,null,auth,true);}
    synchronized JSONArray tableAll(String path,boolean auth)throws Exception{
        JSONArray all=new JSONArray();String join=path.contains("?")?"&":"?";
        for(int offset=0;offset<50000;offset+=500){
            JSONArray page=table(path+join+"limit=500&offset="+offset,auth);
            for(int i=0;i<page.length();i++)all.put(page.get(i));
            if(page.length()<500)return all;
        }
        throw new IOException("Too many rows");
    }
    synchronized void uploadWebp(String bucket,String path,byte[] data)throws Exception{
        if(!signedIn()||data.length==0||data.length>5242880||!bucket.matches("[a-z-]+"))throw new IOException("Invalid image");
        StringBuilder clean=new StringBuilder();for(String part:path.split("/")){if(part.isEmpty()||part.equals("..")||part.equals("."))throw new IOException("Invalid path");clean.append("/").append(enc(part));}
        HttpURLConnection c=(HttpURLConnection)new URL(BuildConfig.SUPABASE_URL.replaceAll("/+$","")+"/storage/v1/object/"+bucket+clean).openConnection();
        c.setInstanceFollowRedirects(false);c.setConnectTimeout(15000);c.setReadTimeout(30000);c.setRequestMethod("POST");c.setDoOutput(true);
        c.setRequestProperty("apikey",BuildConfig.SUPABASE_ANON_KEY);c.setRequestProperty("Authorization","Bearer "+session.optString("access_token"));c.setRequestProperty("Content-Type","image/webp");c.setRequestProperty("x-upsert","false");
        try{try(OutputStream os=c.getOutputStream()){os.write(data);}int status=c.getResponseCode();if(status<200||status>=300)throw new IOException("Upload HTTP "+status);}finally{c.disconnect();}
    }
    synchronized android.graphics.Bitmap readReceiptImage(String path)throws Exception{
        if(!signedIn())throw new IOException("Authentication required");
        StringBuilder safePath=new StringBuilder();
        for(String part:path.split("/")){
            if(part.isEmpty()||part.equals(".")||part.equals(".."))throw new IOException("Invalid path");
            safePath.append("/").append(enc(part));
        }
        String base=BuildConfig.SUPABASE_URL.replaceAll("/+$","");
        HttpURLConnection connection=(HttpURLConnection)new URL(base+"/storage/v1/object/authenticated/apartment-yar-receipts"+safePath).openConnection();
        connection.setInstanceFollowRedirects(false);
        connection.setConnectTimeout(15000);connection.setReadTimeout(20000);
        connection.setRequestProperty("apikey",BuildConfig.SUPABASE_ANON_KEY);
        connection.setRequestProperty("Authorization","Bearer "+session.optString("access_token"));
        try{
            if(connection.getResponseCode()!=200)throw new IOException("Image not available");
            try(InputStream input=connection.getInputStream()){
                ByteArrayOutputStream data=new ByteArrayOutputStream();
                byte[] buffer=new byte[8192];
                for(int n;(n=input.read(buffer))!=-1;){
                    data.write(buffer,0,n);
                    if(data.size()>5242880)throw new IOException("Image too large");
                }
                byte[] bytes=data.toByteArray();
                android.graphics.Bitmap bitmap=android.graphics.BitmapFactory.decodeByteArray(bytes,0,bytes.length);
                if(bitmap==null)throw new IOException("Invalid image");
                return bitmap;
            }
        }finally{connection.disconnect();}
    }
    synchronized Object insert(String table,JSONObject data)throws Exception{return call("POST","/rest/v1/"+table,data,true,true);}
    synchronized Object update(String table,String filter,JSONObject data)throws Exception{return call("PATCH","/rest/v1/"+table+"?"+filter,data,true,true);}
    private Object call(String method,String path,JSONObject payload,boolean auth,boolean retry)throws Exception{
        if(!configured())throw new IOException("Server configuration missing");
        if(auth&&!signedIn())throw new IOException("Authentication required");
        String base=BuildConfig.SUPABASE_URL.replaceAll("/+$","");
        HttpURLConnection connection=(HttpURLConnection)new URL(base+path).openConnection();
        connection.setInstanceFollowRedirects(false);connection.setConnectTimeout(15000);connection.setReadTimeout(20000);
        connection.setRequestMethod(method);connection.setRequestProperty("apikey",BuildConfig.SUPABASE_ANON_KEY);connection.setRequestProperty("Accept","application/json");
        if(auth)connection.setRequestProperty("Authorization","Bearer "+session.optString("access_token"));
        else if(BuildConfig.SUPABASE_ANON_KEY.startsWith("ey"))connection.setRequestProperty("Authorization","Bearer "+BuildConfig.SUPABASE_ANON_KEY);
        if(payload!=null){connection.setDoOutput(true);connection.setRequestProperty("Content-Type","application/json");if(path.startsWith("/rest/v1/")&&!path.contains("/rpc/"))connection.setRequestProperty("Prefer",path.equals("/rest/v1/profiles?on_conflict=id")?"resolution=merge-duplicates,return=minimal":"return=representation");try(OutputStream out=connection.getOutputStream()){out.write(payload.toString().getBytes(StandardCharsets.UTF_8));}}
        int status=connection.getResponseCode();String response="";
        try(InputStream input=status>=400?connection.getErrorStream():connection.getInputStream()){if(input!=null){ByteArrayOutputStream out=new ByteArrayOutputStream();byte[] buffer=new byte[8192];int n;while((n=input.read(buffer))!=-1){out.write(buffer,0,n);if(out.size()>8*1024*1024)throw new IOException("Response too large");}response=out.toString("UTF-8");}}
        finally{connection.disconnect();}
        if(status==401&&auth&&retry){refresh();return call(method,path,payload,true,false);}
        if(status<200||status>=300){String detail="";try{JSONObject err=new JSONObject(response);detail=err.optString("message",err.optString("msg"));}catch(Exception ignored){}throw new IOException("HTTP "+status+" "+detail);}
        return response.trim().isEmpty()?JSONObject.NULL:new JSONTokener(response).nextValue();
    }
}
