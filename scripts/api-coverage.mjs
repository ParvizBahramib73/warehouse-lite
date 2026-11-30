import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const spec = readFileSync(new URL('../docs/saas/openapi.yaml', import.meta.url), 'utf8').replaceAll('\r\n', '\n');
const bootstrap = fileURLToPath(new URL('../backend/bootstrap.php', import.meta.url));
const php = process.env.ANBAR_PHP ?? 'php';
const routes = JSON.parse(execFileSync(php, ['-r',
  'require $argv[1]; echo json_encode(Anbar\\Http\\Application::OPERATIONS, JSON_THROW_ON_ERROR);', bootstrap], { encoding: 'utf8' }));

const declarations = spec.slice(spec.indexOf('\npaths:\n') + 8, spec.indexOf('\ncomponents:'));
const operations = new Map();
let path;
let method;
for (const line of declarations.split(/\r?\n/)) {
  const foundPath = /^  (\/[^ ]+):$/.exec(line);
  const foundMethod = /^    (get|post|patch|put|delete|head|options|trace):$/.exec(line);
  const foundOperation = /^      operationId: ([^ ]+)$/.exec(line);
  if (foundPath) [ , path] = foundPath;
  if (foundMethod) method = foundMethod[1].toUpperCase();
  if (foundOperation) {
    const key = `${method} ${path}`;
    if (operations.has(key)) throw new Error(`Duplicate operation ${key}`);
    operations.set(key, foundOperation[1]);
  }
}
if (operations.size === 0) throw new Error('No OpenAPI operations found');
for (const [key, id] of Object.entries(routes)) {
  if (operations.get(key) !== id) throw new Error(`Unspecified route or mismatched operation ID for ${key}`);
}

const rows = [...operations].map(([route, id]) => ({ route, operation_id: id, implemented: Object.hasOwn(routes, route) }));
const implemented = rows.filter(row => row.implemented).length;
console.log(JSON.stringify({ implemented, total: rows.length, pending: rows.length - implemented, operations: rows }, null, 2));
if (process.argv.includes('--require-complete') && implemented !== rows.length) process.exitCode = 1;
