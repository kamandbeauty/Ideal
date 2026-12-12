import {readdir,readFile} from 'node:fs/promises';
const dir=new URL('../dist/',import.meta.url);
let found=false;
for(const name of await readdir(dir,{recursive:true})){
 if(!/\.(js|html|json|css)$/.test(name))continue;
 const contents=await readFile(new URL(name,dir),'utf8');
 if(/supabase|sb_publishable_|\/auth\/v1\/|\/rest\/v1\//i.test(contents))throw Error('Legacy client in '+name);
 if(contents.includes('https://javiiid.ir/?ideal_app=1'))found=true;
}
if(!found)throw Error('Missing WordPress destination');
console.log('WordPress destination present, no legacy client in deployable web assets.');
