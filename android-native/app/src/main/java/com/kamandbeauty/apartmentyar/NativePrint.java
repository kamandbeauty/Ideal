package com.kamandbeauty.apartmentyar;
import android.content.Context;
import android.graphics.*;
import android.graphics.pdf.PdfDocument;
import android.os.Bundle;
import android.os.CancellationSignal;
import android.os.ParcelFileDescriptor;
import android.print.*;
import android.text.*;
import org.json.JSONObject;
import java.io.FileOutputStream;

final class NativePrint {
 static void print(Context context,String title,JSONObject invoice){
  PrintManager manager=(PrintManager)context.getSystemService(Context.PRINT_SERVICE);
  if(manager==null)return;
  manager.print("Apartment-yar",new PrintDocumentAdapter(){
    @Override public void onLayout(PrintAttributes old,PrintAttributes now,CancellationSignal cancel,LayoutResultCallback callback,Bundle extras){if(cancel.isCanceled()){callback.onLayoutCancelled();return;}callback.onLayoutFinished(new PrintDocumentInfo.Builder("invoice.pdf").setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT).setPageCount(1).build(),true);}
    @Override public void onWrite(PageRange[] pages,ParcelFileDescriptor target,CancellationSignal cancel,WriteResultCallback callback){
      if(cancel.isCanceled()){callback.onWriteCancelled();return;}
      PdfDocument pdf=new PdfDocument();
      try(FileOutputStream out=new FileOutputStream(target.getFileDescriptor())){
        PdfDocument.Page p=pdf.startPage(new PdfDocument.PageInfo.Builder(595,842,1).create());Canvas canvas=p.getCanvas();TextPaint paint=new TextPaint(Paint.ANTI_ALIAS_FLAG);paint.setColor(Color.rgb(43,32,60));paint.setTextSize(19);
        String data="آپارتمان‌یار\n"+title+"\n\n"+"شماره صورتحساب: "+invoice.optString("invoice_number","—")+"\n"+"اصل شارژ: "+invoice.optLong("principal")+" تومان\nتخفیف: "+invoice.optLong("discount")+" تومان\nجریمه: "+invoice.optLong("penalty")+" تومان\nپرداخت: "+invoice.optLong("paid_amount")+" تومان\nمانده: "+(invoice.optLong("principal")-invoice.optLong("discount")+invoice.optLong("penalty")-invoice.optLong("paid_amount"))+" تومان";
        StaticLayout layout=StaticLayout.Builder.obtain(data,0,data.length(),paint,515).setAlignment(Layout.Alignment.ALIGN_OPPOSITE).setTextDirection(TextDirectionHeuristics.RTL).setLineSpacing(7,1).build();canvas.translate(40,45);layout.draw(canvas);pdf.finishPage(p);pdf.writeTo(out);callback.onWriteFinished(new PageRange[]{PageRange.ALL_PAGES});
      }catch(Exception e){callback.onWriteFailed("Unable to print invoice");}finally{pdf.close();}
    }
  },new PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize.ISO_A4).setColorMode(PrintAttributes.COLOR_MODE_COLOR).build());
 }
}
