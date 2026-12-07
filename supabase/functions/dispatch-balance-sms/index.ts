import {createClient} from "npm:@supabase/supabase-js@2.49.0";
type Job={job_id:string;phone:string;summary:string};
const reply=(status:number,body:object)=>Response.json(body,{status,headers:{"Cache-Control":"no-store"}});
function equal(a:string,b:string){if(a.length!==b.length)return false;let mismatch=0;for(let i=0;i<a.length;i++)mismatch|=a.charCodeAt(i)^b.charCodeAt(i);return mismatch===0}
Deno.serve(async req=>{
 if(req.method!=="POST")return reply(405,{error:"Method not allowed"});
 const expected=Deno.env.get("BALANCE_SMS_WORKER_KEY"),provided=req.headers.get("x-balance-sms-worker-key")||"";
 if(!expected||expected.length<32||!equal(expected,provided))return reply(401,{error:"Not authorized"});
 const url=Deno.env.get("SUPABASE_URL"),service=Deno.env.get("SUPABASE_SERVICE_ROLE_KEY"),username=Deno.env.get("MELIPAYAMAK_USERNAME"),password=Deno.env.get("MELIPAYAMAK_PASSWORD"),bodyId=Deno.env.get("MELIPAYAMAK_BALANCE_BODY_ID");
 if(!url||!service||!username||!password||!bodyId||!(/^[1-9][0-9]*$/).test(bodyId))return reply(503,{error:"Financial SMS provider not configured"});
 const db=createClient(url,service,{auth:{persistSession:false,autoRefreshToken:false}});
 const {data,error}=await db.rpc("claim_balance_sms",{p_limit:10});if(error)return reply(503,{error:"Queue unavailable"});
 let sent=0,failed=0,unknown=0;
 for(const job of (data||[]) as Job[]){
  let status:"sent"|"failed"|"unknown"="unknown",provider:string|null=null;
  try{
   if(!/^989[0-9]{9}$/.test(job.phone)||/[;\r\n]/.test(job.summary)||job.summary.length>180){status="failed";throw Error("Invalid job")}
   const r=await fetch("https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber",{method:"POST",body:new URLSearchParams({username,password,to:"0"+job.phone.slice(2),text:job.summary,bodyId}),redirect:"error",signal:AbortSignal.timeout(6000)});
   if(r.ok){const result=await r.json();if(Number(result.RetStatus)===1&&/^[1-9][0-9]*$/.test(String(result.Value??""))){status="sent";provider=String(result.Value)}else status="failed";}
  }catch{ /* Ambiguous network results are not retried automatically. */ }
  const done=await db.rpc("finish_balance_sms",{p_id:job.job_id,p_status:status,p_provider:provider});
  if(done.error||status==="unknown")unknown++;else if(status==="sent")sent++;else failed++;
 }
 return reply(200,{sent,failed,unknown});
});
