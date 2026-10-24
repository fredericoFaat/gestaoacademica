import '../../../styles/theme.css';
import './app.css';
import RelatoriosPainel from './RelatoriosPainel.svelte';
import { montarApp, type ConfigApp } from '../lib/mount';

/** Ponto de entrada do bundle: chamado pelo Moodle via js_call_amd(). */
export function init(config: ConfigApp): void {
    montarApp(RelatoriosPainel, 'svelte-app', config);
}
