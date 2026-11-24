<script lang="ts">
    import { PERFIS_MODALIDADE } from '../lib/perfis';

    /**
     * Bloco "Perfis que veem a modalidade" dos cadastros de modalidade
     * (enquete, informe e aviso): nenhum marcado = todos os perfis e o gestor
     * sempre vê todas as modalidades (§11).
     */
    let {
        perfis = $bindable<string[]>([]),
        numero,
        idBase = 'gs-perfis',
    }: {
        perfis?: string[];
        /**
         * Número do bloco no formulário (os campos vêm antes e depois dele). Sem
         * número (formulários no padrão do plano, CadastroPlano) a legenda sai só
         * com o texto.
         */
        numero?: number;
        /** Prefixo dos ids, diferente em cada formulário. */
        idBase?: string;
    } = $props();

    /** Marca/desmarca um perfil que vê a modalidade na escolha. */
    function alternar(valor: string): void {
        perfis = perfis.includes(valor)
            ? perfis.filter((perfil) => perfil !== valor)
            : [...perfis, valor];
    }
</script>

<fieldset class="gs-acesso-bloco">
    <legend class="gs-acesso-legenda">
        {#if numero}<span class="gs-acesso-numero" aria-hidden="true">{numero}</span>{/if} Perfis que veem a modalidade
    </legend>
    <p class="sys-muted">
        A modalidade só aparece para escolha nos perfis marcados. Nenhum marcado =
        todos os perfis; o gestor vê todas as modalidades.
    </p>
    <ul class="gs-perfis">
        {#each PERFIS_MODALIDADE as perfil (perfil.valor)}
            <li>
                <label class="gs-perfil" for={`${idBase}-${perfil.valor}`}>
                    <input id={`${idBase}-${perfil.valor}`} class="sys-caixa-selecao" type="checkbox"
                        value={perfil.valor}
                        checked={perfis.includes(perfil.valor)}
                        onchange={() => alternar(perfil.valor)} />
                    {perfil.rotulo}
                </label>
            </li>
        {/each}
    </ul>
</fieldset>

<style>
    .gs-perfis {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem 1.25rem;
    }
    .gs-perfil {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        color: var(--sys-texto);
    }
</style>
