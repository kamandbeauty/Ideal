import {Capacitor,registerPlugin} from '@capacitor/core';
const Printer=registerPlugin<{print(options:{name:string;format?:string}):Promise<void>}>('IdealPrinter');
export async function printDocument(name='Apartment-yar',format='a4'){if(Capacitor.isNativePlatform())await Printer.print({name,format});else window.print()}
