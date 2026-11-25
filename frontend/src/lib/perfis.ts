/**
 * Perfis que veem uma modalidade de informe na escolha.
 *
 * A mesma lista de `autorizacoes::PERFIS`: o gestor fica de fora porque sempre vê
 * todas as modalidades (como vê todo o plugin), e nenhum perfil marcado na
 * modalidade significa **todos** os perfis.
 */
export const PERFIS_MODALIDADE = [
    { valor: 'docente', rotulo: 'Docente' },
    { valor: 'tecnico', rotulo: 'Técnico acadêmico' },
    { valor: 'pedagogo', rotulo: 'Pedagogo' },
    { valor: 'psicopedagogo', rotulo: 'Psicopedagogo' },
    { valor: 'gestor_academico', rotulo: 'Gestor acadêmico' },
    { valor: 'discente', rotulo: 'Discente' },
] as const;

/** Rótulos dos perfis marcados; lista vazia = todos os perfis. */
export function rotulosPerfis(perfis: string[] | undefined): string {
    if (!perfis || perfis.length === 0) {
        return 'Todos os perfis';
    }
    return perfis
        .map((perfil) => PERFIS_MODALIDADE.find((opcao) => opcao.valor === perfil)?.rotulo ?? perfil)
        .join(', ');
}
