import {readdir,readFile} from 'node:fs/promises';
import assert from 'node:assert/strict';
import {runInNewContext} from 'node:vm';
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

/* Exercise the generated worker, not its source-code text. It may cache only
   allowlisted public assets; decorative artwork is requested on demand. */
const handlers={},stored=new Map(),precache=[],network=[];
const cache={
 async addAll(paths){for(const path of paths){precache.push(path);stored.set(path,{cached:true});}},
 async match(path){return stored.get(path)},
 async put(path,response){stored.set(path,response)}
};
const response={ok:true,type:'basic',clone(){return this}};
runInNewContext(await readFile(new URL('sw.js',dir),'utf8'),{
 URL,Response,
 self:{location:{origin:'https://example.invalid'},addEventListener(type,handler){handlers[type]=handler}},
 caches:{open:async()=>cache},
 fetch:async request=>{network.push(request.url);return response}
});
let done;
handlers.install({waitUntil(promise){done=promise}});
await done;
assert.ok(precache.some(path=>path.endsWith('.js'))&&precache.some(path=>path.endsWith('.css')));
assert.ok(!precache.some(path=>path.includes('building-illustration')||/emerald-(building|safe)-/.test(path)));
const art='/'+(await readdir(dir,{recursive:true})).find(name=>/^assets\/emerald-building-.+\.webp$/.test(name));
assert.ok(art.startsWith('/assets/'),'hashed public artwork is present in the build');
const request=(path,method='GET',mode='cors')=>({url:'https://example.invalid'+path,method,mode});
const fetchEvent=req=>{
 let result;
 handlers.fetch({request:req,respondWith(promise){result=promise}});
 return result;
};
for(const req of [request('/wp-json/ideal/v1/workspace'),request('/wp-json/ideal/v1/workspace','POST'),request(art+'?private=1'),request('/attachment?id=private')]){
 assert.equal(fetchEvent(req),undefined,'private/queried requests bypass service-worker cache');
}
assert.equal(network.length,0);
await fetchEvent(request(art));
assert.ok(stored.has(art));
await fetchEvent(request(art));
assert.equal(network.length,1,'decorative asset fetched only once, on demand');
await fetchEvent(request('/?ideal_app=1','GET','navigate'));
assert.equal(network.length,2,'authenticated navigation goes to network');
assert.ok(!stored.has('/')&&!stored.has('/?ideal_app=1'));
console.log('PWA cache: essential assets only at install, artwork on demand, private data and navigation never cached.');
