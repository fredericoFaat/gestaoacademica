<script lang="ts">
    /**
     * Compatibilidade com arquétipos de perfil (Perfil cognitivo): as configurações
     * cognitivas (funções medidas pela TRI) e, com `textos` próprios, os perfis
     * sociais (características avaliadas por formulário) usam o mesmo card.
     *
     * O critério principal é o **formato**: a correlação entre as medidas do
     * discente nas funções (mapa) e os pesos de cada configuração — o discente é
     * relativamente mais forte onde a configuração pesa mais? A média ponderada
     * (o **nível**) fica ao lado, como informação secundária: ela não distingue
     * perfis, porque um discente forte em tudo pontua alto em todos. Intervalo e
     * predominância vêm de sorteios das medidas com a covariância delas; a
     * configuração só predomina quando supera a segunda em quase todos. Todo o
     * cálculo é do servidor (`perfil_cognitivo::compatibilidade()` sobre
     * `correspondencia_perfis`): a tela só desenha.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { SEM_DATA } from '../lib/datas';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';
    import {
        ROTULOS_FAIXA, TONS_FAIXA,
        type Compatibilidade, type ConfiguracaoCompatibilidade,
    } from './mapaFuncoes';

    /** Textos do card: o mesmo desenho serve às configurações cognitivas e aos perfis sociais. */
    type TextosCompatibilidade = {
        titulo: string;
        id: string;
        apoio: string;
        vazio: string;
        /** Itens medidos, no plural ("funções") e no singular ("função"). */
        itens: string;
        item: string;
        /** O arquétipo: "configuração" / "Configuração" ou "perfil" / "Perfil". */
        perfil: string;
        Perfil: string;
        /** De onde vem a medida dos itens (o item 1 do método). */
        origem: string;
        /** Como a margem de erro é composta (o item 2 do método). */
        margem: string;
        /** Item sem nenhuma resposta. */
        semDado: string;
    };
    const TEXTOS_COGNITIVOS: TextosCompatibilidade = {
        titulo: 'Compatibilidade com os perfis cognitivos',
        id: 'gs-neuro-compatibilidade',
        apoio: 'Arquétipos cadastrados na Gestão',
        vazio: 'Nenhum perfil cognitivo ativo. Cadastre os arquétipos em Gestão › Cadastros › Perfil cognitivo.',
        itens: 'funções',
        item: 'função',
        perfil: 'perfil',
        Perfil: 'Perfil',
        origem: 'escala 0–100 da TRI',
        margem: 'com o erro de cada uma e a covariância das questões compartilhadas entre funções',
        semDado: 'sem questão classificada',
    };

    let { compatibilidade, textos = TEXTOS_COGNITIVOS, mostrarDescricao = false }: {
        compatibilidade: Compatibilidade;
        textos?: TextosCompatibilidade;
        /** Mostra a descrição do arquétipo abaixo do nome (os perfis sociais). */
        mostrarDescricao?: boolean;
    } = $props();
    let t = $derived(textos);

    let predominantes = $derived(
        compatibilidade.predominante.ids
            .map((id) => compatibilidade.configuracoes.find((c) => c.id === id))
            .filter((c): c is ConfiguracaoCompatibilidade => c !== undefined),
    );

    function numero(valor: number | null | undefined, casas = 1): string {
        return valor === null || valor === undefined
            ? SEM_DATA
            : valor.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
    }

    function sinal(valor: number | null, casas = 1): string {
        return valor === null ? SEM_DATA : `${valor > 0 ? '+' : ''}${numero(valor, casas)}`;
    }

    function rotulo(c: { title: string; sigla: string }): string {
        return c.sigla ? `${c.sigla} — ${c.title}` : c.title;
    }

    /** Leitura em palavras da correlação de formato. */
    function leitura(r: number | null): string {
        if (r === null) return '';
        if (r >= 0.5) return 'formato muito parecido';
        if (r >= 0.2) return 'formato parecido';
        if (r > -0.2) return 'sem relação de formato';
        return 'formato oposto';
    }

    function motivo(c: ConfiguracaoCompatibilidade): string {
        if (c.motivo === 'sem-medida') {
            return `nenhuma ${t.item} com medida`;
        }
        if (c.motivo === 'cobertura') {
            return `só ${Math.round(c.cobertura * 100)}% do peso tem medida (mínimo ${Math.round(compatibilidade.coberturamin * 100)}%)`;
        }
        if (c.formato.motivo === 'sem-contraste') {
            return `todas as ${t.itens} medidas têm o mesmo peso: não há formato a comparar`;
        }
        if (c.formato.motivo === 'poucas-caracteristicas') {
            return `menos de 3 ${t.itens} com medida no discente`;
        }
        return 'dados insuficientes';
    }

    /** Posição de −1..+1 em 0..100% da barra divergente. */
    function pos(r: number): number {
        return Math.max(0, Math.min(100, (r + 1) * 50));
    }
</script>

<CartaoPainel titulo={t.titulo} id={t.id} texto={t.apoio}>
    {#if compatibilidade.configuracoes.length === 0}
        <p class="sys-vazio">
            {t.vazio}
        </p>
    {:else}
        {#if compatibilidade.predominante.tipo === 'unica' && predominantes[0]}
            <Alerta tom="info" papel="status">
                {t.Perfil} predominante: <strong>{rotulo(predominantes[0])}</strong> — o formato supera o do
                seguinte em {Math.round((compatibilidade.predominante.probabilidade ?? 0) * 100)}% dos sorteios.
            </Alerta>
        {:else if compatibilidade.predominante.tipo === 'combinada'}
            <Alerta tom="info" papel="status">
                Leitura combinada: <strong>{predominantes.map((c) => c.sigla || c.title).join(' / ')}</strong> —
                os formatos não se separam com a margem de erro atual
                {#if compatibilidade.predominante.probabilidade !== null}
                    (a primeira supera a segunda em {Math.round(compatibilidade.predominante.probabilidade * 100)}% dos
                    sorteios; precisa de {Math.round(compatibilidade.confianca * 100)}%)
                {/if}.
            </Alerta>
        {:else}
            <p class="sys-muted gs-compat-nota" role="status">
                {compatibilidade.predominante.motivo === 'um-perfil'
                    ? 'Só um arquétipo tem formato: sem outro para comparar, não há predominante.'
                    : 'Nenhum arquétipo tem medida suficiente para a compatibilidade.'}
            </p>
        {/if}

        <p class="sys-muted gs-compat-nota">
            <strong>Formato</strong> (o critério principal): de −1 a +1, quanto o discente é relativamente mais forte
            justamente nas {t.itens} que o arquétipo mais pesa — independente de ele ser forte ou fraco no geral.
            <strong>Nível</strong>: a média ponderada das medidas (0–100); um discente forte em tudo tem nível alto
            em todas, por isso ele não decide o perfil.
        </p>

        <div class="gs-lista-tabela">
            <Table striped={true} border={false} class="sys-tabela" aria-label={t.titulo}>
                <thead>
                    <tr>
                        <th scope="col">{t.Perfil}</th>
                        <th scope="col">Formato (95%)</th>
                        <th scope="col" class="gs-num">Nível (95%)</th>
                        <th scope="col" class="gs-num">Cobertura</th>
                        <th scope="col">Funções</th>
                    </tr>
                </thead>
                <tbody>
                    {#each compatibilidade.configuracoes as c (c.id)}
                        <TableBodyRow>
                            <td>
                                <strong>{rotulo(c)}</strong>
                                {#if c.predominante}
                                    <Selo tom="info" tamanho="sm">
                                        {compatibilidade.predominante.tipo === 'unica' ? 'predominante' : 'combinada'}
                                    </Selo>
                                {/if}
                                {#if mostrarDescricao && c.description}
                                    <p class="sys-muted gs-compat-descricao">{c.description}</p>
                                {/if}
                            </td>
                            <td>
                                {#if c.formato.valido && c.formato.r !== null}
                                    <div class="gs-formato">
                                        <span class="gs-formato-barra" aria-hidden="true">
                                            <span class="gs-formato-intervalo"
                                                style:left={`${pos(c.formato.inferior ?? c.formato.r)}%`}
                                                style:width={`${pos(c.formato.superior ?? c.formato.r) - pos(c.formato.inferior ?? c.formato.r)}%`}></span>
                                            <span class="gs-formato-ponto" style:left={`${pos(c.formato.r)}%`}></span>
                                        </span>
                                        <span>
                                            <strong>{sinal(c.formato.r, 2)}</strong>
                                            <span class="sys-muted">
                                                ({sinal(c.formato.inferior, 2)} a {sinal(c.formato.superior, 2)}) · {leitura(c.formato.r)}
                                            </span>
                                        </span>
                                    </div>
                                {:else}
                                    <span class="sys-muted">dados insuficientes</span>
                                {/if}
                            </td>
                            <td class="gs-num">
                                {#if c.valida}
                                    {numero(c.medida)}
                                    <span class="sys-muted">({numero(c.inferior)} a {numero(c.superior)})</span>
                                {:else}
                                    {SEM_DATA}
                                {/if}
                            </td>
                            <td class="gs-num">{Math.round(c.cobertura * 100)}%</td>
                            <td>
                                <details class="gs-compat-funcoes">
                                    <summary>
                                        {c.funcoesmedidas} de {c.funcoes.length} com medida
                                        <span class="sr-only"> em {c.title}</span>
                                    </summary>
                                    {#if !c.formato.valido}
                                        <p class="sys-muted">Sem formato: {motivo(c)}.</p>
                                    {/if}
                                    <ul>
                                        {#each c.funcoes as f (f.funcaoid)}
                                            <li>
                                                <span>{f.sigla || f.title}</span>
                                                <span class="sys-muted">parte {numero(f.parte)}%</span>
                                                {#if f.medida !== null}
                                                    <strong>{numero(f.medida)}</strong>
                                                    {#if f.faixa}
                                                        <Selo tom={TONS_FAIXA[f.faixa]} tamanho="sm">{ROTULOS_FAIXA[f.faixa]}</Selo>
                                                    {/if}
                                                {:else}
                                                    <span class="sys-muted">
                                                        {f.respostas > 0
                                                            ? `poucas respostas (${f.respostas} de ${compatibilidade.minrespostas})`
                                                            : t.semDado}
                                                    </span>
                                                {/if}
                                            </li>
                                        {/each}
                                    </ul>
                                </details>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
    {/if}

    <details class="gs-compat-metodo">
        <summary>Como a compatibilidade é calculada</summary>
        <ol>
            <li>
                <strong>Formato:</strong> a correlação de Pearson entre as medidas do discente nas
                {compatibilidade.caracteristicas} {t.itens} com medida ({t.origem}) e os pesos do arquétipo
                nessas {t.itens} (peso 0 nas que ele não usa). Positiva: o discente é relativamente mais forte onde o
                arquétipo pesa mais; negativa: o contrário.
            </li>
            <li>
                <strong>Margem de erro:</strong> {compatibilidade.sorteios} sorteios das medidas, {t.margem}; o
                intervalo de 95% são os percentis 2,5 e 97,5.
                O sorteio tem semente fixa: o mesmo discente recebe sempre o mesmo resultado.
            </li>
            <li>
                <strong>Predominante:</strong> a de maior formato só predomina quando supera a segunda em ao menos
                {Math.round(compatibilidade.confianca * 100)}% dos sorteios. Senão, a leitura é a combinação das que
                não se separam dela.
            </li>
            <li>
                <strong>Nível e cobertura:</strong> o nível é a média das medidas ponderada pelos pesos, com só as
                {t.itens} com ao menos {compatibilidade.minrespostas} respostas. Abaixo de
                {Math.round(compatibilidade.coberturamin * 100)}% do peso com medida (ou com menos de duas {t.itens}),
                o arquétipo não tem nível nem formato.
            </li>
        </ol>
        <p class="sys-muted">
            Os arquétipos são hipotéticos e a compatibilidade é leitura para investigação pedagógica: nenhum perfil é
            atribuído ao discente. A interpretação é do professor, no Parecer cognitivo.
        </p>
    </details>
</CartaoPainel>

<style>
    .gs-compat-nota {
        margin: 0.5rem 0 0.75rem;
        font-size: 0.85rem;
    }
    .gs-compat-descricao {
        margin: 0.25rem 0 0;
        max-width: 32rem;
        font-size: 0.8rem;
        line-height: 1.35;
    }
    .gs-num {
        text-align: right;
        white-space: nowrap;
    }
    .gs-formato {
        display: grid;
        gap: 0.25rem;
        min-width: 12rem;
    }
    .gs-formato-barra {
        position: relative;
        display: block;
        height: 0.6rem;
        background: var(--sys-fundo-subtil);
        border: 1px solid var(--color-base-300);
    }
    /* Linha do zero, no meio da barra (−1 à esquerda, +1 à direita). */
    .gs-formato-barra::after {
        content: '';
        position: absolute;
        top: -2px;
        bottom: -2px;
        left: 50%;
        width: 1px;
        background: var(--sys-muted);
    }
    .gs-formato-intervalo {
        position: absolute;
        top: 0;
        bottom: 0;
        background: var(--sys-acento);
        opacity: 0.55;
    }
    .gs-formato-ponto {
        position: absolute;
        top: -3px;
        width: 4px;
        height: calc(100% + 6px);
        margin-left: -2px;
        background: var(--sys-brand);
    }
    .gs-compat-funcoes summary {
        cursor: pointer;
        color: var(--sys-brand);
        font-size: 0.85rem;
    }
    .gs-compat-funcoes summary:focus-visible,
    .gs-compat-metodo summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-compat-funcoes ul {
        display: grid;
        gap: 0.25rem;
        margin: 0.4rem 0 0;
        padding: 0;
        list-style: none;
        font-size: 0.85rem;
    }
    .gs-compat-funcoes li {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        align-items: center;
    }
    .gs-compat-metodo {
        margin-top: 1rem;
        font-size: 0.85rem;
    }
    .gs-compat-metodo summary {
        cursor: pointer;
        font-weight: 600;
        color: var(--sys-brand);
    }
</style>
