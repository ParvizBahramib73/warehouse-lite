import test from 'node:test';
import assert from 'node:assert/strict';
import {mkdtemp,readFile,writeFile,rm,stat} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {openStore} from '../src/store.mjs';
import {loadEncryptionKey,passwordHash,generateTotpSecret} from '../src/security.mjs';
import {encryptedBackup,verifyBackupAndRestore} from '../src/backup.mjs';
const key=loadEncryptionKey('fe'.repeat(32)),backupKey=loadEncryptionKey('ab'.repeat(32));

test('encrypted backup restores to new path and checks SQLite integrity with correct account count',async t=>{
 const dir=await mkdtemp(join(tmpdir(),'anbar-admin-backup-'));t.after(()=>rm(dir,{recursive:true,force:true}));
 const file=join(dir,'main.sqlite'),encrypted=join(dir,'backup.json'),restored=join(dir,'restore.sqlite');
 const store=openStore(file,key);
 const actor=store.createOwner({username:'owner',passwordHash:passwordHash('secure-test-password-2026'),totpSecret:generateTotpSecret()});
 store.createAccount({name:'Fixture Tenant'},actor);
 const result=await encryptedBackup(store.db,encrypted,backupKey);
 assert.ok(result.size>0);store.close();
 const ciphertext=await readFile(encrypted,'utf8');assert.ok(!ciphertext.includes('Fixture Tenant'));
 const validation=await verifyBackupAndRestore(encrypted,restored,backupKey);
 assert.equal(validation.integrity,'ok');assert.equal(validation.accounts,1);assert.equal(validation.admins,1);
 assert.equal((await stat(encrypted)).mode&0o077,0,'backups should not be accessible to other users');
 await assert.rejects(()=>verifyBackupAndRestore(encrypted,restored,backupKey),/EEXIST/,'never silently overwrite existing database');
});
test('wrong backup key fails closed without creating restored database',async t=>{
 const dir=await mkdtemp(join(tmpdir(),'anbar-backup-corruption-'));t.after(()=>rm(dir,{recursive:true,force:true}));
 const store=openStore(':memory:',key),encrypted=join(dir,'a.json'),dest=join(dir,'no.sqlite');
 await encryptedBackup(store.db,encrypted,backupKey);store.close();
 await assert.rejects(()=>verifyBackupAndRestore(encrypted,dest,key));
 await assert.rejects(()=>stat(dest),/ENOENT/);
});
