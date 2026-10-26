import { defineConfig } from 'vite';
import { svelte } from '@sveltejs/vite-plugin-svelte';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath, URL } from 'node:url';

// Uma entrada por --mode: múltiplas entradas no mesmo build quebram a
// exportação do init (AGENTS.md §2 e §21).
const entries: Record<string, string> = {
    caixas: 'src/caixas/main.ts',
    gestaoservicos: 'src/gestaoservicos/main.ts',
    gestaopedagogica: 'src/gestaopedagogica/main.ts',
    corpodocente: 'src/corpodocente/main.ts',
    arquivo: 'src/arquivo/main.ts',
    relatorios: 'src/relatorios/main.ts',
    analises: 'src/analises/main.ts',
};

export default defineConfig(({ mode }) => {
    // O svelte-check carrega esta config sem --mode (modo 'development'): usa uma
    // entrada qualquer só para a análise de tipos; o build sempre passa --mode.
    const modoValido = mode in entries ? mode : 'gestaoservicos';
    const entry = entries[modoValido];
    if (!entry) {
        throw new Error(`Modo desconhecido: ${mode}. Use um de: ${Object.keys(entries).join(', ')}`);
    }

    return {
        plugins: [svelte(), tailwindcss()],
        // build.lib desliga a substituição automática de process.env.NODE_ENV: sem
        // isto, guardas de desenvolvimento de dependências (Svelte Flow) chegam ao
        // navegador e estouram `process is not defined` (AGENTS.md §2).
        define: {
            'process.env.NODE_ENV': JSON.stringify(mode === 'development' ? 'development' : 'production'),
        },
        build: {
            outDir: fileURLToPath(new URL('../amd/build', import.meta.url)),
            emptyOutDir: false,
            cssCodeSplit: false,
            lib: {
                entry: fileURLToPath(new URL(entry, import.meta.url)),
                // Moodle carrega com js_call_amd(): o UMD emite define() AMD e exporta init.
                formats: ['umd'],
                name: `local_gestaoacademica_${mode}`,
                fileName: () => `${mode}.min.js`,
            },
            rollupOptions: {
                output: {
                    assetFileNames: (info) =>
                        info.name && info.name.endsWith('.css') ? `${mode}.min.css` : '[name][extname]',
                },
            },
            minify: 'esbuild',
        },
    };
});
