export type TipoCadastro = 'grupo' | 'turma' | 'subturma';

export interface Usuario {
    id: number;
    nome: string;
    email: string;
}

export interface Coorte {
    id: number;
    nome: string;
    idnumber: string;
}

export interface Opcao {
    id: number;
    nome: string;
}

export interface Registro {
    id: number;
    name: string;
    code: string;
    description: string;
}

/** Registro completo para edição, com os vínculos decodificados pelo backend. */
export interface DetalheRegistro extends Registro {
    userids?: number[];
    cohortids?: number[];
    groupids?: number[];
    turmaids?: number[];
    coortes?: DetalheCoorte[];
    usuarios?: { id: number; nome: string; email: string }[];
}

/** Coorte do grupo no detalhe, com membros vindos de uma consulta única no backend. */
export interface DetalheCoorte {
    id: number;
    nome: string;
    idnumber: string;
    total: number;
    usuarios: { id: number; nome: string; email: string }[];
}

export type EntidadeEstrutura = 'setor' | 'cargo' | 'vinculo';

/** Setor/cargo da estrutura organizacional. */
export interface ItemEstrutura {
    id: number;
    name: string;
    code: string;
    description: string;
    timecreated?: number;
    timemodified?: number;
}

/** Vínculo usuário-cargo-setor, com ids e nomes resolvidos pelo backend. */
export interface VinculoEstrutura {
    id: number;
    userid: number;
    usuario: string;
    email?: string;
    cargoids: number[];
    setorids: number[];
    cargos: string[];
    setores: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Registro em edição na estrutura: o formulário recebe a entidade e o item completo. */
export type RegistroEstrutura =
    | { entidade: 'setor' | 'cargo'; item: ItemEstrutura }
    | { entidade: 'vinculo'; vinculo: VinculoEstrutura };

/** Resposta de estrutura_detalhar para o drawer somente leitura. */
export interface DetalheEstrutura {
    id: number;
    entidade: EntidadeEstrutura;
    name?: string;
    code?: string;
    description?: string;
    usuario?: string;
    email?: string;
    cargoids?: number[];
    setorids?: number[];
    cargos?: string[];
    setores?: string[];
    timecreated?: number;
    timemodified?: number;
}

export interface DadosGrupo {
    name: string;
    code: string;
    description: string;
    userids: number[];
    cohortids: number[];
}

export interface DadosTurma {
    name: string;
    code: string;
    description: string;
    groupids: number[];
    userids: number[];
}

export interface DadosSubturma {
    name: string;
    code: string;
    description: string;
    turmaids: number[];
    userids: number[];
}
