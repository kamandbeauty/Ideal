(function(){
  'use strict';
  const form=document.querySelector('#srm-qr-form'); if(!form)return;
  const table=document.querySelector('#srm-qr-table'), canvas=document.querySelector('#srm-qr-canvas'), link=document.querySelector('#srm-qr-download'), print=document.querySelector('#srm-qr-print'), display=document.querySelector('#srm-qr-label'), output=document.querySelector('#srm-qr-url'), error=document.querySelector('#srm-qr-error');
  function generate(){
    try {
      const url=new URL(form.dataset.menuUrl), number=table.value.trim();
      if(number)url.searchParams.set('srm_table',number);
      const matrix=window.srmQrMatrix(url.href), size=matrix.length, scale=Math.max(8,Math.floor(800/(size+8)));
      canvas.width=canvas.height=(size+8)*scale;
      const ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.fillStyle='#000';
      matrix.forEach((row,y)=>row.forEach((dark,x)=>{if(dark)ctx.fillRect((x+4)*scale,(y+4)*scale,scale,scale);}));
      link.href=canvas.toDataURL('image/png');link.hidden=false;print.disabled=false;canvas.hidden=false;
      display.textContent=number?'میز '+number:'منوی دیجیتال';output.textContent=url.href;output.href=url.href;error.textContent='';
    } catch(e){canvas.hidden=true;link.hidden=true;print.disabled=true;error.textContent='ساخت QR انجام نشد. لینک منو را بررسی کنید.';}
  }
  form.addEventListener('submit',e=>{e.preventDefault();generate();});
  print.addEventListener('click',()=>window.print());generate();
})();
