import {Capacitor,registerPlugin} from '@capacitor/core';
const Printer=registerPlugin<{print(options:{name:string}):Promise<void>}>('IdealPrinter');
export async function printDocument(name='Apartment-yar'){if(Capacitor.isNativePlatform())await Printer.print({name});else window.print()}
