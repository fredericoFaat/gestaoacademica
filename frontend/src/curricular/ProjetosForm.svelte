<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroPlano from '../gestao/CadastroPlano.svelte';
    import type { OpcaoVinculo, RegistroProjeto } from './types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import { FileDocOutline } from 'flowbite-svelte-icons';

    let {
        config,
        registro = null,
        versao = 0,
        aoSalvo,
        aoCancelar,
        aoEditar,
        aoDetalhar,
        aoErro,
    }: {
        config: ConfigApp;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroProjeto | null;
        versao?: number;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        aoEditar: (registro: RegistroProjeto) => void;
        aoDetalhar: (registro: RegistroProjeto, gatilho: HTMLElement) => void;
        aoErro: (mensagem: string) => void;
    } = $props();

    const ROTULO = 'Projeto pedagógico de curso';

    let codigo = $state('');
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    let sigla = $state('');
    /** Regra de frequência em instruções: referência em % (0 = sem regra). */
    let frequencia = $state('');
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);
    let curriculos = $state<OpcaoVinculo[]>([]);
    let perfis = $state<OpcaoVinculo[]>([]);
    let curriculoid = $state(0);
    let perfilid = $state(0);
    /** Regra da nota da unidade: modalidades de avaliação e pesos. */
    let avaliacaotipos = $state<OpcaoVinculo[]>([]);
    let regraNota = $state<{ tipoid: number; peso: string }[]>([]);

    let editando = $derived(registro !== null);
    // Padrão do plano de aprendizagem (CadastroPlano): rótulos escolhidos, a
    // soma dos pesos da regra e os números da barra.
    let curriculoNome = $derived(curriculos.find((c) => c.id === curriculoid)?.title ?? '');
    let perfilNome = $derived(perfis.find((p) => p.id === perfilid)?.title ?? '');
    let somaPesos = $derived(regraNota.reduce((soma, item) => soma + (Number(String(item.peso).replace(',', '.')) || 0), 0));
    let camposPreenchidos = $derived(
        [curriculoid > 0, perfilid > 0, frequencia !== '' && Number(frequencia) > 0, regraNota.length > 0,
            descricao.trim() !== ''].filter(Boolean).length,
    );

    onMount(async () => {
        // O currículo e o perfil são as opções que o vínculo do curso herda.
        const lista = await operationApi<{
            projetos: RegistroProjeto[];
            curriculos: OpcaoVinculo[];
            perfis: OpcaoVinculo[];
            avaliacaotipos: OpcaoVinculo[];
        }>(config.apiUrl, config.sesskey, 'projeto_listar');
        if (!lista.ok) {
            erro = lista.error;
            carregando = false;
            return;
        }
        curriculos = lista.curriculos ?? [];
        perfis = lista.perfis ?? [];
        avaliacaotipos = lista.avaliacaotipos ?? [];
        if (registro) {
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            sigla = registro.sigla ?? '';
            frequencia = registro.frequencia > 0 ? String(registro.frequencia) : '';
            curriculoid = registro.curriculoid ?? 0;
            perfilid = registro.perfilid ?? 0;
            regraNota = (registro.regranota ?? []).map((item) => ({
                tipoid: item.tipoid,
                peso: String(item.peso),
            }));
            carregando = false;
            return;
        }
        await atualizarCodigo();
        carregando = false;
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do projeto (Projeto_ + 4 números crescentes). */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'projeto_proximo_codigo',
        );
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /**
     * O `<input type="number">` entrega número ao estado depois da digitação,
     * então o valor é normalizado para texto antes de validar e montar o payload.
     */
    function frequenciaTexto(): string {
        return String(frequencia ?? '').trim();
    }

    /** Valida a regra da nota: modalidade escolhida, peso > 0 e sem repetição. */
    function validarRegraNota(): string {
        const vistos = new Set<number>();
        for (const item of regraNota) {
            if (!item.tipoid) {
                return 'Escolha a modalidade de avaliação em cada linha da regra da nota.';
            }
            if (vistos.has(item.tipoid)) {
                return 'A mesma modalidade de avaliação não pode aparecer duas vezes na regra da nota.';
            }
            vistos.add(item.tipoid);
            const peso = String(item.peso ?? '').trim().replace(',', '.');
            if (!/^\d{1,3}(\.\d{1,2})?$/.test(peso) || Number(peso) <= 0) {
                return 'O peso de cada modalidade da regra da nota deve ser um número maior que zero, '
                    + 'com até duas casas decimais.';
            }
        }
        return '';
    }

    function adicionarRegra(): void {
        regraNota = [...regraNota, { tipoid: 0, peso: '' }];
    }

    function removerRegra(indice: number): void {
        regraNota = regraNota.filter((_, posicao) => posicao !== indice);
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        if (!curriculoid) {
            erro = 'Selecione o currículo do projeto pedagógico.';
            return;
        }
        if (!perfilid) {
            erro = 'Selecione o perfil por competências do projeto pedagógico.';
            return;
        }
        const textoFrequencia = frequenciaTexto();
        // Só números: o campo é a referência percentual, sem sinal e sem vírgula.
        if (textoFrequencia !== '' && !/^\d{1,3}$/.test(textoFrequencia)) {
            erro = 'A regra de frequência deve ser um número inteiro entre 0 e 100.';
            return;
        }
        if (Number(textoFrequencia || 0) > 100) {
            erro = 'A regra de frequência deve ser um número inteiro entre 0 e 100.';
            return;
        }
        const erroRegra = validarRegraNota();
        if (erroRegra) {
            erro = erroRegra;
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o código e valida os campos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const textoFrequencia = frequenciaTexto();
        const dados: Record<string, unknown> = {
            title: codigo.trim(),
            description: descricao.trim(),
            arquivado,
            sigla: sigla.trim(),
            frequencia: textoFrequencia === '' ? 0 : Number(textoFrequencia),
            regranota: regraNota.map((item) => ({
                tipoid: item.tipoid,
                peso: Number(String(item.peso).trim().replace(',', '.')),
            })),
            curriculoid,
            perfilid,
        };
        if (registro) {
            dados.id = registro.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'projeto_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            descricao = '';
            arquivado = false;
            sigla = '';
            frequencia = '';
            regraNota = [];
            curriculoid = 0;
            perfilid = 0;
            await atualizarCodigo();
        }
    }

    /** Limpa a etapa e volta ao cadastro novo. */
    function limpar(): void {
        codigo = '';
        descricao = '';
        arquivado = false;
        sigla = '';
        frequencia = '';
        regraNota = [];
        curriculoid = 0;
        perfilid = 0;
        erro = '';
        void atualizarCodigo();
    }

    /** Cancela a edição: limpa a etapa e devolve o controle ao App. */
    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }
</script>

{#snippet icone()}<FileDocOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). -->
        <CadastroPlano idTitulo="ppr-titulo"
            titulo={editando ? `Editar ${ROTULO.toLowerCase()}: ${codigo}` : `Novo ${ROTULO.toLowerCase()}`}
            raiz={ROTULO} {icone}
            selos={[
                { texto: editando ? 'Em edição' : 'Novo cadastro', tom: editando ? 'aviso' : 'info' },
                curriculoNome ? { texto: curriculoNome, tom: 'info' } : { texto: 'Sem currículo', tom: 'aviso' },
                perfilNome ? { texto: perfilNome, tom: 'info' } : { texto: 'Sem perfil por competências', tom: 'aviso' },
                { texto: frequencia !== '' && Number(frequencia) > 0 ? `Frequência ${frequencia}%` : 'Sem regra de frequência', tom: 'neutro' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={5}
            seletor={regraDaNota} tituloSeletor="Regra para nota da unidade didática"
            usadoPor={{
                titulo: 'Composição da nota da unidade',
                itens: regraNota
                    .filter((item) => Number(item.tipoid) > 0)
                    .map((item) => `${avaliacaotipos.find((t) => t.id === Number(item.tipoid))?.title ?? `#${item.tipoid}`} — peso ${item.peso || '0'}`),
                vazio: 'Sem regra: a nota da unidade é lançada à mão no livro de notas.',
            }}
            indicadores={[
                { rotulo: 'Modalidades na regra', texto: String(regraNota.length) },
                { rotulo: 'Soma dos pesos', texto: somaPesos.toLocaleString('pt-BR', { maximumFractionDigits: 2 }) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 5`, percentual: Math.round((camposPreenchidos * 100) / 5) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="ppr-titulo-campo" bind:valor={codigo} prefixo="Projeto_" />
                <label class="sys-label" for="ppr-sigla">Sigla</label>
                <input id="ppr-sigla" class="sys-campo" type="text" maxlength="8" bind:value={sigla}
                    placeholder="Até 8 caracteres" />
                <label class="sys-label" for="ppr-curriculo">Currículo</label>
                <select id="ppr-curriculo" class="sys-selecao" required bind:value={curriculoid}>
                    <option value={0}>Selecione o currículo…</option>
                    {#each curriculos as curriculo (curriculo.id)}
                        <option value={curriculo.id}>{curriculo.title}</option>
                    {/each}
                </select>
                <label class="sys-label" for="ppr-perfil">Perfil por competências</label>
                <select id="ppr-perfil" class="sys-selecao" required bind:value={perfilid}>
                    <option value={0}>Selecione o perfil por competências…</option>
                    {#each perfis as perfil (perfil.id)}
                        <option value={perfil.id}>{perfil.title}</option>
                    {/each}
                </select>
                <label class="sys-label" for="ppr-frequencia">Regra de frequência em instruções (%)</label>
                <input id="ppr-frequencia" class="sys-campo" type="number" min="0" max="100"
                    step="1" inputmode="numeric" bind:value={frequencia} />
                <label class="sys-label" for="ppr-descricao">Descrição</label>
                <textarea id="ppr-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="ppr-arquivado" bind:arquivado />
            {/snippet}
        </CadastroPlano>
    {/if}
</div>

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet regraDaNota()}
    {#if regraNota.length}
        <div class="gs-regranota-linhas">
            {#each regraNota as item, indice (indice)}
                <div class="gs-regranota-linha">
                    <div class="gs-regranota-campo">
                        <label class="sys-label" for={`ppr-regra-tipo-${indice}`}>Modalidade de avaliação</label>
                        <select id={`ppr-regra-tipo-${indice}`} class="sys-selecao"
                            bind:value={item.tipoid}>
                            <option value={0}>Selecione a modalidade…</option>
                            {#each avaliacaotipos as tipo (tipo.id)}
                                <option value={tipo.id}>{tipo.title}</option>
                            {/each}
                        </select>
                    </div>
                    <div class="gs-regranota-campo">
                        <label class="sys-label" for={`ppr-regra-peso-${indice}`}>Peso</label>
                        <input id={`ppr-regra-peso-${indice}`} class="sys-campo" type="text"
                            inputmode="decimal" maxlength="6" bind:value={item.peso} />
                    </div>
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                        onclick={() => removerRegra(indice)}>Remover</button>
                </div>
            {/each}
        </div>
    {:else}
        <p class="sys-muted">Sem regra: a nota da unidade é lançada à mão no livro de notas.</p>
    {/if}
    <div class="gs-acesso-acoes">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
            onclick={adicionarRegra}>Adicionar modalidade</button>
    </div>
{/snippet}

{#snippet acoes()}
    {#if editando}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO.toLowerCase()}`}
    mensagem={editando
        ? 'Confirmar as alterações? A gravação será registrada no histórico de auditoria.'
        : `Confirmar o cadastro de ${ROTULO.toLowerCase()} "${codigo.trim() || 'Projeto_ (próximo número)'}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    /* Regra da nota: modalidade e peso lado a lado; no mobile empilha. */
    .gs-regranota-linhas {
        display: grid;
        gap: 0.6rem;
    }
    .gs-regranota-linha {
        display: grid;
        grid-template-columns: minmax(0, 2fr) minmax(0, 0.7fr) auto;
        align-items: end;
        gap: 0.6rem;
    }
    .gs-regranota-campo {
        display: grid;
        gap: 0.25rem;
    }
    @media (max-width: 700px) {
        .gs-regranota-linha {
            grid-template-columns: 1fr;
        }
    }
</style>

