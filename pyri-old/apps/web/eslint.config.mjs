import js from '@eslint/js';

export default [
    js.configs.recommended,
    {
        files: ['s3/assets/js/**/*.js'],
        rules: {
            'no-empty': 'error',
            'no-unused-vars': 'warn',
            'no-undef': 'warn'
        },
        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'script',
            globals: {
                // Browser globals
                window: 'readonly',
                document: 'readonly',
                console: 'readonly',
                localStorage: 'readonly',
                sessionStorage: 'readonly',
                fetch: 'readonly',
                FormData: 'readonly',
                URLSearchParams: 'readonly',
                URL: 'readonly',
                Headers: 'readonly',
                Request: 'readonly',
                Response: 'readonly',
                AbortController: 'readonly',
                setTimeout: 'readonly',
                setInterval: 'readonly',
                clearTimeout: 'readonly',
                clearInterval: 'readonly',
                requestAnimationFrame: 'readonly',
                cancelAnimationFrame: 'readonly',
                alert: 'readonly',
                confirm: 'readonly',
                prompt: 'readonly',
                history: 'readonly',
                location: 'readonly',
                navigator: 'readonly',
                performance: 'readonly',
                MutationObserver: 'readonly',
                ResizeObserver: 'readonly',
                IntersectionObserver: 'readonly',
                HTMLElement: 'readonly',
                Event: 'readonly',
                CustomEvent: 'readonly',
                DOMParser: 'readonly',
                XMLHttpRequest: 'readonly',
                Blob: 'readonly',
                FileReader: 'readonly',
                Image: 'readonly',
                // jQuery (used in Pyri)
                $: 'readonly',
                jQuery: 'readonly',
                // Bootstrap
                bootstrap: 'readonly',
                // Libraries used in Pyri
                ForceGraph: 'readonly',
                marked: 'readonly',
                hljs: 'readonly',
                DOMPurify: 'readonly',
                Toastify: 'readonly',
                // Pyri globals
                PyriAPIClient: 'readonly',
                log: 'readonly',
                // Node.js module exports (used in some files)
                module: 'readonly',
                exports: 'readonly',
                require: 'readonly',
                // Additional browser APIs
                getComputedStyle: 'readonly',
                CSS: 'readonly',
                KeyboardEvent: 'readonly',
                MouseEvent: 'readonly',
                Range: 'readonly',
                Selection: 'readonly',
                Node: 'readonly',
                NodeList: 'readonly',
                DocumentFragment: 'readonly',
                Element: 'readonly',
                HTMLInputElement: 'readonly',
                HTMLTextAreaElement: 'readonly',
                HTMLSelectElement: 'readonly',
                HTMLFormElement: 'readonly',
                Map: 'readonly',
                Set: 'readonly',
                Promise: 'readonly',
                Symbol: 'readonly',
                WeakMap: 'readonly',
                WeakSet: 'readonly',
                Proxy: 'readonly',
                Reflect: 'readonly',
                globalThis: 'readonly',
                structuredClone: 'readonly',
                queueMicrotask: 'readonly',
                atob: 'readonly',
                btoa: 'readonly',
            }
        }
    },
    {
        ignores: [
            'node_modules/',
            'vendor/',
            's3/assets/js/jquery-*.js',
            's3/assets/js/force-graph.min.js',
            's3/assets/js/bootstrap/**',
            '**/*.min.js',
            '**/*.bundle.js'
        ]
    }
];
