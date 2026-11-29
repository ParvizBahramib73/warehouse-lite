// Offline encrypted backup/restore. Never writes to an existing destination.
import {backup,DatabaseSync} from 'node:sqlite';
import {randomBytes,randomUUID,createCipheriv,createDecipheriv,createHash} from 'node:crypto';
import {readFile,writeFile,unlink,stat} from 'node:fs/promises';
const MAGIC='anbar-admin-encrypted-sqlite-v1';
const checksum=data=>createHash('sha256').update(data).digest('hex');
export async function encryptedBackup(db,target,key){
  const tmp=target+'.raw-'+randomUUID();
  try{
    await backup(db,tmp);
    const raw=await readFile(tmp);
    const iv=randomBytes(12),cipher=createCipheriv('aes-256-gcm',key,iv);
    cipher.setAAD(Buffer.from(MAGIC));
    const ciphertext=Buffer.concat([cipher.update(raw),cipher.final()]);
    const output={magic:MAGIC,createdAt:new Date().toISOString(),sha256:checksum(raw),iv:iv.toString('base64'),tag:cipher.getAuthTag().toString('base64'),ciphertext:ciphertext.toString('base64')};
    await writeFile(target,JSON.stringify(output),{flag:'wx',mode:0o600});
    return {target,size:raw.length,checksum:output.sha256};
  }finally{await unlink(tmp).catch(()=>{});}
}
export async function verifyBackupAndRestore(source,target,key){
  let created=false;
  try{
    const payload=JSON.parse(await readFile(source,'utf8'));
    if(payload.magic!==MAGIC||typeof payload.ciphertext!=='string')throw Error('Invalid admin database backup.');
    const cipher=createDecipheriv('aes-256-gcm',key,Buffer.from(payload.iv,'base64'));
    cipher.setAAD(Buffer.from(MAGIC));cipher.setAuthTag(Buffer.from(payload.tag,'base64'));
    const data=Buffer.concat([cipher.update(Buffer.from(payload.ciphertext,'base64')),cipher.final()]);
    if(checksum(data)!==payload.sha256)throw Error('Backup checksum mismatch.');
    await writeFile(target,data,{flag:'wx',mode:0o600});created=true;
    const db=new DatabaseSync(target,{readOnly:true});
    try{
      const result=db.prepare('PRAGMA integrity_check').get();
      if(result.integrity_check!=='ok')throw Error('SQLite integrity_check failed.');
      const admins=db.prepare('SELECT COUNT(*) AS n FROM admins').get().n;
      const accounts=db.prepare('SELECT COUNT(*) AS n FROM accounts').get().n;
      return {target,admins,accounts,size:data.length,checksum:payload.sha256,integrity:'ok'};
    }finally{db.close();}
  }catch(e){if(created)await unlink(target).catch(()=>{});throw e;}
}
