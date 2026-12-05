import js from '@eslint/js';
import vue from 'eslint-plugin-vue';
import globals from 'globals';

export default [
    js.configs.recommended,
    ...vue.configs['flat/recommended'],
    {
        files: ['resources/js/**/*.{js,vue}'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: globals.browser,
        },
        rules: {
            // The project standard is the Options API (docs/SPEC.md).
            'vue/component-api-style': ['error', ['options']],
            'vue/html-indent': ['error', 4],
            'vue/max-attributes-per-line': 'off',
            'vue/singleline-html-element-content-newline': 'off',
            'no-console': ['error', { allow: ['warn', 'error'] }],
            // HTTP calls are made only in resources/js/api.
            'no-restricted-imports': ['error', {
                paths: [{ name: 'axios', message: 'Call a function in resources/js/api instead.' }],
            }],
        },
    },
    {
        files: ['resources/js/api/**/*.js'],
        rules: { 'no-restricted-imports': 'off' },
    },
];
