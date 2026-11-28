import type {SupabaseClient} from '@supabase/supabase-js';

const freeMessage='آپارتمان‌یار برای همهٔ ساختمان‌ها رایگان است و محدودیت زمانی یا خرید اشتراک ندارد.';

export function SubscriptionQuotes({db: _db,buildingId: _buildingId}:{db:SupabaseClient;buildingId:string}){
 return <section className="finance"><div className="panel"><h2>استفادهٔ رایگان</h2><p>{freeMessage}</p></div></section>;
}

export function AppSubscriptionAdmin({onBack}:{db:SupabaseClient;onBack:()=>void}){
 return <main className="content" dir="rtl"><button className="outline" onClick={onBack}>بازگشت به برنامه</button><section className="panel"><h1>وضعیت برنامه</h1><p>{freeMessage}</p></section></main>;
}
