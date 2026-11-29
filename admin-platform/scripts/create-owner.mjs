// Run only in a private terminal. Never place a default owner password in source code.
import {createInterface} from 'node:readline/promises';
import {stdin,stdout} from 'node:process';
import {resolve} from 'node:path';
import {openStore} from '../src/store.mjs';
import {loadEncryptionKey,passwordHash,generateTotpSecret} from '../src/security.mjs';
function base32(hex){const alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';let bits=0,value=0,out='';for(const b of Buffer.from(hex,'hex')){value=(value<<8)|b;bits+=8;while(bits>=5){out+=alphabet[(value>>>(bits-=5))&31];}}if(bits)out+=alphabet[(value<<(5-bits))&31];return out;}
function hidden(label){
  if(!stdin.isTTY)throw Error('Owner bootstrap requires an interactive private TTY.');
  stdout.write(label);let value='';
  return new Promise((resolve,reject)=>{
    const cleanup=()=>{stdin.removeListener('data',onData);stdin.setRawMode(false);stdout.write('\n');};
    const onData=buffer=>{
      for(const ch of buffer.toString('utf8')){
        if(ch==='\r'||ch==='\n'){cleanup();resolve(value);return;}
        if(ch==='\u0003'){cleanup();reject(Error('Interrupted'));return;}
        if(ch==='\u007f'||ch==='\b'){value=value.slice(0,-1);stdout.write('\b \b');continue;}
        if(ch.charCodeAt(0)>=32){value+=ch;stdout.write('•');}
      }
    };
    stdin.setRawMode(true);stdin.resume();stdin.on('data',onData);
  });
}
const rl=createInterface({input:stdin,output:stdout});
const username=(await rl.question('Owner username (3–40 ASCII letters/digits/_/-): ')).trim();rl.close();
if(!/^[a-zA-Z0-9_-]{3,40}$/.test(username))throw Error('Invalid owner username.');
const password=await hidden('Owner password (14+ characters, masked): ');
const confirm=await hidden('Repeat owner password: ');
if(password!==confirm)throw Error('Passwords do not match.');
const db=openStore(resolve(process.env.ANBAR_ADMIN_DB_PATH||'./var/admin.sqlite'),loadEncryptionKey(process.env.ANBAR_DATA_KEY_HEX));
try{
  const secret=generateTotpSecret();
  db.createOwner({username,passwordHash:passwordHash(password),totpSecret:secret});
  console.log('\nSECURE INITIALIZATION: transfer this TOTP secret to YOUR private authenticator only.');
  console.log(`TOTP secret: ${base32(secret)}`);
  console.log(`TOTP URL: otpauth://totp/AnbarMan:${encodeURIComponent(username)}?secret=${base32(secret)}&issuer=AnbarMan&algorithm=SHA1&digits=6&period=30`);
  console.log('Keep the secret offline. It will NOT be printed again by the admin platform.');
}finally{db.close();}
