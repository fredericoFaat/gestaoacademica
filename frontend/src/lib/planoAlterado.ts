/**
 * Aviso de "cronograma de aprendizagem alterado" entre as abas do mesmo navegador.
 *
 * Quem grava o Diário de aprendizagem (ou as situações do plano) avisa, e a
 * tela do Cronograma de aprendizagem aberta em outra aba relê o plano na hora, sem esperar
 * a consulta periódica da versão (`plano_aprendizagem_versao`), que cobre as gravações
 * feitas por outras pessoas. Sem `BroadcastChannel` (navegador antigo), fica só a consulta.
 */
const CANAL = 'local_gestaoacademica_plano';

/** Avisa as outras abas que o plano mudou. */
export function avisarPlanoAlterado(): void {
    if (typeof BroadcastChannel === 'undefined') return;
    // Canal novo a cada aviso: o objeto que posta não recebe a própria mensagem,
    // mas os demais objetos do mesmo nome (inclusive nesta aba) recebem.
    const canal = new BroadcastChannel(CANAL);
    canal.postMessage({ tipo: 'plano-alterado', em: Date.now() });
    canal.close();
}

/** Escuta o aviso; devolve a função que para de escutar. */
export function ouvirPlanoAlterado(aoMudar: () => void): () => void {
    if (typeof BroadcastChannel === 'undefined') return () => {};
    const canal = new BroadcastChannel(CANAL);
    canal.onmessage = () => aoMudar();
    return () => canal.close();
}
