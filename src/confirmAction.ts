/** A keyboard-accessible confirmation with a consistent application theme. */
export function confirmAction(message:string):Promise<boolean>{
 const dialog=document.createElement('dialog');
 if(typeof dialog.showModal!=='function')return Promise.resolve(window.confirm(message));
 return new Promise(resolve=>{
  dialog.className='ideal-confirm';dialog.dir='rtl';dialog.setAttribute('aria-label','تأیید عملیات');
  const title=document.createElement('h2');title.textContent='تأیید عملیات';
  const text=document.createElement('p');text.textContent=message;
  const actions=document.createElement('div');actions.className='dialog-actions';
  const cancel=document.createElement('button');cancel.type='button';cancel.className='outline';cancel.textContent='انصراف';
  const accept=document.createElement('button');accept.type='button';accept.className='primary';accept.textContent='تأیید';
  let finished=false;const done=(value:boolean)=>{if(finished)return;finished=true;dialog.close();dialog.remove();resolve(value)};
  cancel.onclick=()=>done(false);accept.onclick=()=>done(true);dialog.addEventListener('cancel',e=>{e.preventDefault();done(false)});
  actions.append(cancel,accept);dialog.append(title,text,actions);document.body.append(dialog);dialog.showModal();cancel.focus();
 });
}
