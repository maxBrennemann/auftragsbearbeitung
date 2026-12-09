import { ajax, type AjaxResponse } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { Pause, Play } from "lucide";

import { notifyFailure } from "../classes/feedback";
import { loader } from "../classes/helpers";
import { icon } from "../classes/icon";
import { type ActiveTimer, formatDuration, getActiveTimer, getElapsedMs, loadActiveTimer, onTimerChange, refreshActiveTimer, setActiveTimer } from "../classes/timetracking";
import { TimeAssignmentForm } from "../timetracking/assignment";
import { initReport, loadOpenTime, reloadReport } from "../timetracking/report";
import { FunctionMap } from "../types/types";

const fnNames = {} as FunctionMap;

const refs = {
    askTask: document.getElementById("askTask") as HTMLElement,
    getTask: document.getElementById("getTask") as HTMLInputElement,
    startStopChecked: document.getElementById("startStopChecked") as HTMLInputElement,
    updateStartStopName: document.getElementById("updateStartStopName") as HTMLSpanElement,
    timerElapsed: document.getElementById("timerElapsed") as HTMLSpanElement,
    pauseCurrentTracking: document.getElementById("pauseCurrentTracking") as HTMLButtonElement,
    pauseLabel: document.getElementById("pauseLabel") as HTMLSpanElement,
    cancelCurrentTracking: document.getElementById("cancelCurrentTracking") as HTMLButtonElement,
};

/** während einer Anfrage sind die Bedienelemente gesperrt, damit nichts doppelt abgeschickt wird */
let busy = false;

/** Timer, dessen Zuordnung zuletzt in die Felder übernommen wurde */
let shownTimerId: number | null = null;

/* Zuordnung über dem Timer: ohne laufenden Timer nur Vorauswahl für den nächsten Start, sonst sofort gespeichert */
const assignment = new TimeAssignmentForm(document.getElementById("timeAssignment") as HTMLElement, () => saveAssignment());

const saveAssignment = async () => {
    const timer = getActiveTimer();
    if (timer === null) return;

    const r = await ajax.post<{ timer: ActiveTimer }>(`/api/v1/time-tracking/${timer.id}/assign`, assignment.getValue());
    if (!r.success) {
        notifyFailure(r, "Die Zuordnung konnte nicht gespeichert werden.");
        // Felder wieder auf den gespeicherten Stand bringen
        shownTimerId = null;
        showTimerAssignment(getActiveTimer());
        return;
    }
    // gleiche Timer-ID: die Felder bleiben, wie der Nutzer sie gesetzt hat
    setActiveTimer(r.data.timer);
}

/** übernimmt die Zuordnung eines (anderen) Timers in die Felder, z. B. nach dem Laden oder von einem anderen Gerät */
const showTimerAssignment = (timer: ActiveTimer) => {
    if (timer === null) {
        shownTimerId = null;
        return;
    }
    if (timer.id === shownTimerId) return;
    shownTimerId = timer.id;
    assignment.setValue(timer);
}

const init = async () => {
    addBindings(fnNames);

    onTimerChange(renderControls);
    onTimerChange(showTimerAssignment);
    renderControls(getActiveTimer());
    await assignment.init();
    loadActiveTimer();

    refs.getTask.addEventListener("keydown", e => {
        if (e.key == "Enter") {
            fnNames.click_sendTimeTracking();
        }
    });

    const report = document.getElementById("timeReport");
    initReport(Number(report?.dataset.userId ?? 0));
}

const renderControls = (timer: ActiveTimer) => {
    const active = timer !== null;
    const paused = timer?.status === "paused";

    refs.startStopChecked.checked = active;
    refs.startStopChecked.disabled = busy;
    refs.updateStartStopName.textContent = active ? "stoppen" : "starten";
    refs.timerElapsed.textContent = formatDuration(getElapsedMs());
    refs.timerElapsed.classList.toggle("text-text-muted", !active || paused);

    // Der Zustand steckt in disabled; das Aussehen kommt aus btn-secondary:disabled
    refs.pauseCurrentTracking.disabled = !active || busy;
    refs.cancelCurrentTracking.disabled = !active || busy;

    const label = paused ? "Fortsetzen" : "Pausieren";
    if (refs.pauseLabel.textContent !== label) {
        refs.pauseLabel.textContent = label;
        refs.pauseCurrentTracking.querySelector("svg")?.replaceWith(icon(paused ? Play : Pause));
    }
}

/** führt eine Timer-Aktion aus; bei Fehlern Meldung, der Stand bleibt dann wie er war */
const runAction = async <T,>(request: () => Promise<AjaxResponse<T>>, failure: string): Promise<T | null> => {
    if (busy) return null;
    busy = true;
    renderControls(getActiveTimer());

    const r = await request();

    busy = false;
    renderControls(getActiveTimer());

    if (!r.success) {
        notifyFailure(r, failure);
        // 404/409: der Timer wurde woanders geändert (anderes Gerät/Tab), also neu laden
        if (r.status === 404 || r.status === 409) {
            refreshActiveTimer();
        }
        return null;
    }
    return r.data;
}

const openTaskDialog = () => {
    refs.askTask.classList.add("flex");
    refs.askTask.classList.remove("hidden");
    refs.getTask.focus();
}

const closeTaskDialog = () => {
    refs.askTask.classList.remove("flex");
    refs.askTask.classList.add("hidden");
}

fnNames.click_startStopTime = async () => {
    const timer = getActiveTimer();

    if (timer === null) {
        const data = await runAction(
            () => ajax.post<{ timer: ActiveTimer }>("/api/v1/time-tracking/start", assignment.getValue()),
            "Die Zeiterfassung konnte nicht gestartet werden.",
        );
        if (data) setActiveTimer(data.timer);
        return;
    }

    // Stoppen erst nach der Beschreibung; bis dahin läuft der Timer weiter
    renderControls(timer);
    openTaskDialog();
}

fnNames.click_sendTimeTracking = async () => {
    const timer = getActiveTimer();
    if (timer === null) {
        closeTaskDialog();
        return;
    }

    const data = await runAction(
        () => ajax.post<{ entry: Record<string, string> | null }>(`/api/v1/time-tracking/${timer.id}/stop`, {
            task: refs.getTask.value,
        }),
        "Die Zeit konnte nicht gespeichert werden.",
    );
    if (!data) return;

    setActiveTimer(null);
    refs.getTask.value = "";
    closeTaskDialog();

    reloadReport();
    loadOpenTime();
}

fnNames.click_cancelTimeTracking = () => {
    closeTaskDialog();
}

fnNames.click_cancelCurrentTracking = async () => {
    const timer = getActiveTimer();
    if (timer === null) return;

    if (!(confirm("Willst du die aktuelle Erfassung abbrechen? Die erfasste Zeit wird verworfen."))) {
        return;
    }

    const data = await runAction(
        () => ajax.post(`/api/v1/time-tracking/${timer.id}/cancel`),
        "Die Zeiterfassung konnte nicht abgebrochen werden.",
    );
    if (data) setActiveTimer(null);
}

fnNames.click_pauseCurrentTracking = async () => {
    const timer = getActiveTimer();
    if (timer === null) return;

    const action = timer.status === "paused" ? "resume" : "pause";
    const data = await runAction(
        () => ajax.post<{ timer: ActiveTimer }>(`/api/v1/time-tracking/${timer.id}/${action}`),
        action === "pause" ? "Die Zeiterfassung konnte nicht pausiert werden." : "Die Zeiterfassung konnte nicht fortgesetzt werden.",
    );
    if (data) setActiveTimer(data.timer);
}

loader(init);
