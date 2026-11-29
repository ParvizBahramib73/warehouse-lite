import test from 'node:test';
import assert from 'node:assert/strict';
import {exportOwnerForLicense,assertBackupRestoreAllowed} from '../src/license-backup-policy.js';

const A='7c9b2666-ff15-4e48-93ef-1c01c3792ddd';
const B='4b74d0bb-b8b9-4a73-9e4d-8d4fe48ec9a8';
const a={mode:'enforce',enabled:true,canWrite:true,installationId:A};
const b={...a,installationId:B};

test('enforced exports bind to currently entitled installation only',()=>{
 assert.equal(exportOwnerForLicense(a),A);
 assert.equal(exportOwnerForLicense({...a,canWrite:false}),A, 'expired subscribers retain bound exports');
 assert.throws(()=>exportOwnerForLicense({...a,installationId:'bad'}),/مجوز فعال/);
});
test('same installation can restore, new installation cannot silently take old paid business data',()=>{
 const snapshot={products:[{id:'x'}],licenseOwnerInstallationId:A};
 assert.equal(assertBackupRestoreAllowed(snapshot,a),true);
 assert.throws(()=>assertBackupRestoreAllowed(snapshot,b),/نصب دیگری/);
 assert.deepEqual(snapshot.products,[{id:'x'}], 'a rejected restore never changes source data');
});
test('legacy backups require supported recovery when enforcement is enabled, no data loss',()=>{
 const legacy={products:[{id:'x'}]};
 assert.throws(()=>assertBackupRestoreAllowed(legacy,a),/پشتیبان قدیمی/);
 assert.equal(assertBackupRestoreAllowed(legacy,{...a,mode:'off'}),true);
 assert.equal(assertBackupRestoreAllowed(legacy,{...a,mode:'observe'}),true);
});
test('expired license can export an account-bound copy, but cannot restore into another trial',()=>{
 const expired={...a,canWrite:false};
 assert.equal(exportOwnerForLicense(expired),A);
 assert.throws(()=>assertBackupRestoreAllowed({licenseOwnerInstallationId:A},expired),/اشتراک/);
});
