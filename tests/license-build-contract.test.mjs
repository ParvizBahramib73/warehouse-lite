import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const read=path=>readFileSync(new URL('../'+path, import.meta.url),'utf8');

test('license pilot defaults OFF; does not lock existing Ali installation',()=>{
 const config=read('src/license-config.js');
 assert.match(config,/mode:\s*'off'/);
 assert.doesNotMatch(config,/SIGNING_PRIVATE_JWK|ADMIN_TOKEN/);
});
test('backup policy refuses cross-install restore but never deletes or alters user snapshot',()=>{
 const p=read('src/license-backup-policy.js');
 assert.match(p,/licenseOwnerInstallationId/);
 assert.match(p,/mode !== 'enforce'/);
 assert.doesNotMatch(p,/\.delete\(|\.clear\(|removeItem/);
});
test('private signing material belongs only to Workers, not client-side',()=>{
 assert.match(read('license-server/worker.js'),/env\.SIGNING_PRIVATE_JWK/);
 assert.doesNotMatch(read('src/license-client.js'),/SIGNING_PRIVATE_JWK|ADMIN_TOKEN/);
});
