import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { cp, mkdir, readdir, readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const dist = join(root, 'dist');
const candidate = join(dist, 'staging-candidate');
const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8' }).trim();
if (git('status', '--porcelain')) throw new Error('Commit or isolate source changes before building a staging candidate.');

const sha = git('rev-parse', 'HEAD');
const version = JSON.parse(await readFile(join(root, 'package.json'), 'utf8')).version;
await mkdir(join(candidate, 'public'), { recursive: true });
for (const name of ['index.html', 'app.css', 'sw.js', 'manifest.webmanifest', 'src', 'icons']) {
  await cp(join(dist, name), join(candidate, 'public', name), { recursive: true });
}
await mkdir(join(candidate, 'private', 'backend', 'database'), { recursive: true });
for (const name of ['bootstrap.php', 'src', 'bin', 'database/migrations', 'public']) {
  await cp(join(root, 'backend', name), join(candidate, 'private', 'backend', name), { recursive: true });
}

const files = {};
async function hashTree(directory, prefix = '') {
  for (const entry of (await readdir(directory, { withFileTypes: true })).sort((a, b) => a.name.localeCompare(b.name, 'en'))) {
    const relative = `${prefix}${entry.name}`;
    const path = join(directory, entry.name);
    if (entry.isDirectory()) await hashTree(path, `${relative}/`);
    else if (entry.isFile()) files[relative] = createHash('sha256').update(await readFile(path)).digest('hex');
    else throw new Error(`Unexpected artifact type: ${relative}`);
  }
}
await hashTree(candidate);
const manifest = { version, source_sha: sha, artifact_type: 'review-candidate', hash_algorithm: 'sha256', files };
await writeFile(join(candidate, 'manifest.json'), JSON.stringify(manifest, null, 2)+'\n', { flag: 'wx' });
console.log(`Built review candidate for ${sha} with ${Object.keys(files).length} checksums.`);
