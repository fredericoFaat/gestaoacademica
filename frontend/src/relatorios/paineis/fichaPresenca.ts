/**
 * Fichas de presença à instrução do "Relatório em PDF" (modelo
 * `listaPresencaPDF.odt`).
 *
 * Uma ficha por **dia**: cada coluna é um **tempo** do dia (o evento da
 * modalidade de horário), na ordem dos horários, e reúne as listas de presença
 * desse tempo — as de agendas diferentes (subturmas A e B) entram na mesma
 * coluna, cada discente com a presença da lista dele. Assim o cabeçalho do dia
 * aparece uma vez só: se os discentes passam de uma página, a continuação leva
 * só as linhas, sem repetir dia, curso, chefe, docente e unidade.
 */

/** O que a ficha lê do detalhe da lista (`relatorio_registro`). */
export interface RegistroFicha {
    enquete: { id: number };
    lista: {
        lista: {
            encaminhadornome?: string;
            docentenome?: string;
            docenteausente?: number;
            assinatura?: { parecer?: string; docentenome?: string; encaminhadornome?: string; docenteausente?: number };
        } | null;
        eventos: { nome: string; data: number; starttime: string; endtime: string; unidadeids?: number[] }[];
        alunos: { userid: number; nome: string; username?: string; presenca: string; motivo: string; motivosigla?: string }[];
    } | null;
}

/** O que a ficha lê da linha do relatório (`relatorio_listar`). */
export interface LinhaFicha {
    id: number;
    eventosdatas?: { data: string; starttime: string; agendaid?: number; agendanome?: string }[];
}

export interface ColunaFicha {
    chave: string;
    evento: string;
    horario: string;
    chefe: string;
    docente: string;
    /** SIM, NÃO ou os dois (listas do mesmo tempo com respostas diferentes). */
    docenteausente: string;
    unidade: string;
    parecer: string;
    totaldiscentes: number;
    totalausencias: number;
}

export interface FichaPresenca {
    chave: string;
    /** `aaaa-mm-dd`. */
    dia: string;
    colunas: ColunaFicha[];
    /** Uma linha por discente; `null` no tempo em que ele não tem lista. */
    /** `username`: o nome de usuário do Moodle, que é o "Nº" do modelo. */
    discentes: { userid: number; nome: string; username: string; celulas: (string | null)[] }[];
}

/** `aaaa-mm-dd` → `dd/mm/aaaa`, sem passar pelo fuso do navegador. */
export function dataFicha(iso: string): string {
    const [ano, mes, dia] = iso.split('-');
    return ano && mes && dia ? `${dia}/${mes}/${ano}` : iso;
}

/** Data de calendário (`aaaa-mm-dd`) de um instante, no fuso do navegador. */
function isoDoInstante(instante: number): string {
    const data = new Date(instante * 1000);
    const mes = String(data.getMonth() + 1).padStart(2, '0');
    const dia = String(data.getDate()).padStart(2, '0');
    return `${data.getFullYear()}-${mes}-${dia}`;
}

/** Texto da célula: P, ou A com o motivo da ausência (sigla) entre parênteses. */
function celula(aluno: { presenca: string; motivo: string; motivosigla?: string }): string {
    if (aluno.presenca !== 'A') return 'P';
    const motivo = aluno.motivosigla || aluno.motivo;
    return motivo ? `A (${motivo})` : 'A';
}

/** Valores distintos e preenchidos, na ordem em que aparecem, juntos por " / ". */
function distintos(valores: string[]): string {
    return [...new Set(valores.map((valor) => valor.trim()).filter((valor) => valor !== ''))].join(' / ');
}

/**
 * Monta as fichas a partir dos detalhes das listas escolhidas.
 *
 * @param registros detalhes das listas (`relatorio_registro`)
 * @param linhas linhas do relatório, com o dia dos eventos
 * @param siglas sigla de cada unidade didática, pelo id
 */
export function montarFichas(registros: RegistroFicha[], linhas: LinhaFicha[],
        siglas: Map<number, string>): FichaPresenca[] {
    const linhaPorId = new Map(linhas.map((linha) => [linha.id, linha]));
    // Dia → tempo (início–término) → listas desse tempo.
    const dias = new Map<string, Map<string, RegistroFicha[]>>();
    for (const registro of registros) {
        const lista = registro.lista;
        if (!lista || lista.eventos.length === 0) continue;
        const primeiro = lista.eventos[0];
        const ultimo = lista.eventos[lista.eventos.length - 1];
        const dia = linhaPorId.get(registro.enquete.id)?.eventosdatas?.[0]?.data ?? isoDoInstante(primeiro.data);
        const tempo = `${primeiro.starttime}-${ultimo.endtime}`;
        const tempos = dias.get(dia) ?? new Map<string, RegistroFicha[]>();
        tempos.set(tempo, [...(tempos.get(tempo) ?? []), registro]);
        dias.set(dia, tempos);
    }

    const fichas: FichaPresenca[] = [];
    for (const [dia, tempos] of dias) {
        const ordenados = [...tempos.entries()].sort((a, b) => a[0].localeCompare(b[0]));
        const colunas: ColunaFicha[] = ordenados.map(([tempo, itens]) => {
            const cabecalhos = itens.map((registro) => registro.lista!.lista);
            const eventos = itens.flatMap((registro) => registro.lista!.eventos);
            const unidades = [...new Set(eventos.flatMap((evento) => evento.unidadeids ?? []))];
            const alunos = itens.flatMap((registro) => registro.lista!.alunos);
            const ausencias = cabecalhos.map((cabecalho) =>
                (cabecalho?.docenteausente ?? cabecalho?.assinatura?.docenteausente) ? 'SIM' : 'NÃO');
            return {
                chave: tempo,
                evento: distintos(eventos.map((evento) => evento.nome)),
                horario: tempo.replace('-', '–'),
                chefe: distintos(cabecalhos.map((c) => c?.encaminhadornome || c?.assinatura?.encaminhadornome || '')),
                docente: distintos(cabecalhos.map((c) => c?.docentenome || c?.assinatura?.docentenome || '')),
                docenteausente: distintos(ausencias),
                unidade: unidades.map((id) => siglas.get(id) ?? `#${id}`).join(', '),
                parecer: distintos(cabecalhos.map((c) => c?.assinatura?.parecer ?? '')),
                totaldiscentes: alunos.length,
                totalausencias: alunos.filter((aluno) => aluno.presenca === 'A').length,
            };
        });
        // Discentes de todas as listas do dia (todas as agendas), uma linha cada.
        const nomes = new Map<number, { nome: string; username: string }>();
        for (const [, itens] of ordenados) {
            for (const registro of itens) {
                for (const aluno of registro.lista!.alunos) {
                    nomes.set(aluno.userid, { nome: aluno.nome, username: aluno.username ?? '' });
                }
            }
        }
        const discentes = [...nomes]
            .sort((a, b) => a[1].nome.localeCompare(b[1].nome))
            .map(([userid, { nome, username }]) => ({
                userid,
                nome,
                username,
                celulas: ordenados.map(([, itens]) => {
                    for (const registro of itens) {
                        const aluno = registro.lista!.alunos.find((item) => item.userid === userid);
                        if (aluno) return celula(aluno);
                    }
                    return null;
                }),
            }));
        fichas.push({ chave: dia, dia, colunas, discentes });
    }
    return fichas.sort((a, b) => a.dia.localeCompare(b.dia));
}
