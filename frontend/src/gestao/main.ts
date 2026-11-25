import '../../../styles/theme.css';
import './app.css';
import App from './App.svelte';
import ServicoEmbutido from './ServicoEmbutido.svelte';
import { montarApp, type ConfigApp } from '../lib/mount';

/** Ponto de entrada do bundle: chamado pelo Moodle via js_call_amd(). */
export function init(config: ConfigApp): void {
    // `embutido.php` (layout embedded): só o card do novo diário de instrução ou da
    // nova lista de presença.
    const raiz = config.embutido === 'diario' || config.embutido === 'listapresenca' ? ServicoEmbutido : App;
    montarApp(raiz, 'svelte-app', config);
}
