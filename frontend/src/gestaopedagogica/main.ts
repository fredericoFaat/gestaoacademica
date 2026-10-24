import '../../../styles/theme.css';
import './app.css';
import App from './App.svelte';
import { montarApp, type ConfigApp } from '../lib/mount';

/** Ponto de entrada do bundle: chamado pelo Moodle via js_call_amd(). */
export function init(config: ConfigApp): void {
    montarApp(App, 'svelte-app', config);
}
