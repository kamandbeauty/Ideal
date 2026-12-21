/* Run with playwright-core available and CHROMIUM_EXECUTABLE set to a local Chromium.
   Optional PDF output path is supplied as the sole positional argument. */
const assert=require('node:assert/strict');
const {readFile}=require('node:fs/promises');
const {createServer}=require('node:http');
const {once}=require('node:events');
const {resolve}=require('node:path');
const {chromium}=require('playwright-core');

async function run(){
 const assets=resolve(__dirname,'../wordpress/ideal-core');
 const at='2026-12-16T08:00:00Z';
 const fixture=[{id:'sample',name:'ساختمان سرو',canManage:true,floors:[],units:[{id:'u',number:'۱۰۲'},{id:'u2',number:'۲۰۲'}],events:[
  {type:'fund_create',id:'bank',title:'صندوق بانک نمونه',kind:'bank',amount:0,at},
  {type:'invoice',id:'bill',unit:'u',role:'resident',title:'هزینه نگهداری آسانسور',number:1,amount:90000,at},
  {type:'advance_deposit',id:'deposit',unit:'u',role:'resident',method:'bank',fund:'bank',number:2,amount:37500,at},
  {type:'advance_deposit',id:'other',unit:'u2',role:'resident',method:'cash',fund:'default',number:3,amount:17500,at},
 ]}];
 const requests=[],writes=[];
 const attachment=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0yQAAAAASUVORK5CYII=','base64');
 let rejectReceipt,confirmExpense;
 const server=createServer(async(req,res)=>{
  try{
   if(req.url==='/'){
    res.setHeader('content-type','text/html; charset=utf-8');
    return res.end('<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/ideal.css"><main id="ideal-app"></main><script>window.idealConfig={url:"/sample"}</script><script src="/ideal.js"></script></html>');
   }
   if(req.url==='/sample'){
    requests.push(req.method);
    res.setHeader('content-type','application/json');
    if(req.method==='POST'){
     const chunks=[];
     for await(const chunk of req)chunks.push(chunk);
     const entry=JSON.parse(Buffer.concat(chunks).toString('utf8'));
     writes.push(entry);
     if(writes.length===1){
      await new Promise(resolve=>{rejectReceipt=resolve;res.once('close',resolve);});
      res.statusCode=400;
      return res.end(JSON.stringify({message:'ثبت دریافت نمونه رد شد.'}));
     }
     if(entry.type==='expense')await new Promise(resolve=>{confirmExpense=resolve;res.once('close',resolve);});
     fixture[0].events.push({...entry,at,has_image:!!entry.image,image:undefined,number:4});
     return res.end(JSON.stringify({saved:true}));
    }
    if(req.method!=='GET'){res.statusCode=405;return res.end('{}');}
    return res.end(JSON.stringify(fixture));
   }
   const types={'/ideal.css':'text/css','/font.woff2':'font/woff2','/ideal.js':'application/javascript'};
   if(!Object.hasOwn(types,req.url)){res.statusCode=404;return res.end();}
   res.setHeader('content-type',types[req.url]);
   res.end(await readFile(resolve(assets,req.url.slice(1))));
  }catch{res.statusCode=500;res.end();}
 });
 server.listen(0,'127.0.0.1');
 let browser;
 try{
  await once(server,'listening');
  browser=await chromium.launch({executablePath:process.env.CHROMIUM_EXECUTABLE||undefined,headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
  const page=await browser.newPage({viewport:{width:390,height:844},isMobile:true,hasTouch:true,acceptDownloads:true});
  page.setDefaultTimeout(5000);
  await page.goto('http://127.0.0.1:'+server.address().port);
  assert.ok(await page.evaluate(async()=>{await document.fonts.load('14px IdealFa','آپارتانو');return [...document.fonts].some(f=>f.family==='IdealFa'&&f.status==='loaded')}));
  await page.getByRole('button',{name:/منوی امکانات/}).click();
  await page.getByRole('navigation',{name:'منوی آپارتانو'}).getByRole('button',{name:'واحدها',exact:true}).click();
  await page.getByRole('button',{name:'کارت حساب واحد',exact:true}).click();
  await page.locator('select[data-unit-statement]').selectOption('u');
  await page.getByRole('button',{name:'پیش‌نمایش چاپ کارت حساب'}).click();
  assert.ok(await page.locator('[data-unit-statement-print]').getByText('هزینه نگهداری آسانسور',{exact:true}).isVisible());
  const pending=page.waitForEvent('download');
  await page.getByRole('button',{name:'دانلود PDF کارت حساب'}).click();
  const pdf=await pending;
  assert.match(pdf.suggestedFilename(),/^apartano-unit-statement-.*\.pdf$/);
  const bytes=await readFile(await pdf.path());
  assert.match(bytes.toString('latin1'),/^%PDF-1\.4/);
  assert.ok(bytes.includes(Buffer.from('/MediaBox [0 0 595.28 841.89]')));
  assert.ok(bytes.length>10000,'Expected real Chromium-rendered JPEG in download');
  await page.getByRole('button',{name:'بازگشت به کارت حساب'}).click();
  assert.equal(await page.getByRole('button',{name:'بازگشت به گردش صندوق'}).count(),0);
  await page.getByRole('button',{name:/منوی امکانات/}).click();
  const ledgerNav=page.getByRole('navigation',{name:'منوی آپارتانو'}).getByRole('button',{name:'گردش صندوق',exact:true});
  await ledgerNav.tap();
  const ledger=page.locator('[data-cash-ledger]');
  const fields={'fund-filter':'bank','filter':'bank','unit-filter':'u','month-filter':'1405/09'};
  for(const [name,value] of Object.entries(fields))await ledger.locator('[data-ledger-'+name+']').selectOption(value);
  const row=ledger.locator('details[data-ledger-receipt-id="deposit"]');
  const summary=row.locator('summary');
  await summary.tap();
  await row.getByRole('button',{name:'کارت حساب این واحد'}).tap();
  assert.equal(await page.locator('select[data-unit-statement]').inputValue(),'u');
  assert.equal(await page.evaluate(()=>document.activeElement?.textContent),'کارت حساب واحد');
  await page.getByRole('button',{name:'بازگشت به گردش صندوق'}).tap();
  for(const [name,value] of Object.entries(fields))assert.equal(await ledger.locator('[data-ledger-'+name+']').inputValue(),value);
  assert.equal(await row.evaluate(node=>node.open),true);
  assert.equal(await summary.evaluate(node=>node===document.activeElement),true);
  assert.equal(await ledger.locator('details[data-ledger-receipt-id="other"]').isVisible(),false);
  await page.keyboard.press('Enter');
  assert.equal(await row.evaluate(node=>node.open),false,'the restored receipt summary is keyboard-operable');
  await page.getByRole('button',{name:/منوی امکانات/}).click();
  await page.getByRole('navigation',{name:'منوی آپارتانو'}).locator('[data-page="payment"]').tap();
  const receipt=page.locator('form[data-unit-receipt]');
  const unit=receipt.getByLabel('شماره واحد');
  const search=receipt.getByRole('searchbox',{name:'جست‌وجوی واحد'});
  await unit.selectOption('u');
  await receipt.getByLabel('صندوق').selectOption('bank');
  await receipt.getByLabel('مبلغ به تومان').fill('۳۷۵۰۰');
  await receipt.getByLabel('روش دریافت').selectOption('bank');
  await receipt.evaluate(form=>{
   if(!form.checkValidity())throw new Error('The receipt must already be valid before testing Enter.');
   form.dataset.testSubmitCount='0';
   form.addEventListener('submit',()=>{form.dataset.testSubmitCount=String(Number(form.dataset.testSubmitCount)+1);});
  });
  await search.fill('١٠٢');
  await search.press('Enter');
  assert.equal(await unit.evaluate(el=>document.activeElement===el),true);
  assert.equal(await unit.inputValue(),'u');
  assert.equal(await receipt.getAttribute('data-test-submit-count'),'0');
  assert.equal(await receipt.getByLabel('مبلغ به تومان').inputValue(),'۳۷۵۰۰');
  await search.fill('ناموجود');
  await search.press('Enter');
  assert.equal(await search.evaluate(el=>document.activeElement===el),true);
  assert.equal(await unit.inputValue(),'');
  assert.equal(await receipt.getAttribute('data-test-submit-count'),'0');
  assert.deepEqual(requests,['GET']);
  await search.fill('١٠٢');
  await unit.selectOption('u');
  const file=receipt.locator('input[type=file]');
  const submit=receipt.getByRole('button',{name:'ثبت دریافت',exact:true});
  const status=page.locator('#unit-receipt-submit-status');
  const attempted=[];
  page.on('request',req=>{if(req.method()==='POST')attempted.push(req.url());});
  await file.setInputFiles({name:'sample-receipt.png',mimeType:'image/png',buffer:attachment});
  const assertPreserved=async()=>{
   assert.equal(await receipt.getByLabel('مبلغ به تومان').inputValue(),'۳۷۵۰۰');
   assert.equal(await unit.inputValue(),'u');
   assert.deepEqual(await file.evaluate(el=>[el.files[0]?.name,el.files[0]?.size]),['sample-receipt.png',attachment.length]);
  };
  await page.context().setOffline(true);
  await submit.tap();
  await status.getByText(/اینترنت قطع است/).waitFor();
  assert.equal(await submit.isEnabled(),true);
  await assertPreserved();
  assert.deepEqual(attempted,[]);
  assert.deepEqual(requests,['GET']);
  await page.context().setOffline(false);
  assert.equal(await page.evaluate(()=>navigator.onLine),true);
  assert.deepEqual(attempted,[]);
  await submit.tap();
  await status.getByText(/در حال ثبت دریافت/).waitFor();
  assert.equal(await submit.isDisabled(),true);
  await receipt.getByLabel('مبلغ به تومان').press('Enter');
  const failed=page.waitForResponse(res=>res.request().method()==='POST'&&res.status()===400);
  const deadline=Date.now()+5000;
  while(!rejectReceipt&&Date.now()<deadline)await new Promise(resolve=>setTimeout(resolve,10));
  assert.equal(typeof rejectReceipt,'function');
  assert.equal(attempted.length,1);
  assert.equal(writes[0].image,attachment.toString('base64'));
  rejectReceipt();
  await failed;
  await status.getByText('ثبت دریافت نمونه رد شد.').waitFor();
  assert.equal(await submit.isEnabled(),true);
  await assertPreserved();
  await submit.tap();
  await page.locator('[data-cash-ledger]').waitFor();
  await page.getByRole('alert').getByText('ثبت شد',{exact:true}).waitFor();
  assert.equal(attempted.length,2,'Only the two explicit submissions may send a request');
  assert.deepEqual(requests,['GET','POST','POST','GET']);
  assert.equal(writes[1].image,writes[0].image);
  assert.equal(writes[1].amount,37500);
  assert.equal(writes[1].unit,'u');
  await page.getByRole('button',{name:/منوی امکانات/}).click();
  await page.getByRole('navigation',{name:'منوی آپارتانو'}).locator('[data-page="expense"]').tap();
  const expense=page.locator('form[data-expense]');
  await expense.getByLabel('عنوان',{exact:true}).fill('سرویس نمونه آسانسور');
  await expense.getByLabel('مبلغ به تومان').fill('۸۹۰۰۰');
  await expense.getByLabel('صندوق').selectOption('bank');
  const expenseAttachment=expense.locator('input[type=file]');
  await expenseAttachment.setInputFiles({name:'sample-expense.png',mimeType:'image/png',buffer:attachment});
  const expenseSubmit=expense.getByRole('button',{name:'ثبت هزینه',exact:true});
  const expenseStatus=page.locator('#expense-submit-status');
  await page.context().setOffline(true);
  await expenseSubmit.tap();
  await expenseStatus.getByText(/اینترنت قطع است/).waitFor();
  assert.equal(attempted.length,2);
  assert.equal(await expense.getByLabel('عنوان',{exact:true}).inputValue(),'سرویس نمونه آسانسور');
  assert.equal(await expense.getByLabel('مبلغ به تومان').inputValue(),'۸۹۰۰۰');
  assert.equal(await expenseAttachment.evaluate(el=>el.files[0]?.name),'sample-expense.png');
  await page.context().setOffline(false);
  assert.equal(attempted.length,2);
  await expenseSubmit.tap();
  await expenseStatus.getByText(/در حال ثبت هزینه/).waitFor();
  assert.equal(await expenseSubmit.isDisabled(),true);
  await expense.getByLabel('مبلغ به تومان').press('Enter');
  assert.equal(await page.getByRole('alert').getByText('ثبت شد',{exact:true}).count(),0);
  const expenseDeadline=Date.now()+5000;
  while(!confirmExpense&&Date.now()<expenseDeadline)await new Promise(resolve=>setTimeout(resolve,10));
  assert.equal(typeof confirmExpense,'function');
  assert.equal(attempted.length,3);
  assert.equal(writes[2].type,'expense');
  assert.equal(writes[2].amount,89000);
  assert.equal(writes[2].fund,'bank');
  assert.equal(writes[2].image,attachment.toString('base64'));
  confirmExpense();
  await page.getByRole('alert').getByText('ثبت شد',{exact:true}).waitFor();
  await page.locator('[data-cash-ledger]').getByText(/هزینه · سرویس نمونه آسانسور/).waitFor();
  assert.deepEqual(requests,['GET','POST','POST','GET','POST','GET']);
  if(process.argv[2])await pdf.saveAs(process.argv[2]);
  console.log('Chromium mobile viewport: Persian PDF, ledger return and preservation of receipt and expense drafts through offline and slow submissions verified.');
 }finally{try{await browser?.close()}finally{server.close()}}
}
run().catch(error=>{console.error(error);process.exitCode=1;});
