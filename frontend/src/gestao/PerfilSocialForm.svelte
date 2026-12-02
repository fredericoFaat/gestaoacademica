<script lang="ts">
    /**
     * Perfil social: arquétipo formado por **características sociais com peso**
     * (Líder, Articulador…). A sugestão dos perfis ao discente fica no Perfil
     * cognitivo (mesmo motor de formato).
     *
     * A tela é só a definição deste cadastro: o formulário em si é o
     * `CadastroPerfilPesos.svelte`, compartilhado com a configuração cognitiva —
     * as duas telas eram o mesmo componente copiado.
     */
    import { UserCircleOutline } from 'flowbite-svelte-icons';
    import type { ConfigApp } from '../lib/mount';
    import type { PerfilSocial } from '../lib/types';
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
        registro?: PerfilSocial | null;
        aoCancelar?: () => void;
    } = $props();

    /** Mínimo de características: o mesmo de `perfis_sociais`. */
    const definicao: DefinicaoPerfilPesos = {
        prefixoId: 'gs-ps',
        api: 'perfil_social',
        listaApi: 'caracteristica_social_listar',
        chaveLista: 'registros',
        campo: 'caracteristicaid',
        minimo: 2,
        prefixoCodigo: 'Perfil_social_',
        rotuloItem: 'característica social',
        rotuloItens: 'características sociais',
        rotuloItemCapitalizado: 'Característica',
        raiz: 'Perfil social',
        tituloNovo: 'Novo perfil social',
        tituloEdicao: (codigo) => `Editar perfil social: ${codigo}`,
        tituloConfirmacao: 'Salvar perfil social',
        mensagemSalva: 'Perfil social salvo.',
        placeholderDescricao: 'Ex.: predominância de liderança, iniciativa e comunicação',
        tituloQuadro: 'Características sociais e pesos',
        notaQuadro: 'As características que definem o perfil. O peso diz quanto cada característica conta; a parte é o '
            + 'peso sobre a soma. Arquétipos hipotéticos, a validar: o cadastro não atribui perfil a ninguém.',
        notaArquivadas: 'Características arquivadas ficam enquanto estiverem na lista; removidas, não voltam.',
        icone: UserCircleOutline,
    };

    let registroComum = $derived<RegistroPesos | null>(registro ? {
        id: registro.id,
        title: registro.title,
        sigla: registro.sigla ?? '',
        description: registro.description ?? '',
        arquivado: registro.arquivado,
        relacoes: (registro.caracteristicas ?? []).map((item) => ({
            id: Number(item.caracteristicaid),
            peso: Number(item.peso),
        })),
    } : null);
</script>

<CadastroPerfilPesos {config} {aoSalvo} {aoErro} {aoCancelar} {definicao} registro={registroComum} />
