import type {SetupUnit} from './bulkUnits';
import {normalizeDigits} from './normalizeDigits';

export const unitHeaders=['شماره واحد','طبقه','بلوک','متراژ','نفرات','پارکینگ','انباری','واحد خالی','شارژ مالک','شارژ ساکن'];
const maxSize=8*1024*1024;
const decoder=new TextDecoder('utf-8',{fatal:true});
function xml(s:string){if(/<!DOCTYPE|<!ENTITY/i.test(s))throw Error('فایل اکسل معتبر نیست.');const doc=new DOMParser().parseFromString(s,'application/xml');if(doc.getElementsByTagName('parsererror').length)throw Error('ساختار اکسل معتبر نیست.');return doc}
const elements=(n:Document|Element,name:string)=>Array.from(n.getElementsByTagNameNS('*',name));
async function unzip(buffer:ArrayBuffer){
 if(buffer.byteLength>maxSize||buffer.byteLength<22)throw Error('حجم فایل باید کمتر از ۸ مگابایت باشد.');
 const v=new DataView(buffer);let end=-1;
 for(let i=buffer.byteLength-22;i>=Math.max(0,buffer.byteLength-65557);i--)if(v.getUint32(i,true)===0x06054b50&&i+22+v.getUint16(i+20,true)===buffer.byteLength){end=i;break}
 if(end<0||v.getUint16(end+4,true)!==0||v.getUint16(end+6,true)!==0)throw Error('فرمت XLSX معتبر نیست.');
 let pos=v.getUint32(end+16,true);const count=v.getUint16(end+10,true);if(count>300||pos>=end)throw Error('ساختار اکسل پشتیبانی نمی‌شود.');
 const entries=new Map<string,{method:number;offset:number;size:number;plain:number}>();
 for(let i=0;i<count;i++){
  if(pos+46>end||v.getUint32(pos,true)!==0x02014b50)throw Error('فهرست فایل اکسل نامعتبر است.');
  const flags=v.getUint16(pos+8,true),method=v.getUint16(pos+10,true),size=v.getUint32(pos+20,true),plain=v.getUint32(pos+24,true),n=v.getUint16(pos+28,true),extra=v.getUint16(pos+30,true),comment=v.getUint16(pos+32,true),offset=v.getUint32(pos+42,true);
  if(pos+46+n+extra+comment>end||flags&1)throw Error('فایل رمزدار یا نامعتبر است.');
  const name=decoder.decode(new Uint8Array(buffer,pos+46,n));if(entries.has(name))throw Error('فایل اکسل نامعتبر است.');
  entries.set(name,{method,offset,size,plain});pos+=46+n+extra+comment;
 }
 return async(name:string)=>{
  const e=entries.get(name);if(!e)throw Error('بخش ضروری فایل اکسل پیدا نشد: '+name);
  if(e.plain>maxSize||e.offset+30>buffer.byteLength||v.getUint32(e.offset,true)!==0x04034b50)throw Error('حجم یا ساختار فایل نامعتبر است.');
  const start=e.offset+30+v.getUint16(e.offset+26,true)+v.getUint16(e.offset+28,true);if(start+e.size>buffer.byteLength)throw Error('فایل ناقص است.');
  const bytes=new Uint8Array(buffer.slice(start,start+e.size));
  if(e.method===0){if(bytes.length!==e.plain)throw Error('فایل ناقص است.');return decoder.decode(bytes)}
  if(e.method!==8||typeof DecompressionStream==='undefined')throw Error('این مرورگر یا نوع فشرده‌سازی پشتیبانی نمی‌شود.');
  const reader=new Blob([bytes]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();let total=0;const chunks:Uint8Array[]=[];
  try{for(;;){const {done,value}=await reader.read();if(done)break;total+=value.length;if(total>maxSize||total>e.plain)throw Error('حجم محتوای فایل بیش از حد مجاز است.');chunks.push(value)}}finally{await reader.cancel().catch(()=>{})}
  if(total!==e.plain)throw Error('فایل ناقص است.');const output=new Uint8Array(total);let off=0;for(const c of chunks){output.set(c,off);off+=c.length}return decoder.decode(output);
 };
}
export function parseUnitRows(rows:string[][]):SetupUnit[]{
 const header=rows[0]?.map(s=>s.trim())||[];if(header.length!==unitHeaders.length||unitHeaders.some((h,i)=>h!==header[i]))throw Error('ستون‌ها باید مطابق فایل الگوی دانلودشده باشند.');
 const num=(s:string)=>{const t=normalizeDigits(s.trim()).replace('٫','.');if(t==='')return 0;if(!/^\d+(\.\d+)?$/.test(t))throw Error('عدد نامعتبر: '+s);return Number(t)};
 const data=rows.slice(1).filter(r=>r.some(s=>s.trim()));
 if(!data.length||data.length>200)throw Error('فایل باید بین ۱ تا ۲۰۰ واحد داشته باشد.');
 return data.map((r,i)=>{try{if(r.slice(10).some(s=>s.trim()))throw Error('ستون اضافی');const cell=(j:number)=>r[j]||'';const vacant=normalizeDigits(cell(7).trim());if(!['','0','1','بله','خیر'].includes(vacant))throw Error('وضعیت خالی باید بله یا خیر باشد.');return {number:cell(0),floor:cell(1),block:cell(2),area:num(cell(3)),occupants:num(cell(4)),parking:num(cell(5)),storage:num(cell(6)),is_vacant:vacant==='1'||vacant==='بله',default_owner_charge:num(cell(8)),default_resident_charge:num(cell(9))}}catch(e){throw Error('ردیف '+(i+2)+': '+(e instanceof Error?e.message:'نامعتبر'))}});
}
export async function readUnitWorkbook(file:File){
 if(!file.name.toLowerCase().endsWith('.xlsx')||file.size>maxSize)throw Error('فقط فایل XLSX حداکثر ۸ مگابایت پذیرفته می‌شود.');
 const read=await unzip(await file.arrayBuffer());const workbook=xml(await read('xl/workbook.xml'));const sheet=elements(workbook,'sheet')[0];if(!sheet)throw Error('برگه‌ای در فایل وجود ندارد.');
 const relationship=sheet.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id')||sheet.getAttribute('r:id');
 const rel=elements(xml(await read('xl/_rels/workbook.xml.rels')),'Relationship').find(e=>e.getAttribute('Id')===relationship);if(!rel||rel.getAttribute('TargetMode')==='External')throw Error('برگه اکسل نامعتبر است.');
 const target=rel.getAttribute('Target')||'';const path=target.startsWith('/')?target.slice(1):'xl/'+target;if(!/^xl\/worksheets\/[A-Za-z0-9_.-]+\.xml$/.test(path))throw Error('مسیر برگه پشتیبانی نمی‌شود.');
 const sharedRel=elements(xml(await read('xl/_rels/workbook.xml.rels')),'Relationship').find(e=>e.getAttribute('Type')?.endsWith('/sharedStrings'));
 const shared=sharedRel?elements(xml(await read('xl/sharedStrings.xml')),'si').map(n=>elements(n,'t').map(t=>t.textContent||'').join('')):[];
 const rows:string[][]=[];
 for(const row of elements(xml(await read(path)),'row')){
  const values:string[]=[];for(const c of elements(row,'c')){
   if(elements(c,'f').length)throw Error('فرمول در فایل ورود واحدها مجاز نیست؛ ابتدا مقادیر را ثابت کنید.');
   const ref=c.getAttribute('r')||'';const m=/^([A-Z]+)\d+$/.exec(ref);if(!m)throw Error('آدرس سلول نامعتبر است.');
   const col=[...m[1]].reduce((n,ch)=>n*26+ch.charCodeAt(0)-64,0)-1;
   const type=c.getAttribute('t'),raw=elements(c,'v')[0]?.textContent||'';
   const value=type==='inlineStr'?elements(c,'t').map(t=>t.textContent||'').join(''):type==='s'?shared[Number(raw)]:raw;
   if(value===undefined||type==='e')throw Error('مقدار سلول معتبر نیست.');
   if(col>9){if(value.trim())throw Error('ستون اضافی در فایل وجود دارد.');continue}
   values[col]=value;
  }
  if(values.some(v=>v?.trim()))rows.push(Array.from({length:10},(_,i)=>values[i]||''));
  if(rows.length>201)throw Error('حداکثر ۲۰۰ واحد در هر فایل.');
 }
 return parseUnitRows(rows);
}
