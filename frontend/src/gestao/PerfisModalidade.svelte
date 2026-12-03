<script lang="ts">
    import { PERFIS_MODALIDADE } from '../lib/perfis';

    /**
     * Bloco "Perfis que podem selecionar a modalidade" dos cadastros de modalidade
     * (formulário, aviso, diários e lista de presença): **ao menos um perfil é
     * obrigatório** — o formulário barra a gravação e o serviço recusa
     * (`erro_modalidade_perfis_obrigatorio`). O gestor sempre vê todas (§11).
     */
    let {
        perfis = $bindable<string[]>([]),
        numero,
        idBase = 'gs-perfis',
    }: {
        perfis?: string[];
        /**
         * Número do bloco no formulário (os campos vêm antes e depois dele). Sem
         * número (formulários na casca CadastroModerno) a legenda sai só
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

<fieldset class="gs-acesso-bloco" aria-describedby={`${idBase}-ajuda`}>
    <legend class="gs-acesso-legenda">
        {#if numero}<span class="gs-acesso-numero" aria-hidden="true">{numero}</span>{/if} Perfis que podem selecionar a modalidade
        <span class="gs-perfis-obrigatorio" aria-hidden="true">*</span>
    </legend>
    <p id={`${idBase}-ajuda`} class="sys-muted gs-perfis-ajuda">Obrigatório: marque ao menos um perfil.</p>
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
    .gs-perfis-obrigatorio {
        color: var(--color-error);
    }
    .gs-perfis-ajuda {
        margin: 0 0 0.4rem;
        font-size: 0.85rem;
    }
    .gs-perfil {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        color: var(--sys-texto);
    }
</style>
