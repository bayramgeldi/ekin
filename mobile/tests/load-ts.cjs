// Loads a TypeScript file (and the relative TypeScript files it imports) into a vm sandbox, so pure logic can be tested without
// React Native, a device or a bundler.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const ts = require('typescript');

function loadTs(file, cache = new Map()) {
  const full = path.resolve(file);
  if (cache.has(full)) return cache.get(full).exports;
  const module = { exports: {} };
  cache.set(full, module);
  const source = ts.transpileModule(fs.readFileSync(full, 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText;
  const localRequire = (name) => {
    if (!name.startsWith('.')) throw new Error(`Unexpected package import in pure logic: ${name}`);
    const base = path.resolve(path.dirname(full), name);
    const target = ['.ts', '.tsx'].map((ext) => base + ext).find((candidate) => fs.existsSync(candidate));
    if (!target) throw new Error(`Cannot resolve ${name} from ${file}`);
    return loadTs(target, cache);
  };
  vm.runInNewContext(source, { module, exports: module.exports, require: localRequire, Date, Number, Math, Object, Array, String, JSON, RegExp, Intl }, { filename: full });
  return module.exports;
}

module.exports = { loadTs };
