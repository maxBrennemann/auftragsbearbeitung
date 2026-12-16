/* Das colorpicker-Paket (eigenes Repo) liefert nur JS, hier die genutzte API */
declare module "colorpicker/colorpicker" {
    export class Colorpicker {
        constructor(parentNode: Element | null);
        /** zuletzt gewählte Farbe als Hex ohne „#“, z. B. "ff00aa" */
        color: string;
    }
}
