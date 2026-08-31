import js from '@eslint/js';
import react from 'eslint-plugin-react';
import reactHooks from 'eslint-plugin-react-hooks';
import jsxA11y from 'eslint-plugin-jsx-a11y';
import prettier from 'eslint-plugin-prettier';
import prettierConfig from 'eslint-config-prettier';

export default [
    {
        ignores: ['node_modules/**', 'public/**', 'vendor/**', 'storage/**', 'bootstrap/cache/**'],
    },
    js.configs.recommended,
    {
        files: ['resources/js/**/*.{js,jsx}'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            parserOptions: {
                ecmaFeatures: { jsx: true },
            },
            globals: {
                window: 'readonly',
                document: 'readonly',
                console: 'readonly',
                fetch: 'readonly',
                requestAnimationFrame: 'readonly',
                route: 'readonly', // Ziggy's global route() helper
            },
        },
        plugins: {
            react,
            'react-hooks': reactHooks,
            'jsx-a11y': jsxA11y,
            prettier,
        },
        settings: {
            react: { version: '18.2' },
        },
        rules: {
            ...react.configs.recommended.rules,
            ...react.configs['jsx-runtime'].rules, // React 18 JSX transform — no `import React` required
            ...reactHooks.configs.recommended.rules,
            ...jsxA11y.configs.recommended.rules,
            'prettier/prettier': 'warn',
            'react/prop-types': 'off', // Not a TypeScript/PropTypes codebase; would flag every component.
            'react/no-unescaped-entities': 'off', // JSX text is ordinary English prose throughout this codebase; escaping every apostrophe would hurt readability for no real benefit.
            'no-unused-vars': ['warn', { argsIgnorePattern: '^_', varsIgnorePattern: '^_' }],
        },
    },
    {
        files: ['tests/JavaScript/**/*.{js,jsx}', 'resources/js/**/*.test.{js,jsx}'],
        languageOptions: {
            globals: {
                describe: 'readonly', it: 'readonly', test: 'readonly', expect: 'readonly',
                beforeEach: 'readonly', afterEach: 'readonly', vi: 'readonly',
            },
        },
    },
    prettierConfig, // Must stay last: disables ESLint formatting rules that would fight Prettier.
];
