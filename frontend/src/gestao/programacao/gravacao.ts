/**
 * Gravação da programação: payload por agenda e chamadas da API.
 *
 * O rascunho é a união das agendas selecionadas, mas cada agenda tem a sua
 * programação. O payload leva só os eventos que pertencem à agenda; evento sem
 * origem (criado no rascunho) entra em todas as selecionadas.
 */

import { operationApi } from '../../lib/api';
import { isoDoDia } from '../../lib/calendario';
import type { ConfigApp } from '../../lib/mount';
import type { DiaRascunho, EventoRascunho } from './tipos';

export interface EventoPayload {
    /** Ids do evento gravado: a gravação edita o evento no lugar, sem recriá-lo. */
    ids: number[];
    name: string;
    starttime: string;
    endtime: string;
    unidadeids: number[];
    cursoid: number;
    projetoid: number;
    subturmaids: number[];
    docenteids: number[];
    sortorder: number;
}

export interface DiaPayload {
    /** Data de calendário (`aaaa-mm-dd`), convertida no fuso do site pelo backend. */
    data: string;
    eventos: EventoPayload[];
}

/**
 * Subturmas do evento na agenda que está sendo gravada.
 *
 * O rascunho junta numa linha só o mesmo encontro de várias agendas, com uma
 * única seleção de subturmas; gravar essa seleção em todas levava a subturma de
 * uma agenda para a outra. Cada agenda grava só as subturmas que herda e, quando
 * a seleção tinha subturmas mas nenhuma desta agenda, todas as herdadas.
 *
 * **Seleção vazia continua vazia**: o evento replicado da modalidade (sem curso
 * nem projeto) não pode ganhar subturma — o servidor recusa subturma em evento
 * sem projeto pedagógico (`erro_programacao_projeto_invalido`). Agenda sem
 * subturmas escolhidas (cadastro antigo) grava a seleção como veio.
 */
export function subturmasNaAgenda(selecionadas: number[], herdadas: number[]): number[] {
    if (herdadas.length === 0 || selecionadas.length === 0) return selecionadas;
    const naAgenda = selecionadas.filter((id) => herdadas.includes(id));
    return naAgenda.length > 0 ? naAgenda : [...herdadas];
}

/** O evento está gravado nesta agenda? Sem origem = criado no rascunho. */
export function eventoPertenceAAgenda(evento: EventoRascunho, agendaid: number): boolean {
    return !evento.agendas || evento.agendas.length === 0 || evento.agendas.includes(agendaid);
}

/**
 * Dias do rascunho no formato da API, com os eventos da agenda.
 *
 * Os dias continuam os do rascunho (uma agenda selecionada recebe o dia mesmo
 * sem evento dele), mas só entram os eventos que são dela: assim a remoção de
 * um dia continua valendo para todas as agendas selecionadas.
 *
 * O dia vai como data de calendário, não como o timestamp da meia-noite do
 * navegador: o backend converte a data no fuso do site, e o dia não desliza
 * quando o navegador e o site estão em fusos diferentes.
 */
export function diasDaAgenda(dias: DiaRascunho[], agendaid: number, herdadas: number[] = []): DiaPayload[] {
    return dias.map((dia) => ({
        data: isoDoDia(new Date(dia.data * 1000)),
        eventos: dia.eventos
            .filter((evento) => eventoPertenceAAgenda(evento, agendaid))
            .map((evento, indice) => ({
                // O backend reconcilia pelo id do evento nesta agenda (o rascunho
                // pode juntar agendas: vão os ids de todas e vale o desta).
                ids: [...new Set([evento.id ?? 0, ...(evento.ids ?? [])].filter((id) => id > 0))],
                name: evento.name,
                starttime: evento.starttime,
                endtime: evento.endtime,
                unidadeids: evento.unidadeids,
                cursoid: evento.cursoid,
                projetoid: evento.projetoid,
                // Sem curso nem projeto o evento não tem de onde herdar subturma.
                subturmaids: evento.cursoid > 0 || evento.projetoid > 0
                    ? subturmasNaAgenda(evento.subturmaids, herdadas)
                    : [],
                docenteids: evento.docenteids,
                sortorder: indice,
            })),
    }));
}

/**
 * Grava a programação de uma agenda: o rascunho é a programação inteira, mas o
 * backend reconcilia — o evento que continua mantém o id; sai só o que foi tirado.
 */
export function salvarProgramacao(
    config: ConfigApp,
    agendaid: number,
    dias: DiaPayload[],
    versao: number,
) {
    return operationApi<{ id: number }>(
        config.apiUrl, config.sesskey, 'programacao_salvar', {
            entidade: 'programacao',
            agendaid,
            // Versão carregada da agenda: evita sobrescrever edição alheia.
            versao,
            dias,
        },
    );
}

/**
 * Exclui um evento gravado direto na programação.
 *
 * A exclusão é pontual: não regrava os dias da agenda, então o restante do
 * rascunho (outras edições ainda não salvas) continua intacto.
 */
export function excluirEventoDaProgramacao(config: ConfigApp, eventoid: number) {
    return operationApi<{ id: number; agendaid: number; diaid: number; versao: number }>(
        config.apiUrl, config.sesskey, 'programacao_evento_excluir', { eventoid },
    );
}

/** Grava **só** o evento aberto pelo card da matriz, na agenda dele. */
export function salvarEventoDaMatriz(
    config: ConfigApp,
    alvo: { agendaid: number; data: number; id: number },
    evento: EventoRascunho,
    versao: number,
) {
    return operationApi<{ id: number }>(
        config.apiUrl, config.sesskey, 'programacao_evento_salvar', {
            agendaid: alvo.agendaid,
            // Mesma regra do Salvar: data de calendário, não o timestamp local.
            data: isoDoDia(new Date(alvo.data * 1000)),
            versao,
            evento: {
                id: alvo.id,
                name: evento.name,
                starttime: evento.starttime,
                endtime: evento.endtime,
                unidadeids: evento.unidadeids,
                cursoid: evento.cursoid,
                projetoid: evento.projetoid,
                subturmaids: evento.subturmaids,
                docenteids: evento.docenteids,
            },
        },
    );
}
