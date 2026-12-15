// @vitest-environment jsdom
import { afterEach, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/dom';

afterEach(() => {
 vi.restoreAllMocks();
 vi.unstubAllGlobals();
 document.body.replaceChildren();
});

it('links the policy and submits only an explicitly confirmed request from the signed-in view', async () => {
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const fetcher=vi.fn(async (_url:string,_options:RequestInit)=>({ok:true,json:async()=>[]}));
 const confirm=vi.spyOn(window,'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
 vi.stubGlobal('fetch',fetcher);
 vi.stubGlobal('idealConfig',{url:'/workspace',privacyRequest:'/privacy-request',privacyPolicy:'https://apartano.ir/privacy-policy/'});
 await import('../wordpress/ideal-core/ideal.js');
 const request=await screen.findByRole('button',{name:'درخواست حذف داده‌های حساب'});
 expect(screen.getByRole('link',{name:'سیاست حریم خصوصی'}).getAttribute('href')).toBe('https://apartano.ir/privacy-policy/');
 fireEvent.click(request);
 expect(fetcher).toHaveBeenCalledTimes(1);
 fireEvent.click(request);
 expect(await screen.findByText(/هنوز داده‌ای حذف نشده است/)).toBeTruthy();
 expect(fetcher.mock.calls[1][0]).toBe('/privacy-request');
 expect(JSON.parse(String(fetcher.mock.calls[1][1].body))).toEqual({kind:'erasure'});
 expect(confirm).toHaveBeenCalledTimes(2);
 await waitFor(()=>expect((request as HTMLButtonElement).disabled).toBe(false));
 fireEvent.click(screen.getByRole('button',{name:'ورود مهمان'}));
 await waitFor(()=>expect(screen.queryByRole('button',{name:'درخواست حذف داده‌های حساب'})).toBeNull());
});
