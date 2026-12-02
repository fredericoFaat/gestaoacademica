/**
 * Tela cheia do canvas do Explorador de competências.
 *
 * Usa a Fullscreen API quando o navegador permite; sem ela (iOS, iframe sem
 * permissão) a tela marca `ativa` sem `nativa` e o componente cobre a página
 * com uma camada fixa. O Esc sai nos dois casos: a saída nativa chega por
 * `fullscreenchange` (`aoMudarDocumento`) e a da camada por `aoTeclar`.
 */
export class TelaCheia {
    /** Tela cheia ligada (nativa ou camada fixa). */
    ativa = $state(false);
    /** Ligada pela Fullscreen API (sem ela, a camada fixa de reserva). */
    nativa = $state(false);

    /** @param aoMudar chamado depois de entrar ou sair (reajustar o canvas). */
    constructor(private readonly aoMudar: () => void) {}

    async alternar(elemento: HTMLElement | undefined): Promise<void> {
        if (this.ativa) {
            await this.sair();
            return;
        }
        this.nativa = false;
        if (elemento && document.fullscreenEnabled) {
            try {
                await elemento.requestFullscreen();
                this.nativa = true;
            } catch {
                // Recusado pelo navegador: fica a camada fixa.
            }
        }
        this.ativa = true;
        this.aoMudar();
    }

    async sair(): Promise<void> {
        if (!this.ativa) return;
        if (this.nativa && document.fullscreenElement) {
            try {
                await document.exitFullscreen();
            } catch {
                // Já saiu pelo navegador.
            }
        }
        this.ativa = false;
        this.nativa = false;
        this.aoMudar();
    }

    /** `fullscreenchange`: o Esc (ou o navegador) encerrou a tela cheia nativa. */
    aoMudarDocumento(): void {
        if (this.nativa && !document.fullscreenElement) {
            this.ativa = false;
            this.nativa = false;
            this.aoMudar();
        }
    }

    /** Esc da camada de reserva (a nativa já sai sozinha). */
    aoTeclar(evento: KeyboardEvent): boolean {
        if (evento.key === 'Escape' && this.ativa && !this.nativa) {
            evento.preventDefault();
            void this.sair();
            return true;
        }
        return false;
    }

    /** Ao desmontar: não deixa o documento preso em tela cheia. */
    destruir(): void {
        if (this.nativa && document.fullscreenElement) {
            void document.exitFullscreen().catch(() => {});
        }
    }
}
