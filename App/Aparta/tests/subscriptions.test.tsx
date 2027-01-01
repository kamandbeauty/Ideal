// @vitest-environment jsdom
import React from 'react';
import {afterEach,expect,it,vi} from 'vitest';
import {cleanup,render,screen} from '@testing-library/react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {AppSubscriptionAdmin,SubscriptionQuotes} from '../src/Subscriptions';
afterEach(()=>{cleanup();vi.restoreAllMocks()});
const db={rpc:vi.fn()} as unknown as SupabaseClient;
it('shows permanent free access without loading prices',()=>{
 render(<SubscriptionQuotes db={db} buildingId="b"/>);expect(screen.getByText(/رایگان است و محدودیت زمانی/)).toBeTruthy();expect(db.rpc).not.toHaveBeenCalled();
});
it('does not expose paid plan controls to app administrators',()=>{
 render(<AppSubscriptionAdmin db={db} onBack={()=>{}}/>);expect(screen.getByText(/رایگان است و محدودیت زمانی/)).toBeTruthy();expect(screen.queryByRole('button',{name:/تعرفه جدید|ذخیره تعرفه/})).toBeNull();expect(db.rpc).not.toHaveBeenCalled();
});
