import {resolve} from 'node:path';
import {openStore} from '../src/store.mjs';
import {loadEncryptionKey} from '../src/security.mjs';
import {encryptedBackup} from '../src/backup.mjs';
const output=process.argv[2];if(!output)throw Error('Usage: ANBAR_DATA_KEY_HEX=... ANBAR_BACKUP_KEY_HEX=... node scripts/backup-db.mjs /secure/path/backup.json');
const key=loadEncryptionKey(process.env.ANBAR_BACKUP_KEY_HEX);
if(process.env.ANBAR_BACKUP_KEY_HEX===process.env.ANBAR_DATA_KEY_HEX)throw Error('Use a separate backup key.');
const db=openStore(resolve(process.env.ANBAR_ADMIN_DB_PATH||'./var/admin.sqlite'),loadEncryptionKey(process.env.ANBAR_DATA_KEY_HEX));
try{const result=await encryptedBackup(db.db,resolve(output),key);console.log(JSON.stringify({backup:result.target,size:result.size,checksum:result.checksum}));}
finally{db.close();}
