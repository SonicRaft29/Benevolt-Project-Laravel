import test from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

test('installation Windows d’age sans Get-FileHash ni Expand-Archive', { skip: process.platform !== 'win32' }, () => {
    const result = spawnSync('powershell.exe', [
        '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', fileURLToPath(new URL('./setup.test.ps1', import.meta.url)),
    ], { encoding: 'utf8', windowsHide: true, timeout: 30000 });
    assert.ifError(result.error);
    assert.equal(result.status, 0, result.stderr || result.stdout);
    assert.match(result.stdout, /OK : 16 controles setup/);
});
