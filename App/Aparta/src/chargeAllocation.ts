export type WeightedUnit={id:string;weight:number};
export function allocateCharge(total:number,units:WeightedUnit[]){
 if(!Number.isSafeInteger(total)||total<1||total>1e12||!units.length||new Set(units.map(u=>u.id)).size!==units.length)throw Error('مبلغ یا واحدها معتبر نیستند.');
 if(units.some(u=>!u.id||!Number.isSafeInteger(u.weight)||u.weight<0))throw Error('وزن تقسیم باید عدد صحیح نامنفی باشد.');
 const denominator=units.reduce((s,u)=>s+BigInt(u.weight),0n);
 if(denominator===0n)throw Error('مجموع وزن یا مصرف باید بیشتر از صفر باشد.');
 const shares=units.map(u=>{const product=BigInt(total)*BigInt(u.weight);return {id:u.id,amount:Number(product/denominator),remainder:product%denominator}});
 const left=total-shares.reduce((s,r)=>s+r.amount,0);
 const ranked=[...shares].sort((a,b)=>a.remainder===b.remainder?(a.id<b.id?-1:a.id>b.id?1:0):a.remainder>b.remainder?-1:1);
 for(let i=0;i<left;i++)ranked[i].amount++;
 return shares.map(({id,amount})=>({id,amount}));
}
export function readingThousandths(value:string){
 const normalized=value.trim().replace(/[۰-۹]/g,c=>String('۰۱۲۳۴۵۶۷۸۹'.indexOf(c))).replace(/[٠-٩]/g,c=>String('٠١٢٣٤٥٦٧٨٩'.indexOf(c))).replace('٫','.');
 if(!/^\d{1,9}(\.\d{1,3})?$/.test(normalized))throw Error('عدد نامنفی با حداکثر سه رقم اعشار وارد کنید.');
 const [whole,fraction='']=normalized.split('.');
 return Number(whole)*1000+Number(fraction.padEnd(3,'0'));
}
export function meterWeight(previous:string,current:string){
 const p=readingThousandths(previous),c=readingThousandths(current);
 if(c<p)throw Error('عدد جدید کنتور از عدد قبلی کمتر است؛ تعویض کنتور باید جداگانه بررسی شود.');
 return c-p;
}
