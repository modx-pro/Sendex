const js = require('@eslint/js');
const globals = require('globals');

module.exports = [
    {
        ignores: ['vendor/**', 'core/components/sendex/vendor/**', 'node_modules/**'],
    },
    js.configs.recommended,
    {
        files: ['assets/components/sendex/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 2018,
            sourceType: 'script',
            globals: {
                // MODX manager (ExtJS 3) globals.
                Ext: 'readonly',
                MODx: 'readonly',
                _: 'readonly',
                Sendex: 'writable',
                // Browser globals for the web widget.
                ...globals.browser,
            },
        },
        rules: {
            // ExtJS callbacks receive fixed positional arguments that most handlers do not use.
            'no-unused-vars': ['error', { args: 'none' }],
        },
    },
    {
        // This file declares the Sendex global used by every other manager script.
        files: ['assets/components/sendex/js/mgr/sendex.js'],
        rules: {
            'no-redeclare': 'off',
        },
    },
];
