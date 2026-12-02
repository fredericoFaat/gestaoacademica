<script lang="ts">
    /**
     * Configuração cognitiva (fase 2 do modelo de perfis por função cognitiva):
     * arquétipo formado por **funções cognitivas com peso**.
     *
     * A tela é só a definição deste cadastro: o formulário em si é o
     * `CadastroPerfilPesos.svelte`, compartilhado com o perfil social — as duas
     * telas eram o mesmo componente copiado.
     */
    import { AtomOutline } from 'flowbite-svelte-icons';
    import type { ConfigApp } from '../lib/mount';
    import type { ConfiguracaoCognitiva } from '../lib/types';
    import CadastroPerfilPesos from './CadastroPerfilPesos.svelte';
    import type { DefinicaoPerfilPesos, RegistroPesos } from './perfilPesos';

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: ConfiguracaoCognitiva | null;
        aoCancelar?: () => void;
    } = $props();

    /** Mínimo de funções: o mesmo de `configuracoes_cognitivas`. */
    const definicao: DefinicaoPerfilPesos = {
        prefixoId: 'gs-cc',
        api: 'configuracao_cognitiva',
        listaApi: 'competencia_listar',
        chaveLista: 'funcoescognitivas',
        campo: 'funcaoid',
        minimo: 2,
        prefixoCodigo: 'Perfil_cognitivo_',
        rotuloItem: 'função cognitiva',
        rotuloItens: 'funções cognitivas',
        rotuloItemCapitalizado: 'Função',
        raiz: 'Perfil cognitivo',
        tituloNovo: 'Novo perfil cognitivo',
        tituloEdicao: (codigo) => `Editar perfil cognitivo: ${codigo}`,
        tituloConfirmacao: 'Salvar perfil cognitivo',
        mensagemSalva: 'Perfil cognitivo salvo.',
        placeholderDescricao: 'Ex.: predominância de raciocínio lógico, comparação e pensamento sistemático',
        tituloQuadro: 'Funções cognitivas e pesos',
        notaQuadro: 'O núcleo de funções que caracteriza o arquétipo. O peso diz quanto cada função conta; a parte é o '
            + 'peso sobre a soma. Arquétipos hipotéticos, a validar: o cadastro não atribui perfil a ninguém.',
        notaArquivadas: 'Funções arquivadas ficam enquanto estiverem na lista; removidas, não voltam.',
        icone: AtomOutline,
    };

    let registroComum = $derived<RegistroPesos | null>(registro ? {
        id: registro.id,
        title: registro.title,
        sigla: registro.sigla ?? '',
        description: registro.description ?? '',
        arquivado: registro.arquivado,
        relacoes: (registro.funcoes ?? []).map((funcao) => ({ id: Number(funcao.funcaoid), peso: Number(funcao.peso) })),
    } : null);
</script>

<CadastroPerfilPesos {config} {aoSalvo} {aoErro} {aoCancelar} {definicao} registro={registroComum} />
