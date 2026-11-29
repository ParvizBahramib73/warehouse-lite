import {resolve} from 'node:path';
import {loadEncryptionKey} from '../src/security.mjs';
import {verifyBackupAndRestore} from '../src/backup.mjs';
const [source,dest]=process.argv.slice(2);
if(!source||!dest)throw Error('Usage: ANBAR_BACKUP_KEY_HEX=... node scripts/restore-db.mjs /secure/backup.json /new/verified-restore.sqlite');
const result=await verifyBackupAndRestore(resolve(source),resolve(dest),loadEncryptionKey(process.env.ANBAR_BACKUP_KEY_HEX));
console.log(JSON.stringify(result));
console.log('Restored into a NEW path. Swap the production database only after verifying the copied data and an authorized maintenance window.');
