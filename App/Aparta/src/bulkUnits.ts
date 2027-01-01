export function bulkUnits(buildingId:string, first:number,count:number,block:string,area:number,occupants:number,parking:number){
 if(!buildingId||!Number.isSafeInteger(first)||first<1||!Number.isInteger(count)||count<1||count>200||!Number.isSafeInteger(first+count-1)||!Number.isFinite(area)||area<0||area>99999999.99||![occupants,parking].every(v=>Number.isInteger(v)&&v>=0&&v<=2147483647))throw new Error('مشخصات واحدها معتبر نیست. تعداد باید بین ۱ و ۲۰۰ باشد.');
 return Array.from({length:count},(_,i)=>({building_id:buildingId,number:String(first+i),block:block.trim(),area,occupants,parking}));
}

export type SetupUnit={number:string;floor:string;block:string;area:number;occupants:number;parking:number;storage:number;is_vacant:boolean;default_owner_charge:number;default_resident_charge:number};
export function generateUnitSetup(floors:number,perFloor:number,startFloor:number,first:number,numbering:'sequential'|'floor',block:string,area:number):SetupUnit[]{
 if(![floors,perFloor,startFloor,first].every(Number.isSafeInteger)||floors<1||perFloor<1||floors*perFloor>200||startFloor<0||startFloor>99||startFloor+floors>100||first<1||!Number.isSafeInteger(first+floors*perFloor)||!Number.isFinite(area)||area<0||area>99999999.99||perFloor>99&&numbering==='floor')throw Error('تعداد طبقات و واحدها معتبر نیست؛ حداکثر ۲۰۰ واحد در هر مرحله.');
 return Array.from({length:floors*perFloor},(_,i)=>{const floor=startFloor+Math.floor(i/perFloor);return {number:String(numbering==='floor'?floor*100+i%perFloor+1:first+i),floor:String(floor),block:block.trim(),area,occupants:0,parking:0,storage:0,is_vacant:false,default_owner_charge:0,default_resident_charge:0}});
}
const normalize=(s:string)=>s.trim().replace(/[۰-۹]/g,c=>String('۰۱۲۳۴۵۶۷۸۹'.indexOf(c))).replace(/[٠-٩]/g,c=>String('٠١٢٣٤٥٦٧٨٩'.indexOf(c)));
export function validateUnitSetup(rows:SetupUnit[],existing:string[],buildingId:string){
 if(!buildingId||!Array.isArray(rows)||!rows.length||rows.length>200)throw Error('ابتدا واحدها را بسازید.');
 const seen=new Set(existing.map(normalize));
 return rows.map(r=>{
 const number=normalize(r.number);
 if(!number||number.length>40||seen.has(number))throw Error('شماره واحد خالی یا تکراری: '+number);
 seen.add(number);
 if(!Number.isFinite(r.area)||r.area<0||r.area>99999999.99||![r.occupants,r.parking,r.storage].every(n=>Number.isSafeInteger(n)&&n>=0&&n<=2147483647)||![r.default_owner_charge,r.default_resident_charge].every(n=>Number.isSafeInteger(n)&&n>=0&&n<=1e12)||r.floor.length>40||r.block.length>120||typeof r.is_vacant!=='boolean')throw Error('مشخصات واحد '+number+' معتبر نیست.');
 return {building_id:buildingId,number,floor:r.floor.trim(),block:r.block.trim(),area:r.area,occupants:r.is_vacant?0:r.occupants,parking:r.parking,storage:r.storage,is_vacant:r.is_vacant,default_owner_charge:r.default_owner_charge,default_resident_charge:r.default_resident_charge};
 });
}
