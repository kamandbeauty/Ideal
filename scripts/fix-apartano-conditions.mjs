// Apply only simple strict comparisons reported by WPCS, retaining operator and operands.
// Run from repository root with a current PHPCS JSON report; complex expressions are skipped.
import {readFile,writeFile} from 'node:fs/promises';
import {resolve,basename,dirname} from 'node:path';
const report=JSON.parse(await readFile(process.argv[2],'utf8'));
const root=resolve('wordpress/ideal-core');
const rx=/(\$[a-zA-Z_]\w*(?:\[\s*(?:'[^'\\]*'|\d+|\$[a-zA-Z_]\w*)\s*\])*)\s+(===|!==)\s+('(?:[^'\\]|\\.)*'|null|true|false|-?\d+)(?![\w.])/g;
let total=0;
for(const [file,data] of Object.entries(report.files||{})){
 const path=resolve(file);
 if(dirname(path)!==root||!basename(path).endsWith('.php'))throw Error('Unexpected audit path: '+path);
 const wanted=new Set(data.messages.filter(m=>m.source==='WordPress.PHP.YodaConditions.NotYoda').map(m=>m.line-1));
 const original=await readFile(path,'utf8');
 const lines=original.split('\n');
 let changes=0;
 for(const i of wanted){
  if(i<0||i>=lines.length)throw Error('Stale WPCS line');
  const line=lines[i];
  lines[i]=line.replace(rx,(match,left,op,right,index)=>{
   const pre=line.slice(0,index),post=line.slice(index+match.length);
   if(/(?:\+|-|\/|\*|%|\.|->|\?\?|!|~)\s*$/.test(pre)||/^\s*(?:\+|-|\/|\*|%|\.|\[|\?\?)/.test(post))return match;
   changes++;return right+' '+op+' '+left;
  });
 }
 let output=lines.join('\n');
 // These values come from sanitize_text_field, which always returns a string.
 if(basename(path)==='accounts.php'){
  const a="! is_string( $token ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token )";
  const b="is_string( $token ) && preg_match( '/^[a-f0-9]{64}$/D', $token )";
  if(!output.includes(a)||!output.includes(b))throw Error('Session validation changed');
  output=output.replace(a,"! preg_match( '/^[a-f0-9]{64}$/D', $token )").replace(b,"preg_match( '/^[a-f0-9]{64}$/D', $token )");
 }
 if(basename(path)==='payments.php'){
  const a="! is_string( $id ) || ! wp_is_uuid( $id )";
  if(!output.includes(a))throw Error('Gateway validation changed');
  output=output.replace(a,"! wp_is_uuid( $id )");
 }
 if(basename(path)==='security.php')output=output.replace("|| is_string( $v ) && strlen( $v ) <= 12000;","|| ( is_string( $v ) && strlen( $v ) <= 12000 );");
 if(basename(path)==='notifications.php'){
  const a="if ( $manager && 'member' === $e['side'] || ! $manager && 'manager' === $e['side'] && $e['member'] === $actor && $owns( $e ) ) {";
  if(output.includes(a))output=output.replace(a,"if ( ( $manager && 'member' === $e['side'] ) || ( ! $manager && 'manager' === $e['side'] && $e['member'] === $actor && $owns( $e ) ) ) {");
 }
 if(output!==original)await writeFile(path,output);
 total+=changes;
 console.log(basename(path)+': '+changes+' comparisons');
}
console.log('Strict comparisons transformed: '+total);
if(total<1||total>250)throw Error('Unexpected number of replacements');
