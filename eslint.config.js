import eslintConfigPrettier from 'eslint-config-prettier'
import js from '@eslint/js'
import globals from 'globals'

export default [
  // Built, installed and generated files. ESLint only ignores node_modules itself.
  {
    ignores: ['vendor/', 'web/', 'storage/', 'tests/_output/', 'tests/_craft/'],
  },
  js.configs.recommended,
  eslintConfigPrettier,

  {
    rules: {
      'no-console': ['error', { allow: ['warn', 'error'] }],
    },
    languageOptions: {
      globals: {
        ...globals.browser,
      },
    },
  },
]
