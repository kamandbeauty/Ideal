import type {CapacitorConfig} from '@capacitor/cli';

const config:CapacitorConfig={
 appId:'com.kamandbeauty.apartmentyar',
 appName:'apartano.ir',
 webDir:'dist',
 android:{
  allowMixedContent:false,
  captureInput:false,
 },
};

export default config;
