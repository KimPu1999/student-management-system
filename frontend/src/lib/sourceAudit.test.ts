import { describe, expect, it } from 'vitest';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const frontendRoot = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const websiteRoot = resolve(frontendRoot, '../website');

function sourceFiles(root: string): string[] {
  const files: string[] = [];
  for (const entry of readdirSync(root)) {
    if (entry === 'node_modules' || entry === '.next' || entry === '.next-dev' || entry === 'dist') continue;
    const path = join(root, entry);
    if (statSync(path).isDirectory()) files.push(...sourceFiles(path));
    else if (/\.(tsx?|jsx?)$/.test(entry) && !entry.endsWith('.test.ts')) files.push(path);
  }
  return files;
}

describe('form interaction source guard', () => {
  it('never constructs FormData from a React event or event target', () => {
    const sources = [...sourceFiles(frontendRoot), ...sourceFiles(websiteRoot)]
      .map((path) => readFileSync(path, 'utf8'))
      .join('\n');
    expect(sources).not.toMatch(/new\s+FormData\s*\(\s*event(?:\.|\s*\))/);
    expect(sources).not.toMatch(/new\s+FormData\s*\(\s*(?:event\.)?(?:target|currentTarget)\s*\)/);
  });

  it('gives every JSX button an explicit interaction type', () => {
    const sources = [...sourceFiles(frontendRoot), ...sourceFiles(websiteRoot)]
      .map((path) => readFileSync(path, 'utf8'))
      .join('\n');
    expect(sources).not.toMatch(/<button(?![^>]*\btype\s*=)[^>]*>/);
  });
});
