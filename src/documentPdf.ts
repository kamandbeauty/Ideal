import type {PrintFormat} from './PrintProfile';

export const paperSizes = {
 a4:{width:210,height:297,margin:12},
 thermal80:{width:80,height:200,margin:3},
 thermal58:{width:58,height:200,margin:3},
} satisfies Record<PrintFormat,{width:number;height:number;margin:number}>;

const pointsPerMillimetre=72/25.4;

export async function makeDocumentPdf(sheet:HTMLElement,format:PrintFormat,title:string,signal:AbortSignal){
 const [{default:html2canvas},{PDFDocument}]=await Promise.all([import('html2canvas'),import('pdf-lib')]);
 const paper=paperSizes[format];
 const {width,height:actualHeight,top}=sheet.getBoundingClientRect();
 const height=Math.ceil(actualHeight);
 if(width<1||height<1)throw Error('Empty document');
 const scale=(paper.width-2*paper.margin)*pointsPerMillimetre/width;
 const capacity=Math.floor((paper.height-2*paper.margin)*pointsPerMillimetre/scale);
 const breaks=Array.from(sheet.querySelectorAll(':scope > *, tbody > tr'))
  .map(node=>Math.ceil(node.getBoundingClientRect().bottom-top)).sort((a,b)=>b-a);
 const pdf=await PDFDocument.create();
 pdf.setTitle(title);
 for(let start=0;start<height;){
  if(signal.aborted)throw new DOMException('Aborted','AbortError');
  const limit=Math.min(start+capacity,height);
  const end=limit===height?height:breaks.find(y=>y>start+capacity*.4&&y<=limit)??limit;
  const sliceHeight=end-start;
  // Render one page at a time to keep within mobile canvas limits.
  const canvas=await html2canvas(sheet,{backgroundColor:'#fff',scale:2,width,
   y:start,height:sliceHeight,logging:false,useCORS:true,imageTimeout:3000,scrollX:0,scrollY:0});
  try{
   const image=await pdf.embedJpg(canvas.toDataURL('image/jpeg',.94));
   const pageHeight=(format==='a4'?paper.height:Math.min(paper.height,sliceHeight*scale/pointsPerMillimetre+2*paper.margin))*pointsPerMillimetre;
   const pageWidth=paper.width*pointsPerMillimetre,margin=paper.margin*pointsPerMillimetre;
   pdf.addPage([pageWidth,pageHeight]).drawImage(image,{
    x:margin,y:pageHeight-margin-sliceHeight*scale,width:pageWidth-2*margin,height:sliceHeight*scale,
   });
  }finally{canvas.width=0;canvas.height=0;}
  start=end;
 }
 return new Blob([Uint8Array.from(await pdf.save())],{type:'application/pdf'});
}
