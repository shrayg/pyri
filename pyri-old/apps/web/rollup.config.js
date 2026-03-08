import { nodeResolve } from '@rollup/plugin-node-resolve';
import commonjs from '@rollup/plugin-commonjs';

export default [
  // API client with integrated interceptor
  {
    input: 's3/assets/js/api-client-wrapper.js',
    output: {
      file: 's3/assets/js/pyri-api-client-bundle.js',
      format: 'umd',
      name: 'PyriAPIClient',
      globals: {
        // Tell Rollup that window.fetch is a global
        'window': 'window'
      }
    },
    plugins: [
      nodeResolve({
        browser: true,
        preferBuiltins: false
      }),
      commonjs()
    ]
  },
  // Logger bundle - environment-aware logging
  {
    input: 's3/assets/js/logger.js',
    output: {
      file: 's3/assets/js/logger-bundle.js',
      format: 'umd',
      name: 'Logger',
      exports: 'named'
    },
    plugins: [
      nodeResolve({
        browser: true,
        preferBuiltins: false
      }),
      commonjs()
    ]
  }
];
