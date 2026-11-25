<script lang="ts" module>
    /**
     * Título gravado do registro em edição, para o aviso do formulário.
     *
     * Os cadastros guardam o rótulo em campos diferentes (`title` na maioria,
     * `code`/`codigo` nos antigos, a agenda na programação e unidade + curso na
     * atividade especializada); o primeiro preenchido é o Título exibido.
     */
    export function tituloDoRegistro(registro: unknown): string {
        if (!registro || typeof registro !== 'object') {
            return '';
        }
        const r = registro as Record<string, unknown>;
        const texto = (chave: string): string => (typeof r[chave] === 'string' ? (r[chave] as string).trim() : '');
        for (const chave of ['title', 'code', 'codigo', 'agendacode', 'name']) {
            if (texto(chave)) {
                return texto(chave);
            }
        }
        const unidade = texto('unidadecodigo') || texto('unidadenome');
        if (unidade) {
            return texto('cursonome') ? `${unidade} — ${texto('cursonome')}` : unidade;
        }
        return '';
    }
</script>

<script lang="ts">
    /**
     * Aviso de estado de edição dos formulários de cadastro (§6/§8).
     *
     * O formulário do Novo e o de edição são o mesmo: o aviso em vermelho diz que
     * o Salvar substitui o registro e mostra **em destaque o Título atual** — o
     * gravado, lido do registro carregado, não o campo que está sendo editado.
     */
    import Alerta from './ui/Alerta.svelte';

    let {
        registro,
        titulo = '',
        rotulo = 'Editando',
        texto = 'As alterações substituem o registro atual.',
    }: {
        /** Registro carregado para edição (a fonte do Título gravado). */
        registro: unknown;
        /** Título explícito, quando o registro não traz o rótulo em um campo comum. */
        titulo?: string;
        rotulo?: string;
        texto?: string;
    } = $props();

    let tituloAtual = $derived(titulo.trim() || tituloDoRegistro(registro));
</script>

<Alerta tom="erro" papel="status">
    <strong>{rotulo}:</strong>
    {#if tituloAtual}
        <span class="gs-edicao-titulo">{tituloAtual}</span>.
    {/if}
    {texto}
</Alerta>

<style>
    /* Título em destaque: a pílula clara sobre o alerta vermelho, com o texto
       na cor do próprio alerta (tokens do kit, sem hex solto). */
    .gs-edicao-titulo {
        display: inline-block;
        margin: 0 0.15rem;
        padding: 0.05rem 0.5rem;
        border: 1px solid currentColor;
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        font-weight: 700;
        overflow-wrap: anywhere;
    }
</style>
