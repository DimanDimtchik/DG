#!/usr/bin/env node
/**
 * BI4c — dokumentierte Fixture-Abnahme (gleiche Checks wie BI4b).
 * Usage: node bin/voucher-import-suggest-bi4c-selftest.mjs
 */
import { spawnSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const script = join(dirname(fileURLToPath(import.meta.url)), 'voucher-import-suggest-bi4b-selftest.mjs');
const result = spawnSync(process.execPath, [script], { stdio: 'inherit' });
if (result.status !== 0) {
  process.exit(result.status ?? 1);
}
console.log('voucher-import-suggest-bi4c-selftest OK (BI4c)');
