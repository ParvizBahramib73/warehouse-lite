import {resolve} from 'node:path';
import {createApp} from './api.mjs';
import {openStore} from './store.mjs';
import {loadEncryptionKey} from './security.mjs';
const config={
  host:process.env.ANBAR_ADMIN_HOST||'127.0.0.1',
  port:Number(process.env.ANBAR_ADMIN_PORT||8788),
  origin:process.env.ANBAR_ADMIN_ORIGIN||'http://127.0.0.1:8788',
  clientOrigins:String(process.env.ANBAR_CLIENT_ORIGINS||'').split(',').map(x=>x.trim()).filter(Boolean)
};
if(!/^https:\/\//.test(config.origin) && !/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(config.origin))throw Error('ANBAR_ADMIN_ORIGIN requires HTTPS except for localhost');
const db=resolve(process.env.ANBAR_ADMIN_DB_PATH||'./var/admin.sqlite');
const store=openStore(db,loadEncryptionKey(process.env.ANBAR_DATA_KEY_HEX));
createApp(store,config).listen(config.port,config.host,()=>console.log(`Anbar admin listening at ${config.origin}/admin/`));
