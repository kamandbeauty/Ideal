import {createClient} from "npm:@supabase/supabase-js@2.49.0";
import webpush from "npm:web-push@3.6.7";
import {importPKCS8,SignJWT} from "npm:jose@6.1.0";

type Job={delivery_id:string;platform:"web"|"android";endpoint:string;subscription:unknown;title:string;body:string};
type WorkerConfig={vapid_public_key:string;vapid_private_key:string};
function allowedWebEndpoint(value:string):boolean{
 try{const u=new URL(value);const h=u.hostname.toLowerCase();return u.protocol==="https:"&&!u.username&&!u.password&&!u.port&&(h==="fcm.googleapis.com"||h==="push.apple.com"||h.endsWith(".push.apple.com")||h==="push.services.mozilla.com"||h.endsWith(".push.services.mozilla.com")||h==="notify.windows.com"||h.endsWith(".notify.windows.com"))}catch{return false}
}
function response(status:number,body:object){return new Response(JSON.stringify(body),{status,headers:{"Content-Type":"application/json","Cache-Control":"no-store"}})}
let googleToken:{value:string;until:number;project:string}|null=null;
async function firebaseToken(){
 const secret=Deno.env.get("FCM_SERVICE_ACCOUNT_JSON");if(!secret)return null;
 if(googleToken&&googleToken.until>Date.now()+60000)return googleToken;
 const account=JSON.parse(secret);
 if(typeof account.project_id!=="string"||!/^[-a-z0-9]{3,63}$/.test(account.project_id)||typeof account.client_email!=="string"||typeof account.private_key!=="string")throw Error("Invalid Firebase configuration");
 const privateKey=await importPKCS8(account.private_key,"RS256");
 const jwt=await new SignJWT({scope:"https://www.googleapis.com/auth/firebase.messaging"}).setProtectedHeader({alg:"RS256",typ:"JWT"}).setIssuer(account.client_email).setAudience("https://oauth2.googleapis.com/token").setIssuedAt().setExpirationTime("1h").sign(privateKey);
 const result=await fetch("https://oauth2.googleapis.com/token",{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({grant_type:"urn:ietf:params:oauth:grant-type:jwt-bearer",assertion:jwt}),signal:AbortSignal.timeout(10000)});
 if(!result.ok)throw Error("Firebase authorization unsuccessful");
 const data=await result.json();googleToken={value:data.access_token,until:Date.now()+Number(data.expires_in||3600)*1000,project:account.project_id};return googleToken;
}
Deno.serve(async req=>{
 if(req.method!=="POST")return response(405,{error:"Method not allowed"});
 const key=req.headers.get("x-notification-worker-key");if(!key||key.length!==64)return response(401,{error:"Not authorized"});
 const url=Deno.env.get("SUPABASE_URL");
 const service=Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");
 if(!url||!service)return response(503,{error:"Service unavailable"});
 const db=createClient(url,service,{auth:{persistSession:false,autoRefreshToken:false}});
 const config=await db.rpc("notification_worker_config",{p_worker_key:key});
 if(config.error||!config.data)return response(401,{error:"Not authorized"});
 const settings=config.data as WorkerConfig;
 const {data,error}=await db.rpc("claim_notification_deliveries",{p_limit:20});if(error)return response(503,{error:"Queue unavailable"});
 let sent=0,failed=0;
 await Promise.all((data as Job[]).map(async job=>{
  let success=false,retry=false,invalid=false;
  try{
   if(job.platform==="web"){
    if(!allowedWebEndpoint(job.endpoint)||!job.subscription)throw Error("Invalid subscription");
    if(!settings.vapid_public_key||!settings.vapid_private_key){retry=true;throw Error("Web push not configured")}
    // The browser gets only generic content; no building data, amounts or names.
    await webpush.sendNotification(job.subscription as Parameters<typeof webpush.sendNotification>[0],JSON.stringify({title:job.title,body:job.body}),{
     TTL:3600,urgency:"normal",timeout:10000,
     vapidDetails:{subject:"https://"+new URL(url).hostname,publicKey:settings.vapid_public_key,privateKey:settings.vapid_private_key},
    } as Parameters<typeof webpush.sendNotification>[2]);
    success=true;
   }else if(job.platform==="android"){
    const token=await firebaseToken();if(!token){retry=true;throw Error("Firebase not configured")}
    const result=await fetch("https://fcm.googleapis.com/v1/projects/"+token.project+"/messages:send",{
     method:"POST",headers:{Authorization:"Bearer "+token.value,"Content-Type":"application/json"},signal:AbortSignal.timeout(10000),
     body:JSON.stringify({message:{token:job.endpoint,notification:{title:job.title,body:job.body},android:{priority:"normal",notification:{channel_id:"building_updates",visibility:"PRIVATE"}}}})
    });
    success=result.ok;retry=result.status>=500||result.status===429;
    if(!success&&result.status===404){const d=await result.json().catch(()=>({}));invalid=JSON.stringify(d).includes("UNREGISTERED")}
   }
  }catch(err){const status=Number((err as {statusCode?:number}).statusCode||0);if(status===404||status===410)invalid=true;else if(status===429||status>=500||status===0)retry=true}
  await db.rpc("finish_notification_delivery",{p_id:job.delivery_id,p_success:success,p_retry:retry&&!invalid,p_invalid:invalid});
  if(success)sent++;else failed++;
 }));
 return response(200,{sent,failed});
});
