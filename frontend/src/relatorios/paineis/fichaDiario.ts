/**
 * Fichas do diário de instrução do "Relatório em PDF" (modelo
 * `diarioInstrucaoPDF.odt`).
 *
 * Mesma regra da ficha de presença (`fichaPresenca.ts`): uma ficha por **dia**,
 * cada coluna é um **tempo** do dia (na ordem dos horários) e reúne os diários
 * desse tempo — os de agendas diferentes dividem a coluna. O cabeçalho do dia sai
 * uma vez só; os discentes que passam da página continuam sem repeti-lo.
 *
 * Por coluna: Docente (quem encaminhou o diário), Unidade didática (sigla),
 * Ementas, Conteúdos curriculares e Metodologias didáticas (siglas); por
 * discente, as observações com os fatos observados (siglas) entre parênteses;
 * no fim, o Parecer do analista e o Total de Discentes.
 */

import { dataFicha } from './fichaPresenca';

export { dataFicha };

/** O que a ficha lê do detalhe do diário (`relatorio_registro`). */
export interface RegistroFichaDiario {
    enquete: { id: number; criadopor?: string };
    lista: {
        lista: {
            ementas?: { id: number; title?: string; nome?: string }[];
            conteudos?: { id: number; title?: string; nome?: string }[];
            metodologias?: { id: number; title?: string; nome?: string; sigla?: string }[];
        } | null;
        eventos: { nome: string; data: number; starttime: string; endtime: string; unidadeids?: number[] }[];
        alunos: { userid: number; nome: string; observacao?: string; fatos?: string[]; fatosiglas?: string[] }[];
    } | null;
}

/** O que a ficha lê da linha do relatório (`relatorio_listar`). */
export interface LinhaFichaDiario {
    id: number;
    eventosdatas?: { data: string; starttime: string }[];
    pareceres?: { usuario: string; parecer: string }[];
}

export interface ColunaFichaDiario {
    chave: string;
    evento: string;
    horario: string;
    docente: string;
    unidade: string;
    ementas: string;
    conteudos: string;
    metodologias: string;
    parecer: string;
    totaldiscentes: number;
}

export interface FichaDiario {
    chave: string;
    /** `aaaa-mm-dd`. */
    dia: string;
    colunas: ColunaFichaDiario[];
    /** Uma linha por discente; `null` no tempo em que ele não tem diário. */
    discentes: { userid: number; nome: string; celulas: (string | null)[] }[];
}

/** Data de calendário (`aaaa-mm-dd`) de um instante, no fuso do navegador. */
function isoDoInstante(instante: number): string {
    const data = new Date(instante * 1000);
    const mes = String(data.getMonth() + 1).padStart(2, '0');
    const dia = String(data.getDate()).padStart(2, '0');
    return `${data.getFullYear()}-${mes}-${dia}`;
}

/** Valores distintos e preenchidos, na ordem em que aparecem, juntos pelo separador. */
function distintos(valores: string[], separador = ' / '): string {
    return [...new Set(valores.map((valor) => valor.trim()).filter((valor) => valor !== ''))].join(separador);
}

/** Célula do discente: a observação com os fatos observados (siglas) entre parênteses. */
function celula(aluno: { observacao?: string; fatos?: string[]; fatosiglas?: string[] }): string {
    const observacao = (aluno.observacao ?? '').trim();
    const siglas = aluno.fatosiglas?.length ? aluno.fatosiglas : (aluno.fatos ?? []);
    const fatos = siglas.filter((sigla) => sigla.trim() !== '').join(', ');
    if (observacao && fatos) return `${observacao} (${fatos})`;
    if (fatos) return `(${fatos})`;
    return observacao;
}

/**
 * Monta as fichas a partir dos detalhes dos diários escolhidos.
 *
 * @param registros detalhes dos diários (`relatorio_registro`)
 * @param linhas linhas do relatório, com o dia dos eventos e os pareceres
 * @param siglas sigla de cada unidade didática, pelo id
 */
export function montarFichasDiario(registros: RegistroFichaDiario[], linhas: LinhaFichaDiario[],
        siglas: Map<number, string>): FichaDiario[] {
    const linhaPorId = new Map(linhas.map((linha) => [linha.id, linha]));
    // Dia → tempo (início–término) → diários desse tempo.
    const dias = new Map<string, Map<string, RegistroFichaDiario[]>>();
    for (const registro of registros) {
        const lista = registro.lista;
        if (!lista || lista.eventos.length === 0) continue;
        const primeiro = lista.eventos[0];
        const ultimo = lista.eventos[lista.eventos.length - 1];
        const dia = linhaPorId.get(registro.enquete.id)?.eventosdatas?.[0]?.data ?? isoDoInstante(primeiro.data);
        const tempo = `${primeiro.starttime}-${ultimo.endtime}`;
        const tempos = dias.get(dia) ?? new Map<string, RegistroFichaDiario[]>();
        tempos.set(tempo, [...(tempos.get(tempo) ?? []), registro]);
        dias.set(dia, tempos);
    }

    const fichas: FichaDiario[] = [];
    for (const [dia, tempos] of dias) {
        const ordenados = [...tempos.entries()].sort((a, b) => a[0].localeCompare(b[0]));
        const colunas: ColunaFichaDiario[] = ordenados.map(([tempo, itens]) => {
            const cabecalhos = itens.map((registro) => registro.lista!.lista);
            const eventos = itens.flatMap((registro) => registro.lista!.eventos);
            const unidades = [...new Set(eventos.flatMap((evento) => evento.unidadeids ?? []))];
            const titulo = (item: { title?: string; nome?: string }): string => item.title || item.nome || '';
            return {
                chave: tempo,
                evento: distintos(eventos.map((evento) => evento.nome)),
                horario: tempo.replace('-', '–'),
                docente: distintos(itens.map((registro) => registro.enquete.criadopor ?? '')),
                unidade: unidades.map((id) => siglas.get(id) ?? `#${id}`).join(', '),
                ementas: distintos(cabecalhos.flatMap((c) => (c?.ementas ?? []).map(titulo)), '; '),
                conteudos: distintos(cabecalhos.flatMap((c) => (c?.conteudos ?? []).map(titulo)), '; '),
                metodologias: distintos(cabecalhos.flatMap((c) =>
                    (c?.metodologias ?? []).map((m) => m.sigla || titulo(m))), ', '),
                parecer: distintos(itens.flatMap((registro) =>
                    (linhaPorId.get(registro.enquete.id)?.pareceres ?? []).map((p) => p.parecer))),
                // Cada diário registra todos os discentes do curso: os diários de agendas
                // diferentes no mesmo tempo repetem as pessoas, então conta as distintas.
                totaldiscentes: new Set(itens.flatMap((registro) =>
                    registro.lista!.alunos.map((aluno) => aluno.userid))).size,
            };
        });
        // Discentes de todos os diários do dia (todas as agendas), uma linha cada.
        const nomes = new Map<number, string>();
        for (const [, itens] of ordenados) {
            for (const registro of itens) {
                for (const aluno of registro.lista!.alunos) nomes.set(aluno.userid, aluno.nome);
            }
        }
        const discentes = [...nomes]
            .sort((a, b) => a[1].localeCompare(b[1]))
            .map(([userid, nome]) => ({
                userid,
                nome,
                // O mesmo discente pode estar em mais de um diário do tempo (agendas
                // diferentes): as observações distintas aparecem juntas por " / ".
                celulas: ordenados.map(([, itens]) => {
                    const alunos = itens.map((registro) =>
                        registro.lista!.alunos.find((item) => item.userid === userid)).filter((aluno) => aluno !== undefined);
                    return alunos.length ? distintos(alunos.map((aluno) => celula(aluno!))) : null;
                }),
            }));
        fichas.push({ chave: dia, dia, colunas, discentes });
    }
    return fichas.sort((a, b) => a.dia.localeCompare(b.dia));
}
