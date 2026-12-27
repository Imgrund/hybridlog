import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/chat.css', 'resources/js/chat.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    build: {
        rolldownOptions: {
            output: {
                // A chat keeps the page of the body map for longer than a
                // deploy lasts. What that page loads keeps its name.
                entryFileNames: ({ facadeModuleId }) => (facadeModuleId.endsWith('/chat.js') ? 'chat.js' : 'assets/[name]-[hash].js'),
                assetFileNames: ({ names }) => (names.includes('chat.css') ? 'chat.css' : 'assets/[name]-[hash][extname]'),
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
