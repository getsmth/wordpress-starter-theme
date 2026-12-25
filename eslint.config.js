import js from '@eslint/js';
import globals from 'globals';

export default [
  {
    ignores: ['assets/dist/**', 'node_modules/**', 'vendor/**', 'build/**'],
  },
  js.configs.recommended,
  {
    files: ['src/**/*.js', 'blocks/**/*.js', 'tests/**/*.js', 'bin/**/*.{js,mjs}', '*.js'],
    languageOptions: {
      ecmaVersion: 'latest',
      sourceType: 'module',
      globals: {
        ...globals.browser,
        ...globals.node,
        wpStarter: 'readonly',
      },
    },
    rules: {
      'no-unused-vars': 'warn',
      'no-console': 'off',
      'prefer-const': 'warn',
      eqeqeq: ['warn', 'smart'],
    },
  },
  {
    // CommonJS tooling configs (lighthouserc.cjs, etc.) — Node environment.
    files: ['**/*.cjs'],
    languageOptions: {
      sourceType: 'commonjs',
      globals: { ...globals.node },
    },
  },
];
