import '../../../styles/theme.css';
import './app.css';
import RelatoriosPainel from './RelatoriosPainel.svelte';
import PerfilEmbutido from './PerfilEmbutido.svelte';
import CurriculoEmbutido from './CurriculoEmbutido.svelte';
import { montarApp, type ConfigApp } from '../lib/mount';

/** Ponto de entrada do bundle: chamado pelo Moodle via js_call_amd(). */
export function init(config: ConfigApp): void {
    // `embutido.php?fluxo=perfil` (layout embedded): só a Visão geral do perfil discente.
    montarApp(config.embutido === 'perfil' ? PerfilEmbutido
        : config.embutido === 'curriculo' ? CurriculoEmbutido : RelatoriosPainel, 'svelte-app', config);
}
