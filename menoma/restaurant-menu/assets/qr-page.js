(function(){
  'use strict';
  const form=document.querySelector('#srm-qr-form'); if(!form)return;
  const table=document.querySelector('#srm-qr-table'), canvas=document.querySelector('#srm-qr-canvas'), link=document.querySelector('#srm-qr-download'), print=document.querySelector('#srm-qr-print'), display=document.querySelector('#srm-qr-label'), output=document.querySelector('#srm-qr-url'), error=document.querySelector('#srm-qr-error');
  const status=document.querySelector('#srm-qr-status'), copy=document.querySelector('#srm-qr-copy');
  let generatedNumber=null, cardVersion=0;
  function showCard(ready){
    cardVersion++;if(copy)copy.disabled=!ready;link.hidden=!ready;print.disabled=!ready;canvas.hidden=!ready;output.hidden=!ready;
    if(!ready){link.removeAttribute('href');display.textContent='منوی دیجیتال';}
  }
  function generate(){
    try {
      const url=new URL(form.dataset.menuUrl), number=table.value.trim();
      if(number)url.searchParams.set('srm_table',number);
      const matrix=window.srmQrMatrix(url.href), size=matrix.length, scale=Math.max(8,Math.floor(800/(size+8)));
      canvas.width=canvas.height=(size+8)*scale;
      const ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.fillStyle='#000';
      matrix.forEach((row,y)=>row.forEach((dark,x)=>{if(dark)ctx.fillRect((x+4)*scale,(y+4)*scale,scale,scale);}));
      const png=canvas.toDataURL('image/png');
      if(!png.startsWith('data:image/png;base64,'))throw new Error('PNG unavailable');
      link.href=png;
      display.textContent=number?'میز '+number:'منوی دیجیتال';output.textContent=url.href;output.href=url.href;
      generatedNumber=number;showCard(true);error.textContent='';status.textContent='';
    } catch(e){generatedNumber=null;showCard(false);status.textContent='';error.textContent='ساخت QR انجام نشد. لینک منو را بررسی کنید.';}
  }
  form.addEventListener('submit',e=>{e.preventDefault();generate();});
  table.addEventListener('input',()=>{
    if(table.value.trim()===generatedNumber)return;
    generatedNumber=null;showCard(false);error.textContent='';
    status.textContent='برای این میز، دوباره «ساخت کد» را بزنید.';
  });
  copy?.addEventListener('click',async ()=>{
    if(copy.disabled||generatedNumber===null||output.hidden)return;
    const version=cardVersion, url=output.href;
    copy.disabled=true;
    try{
      if(!navigator.clipboard?.writeText)throw new Error('Clipboard unavailable');
      await navigator.clipboard.writeText(url);
      if(version===cardVersion)status.textContent='لینک منو کپی شد.';
    }catch{
      if(version!==cardVersion)return;
      const selection=window.getSelection();
      if(selection){
        const range=document.createRange();range.selectNodeContents(output);
        selection.removeAllRanges();selection.addRange(range);
      }
      status.textContent='کپی خودکار ممکن نیست. لینک منو را از روی کارت کپی کنید.';
    }finally{
      if(version===cardVersion)copy.disabled=false;
    }
  });
  print.addEventListener('click',()=>{if(!print.disabled)window.print();});generate();
})();
