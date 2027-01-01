export function friendlyError(error:unknown,fallback='عملیات انجام نشد. لطفاً دوباره تلاش کنید.'):string{
 const message=error&&typeof error==='object'&&'message' in error?String(error.message):typeof error==='string'?error:'';
 if(/[\u0600-\u06ff]/.test(message))return message;
 const known:[RegExp,string][]=[
 [/not authorized|permission denied|row.level.security|42501/i,'دسترسی لازم برای انجام این عملیات را ندارید.'],
 [/invalid.*phone|verified.*phone|no unique verified account/i,'شماره موبایل معتبر و تأییدشده نیست.'],
 [/at least one manager/i,'حداقل یک مدیر باید برای ساختمان باقی بماند.'],
 [/settle outstanding debt and credit/i,'ابتدا بدهی و اعتبار حساب قبلی را تسویه کنید.'],
 [/pending receipts and checks/i,'ابتدا رسیدها و چک‌های در انتظار را تعیین تکلیف کنید.'],
 [/closed agreement|prior agreement/i,'ابتدا حساب قبلی را ببندید و سپس شخص جدید را ثبت کنید.'],
 [/duplicate key|already exists|already assigned|unique constraint/i,'این اطلاعات قبلاً ثبت شده است.'],
 [/failed to fetch|network|timeout|connection|load failed/i,'ارتباط با سرور برقرار نشد. اتصال اینترنت را بررسی کنید.'],
 [/expired|otp|token/i,'کد یا لینک تأیید معتبر نیست یا منقضی شده است.'],
 [/invalid|check constraint|not-null constraint/i,'اطلاعات وارد شده معتبر نیست؛ موارد فرم را بررسی کنید.'],
 ];
 return known.find(([pattern])=>pattern.test(message))?.[1]||fallback;
}
