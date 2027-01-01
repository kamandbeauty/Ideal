// @vitest-environment jsdom
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen} from '@testing-library/dom';

afterEach(()=>{
 vi.unstubAllGlobals();
 document.body.replaceChildren();
 history.replaceState(null,'','/');
});

const buildings=[
 {id:'one',name:'ساختمان الف',canManage:true,units:[],events:[]},
 {id:'two',name:'ساختمان ب',canManage:true,units:[],events:[]},
];

async function loadManager(snapshot:typeof buildings){
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,signout:'/signout'});
 const fetch=vi.fn(async()=>({ok:true,json:async()=>snapshot}));
 vi.stubGlobal('fetch',fetch);
 await import('../wordpress/ideal-core/ideal.js');
 return fetch;
}

it('asks for a building before the multi-building manager dashboard and switches only on explicit choice',async()=>{
 const fetch=await loadManager(buildings);
 const heading=await screen.findByRole('heading',{name:'کدام ساختمان را می‌خواهید ببینید؟'});
 expect(document.activeElement).toBe(heading);
 expect(screen.queryByRole('navigation',{name:'منوی آپارتانو'})).toBeNull();
 fireEvent.click(screen.getByRole('button',{name:'ساختمان ب'}));
 expect(screen.getByText('ساختمان ب')).toBeTruthy();
 expect(screen.queryByText('ساختمان الف')).toBeNull();
 expect(screen.queryByLabelText('ساختمان')).toBeNull();
 const switchBuilding=()=>fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
 switchBuilding();
 fireEvent.click(screen.getByRole('button',{name:'بازگشت به داشبورد'}));
 expect(document.activeElement).toBe(screen.getByRole('button',{name:'تعویض ساختمان'}));
 expect(screen.getByText('ساختمان ب')).toBeTruthy();
 switchBuilding();
 fireEvent.click(screen.getByRole('button',{name:'ساختمان الف'}));
 expect(screen.getByText('ساختمان الف')).toBeTruthy();
 expect(screen.queryByText('ساختمان ب')).toBeNull();
 expect(document.activeElement?.textContent).toBe('خانه');
 expect(fetch).toHaveBeenCalledTimes(1);
});

it('opens a single-building manager dashboard without a redundant picker',async()=>{
 await loadManager(buildings.slice(0,1));
 expect(await screen.findByText('ساختمان الف')).toBeTruthy();
 expect(screen.queryByRole('button',{name:'تعویض ساختمان'})).toBeNull();
 expect(screen.queryByRole('heading',{name:'کدام ساختمان را می‌خواهید ببینید؟'})).toBeNull();
});
