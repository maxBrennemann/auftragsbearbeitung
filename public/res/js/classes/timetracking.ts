import { ajax } from "js-classes/ajax";

/** Laufender oder pausierter Timer, so wie ihn /api/v1/time-tracking/active liefert */
export type ActiveTimer = {
    id: number;
    status: "running" | "paused";
    startedAt: number;
    /** gearbeitete Zeit ohne Pausen zum Zeitpunkt der Abfrage */
    elapsedMs: number;
} & TimeAssignment & {
    customerName: string | null;
    orderTitle: string | null;
} | null;

/** Zuordnung eines Eintrags; so wird sie auch an start und assign geschickt */
export type TimeAssignment = {
    customerId: number | null;
    orderId: number | null;
    projectId: number | null;
    activityId: number | null;
    billable: boolean;
};

type Listener = (timer: ActiveTimer) => void;

let timer: ActiveTimer = null;
/** Date.now() beim Eintreffen von timer; die Uhr zählt ab hier weiter, so spielt die Uhrzeit des Rechners keine Rolle */
let receivedAt = 0;
let tickInterval: number | undefined;
let loading: Promise<ActiveTimer> | null = null;
const listeners: Listener[] = [];

/** alter Schlüssel aus der Zeit, als die Startzeit nur im Browser lag */
const LEGACY_START_KEY = "startTime";

/**
 * Lädt den Timer einmal pro Seite; Kopfzeile und Zeiterfassungsseite teilen sich die Anfrage.
 * Ein alter Browser-Timer wird dabei einmalig auf den Server übernommen.
 */
export const loadActiveTimer = (): Promise<ActiveTimer> => {
    if (loading === null) {
        loading = (async () => {
            await migrateLegacyTimer();
            await refreshActiveTimer();

            // Timer kann auf einem anderen Gerät geändert worden sein: beim Zurückkehren in den Tab neu laden
            document.addEventListener("visibilitychange", () => {
                if (document.visibilityState === "visible") refreshActiveTimer();
            });

            return timer;
        })();
    }
    return loading;
}

/** fragt den aktuellen Stand neu beim Server ab */
export const refreshActiveTimer = async (): Promise<ActiveTimer> => {
    const r = await ajax.get<{ timer: ActiveTimer }>("/api/v1/time-tracking/active");
    if (r.success) {
        setActiveTimer(r.data.timer);
    }
    return timer;
}

export const getActiveTimer = (): ActiveTimer => timer;

/** neuen Stand übernehmen (nach start/pause/resume/stop) und Anzeigen aktualisieren */
export const setActiveTimer = (next: ActiveTimer) => {
    timer = next;
    receivedAt = Date.now();

    if (tickInterval !== undefined) {
        clearInterval(tickInterval);
        tickInterval = undefined;
    }
    if (timer?.status === "running") {
        tickInterval = window.setInterval(notify, 1000);
    }
    notify();
}

export const onTimerChange = (listener: Listener) => {
    listeners.push(listener);
}

/** aktuell gearbeitete Zeit in ms */
export const getElapsedMs = (): number => {
    if (timer === null) return 0;
    if (timer.status === "paused") return timer.elapsedMs;
    return timer.elapsedMs + (Date.now() - receivedAt);
}

export const formatDuration = (ms: number): string => {
    const totalSec = Math.max(0, Math.floor(ms / 1000));
    const hou = Math.floor(totalSec / 3600);
    const min = Math.floor((totalSec % 3600) / 60);
    const sec = totalSec % 60;
    return `${pad(hou)}:${pad(min)}:${pad(sec)}`;
}

/**
 * Uhr-Symbol in der Kopfzeile: immer da (Link zur Zeiterfassung); mit eingeschalteter Anzeige
 * (data-show-time="1") zeigt es die laufende Zeit (CSS: .time-chip[data-running])
 */
export const timeGlobalListener = () => {
    const chip = document.getElementById("timeChip");
    const displayTime = document.getElementById("timeGlobal");
    if (!chip || !displayTime) return;

    // Anzeige in den Einstellungen ausgeschaltet: keine Anfrage nötig
    if (chip.dataset.showTime !== "1") return;

    if (!listeners.includes(renderChip)) {
        onTimerChange(renderChip);
    }
    loadActiveTimer();
}

const renderChip = () => {
    const chip = document.getElementById("timeChip");
    const displayTime = document.getElementById("timeGlobal");
    if (!chip || !displayTime) return;

    chip.setAttribute("data-running", timer === null ? "false" : timer.status === "paused" ? "paused" : "true");
    chip.title = timer === null ? "Zeiterfassung" : timer.status === "paused" ? "Zeiterfassung pausiert" : "Laufende Zeiterfassung";
    displayTime.textContent = formatDuration(getElapsedMs());
}

const notify = () => {
    listeners.forEach(listener => listener(timer));
}

const migrateLegacyTimer = async () => {
    let start: string | null = null;
    try {
        start = localStorage.getItem(LEGACY_START_KEY);
    } catch {
        return;
    }
    if (!start) return;

    const r = await ajax.post("/api/v1/time-tracking/start", { start });
    // 409: es läuft schon ein Timer auf dem Server, der alte Wert ist dann überflüssig
    if (r.success || r.status === 409) {
        try {
            localStorage.removeItem(LEGACY_START_KEY);
        } catch {
            // nichts zu tun
        }
    }
}

const pad = (num: number) => {
    return ('00' + num).slice(-2);
}
