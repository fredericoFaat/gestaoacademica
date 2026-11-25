/**
 * Apoio das listas ordenáveis dos cadastros de modalidade (`.gs-ordenavel-*`,
 * gestao/app.css): a mesma troca de posição serve ao arraste e aos botões
 * Subir/Descer, e o foco volta ao botão equivalente na nova posição.
 */
import { tick } from 'svelte';

/** Devolve uma cópia da lista com o item de `de` levado para `para`. */
export function moverItem<T>(lista: T[], de: number, para: number): T[] {
    if (para < 0 || para >= lista.length || de === para || de < 0 || de >= lista.length) {
        return lista;
    }
    const copia = [...lista];
    const [item] = copia.splice(de, 1);
    copia.splice(para, 0, item);
    return copia;
}

/**
 * Depois de Subir/Descer, foca o mesmo botão na nova posição; na borda ele
 * fica desabilitado e o foco vai para o outro. Os ids seguem `${base}-cima` e
 * `${base}-baixo`.
 */
export async function focarMover(base: string, botao: 'cima' | 'baixo'): Promise<void> {
    await tick();
    const preferido = document.getElementById(`${base}-${botao}`) as HTMLButtonElement | null;
    const outro = document.getElementById(`${base}-${botao === 'cima' ? 'baixo' : 'cima'}`) as HTMLButtonElement | null;
    (preferido && !preferido.disabled ? preferido : outro)?.focus();
}
