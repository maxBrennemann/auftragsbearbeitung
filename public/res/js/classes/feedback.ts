import { notification } from "js-classes/notifications";

/*
 * Fehlermeldungen sichtbar machen.
 *
 * notification(info, type, details) zeigt nur „info“ an, „details“ lassen sich bloß über ein kleines Symbol kopieren.
 * Viele Stellen haben den Grund bisher als details übergeben, der Hinweis zeigte dann nur „Fehler“ ohne Text.
 * „info“ wird als HTML eingefügt, Texte vom Server (mit Dateinamen, Eingaben usw.) werden deshalb escaped.
 */

export const escapeHtml = (text: string): string => {
    const div = document.createElement("div");
    div.textContent = text;
    return div.innerHTML;
}

const isBareStatus = (text: string): boolean => /^HTTP \d+$/.test(text);

/**
 * Lesbarer Grund aus einer ajax-Antwort (oder einem Text). Bevorzugt die Meldung des Servers; „HTTP 500“ allein
 * hilft niemandem, dann der Ersatztext mit dem Status in Klammern.
 */
export const errorText = (r: unknown, fallback: string): string => {
    const response = r as { error?: unknown, data?: { message?: unknown } | null } | null | undefined;
    const text = typeof r === "string" ? r : response?.error ?? response?.data?.message;

    if (typeof text !== "string" || text.trim() === "") {
        return fallback;
    }

    return isBareStatus(text) ? `${fallback} (${text})` : text;
}

/** zeigt den Grund eines Fehlers sichtbar an; r ist die ajax-Antwort, ein Text oder ein Error */
export const notifyFailure = (r: unknown, fallback = "Das hat leider nicht geklappt."): void => {
    const text = r instanceof Error ? (r.message || fallback) : errorText(r, fallback);
    notification(escapeHtml(text), "failure", text);
}
