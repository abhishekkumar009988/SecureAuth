const esbuild = require('esbuild');
exports.process = (source, path) => ({
  code: esbuild.transformSync(source, {
    loader: path.endsWith('.tsx') ? 'tsx' : path.endsWith('.ts') ? 'ts' : 'js',
    format: 'cjs',
    target: 'es2022',
    jsx: 'automatic',
  }).code,
});
