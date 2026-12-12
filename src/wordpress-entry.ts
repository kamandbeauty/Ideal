import '../wordpress/ideal-core/ideal.css';
import {registerPwa} from './pwa';

// Never forward legacy invitation tokens or session data to another origin.
if(location.hash.startsWith('#manager-test='))history.replaceState(null,'',location.pathname);
try {
  const key='sb-qolkflncpuyressabdtk-auth-token';
  for(const storage of [localStorage,sessionStorage]){
    for(const suffix of ['','-code-verifier','-user'])storage.removeItem(key+suffix);
  }
} catch { /* Storage is optional for the WordPress launcher. */ }
registerPwa();
import '../wordpress/ideal-core/ideal.js';
