import { readFileSync } from 'node:fs';

const path = process.argv[2] ?? new URL('../frontend/package-lock.json', import.meta.url);
const { lockfileVersion, packages } = JSON.parse(readFileSync(path, 'utf8'));
if (lockfileVersion !== 3 || !packages?.[''] || Object.keys(packages).length < 2) {
  throw new Error('Se requiere un lockfile npm v3 con dependencias');
}

const invalid = [];
for (const [name, entry] of Object.entries(packages)) {
  if (!name) continue;
  const hash = entry.integrity;
  if (typeof hash !== 'string' || !/^sha512-[A-Za-z0-9+/]{86}==$/.test(hash)
      || Buffer.from(hash.slice(7), 'base64').toString('base64') !== hash.slice(7)) {
    invalid.push(name);
  }
}
if (invalid.length) {
  console.error(`Falta integrity SHA-512 válido en ${invalid.length} paquetes: ${invalid.join(', ')}`);
  process.exitCode = 1;
}
