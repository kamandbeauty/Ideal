// @vitest-environment jsdom
import {cleanup, fireEvent, render, screen} from '@testing-library/react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {afterEach, expect, it, vi} from 'vitest';
import OtpLogin from '../src/OtpLogin';

afterEach(cleanup);

it('sends and verifies a Persian phone number and code on the same destination', async () => {
  const signInWithOtp = vi.fn(async () => ({error: null}));
  const verifyOtp = vi.fn(async () => ({data: {session: {}}, error: null}));
  const db = {auth: {signInWithOtp, verifyOtp}} as unknown as SupabaseClient;
  render(<OtpLogin db={db} resident={false} onBack={() => {}}/>);
  fireEvent.change(screen.getByLabelText('شماره موبایل'), {target: {value: '۰۰۹۸ (۹۱۲) ۱۲۳-۴۵۶۷'}});
  fireEvent.click(screen.getByRole('button', {name: 'دریافت کد تأیید'}));

  const code = await screen.findByLabelText('کد تأیید');
  expect(signInWithOtp).toHaveBeenCalledWith({phone: '+989121234567'});
  const resend = screen.getByRole('button', {name: /ارسال دوباره/}) as HTMLButtonElement;
  expect(resend.disabled).toBe(true);
  fireEvent.change(code, {target: {value: '۱۲۳۴۵۶'}});
  fireEvent.click(screen.getByRole('button', {name: 'تأیید و ورود'}));
  expect(verifyOtp).toHaveBeenCalledWith({phone: '+989121234567', token: '123456', type: 'sms'});
});

it('reports when the production phone provider is disabled', async () => {
  const signInWithOtp = vi.fn(async () => ({error: {code: 'phone_provider_disabled'}}));
  const db = {auth: {signInWithOtp}} as unknown as SupabaseClient;
  render(<OtpLogin db={db} resident onBack={() => {}}/>);
  fireEvent.change(screen.getByLabelText('شماره موبایل'), {target: {value: '۰۹۱۲۱۲۳۴۵۶۷'}});
  fireEvent.click(screen.getByRole('button', {name: 'دریافت کد تأیید'}));
  expect((await screen.findByRole('alert')).textContent).toContain('روی سرور فعال نشده است');
  expect(screen.queryByLabelText('کد تأیید')).toBeNull();
});
