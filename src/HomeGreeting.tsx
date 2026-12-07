import './home.css';
import {useEffect,useState} from 'react';
import type {Session,SupabaseClient} from '@supabase/supabase-js';

export function persianDate(value:Date=new Date()){
 return new Intl.DateTimeFormat('fa-IR-u-ca-persian',{dateStyle:'full',timeZone:'Asia/Tehran'}).format(value);
}

export default function HomeGreeting({db,session,name}:{db?:SupabaseClient;session?:Session;name?:string}){
 const user=session?.user;
 const [profile,setProfile]=useState<{id:string;name:string}|null>(null);
 useEffect(()=>{
  if(!db||!user)return;
  let active=true;
  const refresh=async()=>{
   try{
    const {data,error}=await db.from('profiles').select('full_name').eq('id',user.id).maybeSingle();
    if(active&&!error)setProfile({id:user.id,name:data?.full_name?.trim()||''});
   }catch{}
  };
  void refresh();
  window.addEventListener('profile-name-changed',refresh);
  return()=>{active=false;window.removeEventListener('profile-name-changed',refresh)};
 },[db,user?.id]);
 const display=name||(profile?.id===user?.id?profile?.name:'')||String(user?.user_metadata?.full_name||'').trim();
 return <section className="home-greeting"><h2>{display?display+'، خوش آمدید':'خوش آمدید'}</h2><p>{persianDate()}</p></section>;
}
