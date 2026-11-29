import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const root=new URL('../',import.meta.url);
const file=(name)=>readFileSync(new URL(name,root),'utf8');

test('pilot is fail-safe: Ali remains unrestricted until verified licensing rollout',()=>{
 const cfg=file('src/license-config.js');
 assert.match(cfg,/mode:\s*'off'/);
 const app=file('src/app.js');
 assert.match(app,/createLicenseClient\(LICENSE_CONFIG\)/);
 assert.match(app,/\['license','اشتراک و فعال‌سازی'\]/);
});
test('existing records are not deleted on trial expiration and export is preserved',()=>{
 const app=file('src/app.js');
 assert.match(app,/!license\.canWrite\(\)&&!\['export','import'\]\.includes\(kind\)/);
 assert.match(app,/encryptBackup\(data,formVal\(form,'password'\),exportOwnerForLicense\(license\.state\)\)/);
 assert.match(app,/assertBackupRestoreAllowed\(importCandidate,license\.state\)/);
 const policy=file('src/license-backup-policy.js');
 assert.match(policy,/licenseOwnerInstallationId/);
 assert.doesNotMatch(policy,/indexedDB\.deleteDatabase|localStorage\.clear/);
});
test('only encrypted backup payload carries owner metadata',()=>{
 const backup=file('src/backup.js');
 assert.match(backup,/export async function encryptBackup\(data,password,ownerInstallationId=null\)/);
 assert.match(backup,/\.\.\.\(ownerInstallationId\?\{licenseOwnerInstallationId:ownerInstallationId\}:\{\}\)/);
 assert.match(backup,/crypto\.subtle\.encrypt/);
});
test('new offline modules are precached for existing PWA installation',()=>{
 const sw=file('sw.js');
 for(const name of ['license-client.js','license-config.js','license-backup-policy.js'])assert.ok(sw.includes(name));
 assert.match(sw,/v028-20261129a/);
});
